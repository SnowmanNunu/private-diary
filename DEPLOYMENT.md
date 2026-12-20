# 运维与发布手册 / Deployment & Release Runbook

本文面向项目维护者，记录**本地开发 → 版本发布 → 生产升级 → 备份回滚**的完整流程，以及 v0.11.2 升级的实际操作与路径。项目开源，但服务器连接信息、密码、令牌**不得写入任何仓库文件**；这些信息只在操作当时从密码管理器或历史会话中读取。

This runbook covers the full maintainer workflow: local development, tagging a release, production upgrade, backup and rollback, plus the exact v0.11.2 upgrade record. Server credentials and secrets must **never** be committed to this repository.

---

## 0. 一页速查 / Quick reference

| 项目 | 值 | 说明 |
| --- | --- | --- |
| 线上地址 | `https://notes.snowmannunu.top` | PWA 依赖 HTTPS，不能改成纯 HTTP |
| 站点目录 | `/www/wwwroot/notes.snowmannunu.top` | 生产 Git 仓库与构建上下文 |
| 反代目标 | `127.0.0.1:8100` | 宝塔 nginx 反向代理；**不是** 8000 |
| 外部端口变量 | `PORT=8100` | `.env` 里没有 `PORT`，必须每次显式带上 |
| 服务 | `app`（PHP-FPM）/ `web`（nginx）/ `scheduler`（定时任务） | `web` 与 `app` 共享网络命名空间 |
| 数据卷 | `notessnowmannunutop_storage` | 真实数据库与附件都在这里 |
| 数据库真实路径 | 卷内 `storage/database.sqlite` | 项目目录里的 `storage/` 只是空壳 |
| 应用镜像 | `notessnowmannunutop-app:latest` | 目标 `app`，由源码构建 |
| Web 镜像 | `notessnowmannunutop-web:rollback` | 自建 nginx 1.26.3，**名字不能改** |
| Web 镜像构建文件 | `deploy/Dockerfile.web-fast` | 本仓库内；构建 context 必须是仓库根目录 |
| 版本唯一来源 | 根目录 `VERSION` | 当前 `v0.13.0`；`.env` 的 `APP_VERSION` 可临时覆盖 |
| 升级前备份根目录 | `/root/pre-upgrade-<版本>-<时间戳>/` | 例：`/root/pre-upgrade-v0112-20261129-163518/` |
| 最近备份指针 | `/root/.last-preupgrade-dir` | 记录最近一次备份目录绝对路径 |
| 一键升级脚本 | `deploy/upgrade.sh` | 仅适用于标准环境，**当前生产不要直接用** |

---

## 1. 数据与凭据边界 / Data and secrets

**三条铁律：**

1. **真实数据在命名卷里。** 项目目录下 `storage/` 只有几 KB 的占位文件；SQLite 数据库（约 495 KB）和附件在卷 `notessnowmannunutop_storage` 的 `storage/database.sqlite`。备份时若只 `tar storage/`，只会得到一个 4 KB 空壳。
2. **服务器连接信息不入库。** IP、用户名、密码、API Key、S3 凭证一律不写进 `README`、本手册、提交信息或日志。仓库中只出现域名和路径。
3. **手工改动的生产配置要单独备份。** `docker-compose.yml` 在服务器上被手工适配过（Git 状态为 `M`），任何覆盖操作前都要先 `cp -p` 留底。

生产环境身份：宿主机 Web 用户是 `www`（UID 1000），**不是** `www-data`；容器内以 root 运行，文件权限 644 即可读。源码覆盖后执行 `chown -R www:www app public resources routes config database bootstrap`。

---

## 2. 本地开发 / Development

### 2.1 启动

```bash
# 原生 PHP
composer install
cp .env.example .env && php artisan key:generate
touch database/database.sqlite && php artisan migrate --force
php artisan diary:user          # 创建唯一用户
php artisan serve               # http://127.0.0.1:8000/login

# 或 Docker Compose
cp .env.example .env
docker compose up -d --build
docker compose exec app php artisan diary:user
```

