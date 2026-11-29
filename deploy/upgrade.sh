#!/usr/bin/env bash
# 私密日记一键升级脚本 / One-click production upgrade
#
# 用法 / Usage:
#   ./deploy/upgrade.sh v0.9.0              # 升级到指定 tag
#   ./deploy/upgrade.sh                     # 升级到远端最新 tag
#   APK_MIRROR=https://mirrors.aliyun.com/alpine/v3.20 VENDOR_STAGE=vendor-local ./deploy/upgrade.sh v0.9.0
#
# 流程：前置检查 → 备份(storage 卷 + .env) → 拉取并切换 tag → 构建镜像 →
#       切换容器 → 迁移 + 健康检查 + HTTP 探活 → 成功则记录状态；失败自动回滚。
# 回滚会恢复：git 到旧提交、镜像到旧 tag、storage 卷到升级前快照、.env。

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
cd "$PROJECT_DIR"

COMPOSE=(docker compose)
PORT="${PORT:-8100}"
REMOTE="${REMOTE:-origin}"
HEALTH_URL="http://127.0.0.1:${PORT}/login"
HEALTH_TIMEOUT="${HEALTH_TIMEOUT:-90}"

TARGET="${1:-}"
STAMP="$(date +%Y%m%d-%H%M%S)"
BACKUP_DIR="$PROJECT_DIR/backups/upgrade/${STAMP}"
STATE_FILE="$PROJECT_DIR/deploy/.last-upgrade"

log()  { printf '[upgrade] %s\n' "$*"; }
fail() { printf '[upgrade] 错误: %s\n' "$*" >&2; exit 1; }

# ---------------------------------------------------------------- 前置检查
for cmd in docker git curl tar; do
    command -v "$cmd" >/dev/null 2>&1 || fail "缺少命令: $cmd"
done
"${COMPOSE[@]}" version >/dev/null 2>&1 || fail "docker compose 不可用"
[ -f .env ] || fail "缺少 .env，请先配置生产环境"
git rev-parse --is-inside-work-tree >/dev/null 2>&1 || fail "当前目录不是 Git 仓库"
"${COMPOSE[@]}" ps >/dev/null 2>&1 || fail "Docker Compose 配置无效"

OLD_REF="$(git rev-parse HEAD)"
OLD_DESC="$(git describe --tags --exact-match HEAD 2>/dev/null || echo "$OLD_REF")"

if [ -z "$TARGET" ]; then
    git fetch --tags "$REMOTE" --quiet || fail "拉取远端 tag 失败"
    TARGET="$(git tag --sort=-v:refname | head -n1)"
    [ -n "$TARGET" ] || fail "远端没有任何 tag"
fi

git rev-parse -q --verify "refs/tags/$TARGET" >/dev/null \
    || { git fetch --tags "$REMOTE" --quiet || true; }
git rev-parse -q --verify "refs/tags/$TARGET" >/dev/null \
    || fail "本地没有 tag: $TARGET（请确认拼写或远端可达）"

[ "$TARGET" = "$OLD_DESC" ] && fail "当前已经是 $TARGET，无需升级"

log "当前版本: $OLD_DESC ($OLD_REF)"
log "目标版本: $TARGET"
log "备份目录: $BACKUP_DIR"
mkdir -p "$BACKUP_DIR"

# ---------------------------------------------------------------- 备份
# storage 是命名卷；从 app 容器解析出卷的真实挂载点。
APP_CID="$("${COMPOSE[@]}" ps -q app)"
[ -n "$APP_CID" ] || fail "app 容器未运行，无法备份"
VOL_NAME="$(docker inspect -f '{{range .Mounts}}{{if eq .Destination "/var/www/html/storage"}}{{.Name}}{{end}}{{end}}' "$APP_CID")"
[ -n "$VOL_NAME" ] || fail "未找到 storage 命名卷"
VOL_MOUNT="$(docker volume inspect -f '{{.Mountpoint}}' "$VOL_NAME")"
log "storage 卷: $VOL_NAME @ $VOL_MOUNT"

# 停服以保证 SQLite 快照一致（单用户日记，短暂中断可接受）。
log "临时停止容器以制作一致性快照..."
"${COMPOSE[@]}" stop >/dev/null
if ! tar czf "$BACKUP_DIR/storage.tgz" -C "$VOL_MOUNT" .; then
    "${COMPOSE[@]}" start >/dev/null 2>&1 || true
    fail "备份 storage 卷失败"
