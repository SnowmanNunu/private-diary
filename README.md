# private-diary

[![CI](https://github.com/SnowmanNunu/private-diary/actions/workflows/ci.yml/badge.svg)](https://github.com/SnowmanNunu/private-diary/actions/workflows/ci.yml)

一个自托管的单用户私密日记系统：Markdown 写作、标签与全文搜索、日历回顾、二重验证，以及端到端加密的异地备份。

A self-hosted, single-user diary: Markdown writing, tags and full-text search, calendar review, two-factor authentication, and encrypted off-site backups.

[中文](#中文) · [English](#english)

---

## 中文

### 功能特性

- **写作**：按日期一篇，Markdown 双栏实时预览，1.2 秒防抖自动保存与状态提示，`Ctrl/⌘ + S` 手动保存；本机草稿可显式恢复或丢弃；内置 6 套可自定义日记模板
- **整理**：逗号分隔标签、带 SVG 图标的心情/天气记录与筛选、关键词高亮、日期范围筛选、中文全文搜索（FTS5 trigram，短词用子串兜底）；搜索支持 `tag:` / `mood:` / `from:` 前缀
- **智能整理（v0.13）**：编辑器「建议标签」从正文给出候选（需点选确认，不改历史内容）；阅读页按本地索引推荐相似日记；列表页有温和的写作/心情提醒。全部在本机分析，可用 `DIARY_SMART_ENABLED=false` 关闭
- **回顾**：月历视图、去年今日 / 去年同日、年度报告（篇数/字数/连续天数热力图、每月篇数、心情/天气分布、常用标签）、时间轴漫游（按年月倒序翻看、「随机回到那一天」）
- **附件**：私有图片与文档上传（PDF、Word、Excel、PPT、TXT、CSV、ZIP），鉴权路由访问、全部格式支持在线预览，删除日记时同步清理文件；点「插入」可把附件链接写进正文
- **导出与导入**：Markdown ZIP（按年分目录、图片/文档相对链接、`manifest.json`）与结构化 JSON；导入支持按日期幂等、冲突策略与附件恢复
- **统计**：年度篇数/字数/连续天数、写作热力图、每月篇数与常用标签
- **安全**：单用户、无注册入口、登录限速、会话加密、TOTP 二重验证与一次性恢复码
- **备份**：SQLite 一致性快照 + 附件打包 + AES-256-GCM 加密 + 异地磁盘，附带恢复演练与审计
- **设置**：后台配置 S3/COS/R2 凭证、备份口令、每日备份与季度演练时间；敏感值加密存储，无需改 `.env`
- **离线写作**：可安装的 PWA，断网时写入本机草稿，联网登录后自动同步；Service Worker 只缓存公开静态资源，不缓存日记正文、附件或任何 POST 请求
- **部署**：Docker Compose 一条命令启动 Web、PHP 与定时任务容器；GitHub Actions 自动跑测试并验证镜像构建；`deploy/upgrade.sh` 一键升级（备份 → 构建 → 探活 → 失败自动回滚）
- **安心机制**：多端/离线同步的版本冲突检测（拒绝静默覆盖并保留副本）、备份健康看板与失败告警、每日写作提醒与连续天数、暗色主题与专注模式

### 技术栈

Laravel 13 · PHP 8.4+ · SQLite · Blade + 原生 JavaScript · league/commonmark · pragmarx/google2fa · S3 兼容存储（可选）

无 Node 构建链，无 Redis，无外部 CDN；所有静态资源本地化。锁定的依赖要求 PHP 8.4.1 及以上。

### 快速开始

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --force
php artisan diary:user          # 按提示创建唯一用户（交互式）
php artisan serve
```

打开 `http://127.0.0.1:8000/login` 登录。

> 请确认 PHP 已启用 `pdo_sqlite`、`openssl`、`mbstring`、`zip` 扩展。`composer install` 会从官方 Packagist 拉取依赖。

### Docker Compose 部署

```bash
cp .env.example .env
docker compose up -d --build
docker compose exec app php artisan diary:user   # 按提示创建唯一用户
```

打开 `http://localhost:8000/login`（用 `PORT=8080 docker compose up -d` 可改端口）。三个容器分工：

| 服务 | 作用 |
| --- | --- |
| `web` | nginx，只暴露 `public/`，提供静态资源并把 PHP 请求转给 `app` |
| `app` | PHP-FPM + Laravel，启动时自动生成 `APP_KEY`、建库并迁移 |
| `scheduler` | 运行 `php artisan schedule:work`，执行每日备份、季度演练、每日健康自检与写作提醒 |

SQLite（`storage/database.sqlite`）与附件、日志、缓存一起放在命名卷 `storage` 中，重建容器不会丢数据；`.env` 从宿主机挂载。备份 S3 凭证仍建议在「设置」页填写。`app` 镜像内置 LibreOffice（`LIBREOFFICE_PATH=/usr/local/bin/soffice`），老版 Office 文档可在线转 PDF 预览，因此镜像体积较大（约数百 MB）。Docker 内不需要系统 cron；**PWA 安装和 Service Worker 需要 HTTPS 或 localhost**，公网部署请在前面加 TLS 反代并把 `APP_URL` 设为 HTTPS 地址。`web` 与 `app` 共享网络命名空间（nginx 走 `127.0.0.1:9000`），端口只绑定回环地址，规避部分宿主机的容器间网络问题。

构建参数（网络受限或依赖下载慢时可用）：`APK_MIRROR=https://mirrors.aliyun.com/alpine/v3.20` 切换 apk 源；`VENDOR_STAGE=vendor-local` 复用 `deploy/vendor-cache/` 里的依赖（先把宿主机 `vendor/` 内容放进去），跳过在线 composer 安装。

#### 一键升级

```bash
./deploy/upgrade.sh v0.9.0      # 升级到指定 tag；留参则取远端最新 tag
```

脚本会先备份 `storage` 卷（含数据库与附件）和 `.env`，记录当前 Git 提交与镜像，拉取并切换到目标 tag、重建镜像、执行迁移与 `diary:health`，并探活 `/login` 返回 200 才算成功；任何一步失败都会自动回滚到升级前的代码、镜像与数据。备份保留在 `backups/upgrade/<时间戳>/`，状态写在 `deploy/.last-upgrade`。网络受限服务器可加 `APK_MIRROR=... VENDOR_STAGE=vendor-local` 前缀运行。

> 当前生产环境有手工适配的 `docker-compose.yml` 和固定端口 `PORT=8100`，一键脚本的自动回滚可能覆盖这些改动，请改用手动流程。完整的备份路径、逐步升级与回滚步骤、发布规范见 [DEPLOYMENT.md](DEPLOYMENT.md)。

### 写作与模板

写日记页顶部有 Markdown 工具栏、分栏预览开关与模板选择器：

- **自动保存**：输入后 1.2 秒写入本机草稿并尝试同步，状态点区分保存中 / 已保存 / 草稿 / 离线 / 冲突；刷新页面会提示恢复本机草稿，可选择保留或丢弃。
- **双栏预览**：点「预览」在右侧实时渲染，刷新后记住上次选择；两侧滚动同步，窄屏自动改为上下排列。
- **日记模板**：日常记录、晨间计划、每日复盘、感恩日记、旅行手记、读书笔记。套用时只替换正文（已有内容会先询问），标题与标签仅在为空时填入，心情/天气按模板设置。模板定义在 `config/diary.php` 的 `templates`，可自行增删。

### 文件附件

写日志页的「附件」区可分别上传图片和文档：

- 图片：JPG / PNG / GIF / WebP，单张最多 8 MB，缩略预览，以 `![文件名](链接)` 插入正文。
- 文档：PDF、Word（doc/docx）、Excel（xls/xlsx）、PPT（ppt/pptx）、TXT、CSV、ZIP，单个最多 20 MB，以 `[文件名](链接)` 插入正文。
- 一次最多 6 个文件；服务器同时校验扩展名、内容 MIME 及两者是否一致，伪装文件会被拒绝。
- **在线预览**：点附件卡片上的「预览」在新页查看，全程在本机解析，不会把内容发给任何第三方预览服务：
  - 图片、PDF：浏览器原生渲染。
  - TXT、CSV：服务端读取并按 UTF-8/GB18030 转码，CSV 渲染为表格，文本一律转义后显示。
  - Word（docx）、Excel（xlsx）、PPT（pptx）：PHP 直接解析 OOXML，提取段落、单元格与每页文字。
  - 旧版 Word（doc）、Excel（xls）、PPT（ppt）：Docker Compose 已内置 LibreOffice 并自动配置好，会本机转 PDF 预览（转换结果缓存在私有目录）；裸机部署需在 `.env` 配 `LIBREOFFICE_PATH=/usr/bin/soffice`，未配置时提示下载查看。
  - ZIP：列出包内文件名。
- 附件走鉴权路由且禁止缓存，只有所属用户能访问；XML 解析禁用网络与外部实体，并设有大小/行数上限，防止恶意文档耗尽资源。
- 导出 ZIP 会带上全部附件并在导入时恢复；阅读页显示附件卡片。离线草稿仍只保存文字，不含附件。

### 离线写作（PWA）

在支持的浏览器中打开站点即可注册 Service Worker；从浏览器菜单「安装应用」后可像原生应用一样打开。断网时：

- 编辑器照常输入，内容实时写入浏览器 `localStorage`，并显示「当前离线」提示；
- 也可打开「离线写作」页查看、编辑、同步或清空本机草稿；
- 联网后回到任意已登录页面会自动同步（后台同步 API 可用时也会触发），草稿按日期幂等写入服务器。

限制：离线草稿只保存文字字段（标题、正文、标签、心情、天气），**不缓存/上传图片**；Service Worker 不会缓存任何日记页面或附件。共用设备请在「离线写作」页清空本机草稿。

**同步失败时**：草稿一直留在本机，不会丢，先看提示括号里的原因：

- **服务器返回 500**：多为升级后忘了执行迁移。本地开发运行 `php artisan migrate --force`，Docker 部署运行 `docker compose exec app php artisan migrate --force`；再用 `php artisan diary:health`（或 `docker compose exec app php artisan diary:health`）确认「数据库迁移」一项为 ok。健康自检已内置迁移检查，异常会直接列出待执行项。
- **登录状态已失效**：已退出、会话过期或本次会话还没通过二重验证，点页面上的「去登录」重新登录，再回来点同步。
- 其他：当前离线、网络中断、内容未通过校验（标题/标签过长、心情天气取值异常）。
- **版本冲突**：在草稿列表中选择「用本机内容覆盖」或「删除本机副本」，内容均已保留。

### 安心机制

- **同步冲突防护**：每篇日记带 `revision`。在线编辑器、自动保存与离线草稿同步都会带上打开时的版本号；若服务器版本已变，返回 409 并把新内容存成「冲突副本」，绝不静默覆盖。可在编辑器或离线写作页对比、恢复副本或用本机内容覆盖。
- **备份健康看板**：「设置」页与日记列表顶部显示最近备份/演练状态和告警阈值；备份失败、演练失败、超过阈值没有成功备份时通过邮件或 Webhook 通知。Webhook 只接受 http/https，避免被滥用。
- **每日提醒**：到设定时间发现当天还没写，发一条温和提醒（可带连续写作天数）；已写过或当天已提醒过就不会重复打扰。
- **命令**：`php artisan diary:health`（数据库完整性、FTS 索引、孤立附件、备份新鲜度）与 `php artisan diary:remind`。健康自检每天 09:00 由调度器触发。
- **外观**：左侧固定侧栏按「记录 / 数据 / 系统」分组导航，「写今天」为顶部渐变主按钮，窄屏自动折叠为顶部横向导航；侧栏底部切换 自动 / 浅色 / 深色主题（跟随系统偏好，选择存在本机）；编辑器「专注」按钮隐藏侧栏与附件区，Esc 退出。整体为现代清爽风格：冷灰蓝背景、纯白卡片、靛蓝紫渐变强调色。
- **系统版本**：设置页「系统信息」卡片与全站页脚显示当前版本。版本以仓库根目录的 `VERSION` 文件为准；如需临时覆盖（例如生产热修），可在 `.env` 设置 `APP_VERSION`，优先级更高。
- **后续计划**：见 [ROADMAP.md](ROADMAP.md)。「连接版」因涉及「只有自己能看」的前提，需先确认安全模型，当前暂缓。

> 邮件通知需要在 `.env` 配置 SMTP；只填 Webhook 时无需改动 `.env`。收件地址与 Webhook 在「设置」页加密保存，可用「发送测试通知」验证。

### 运行测试

```bash
php artisan test
```

### 安全与备份

1. 登录后到「安全」页启用 TOTP，并**离线保存恢复码**。
2. 登录后到「设置」页：选择 S3 兼容存储（AWS S3、腾讯云 COS、Cloudflare R2、MinIO 等），填写端点、区域、桶名与密钥，设置备份口令，然后用「测试存储连接」验证。凭证与口令加密保存在数据库中，页面不会回显；留空表示保留原值。**口令请离线另存**，丢失后无法恢复备份。
3. `.env` 中的 `BACKUP_*` / `AWS_*` 仅作为尚未后台配置时的默认值，后台设置优先级更高（详见 `.env.example`）。
4. 手动验证备份链路：
   ```bash
   php artisan diary:backup
   php artisan diary:backup:verify        # 可加 --file= 指定某份备份
   ```
5. 在「设置」页可以启停每日备份与季度演练，并修改时间、演练日和时区（默认每日 03:00、每季度 1 日 04:00，Asia/Shanghai）。服务器仍需配置系统 cron：
   ```cron
   * * * * * cd /path/to/private-diary && php artisan schedule:run >> /dev/null 2>&1
   ```
6. 生产环境请使用 HTTPS，并确认 Web 服务器不会把 `storage/`、`database/` 暴露到公网。`.env`、SQLite 文件、私密附件与备份均已被 `.gitignore` 排除。

### 贡献

见 [CONTRIBUTING.md](CONTRIBUTING.md)。发现安全问题请按 [SECURITY.md](SECURITY.md) 私下报告，不要公开 Issue。

### 许可证

[MIT](LICENSE) © 2026 private-diary contributors.

---

## English

### Features

- **Write**: one entry per day, Markdown editor with split live preview, debounced autosave (1.2s) with status cues, `Ctrl/⌘ + S` to save; restorable local drafts and six customizable templates
- **Organize**: comma-separated tags, mood and weather with SVG icons and filters, highlighted search matches, date-range filtering, Chinese full-text search (SQLite FTS5 trigram with substring fallback); `tag:` / `mood:` / `from:` query prefixes
- **Smart organizer (v0.13)**: the editor's "建议标签" button suggests tags from your text (you pick which to add; history is never auto-edited); the reader shows similar entries from the local index; the list shows gentle writing/mood nudges. All analysis stays on this machine; disable with `DIARY_SMART_ENABLED=false`
- **Reflect**: monthly calendar, "on this day last year" on the list and reading pages, annual report (entry/word/streak stats, heatmap, monthly counts, mood & weather distribution, top tags), and a timeline to browse by month with a "jump to a random day" button
- **Attachments**: private image and document uploads (PDF, Word, Excel, PPT, TXT, CSV, ZIP) served through authenticated routes, with in-browser preview for every format, removable with their entry; insert a link into the entry with one click
- **Export & import**: Markdown ZIP (yearly folders, relative image links, `manifest.json`) and structured JSON; date-based idempotent import with conflict strategies and image restoration
- **Stats**: annual entry/word counts, streaks, contribution-style heatmap, monthly counts and top tags
- **Security**: single user, no registration, login throttling, encrypted sessions, TOTP 2FA with one-time recovery codes
- **Backups**: consistent SQLite snapshot + attachments, AES-256-GCM encryption, off-site disk, restore drills with audit log
- **Settings**: configure S3/COS/R2 credentials, backup passphrase, daily backup and quarterly drill schedules in the UI; secrets encrypted at rest, no `.env` editing needed
- **Offline writing**: installable PWA; drafts are saved locally while offline and synced after you sign in again. The service worker caches only public static assets — never entries, attachments or POST requests
- **Deployment**: one-command Docker Compose (web, app, scheduler), GitHub Actions running tests and image builds, and `deploy/upgrade.sh` for one-click upgrades (backup → build → probe → automatic rollback on failure)
- **Peace of mind**: revision-based conflict protection (no silent overwrites), backup health dashboard with alerts, daily writing reminders with streaks, dark theme and focus mode

### Stack

Laravel 13 · PHP 8.4+ · SQLite · Blade + vanilla JavaScript · league/commonmark · pragmarx/google2fa · optional S3-compatible storage

No Node build step, no Redis, no external CDN. The committed lock file requires PHP 8.4.1+.

### Quick start

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --force
php artisan diary:user          # interactive: creates the only user
php artisan serve
```

Then visit `http://127.0.0.1:8000/login`. PHP needs `pdo_sqlite`, `openssl`, `mbstring` and `zip`.

### Docker Compose

```bash
cp .env.example .env
docker compose up -d --build
docker compose exec app php artisan diary:user
```

Visit `http://localhost:8000/login` (`PORT=8080 docker compose up -d` changes the port). The `web` service is nginx, `app` is PHP-FPM (bootstraps `APP_KEY`, SQLite and migrations), and `scheduler` runs `php artisan schedule:work`. SQLite (`storage/database.sqlite`) and all attachments/logs live in the `storage` named volume; `.env` is bind-mounted from the host. The `app` image bundles LibreOffice (`LIBREOFFICE_PATH=/usr/local/bin/soffice`) so legacy Office files can be converted to PDF for preview; this makes the image fairly large (a few hundred MB). No system cron is needed inside Docker. PWA installation requires HTTPS or localhost — put a TLS reverse proxy in front and set `APP_URL` to the HTTPS address in production. `web` shares the `app` network namespace (nginx reaches FPM at `127.0.0.1:9000`) and the published port binds to loopback only, avoiding container-to-container routing issues on some hosts.

Build arguments help on restricted or slow networks: `APK_MIRROR=https://mirrors.aliyun.com/alpine/v3.20` switches the apk mirror; `VENDOR_STAGE=vendor-local` reuses dependencies from `deploy/vendor-cache/` (copy your host `vendor/` there first) and skips the online composer install.

#### One-click upgrade

```bash
./deploy/upgrade.sh v0.9.0      # upgrade to a tag; omit to use the latest remote tag
```

The script backs up the `storage` volume (database and attachments) and `.env`, records the current Git commit and images, fetches and checks out the target tag, rebuilds images, runs migrations and `diary:health`, and probes `/login` for HTTP 200 before declaring success. Any failure automatically rolls back code, images and data to the pre-upgrade state. Backups are kept under `backups/upgrade/<timestamp>/` and the state in `deploy/.last-upgrade`. On restricted servers prefix with `APK_MIRROR=... VENDOR_STAGE=vendor-local`.

> The current production host has a manually adapted `docker-compose.yml` and a fixed `PORT=8100`; the script's automatic rollback could overwrite them. Use the manual runbook instead. [DEPLOYMENT.md](DEPLOYMENT.md) documents backup paths, step-by-step upgrades, rollback and the release checklist.

### Writing and templates

The editor has a Markdown toolbar, a split-preview toggle and a template picker:

- **Autosave**: edits are queued locally and synced after a 1.2s debounce; the status dot distinguishes saving / saved / draft / offline / conflict. After a reload, a banner offers to keep or discard the local draft.
- **Split preview**: Markdown renders live beside the textarea, the toggle is remembered across reloads, and the two panes scroll together. Narrow screens stack them vertically.
- **Templates**: daily log, morning plan, daily review, gratitude, travel and reading notes. Applying one replaces the body after confirmation, fills an empty title/tags, and sets mood/weather when the template defines them. Templates live in `templates` in `config/diary.php` and can be customized.

### File attachments

The editor's attachment panel accepts images and documents separately:

- Images: JPG / PNG / GIF / WebP, up to 8 MB each, shown as thumbnails and inserted as `![name](url)`.
- Documents: PDF, Word (doc/docx), Excel (xls/xlsx), PPT (ppt/pptx), TXT, CSV, ZIP, up to 20 MB each, inserted as `[name](url)`.
- Up to 6 files at a time; the server checks extension, content MIME and their consistency, so disguised files are rejected.
- **Online preview**: click "预览" on an attachment card to open it in a new page. Parsing always happens on your own server — file contents are never sent to a third-party preview service:
  - Images and PDFs: rendered natively by the browser.
  - TXT and CSV: read server-side with UTF-8/GB18030 fallback; CSV becomes a table and all text is HTML-escaped.
  - Word (docx), Excel (xlsx), PPT (pptx): OOXML parsed in PHP to extract paragraphs, cells and per-slide text.
  - Legacy Word (doc), Excel (xls), PPT (ppt): Docker Compose ships with LibreOffice preinstalled and configured, so these convert to PDF locally (cached in a private directory). For bare-metal installs set `LIBREOFFICE_PATH=/usr/bin/soffice` in `.env`; without it a download prompt is shown.
  - ZIP: lists the archived filenames.
- Every attachment goes through an authenticated route with caching disabled and is visible only to its owner. XML parsing disables network access and external entities, with size/row limits to prevent crafted files from exhausting resources.
- ZIP exports include all attachments and restore them on import. Offline drafts remain text-only.

### Offline writing (PWA)

Open the site in a supporting browser to register the service worker, then use "Install app" from the browser menu. While offline the editor keeps writing text drafts into `localStorage`; reconnect and sign in to sync them automatically. The "离线写作" page lists local drafts and lets you sync or clear them. Offline drafts contain text fields only (no images), and diary pages/attachments are never cached. Clear local drafts on shared devices. If a sync fails, drafts stay on the device; the message now names the cause. A 500 usually means migrations were not run after an upgrade — run `php artisan migrate --force` (or `docker compose exec app php artisan migrate --force`) and check `php artisan diary:health`. An expired login / unverified 2FA session shows a "去登录" button.

### Peace of mind

- **Conflict protection**: every entry carries a `revision`. The editor, autosave and offline sync send the version they loaded; if the server moved on, the save is rejected with 409 and stored as a "conflict copy" instead of overwriting. Compare, restore or force-overwrite from the editor or offline page.
- **Backup health**: the settings page and diary list show the latest backup/drill status. Failures or a backup older than the threshold trigger email or Webhook notifications; only http/https Webhooks are accepted.
- **Daily reminder**: a gentle nudge at the configured time when today's entry is still empty, optionally including the current streak. No duplicate reminders.
- **Commands**: `php artisan diary:health` (database integrity, FTS index, orphan attachments, backup freshness) and `php artisan diary:remind`; the health check is scheduled daily at 09:00.
- **Appearance**: a fixed left sidebar groups icon-labelled navigation into Journal / Data / System, with a prominent gradient "写今天" button on top; it collapses into a horizontal top bar on narrow screens. Cycle auto / light / dark from the sidebar footer (follows the OS in auto mode, saved per device); the editor's "专注" button hides the sidebar and attachments, Esc exits. Modern clean look: cool grey canvas, white cards, indigo-violet gradients.
- **System version**: the settings page ("系统信息" card) and the footer on every page show the current version. The source of truth is the repository-root `VERSION` file; set `APP_VERSION` in `.env` to override it temporarily (e.g. a production hotfix).
- **Roadmap**: see [ROADMAP.md](ROADMAP.md). The "Connected" release changes the "only you can read" premise, so it is paused until the security model is confirmed.

> Email notifications need SMTP configured in `.env`; a Webhook alone needs no `.env` change. Recipient and Webhook are encrypted in the UI and can be verified with "发送测试通知".

### Tests

```bash
php artisan test
```

### Security & backups

- Enable TOTP under "安全" and **store the recovery codes offline**.
- Configure backups under "设置": choose an S3-compatible provider, fill in the endpoint/region/bucket/credentials and a passphrase, then use "测试存储连接". Secrets are encrypted in the database and never echoed back. **Store the passphrase offline** — backups cannot be restored without it.
- `BACKUP_*` / `AWS_*` in `.env` are only defaults used before a setting exists; values saved in the UI take precedence.
- Verify manually with `php artisan diary:backup` and `php artisan diary:backup:verify`.
- The daily backup and quarterly drill (time, day, timezone, on/off) are configurable in "设置"; add a system cron to trigger the scheduler:
  ```cron
  * * * * * cd /path/to/private-diary && php artisan schedule:run >> /dev/null 2>&1
  ```
- Use HTTPS in production and never expose `storage/` or `database/` publicly. `.env`, SQLite files, private attachments and backups are gitignored.

### Contributing & license

See [CONTRIBUTING.md](CONTRIBUTING.md) and [SECURITY.md](SECURITY.md). Released under the [MIT license](LICENSE).