> 修改静态资源（CSS / JS / Service Worker）后要同步递增资源版本号：`resources/views/layouts/app.blade.php` 与 `offline.blade.php` 中的 `?v=N`，以及 `public/sw.js` 的 `CACHE = 'private-diary-shell-vN'`。否则已安装 PWA 的用户拿不到新样式。同时更新 `tests/Feature/PwaTest.php` 与 `DiaryV011Test.php` 里的版本断言。

### 2.2 分支与改动约定

- 从 `main` 建分支：`feature/<主题>` 或 `fix/<问题>`。
- 单用户是这个项目的核心假设：不引入注册、多用户权限或新的外部服务依赖。
- 涉及搜索、附件、2FA、备份的改动必须补测试，验证数据隔离与转义。
- 中文与英文文档保持同步。

### 2.3 版本号规则

`VERSION` 是唯一版本来源（例：`v0.11.2`）。新增或修改功能时，一次发布要同时更新：

| 文件 | 更新内容 |
| --- | --- |
| `VERSION` | 目标版本号 |
| `CHANGELOG.md` | 新条目：Added / Changed / Fixed / Tests |
| `README.md` | 中英双语功能描述（如有用户可见变化） |
| `ROADMAP.md` | 顶部「当前稳定版本」；完成项标记为 `已完成` |
| 测试断言 | 资源版本号、页面版本号等硬编码值 |

发布前必须跑通：

```bash
php artisan test
./vendor/bin/pint --test    # 可选：格式检查
```

---

## 3. 发布流程 / Release

以 `vX.Y.Z` 为例，以下 `<...>` 为占位符，按实际替换。

```bash
cd /Users/snowman/Desktop/Snowman/Notes/private-diary

# 1) 确认工作区干净、测试全绿
git status --short
php artisan test 2>&1 | tail -4

# 2) 提交（明确列出所有改动文件，不要 git add -A）
git add CHANGELOG.md README.md ROADMAP.md VERSION <其他改动文件>
git commit -m "feat: <简短描述> (vX.Y.Z)"

# 3) 打附注 tag
git tag -a vX.Y.Z -m "vX.Y.Z <一句话说明>"

# 4) 推送 main 与 tag 到两端
git push github main && git push github vX.Y.Z
git push gitee  main && git push gitee  vX.Y.Z

# 5) 校验本地与两端完全一致
git ls-remote github refs/heads/main
git ls-remote gitee  refs/heads/main
git ls-remote github refs/tags/vX.Y.Z
git ls-remote gitee  refs/tags/vX.Y.Z
git rev-parse HEAD
git rev-list -n1 vX.Y.Z
```

最后打开 GitHub Actions 页面确认 main 与 tag 两个 run 都成功，再开始生产升级。

> **注意**：tag 是附注对象时，`git ls-remote` 显示的 tag hash 与本地区分（tag 对象 hash ≠ commit hash）。用 `git rev-list -n1 <tag>` 取 commit hash 与远端 main 比对。

---

## 4. 生产升级 / Production upgrade

### 4.0 脚本还是手动

| 方式 | 适用 | 当前生产 |
| --- | --- | --- |
| `deploy/upgrade.sh` | 标准 Compose 环境：`.env` 含 `PORT=8100`、compose 无手工改动、web 镜像随源码更新 | **不推荐**：脚本回滚会 `git checkout -f` 和 `compose down/up`，可能覆盖手工 compose 与 `:rollback` 镜像 pin |
| 手动流程（下文） | 当前生产：手工 compose + 端口冲突 + web 镜像需单独重建 | **推荐**，v0.11.1 → v0.11.2 已验证 |

脚本的备份逻辑（`storage` 卷 + `.env` + compose + 状态文件）仍然值得参考；但它在失败回滚时会覆盖服务器上的手工配置，历史上因此需要从独立备份恢复。

### 4.1 升级前检查

```bash
# <SERVER> 为服务器地址，连接信息不入库
ssh root@<SERVER> '
cd /www/wwwroot/notes.snowmannunu.top
git describe --tags --exact-match HEAD 2>/dev/null || git rev-parse --short HEAD
git status --short
docker compose ps
df -h / | tail -1
free -m | head -2
docker images --format "{{.Repository}}:{{.Tag}}" | grep -E "notes|nginx|php"
'
```

检查项：当前版本、容器是否健康、磁盘/内存余量（这台机器长期紧张，低于 3 GB 可用时先清理）、镜像列表。