fi
cp -p .env "$BACKUP_DIR/.env"
cp -p docker-compose.yml "$BACKUP_DIR/docker-compose.yml"
git diff > "$BACKUP_DIR/local-changes.patch" || true
if [ -s "$BACKUP_DIR/local-changes.patch" ]; then
    log "注意：检测到本地未提交改动，已存入 local-changes.patch（切换后将被覆盖）"
fi
"${COMPOSE[@]}" start >/dev/null

# 给当前镜像打回滚标签。（镜像名不含空格，逐行读取以兼容旧版 bash）
IMAGES=()
while IFS= read -r img; do
    [ -n "$img" ] && IMAGES+=("$img")
done < <("${COMPOSE[@]}" config --images | sort -u)
for img in "${IMAGES[@]}"; do
    docker image inspect "$img" >/dev/null 2>&1 && docker tag "$img" "${img%%:*}:rollback" || true
done

# ---------------------------------------------------------------- 回滚函数
rollback() {
    printf '[upgrade] 升级失败，开始回滚到 %s...\n' "$OLD_DESC" >&2
    "${COMPOSE[@]}" down >/dev/null 2>&1 || true

    if [ -f "$BACKUP_DIR/storage.tgz" ]; then
        find "$VOL_MOUNT" -mindepth 1 -delete 2>/dev/null || true
        tar xzf "$BACKUP_DIR/storage.tgz" -C "$VOL_MOUNT" || true
    fi
    [ -f "$BACKUP_DIR/.env" ] && cp -p "$BACKUP_DIR/.env" .env
    [ -f "$BACKUP_DIR/docker-compose.yml" ] && cp -p "$BACKUP_DIR/docker-compose.yml" docker-compose.yml

    git checkout -q -f "$OLD_REF" 2>/dev/null || true

    # 恢复旧镜像（若回滚标签存在）。
    for img in "${IMAGES[@]}"; do
        rb="${img%%:*}:rollback"
        docker image inspect "$rb" >/dev/null 2>&1 && docker tag "$rb" "$img" || true
    done

    "${COMPOSE[@]}" up -d >/dev/null 2>&1 || true
    printf '[upgrade] 已回滚。请检查 %s\n' "$HEALTH_URL" >&2
}

trap 'rollback' ERR

# ---------------------------------------------------------------- 切换代码
log "切换到 $TARGET..."
git checkout -q -f "$TARGET"

# 离线 vendor 缓存：若启用 vendor-local，但缓存不存在，则从现有 vendor 复制。
if [ "${VENDOR_STAGE:-vendor-remote}" = "vendor-local" ]; then
    mkdir -p deploy/vendor-cache
    if [ ! -f deploy/vendor-cache/autoload.php ] && [ -f vendor/autoload.php ]; then
        log "准备离线 vendor 缓存（vendor -> deploy/vendor-cache）..."
        cp -a vendor/. deploy/vendor-cache/
    fi
    [ -f deploy/vendor-cache/autoload.php ] || fail "vendor-local 已启用但缺少 deploy/vendor-cache/autoload.php"
fi

# ---------------------------------------------------------------- 构建与切换
log "构建镜像（APK_MIRROR=${APK_MIRROR:-<默认>} VENDOR_STAGE=${VENDOR_STAGE:-vendor-remote}）..."
"${COMPOSE[@]}" build

log "重建容器..."
"${COMPOSE[@]}" up -d

# ---------------------------------------------------------------- 健康检查
log "等待应用就绪 ($HEALTH_URL)..."
ok=0
for _ in $(seq 1 "$HEALTH_TIMEOUT"); do
    code="$(curl -s -o /dev/null -w '%{http_code}' --max-time 3 "$HEALTH_URL" || true)"
    [ "$code" = "200" ] && { ok=1; break; }
    sleep 1
done
[ "$ok" = "1" ] || fail "健康检查失败：${HEALTH_TIMEOUT}s 内 $HEALTH_URL 未返回 200"

log "运行迁移与健康自检..."
"${COMPOSE[@]}" exec -T app php artisan migrate --force >/dev/null
HEALTH_OUT="$("${COMPOSE[@]}" exec -T app php artisan diary:health 2>&1 || true)"
echo "$HEALTH_OUT" | grep -qi "异常\|失败\|error\|fail" \
    && fail "diary:health 报告异常: $HEALTH_OUT"

# ---------------------------------------------------------------- 完成
trap - ERR
printf '%s\n' "from=$OLD_DESC ($OLD_REF)" "to=$TARGET" "time=$STAMP" "backup=$BACKUP_DIR" > "$STATE_FILE"

log "升级完成：$OLD_DESC -> $TARGET"
log "备份保留在：$BACKUP_DIR"
log "如需回滚：git checkout $OLD_REF && 恢复该备份目录的 storage.tgz 与 .env"