### 4.2 备份（**路径规范**）

备份目录统一为 `/root/pre-upgrade-<版本>-<时间戳>/`，并把路径写入 `/root/.last-preupgrade-dir`。

```bash
ssh root@<SERVER> '
cd /www/wwwroot/notes.snowmannunu.top
STAMP=$(date +%Y%m%d-%H%M%S)
BK=/root/pre-upgrade-v0112-$STAMP          # 按目标版本改
mkdir -p "$BK"

# 1) 真实数据：Docker 命名卷（数据库 + 附件）
docker run --rm \
  -v notessnowmannunutop_storage:/vol \
  -v "$BK":/bk \
  alpine:3.20 tar czf /bk/storage-volume.tgz -C /vol .

# 2) 配置与源码
cp -p .env "$BK/.env"
cp -p docker-compose.yml "$BK/docker-compose.yml"
cp -p Dockerfile "$BK/Dockerfile"
cp -p database/database.sqlite "$BK/database.sqlite" 2>/dev/null || true
tar czf "$BK/source.tgz" --exclude=storage --exclude=vendor \
  --exclude=.git --exclude=backups .

echo "$BK" > /root/.last-preupgrade-dir
du -h "$BK"/* && ls -la "$BK"
'
```

**备份完整性校验**：`storage-volume.tgz` 应在 500 KB 以上（内含 495 KB 数据库）。只有几 KB 说明卷名或路径错了，必须重做。

本次 v0.11.2 的实际备份路径：`/root/pre-upgrade-v0112-20261129-163518/`（storage 卷 540 KB、源码 20 MB，另有 `.env`、`docker-compose.yml`、`Dockerfile`）。

### 4.3 传输源码

本机没有 `rsync`，用 `tar` 打包经 SSH 上传。**排除清单是关键**——不能覆盖服务器上的 `.env`、vendor、数据库、手工 compose、备份和本地缓存。

```bash
cd /Users/snowman/Desktop/Snowman/Notes/private-diary
tar czf /tmp/diary-v0112-src.tgz \
  --exclude='./.git' --exclude='./.env' --exclude='./vendor' --exclude='./storage' \
  --exclude='./database/*.sqlite' --exclude='./backups' \
  --exclude='./deploy/vendor-cache' --exclude='./deploy/.last-upgrade' \
  --exclude='./.phpunit.result.cache' --exclude='./.phpunit.cache' \
  --exclude='./tests' --exclude='./docker-compose.yml' .

scp /tmp/diary-v0112-src.tgz root@<SERVER>:/tmp/

ssh root@<SERVER> '
cd /www/wwwroot/notes.snowmannunu.top
tar xzf /tmp/diary-v0112-src.tgz -C .
find . -name "._*" -delete                 # 清理 macOS 元数据
chown -R www:www app public resources routes config database bootstrap
cat VERSION && grep -o "private-diary-shell-v[0-9]*" public/sw.js
'
```

> macOS `tar` 会输出扩展头警告，无害。上传后确认 `VERSION`、`sw.js`、新增类文件（如 `app/Support/AppVersion.php`）都到位。

### 4.4 清理磁盘

构建前先腾空间（这台机器磁盘长期 80%–90%）：

```bash
ssh root@<SERVER> 'docker image prune -f; docker builder prune -f; df -h / | tail -1'
```

v0.11.2 升级时从 3.9 GB 可用腾到 6.6 GB。注意不要删掉正在使用的镜像。

### 4.5 构建 app 镜像

长时间构建不要让 SSH 前台等待（会被 SIGTERM 中断）。后台构建 + 短轮询：

```bash
ssh root@<SERVER> '
cd /www/wwwroot/notes.snowmannunu.top
rm -f /root/diary-build-v0112.log /root/diary-build-v0112.status
(docker build --network=host --target app \
  --build-arg APK_MIRROR=https://mirrors.aliyun.com/alpine/v3.20 \
  --build-arg VENDOR_STAGE=vendor-local \
  -t notessnowmannunutop-app:latest . \
  > /root/diary-build-v0112.log 2>&1; echo $? > /root/diary-build-v0112.status) &
echo "BUILD_PID=$!"
'

# 短轮询（重复执行直到出现 BUILD_DONE）
ssh root@<SERVER> '
if [ -f /root/diary-build-v0112.status ]; then
  echo "BUILD_DONE status=$(cat /root/diary-build-v0112.status)"
else echo "BUILD_RUNNING"; fi
tail -10 /root/diary-build-v0112.log
'
```

`--build-arg APK_MIRROR=...` 用阿里云 apk 源，`VENDOR_STAGE=vendor-local` 复用 `deploy/vendor-cache/` 里的依赖跳过在线 composer 安装。`Dockerfile` 的 CMD 必须是 `php-fpm -F`。

构建成功后验证镜像内容：

```bash
ssh root@<SERVER> '
docker run --rm --entrypoint sh notessnowmannunutop-app:latest -c "
  echo VERSION=\$(cat /var/www/html/VERSION);
  echo SW=\$(grep -o private-diary-shell-v[0-9]* /var/www/html/public/sw.js);
  echo FPM=\$(cat /usr/local/etc/php-fpm.d/zz-docker.conf)
"
'
```

### 4.6 重建 web 镜像（**最容易漏的一步**）

`web` 容器 pin 在 `notessnowmannunutop-web:rollback`，且没有挂载卷——nginx 直接 serve 镜像内自带的 `public/`。**只重建 app 镜像，CSS / JS / sw.js 仍是旧版本**。v0.11.2 首次升级时 app 内 sw.js 已是 v7，外网却仍返回 v4，就是这个原因。

用仓库里的 `deploy/Dockerfile.web-fast`（nginx 1.26.3 + 阿里云 apk 源）重建同名镜像，再强制重建容器：

```bash
ssh root@<SERVER> '
cd /www/wwwroot/notes.snowmannunu.top
docker build --network=host -f deploy/Dockerfile.web-fast \
  -t notessnowmannunutop-web:rollback .
PORT=8100 docker compose up -d --force-recreate --no-build web
curl -s http://127.0.0.1:8100/sw.js | grep -o "private-diary-shell-v[0-9]*" | head -1
docker exec $(docker compose ps -q web) nginx -v 2>&1
'
```

> 不要改用官方 `nginx:alpine`：本机拉到的 1.31 与 `network_mode: service:app` 冲突，会导致 web 起不来。

### 4.7 切换容器

**必须带 `PORT=8100`**，否则 compose 默认 8000，而该端口被另一个 gunicorn 博客服务占用，app 会启动失败。

```bash
ssh root@<SERVER> '
cd /www/wwwroot/notes.snowmannunu.top
PORT=8100 docker compose up -d --no-build
PORT=8100 docker compose ps
'
```

确认 compose 里 `app`/`scheduler` 用 `:latest`，`web` 仍 pin `:rollback`。等待健康检查通过（刚重建后可能出现约 1–2 个周期的 `unhealthy`，属 nginx/app 启动竞态，会自动恢复）。

### 4.8 验证清单

| 检查项 | 命令 / 预期 |
| --- | --- |
| 外网登录页 | `curl -s -o /dev/null -w '%{http_code}' https://notes.snowmannunu.top/login` → 200 |
| CSS 版本 | 登录页 HTML 含 `app.css?v=10`（版本号随发布递增） |
| SW 版本 | `curl -s https://notes.snowmannunu.top/sw.js \| grep -o 'private-diary-shell-v[0-9]*'` → 目标版本 |
| 静态资源内容 | `curl -s https://notes.snowmannunu.top/css/app.css \| grep -c 'write-button'` → >0 |
| 登录态页面 | `/diary`、`/settings`、`/calendar`、`/report`、`/timeline` 均 200，含版本号与版本徽章 |
| 健康自检 | `docker exec $(docker compose ps -q app) php artisan diary:health` → 全 ok |
| 数据完整性 | tinker 查询 `Entry::count()`、`Attachment::count()`、`User::count()` 与升级前一致 |
| 容器状态 | 三个服务全部 healthy，`{{.RestartCount}}` 为 0 |

登录态页面验证可在容器内用临时 PHP 脚本 bootstrap 应用（**先** 执行 console kernel 的 `bootstrap()`，**再** `Auth::setUser()`，否则数据库连接为 null），验证后删除脚本。

### 4.9 回滚

一旦验证失败，优先用升级前的独立备份恢复：

```bash
ssh root@<SERVER> '
BK=$(cat /root/.last-preupgrade-dir)
cd /www/wwwroot/notes.snowmannunu.top
PORT=8100 docker compose down

# 恢复真实数据卷
docker run --rm -v notessnowmannunutop_storage:/vol -v "$BK":/bk alpine:3.20 \
  sh -c "rm -rf /vol/* && tar xzf /bk/storage-volume.tgz -C /vol"

# 恢复配置（不要丢掉手工 compose）
cp -p "$BK/.env" .env
cp -p "$BK/docker-compose.yml" docker-compose.yml

# 恢复旧镜像：升级前若打过 :rollback 标签，则 docker tag 回 :latest
PORT=8100 docker compose up -d --no-build
'
```

源码回滚：从 `$BK/source.tgz` 解压，或切回旧 tag 重新构建 app 镜像。回滚后重跑第 4.8 节验证。

---

## 5. 已知陷阱 / Gotchas

| 现象 | 根因 | 处理 |
| --- | --- | --- |
| 备份 storage 只有 4 KB | 备份了项目目录空壳，真实数据在命名卷 | 用 `docker run -v <卷>` 单独 tar，校验 >500 KB |
| 容器无限重启 | 新版 `php:8.4-fpm-alpine` 默认 `daemonize = yes`，PID 1 退出 | Dockerfile CMD 用 `php-fpm -F`（v0.11.1 修复） |
| app 起不来、端口冲突 | `.env` 无 `PORT`，compose 默认 8000 被博客服务占用 | 所有 compose 命令带 `PORT=8100` |
| sw.js / CSS 更新后外网仍是旧版 | web 镜像 pin `:rollback` 且无挂载卷，静态文件来自镜像内置 `public/` | 重建 web 镜像并 force-recreate web 容器 |
| web 容器起不来 | 官方 `nginx:alpine` 1.31 与 `network_mode: service:app` 冲突 | 用 `deploy/Dockerfile.web-fast`（nginx 1.26.3） |
| 健康检查短暂 unhealthy | nginx 与 app 启动竞态，wget 5s 超时 | 等待两个检查周期，确认 `FailingStreak=0` |
| 图片预览 500 | `Number::fileSize()` 依赖 intl 扩展 | `Attachment::sizeLabel()` 用纯 PHP 实现（v0.8.1 修复） |
| 上传失败 | 目录权限与 PHP 上传上限 | `82:82 750`；`upload_max_filesize=32M`、`post_max_size=170M` |
| `upgrade.sh` 失败后更糟 | 回滚逻辑 `git checkout -f` + `compose down/up` 覆盖手工配置 | 当前生产改用手动流程，备份始终独立留存 |
| `chown www-data` 无效 | 宿主机用户是 `www`（UID 1000） | 用 `chown -R www:www ...` |
| 源码带 `._*` 文件 | macOS tar 扩展属性 | 解压后 `find . -name "._*" -delete` |

---

## 6. 版本历史 / Release history

| 版本 | 主题 | 提交 |
| --- | --- | --- |
| v0.13.0 | 智能整理：搜索语法、标签建议、相似日记、回顾提醒 | `bbddf1b` |
| v0.12.0 | 现代清爽 UI、左侧固定侧栏 | `1122c30` |
| v0.11.2 | UI 重构、系统版本显示、`ROADMAP.md` | `2e01073` |
| v0.11.1 | 生产热修：FPM 前台模式 | `531f38a` |
| v0.11.0 | 写作版：模板、草稿恢复横幅、保存状态 | `8a06a91` |
| v0.10.0 | 回忆版：年度报告、时间轴 | `eafdec4` |
| v0.9.0 | 一键升级脚本（CI 修复后重打 tag） | `760979a` |
| v0.8.1 | 移除 intl 依赖，修复图片预览 500 | `937c2a2` |
| v0.8.0 | 文档附件在线预览 | `e170637` |
| v0.7 | 文档附件上传 | `1a17864` |

完整记录见 `CHANGELOG.md`；后续计划见 `ROADMAP.md`（连接版顺延至 v0.16，暂缓，待确认安全模型）。

---

## 7. 本次升级实录 / v0.11.2 upgrade record

**时间**：2026-11-29　**路径**：v0.11.1 → v0.11.2

1. 提交 `2e01073` + 附注 tag `v0.11.2`，推 GitHub / Gitee 两端 main 与 tag；CI run #25（main）、#26（tag）均 success。
2. 生产升级前独立备份至 `/root/pre-upgrade-v0112-20261129-163518/`，路径记入 `/root/.last-preupgrade-dir`。
3. tar 打包源码（排除 `.env`、`vendor`、数据库、手工 compose）上传并覆盖；修正属主为 `www:www`。
4. 清理构建缓存腾出约 2.7 GB；后台构建 app 镜像（host 网络 + 阿里云 apk + vendor-local），确认内置 `VERSION=v0.11.2`、SW v7、FPM 前台。
5. 发现静态资源仍为旧版，用 `deploy/Dockerfile.web-fast` 重建 web 镜像（nginx 1.26.3）并强制重建容器。
6. `PORT=8100 docker compose up -d --no-build` 切换容器；健康检查短暂 unhealthy 后自动恢复。
7. 全面验证通过：外网 HTTPS 200、CSS v10 / SW v7、五个登录态页面均 200 且含 v0.11.2、`diary:health` 全 ok、数据 3 篇日记 + 1 附件完好、三容器零重启。

**遗留事项**：web 镜像构建文件原来只存在于服务器 `/root/Dockerfile.web-fast`，现已复制进本仓库 `deploy/Dockerfile.web-fast`，以后重建直接使用仓库版本。

---

## 8. 本次升级实录 / v0.13.0 upgrade record

**时间**：2026-12-20　**路径**：v0.12.0 → v0.13.0

1. 首次提交 `8ce5765` + tag `v0.13.0`，GitHub Actions #30 / #31 的测试与 Docker 构建均成功，但 `composer audit` 因新披露的 41 项公告（Laravel、Guzzle、Symfony、Carbon 等）失败。
2. 在同版本内更新依赖（Laravel 13.44.1 → 13.48.0、Guzzle 8.6.0 → 8.8.1、Symfony 8.1 → 8.2.x、Carbon 3.15 → 3.16），审计降为 0，134 项测试仍全绿；追加提交 `bbddf1b`，并将刚发布的 `v0.13.0` 标签移到该提交后重新推送两端。#32 / #33 均 success。
3. 升级前独立备份：`/root/pre-upgrade-v0130-20261220-155107/`（storage 卷 135 MB，内含 634 KB 数据库；源码 20 MB；`.env`、compose、Dockerfile 均已留底），路径写入 `/root/.last-preupgrade-dir`。旧 `vendor-cache` 也移入该备份目录。
4. tar 上传源码（排除 `.env`、`vendor`、数据库、手工 compose），确认 `VERSION=v0.13.0`、SW v9、CSS v12 及五个新增 `app/Services/*.php` 到位；属主修正为 `www:www`。
5. **依赖更新必须同步 `deploy/vendor-cache/`**：本地 `vendor/` 打包上传后替换服务器缓存，校验 lock 与缓存中的 Laravel 同为 v13.48.0，再用 `VENDOR_STAGE=vendor-local` 重建 app 镜像。若只更新 `composer.lock` 而忘记缓存，镜像内仍是旧依赖。
6. 用 `deploy/Dockerfile.web-fast` 重建 `notessnowmannunutop-web:rollback`，`PORT=8100 docker compose up -d --force-recreate --no-build web`，再 `PORT=8100 docker compose up -d --no-build` 切换全部容器。
7. 验证通过：外网 `/login` 200、CSS v12 / SW v9、7 个登录态页面均 200 且分别含搜索语法提示、建议标签按钮、相似日记卡片与版本号；`diary:health` 全 ok（仅有“超过 36 小时未备份”的常规提醒）；数据仍为 4 篇日记 + 1 附件 + 1 用户；三容器重启次数均为 0。

**经验**：发布前除测试外先跑一次 `composer audit`；审计失败时优先在现有大版本内更新依赖，而不是关闭 CI 审计。标签刚推送就需修正时，移动 tag 比改写 `main` 历史更安全（#30 / #31 的失败记录会保留，但新 run 以成功为准）。
