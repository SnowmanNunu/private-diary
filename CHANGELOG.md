# 更新日志 / Changelog

## [0.13.0] - 2026-12-20

智能整理版 / Smart organizer.

### Added

- **搜索语法增强**：搜索框支持 `tag:标签`、`mood:开心`、`from:2026-01-01` 前缀，与现有筛选栏互通（筛选栏显式选择优先）。心情前缀接受中英文
- **自动标签建议**：编辑器新增「建议标签」按钮，基于正文词频与本机历史标签给出候选，点选后写入输入框；只给建议、绝不自动改动历史内容，需用户确认
- **相似日记推荐**：阅读页展示基于本地 FTS5 全文索引的相似日记，按用户隔离、排除自身，正文不上送外部
- **智能回顾提醒**：列表页顶部根据写作间隔与心情趋势给出一条温和提示（久未动笔/心情偏低/坚持鼓励），可当天关闭；支持配置关闭

### Privacy

- 全部分析在本机 SQLite 完成，正文不发送给任何第三方；总开关 `DIARY_SMART_ENABLED`、提醒开关 `DIARY_SMART_NUDGE` 可关闭

### Changed

- CSS 升 v12、Service Worker 缓存升 v9；`VERSION` → v0.13.0

### Fixed

- 依赖安全更新：Laravel 13.48.0、Guzzle 8.8.1、Symfony 8.2.x、Carbon 3.16.0 等；`composer audit` 从 41 项公告降为 0，测试保持全绿

### Tests

- 新增 `DiaryV013Test` 10 项；全套 134 项 / 744 断言通过

## [0.12.0] - 2026-11-29

界面风格重构 / Modern clean UI refresh.

### Changed

- **整体换风格**：从米白纸质 + 墨绿改为「现代清爽」——冷灰蓝画布、纯白卡片、靛蓝/紫色渐变强调色、大圆角与柔和投影，全局改用无衬线字体
- **导航改为左侧固定侧栏**：按「记录 / 数据 / 系统」分组，带图标与激活指示条；「写今天」为侧栏顶部渐变主按钮；窄屏（≤860px）自动折叠为顶部横向导航
- 顶栏主题切换按钮改用 SVG 图标 + 文字，修复 `theme.js` 用纯文本覆盖按钮导致图标丢失的问题
- 移除列表页/日历页重复的「写今天」按钮（侧栏已提供）
- 修复深色主题下「跳到日期」表单的硬编码白色背景，改为主题令牌
- PWA 主题色统一为 `#6366f1`（manifest、登录页、离线页）；CSS 升 v11、Service Worker 缓存升 v8

### Tests

- 全套 124 项 / 712 断言通过；无头 Chrome 截图验证浅色/深色主题、列表页、设置页、编辑器与移动端折叠布局均正常

## [0.11.2] - 2026-11-29

界面重构与版本显示 / UI refresh & version display.

### Added

- 系统版本显示：新增 `VERSION` 文件作为版本来源、`App\Support\AppVersion` 统一解析（`APP_VERSION` 环境变量可覆盖），设置页「系统信息」卡片与全站页脚均显示当前版本；新增 `ROADMAP.md` 记录后续版本计划（v0.12 连接版因涉及鉴权边界暂缓，待确认安全模型）
- 系统信息卡片展示系统版本、应用名称、运行环境与 PHP 版本
- 新增 `DEPLOYMENT.md` 运维与发布手册：开发环境与版本号规范、打 tag 推送两端、生产升级逐步流程、备份路径与回滚、已知陷阱表；web 镜像构建文件 `deploy/Dockerfile.web-fast` 纳入仓库，使静态资源重建可复现

### Changed

- 顶栏重构：导航项带内联 SVG 图标并分组，操作区独立成组，「写今天」升级为强调主按钮；窄屏自动隐藏导航文字、只保留图标
- 页脚改为左右分栏并加入版本徽章；品牌标记增加光泽
- CSS 升 v10、Service Worker 缓存升 v7，确保已安装 PWA 拿到新样式

### Tests

- 新增 `SystemVersionTest` 5 项测试：版本文件读取、环境变量覆盖、设置页版本显示、页脚版本显示、UI 资源与样式存在；全套 124 项 / 712 断言通过

## [0.11.1] - 2026-11-29

生产升级热修 / Production upgrade hotfix.

### Fixed

- `Dockerfile` 的 PHP-FPM 启动改为 `php-fpm -F`（强制前台）：新版 `php:8.4-fpm-alpine` 基础镜像默认 `daemonize = yes`，导致 FPM 后台化后 PID 1 立即退出、容器无限重启。此前固定用旧镜像时不会触发，重新构建镜像时必现。已在生产服务器重建镜像并验证稳定运行

## [0.11.0] - 2026-11-29

写作版 / Writing release.

### Added

- 编辑器新增日记模板选择器（日常记录、晨间计划、每日复盘、感恩日记、旅行手记、读书笔记），定义在 `config/diary.php` 的 `templates`，可自行增删；套用只替换正文，已有内容先询问，标题/标签仅在为空时填入，心情/天气按模板设置
- 草稿恢复横幅：刷新后明确提示本机草稿的保存时间，可保留继续写，或丢弃并重新载入服务器版本（复用 `OfflineDrafts.remove()`，不改动离线队列与冲突语义）
- 保存状态可视化：状态点区分保存中 / 已保存 / 草稿 / 离线 / 冲突，新增正文字数统计

### Changed

- 双栏预览记住上次选择、两侧滚动同步，窄屏自动改为上下排列；预览仍走服务端 `diary.preview` 渲染，保留 `html_input=strip` 的 XSS 防护
- CSS 升 v9（顺手修正离线页漏升级的 v6）、Service Worker 缓存升 v6，确保已安装 PWA 拿到新样式

### Tests

- 新增 `DiaryV011Test` 5 项测试：模板控件渲染、模板配置结构、资源版本、自动保存/冲突/本机草稿链路保持、模板正文可存为草稿；全套 119 项 / 693 断言通过

## [0.10.0] - 2026-11-29

回忆版 / Memories release.

### Added

- 年度报告页 `/report`：篇数、字数、写作天数、最长连续、全年热力图、每月篇数、心情与天气分布、常用标签，支持按年份切换；全部为只读聚合，按当前用户隔离。心情/天气分布用现有 SVG 图标展示
- 时间轴漫游页 `/timeline`：把日记按「年 / 月」分组倒序展示，支持年份筛选；新增「随机回到那一天」`/timeline/random`，随机跳到一篇日记的阅读页，空日记本时给出引导提示
- 顶栏新增「回顾」「时间轴」入口；CSS 升 v8、Service Worker 缓存升 v5，保证已安装 PWA 拿到新样式

### Tests

- 新增 `DiaryV010Test` 6 项测试：鉴权、年度聚合与跨用户隔离、年份参数边界、时间轴分组与筛选、随机跳转与空日记兜底；全套 114 项 / 630 断言通过

## [0.9.0] - 2026-11-29

可运维版本 / Operability release.

### Added

- `deploy/upgrade.sh` 一键升级：备份 `storage` 卷与 `.env` → 拉取切换 tag → 重建镜像 → 迁移 + `diary:health` + `/login` 探活，任一失败自动回滚代码 / 镜像 / 数据；状态写入 `deploy/.last-upgrade`
- Dockerfile 支持 `APK_MIRROR`（apk 镜像源）与 `VENDOR_STAGE=vendor-local`（复用 `deploy/vendor-cache/` 离线依赖）构建参数，网络受限服务器无需手工改文件
- Dockerfile 固化 PHP-FPM 监听 `0.0.0.0:9000`，避免默认 IPv6 通配导致 nginx 502

### Changed

- `docker-compose.yml`：`web` 与 `app` 共享网络命名空间（nginx 走 `127.0.0.1:9000`）、端口只绑回环、构建参数透传；与生产服务器实际适配完全一致
- `.dockerignore` / `.gitignore` 排除 `backups/`、`deploy/vendor-cache/` 与升级状态文件
- README 中英双语补充构建参数与一键升级说明

### Fixed

- CI Docker 构建失败：BuildKit 不支持 `COPY --from=${VENDOR_STAGE}` 的变量展开，1 秒内即报解析错误；改为全局 `ARG VENDOR_STAGE` + `FROM ${VENDOR_STAGE} AS vendor` 固定别名，并移除 `# syntax` 指令以去掉对外部 frontend 镜像的额外拉取

## [0.8.1] - 2026-11-29

生产部署修复版本 / Production deployment fixes.

### Fixed

- 附件上传失败：生产环境中 `storage/app/private` 以 root 创建（700），www-data 无法写入导致 500；部署时修正属主（`82:82 750`）
- PHP 默认 `upload_max_filesize=2M` 导致超过 2 MB 的图片 / 文档被静默拒绝；新增 `docker/php-uploads.ini`（32M / 170M / 256M）并挂载到 app 与 scheduler
- 附件预览 500：`sizeLabel()` 依赖 `Number::fileSize()` 所需的 `intl` 扩展，而 Docker PHP 镜像未安装；改为纯 PHP 实现，去除隐藏依赖，无需 intl

### Changed

- `docker-compose.yml`：容器端口绑定回环地址 `127.0.0.1`，并挂载上传配置
- `docker/nginx.conf`：`client_max_body_size` 提升到 160m，匹配 6 个 × 20 MB 文档附件
- 新增 2 项预览 / 大小格式测试，全套 108 项通过（591 断言）

## [0.8.0] - 2026-11-27

附件在线预览版本 / Attachment preview release.

### Added

- 全格式在线预览：点附件卡片「预览」在新页查看，全程本机解析，附件内容不发送给任何第三方
  - 图片 / PDF：浏览器原生渲染
  - TXT / CSV：服务端读取并按 UTF-8 / GB18030 / Big5 转码，CSV 渲染为表格，文本一律转义显示
  - Word（docx）、Excel（xlsx）、PPT（pptx）：PHP 解析 OOXML 提取段落、单元格与每页文字
  - ZIP：列出包内文件名
- Docker 镜像内置 LibreOffice（`libreoffice-impress/writer/calc` + `font-noto-cjk`）与 `/usr/local/bin/soffice` wrapper，`app` / `scheduler` 注入 `LIBREOFFICE_PATH`，旧版 doc / xls / ppt 可本机转 PDF 预览
- 上传接口返回 `preview_url`；编辑页与阅读页附件卡片、JS 动态上传卡片均加入「预览」入口
- 新增 12 项预览测试（含 mock soffice 转换链路），全套 106 项通过（583 断言）

### Security

- XML 解析用 `local-name()` XPath + `LIBXML_NONET` 并拒绝 DOCTYPE / ENTITY，设大小 / 行数 / 单元格上限，防止恶意文档耗尽资源
- 预览与转换后 PDF 均走鉴权路由且 `no-store`，仅所属用户可访问；删除附件时同步清理转换缓存
- LibreOffice 转换进程显式指定可写 `HOME`，避免 www-data 用户配置目录不可写导致静默失败

### Changed

- CSS 升至 v7；`config/diary.php` 新增 `preview.libreoffice`，`.env.example` 新增 `LIBREOFFICE_PATH`，README 中英双语同步说明

## [0.7.0] - 2026-11-27

文档附件版本 / Document attachments release.

### Added

- 写日志页新增「上传文档」：PDF、Word（doc/docx）、Excel（xls/xlsx）、PPT（ppt/pptx）、TXT、CSV、ZIP，单个最多 20 MB，一次最多 6 个
- 附件面板区分图片缩略图与文档卡片（类型徽标、文件名、大小），点「插入」把 `[文件名](链接)` 写进正文；阅读页同样展示
- `attachments.kind` 区分 `image` / `file`（迁移 `000010`，历史附件默认 image）
- 导出 JSON/ZIP 带 `kind`，导入白名单扩展文档 MIME、单附件上限提到 20 MB、ZIP 上限提到 100 MB，文档附件可完整往返
- 新增 8 项测试，全套 94 项通过（532 断言）

### Security

- 扩展名、内容 MIME、两者一致性三重校验，拒绝伪装文件（例如把纯文本命名为 `.pdf`）
- 图片与 PDF 内联预览，Word / Excel / PPT 一律强制下载；附件仍走鉴权路由且 `no-store`

### Changed

- CSS 升至 v6，Service Worker 缓存升至 v4

## [0.6.1] - 2026-11-27

离线同步排障修复 / Offline sync diagnostics fix.

### Fixed

- 修复离线草稿同步失败时只显示「同步失败 N 篇」、不说明原因的问题；现在会标明登录失效、离线、网络中断、校验失败或服务器错误等具体原因
- 会话过期 / 未登录时服务器返回 401 JSON、二重验证未通过时重定向到登录页（跟随重定向后是 200 HTML），旧逻辑会把这两种情况当作普通失败甚至尝试解析 HTML，现已统一识别为「需要重新登录」并停止无意义重试
- 「用本机内容覆盖」同样会检测登录重定向与 401/403/419，并给出具体原因
- 登录失效时离线写作页直接显示「去登录」按钮，一步回到登录流程
- 覆盖失败时不再只笼统提示「请到在线编辑器处理」，而是给出具体原因；草稿始终保留在本机
- `diary:health` 新增「数据库迁移」检查：代码升级后若忘记执行迁移，会列出待执行项并返回失败，避免保存时因缺列报 500 却只显示「同步失败」
- 修复本地开发库遗漏迁移 `000009`（缺 `entries.revision` / `entry_conflicts` / `backup_audits.kind`）导致保存报 `no such column: revision` 的实际问题：已备份数据库并执行 `php artisan migrate --force`，原有日记数据完整保留

### Changed

- Service Worker 缓存升至 v3，确保已安装 PWA 的设备能立即拿到修复后的脚本
- README 中英文补充「同步失败」排障清单（迁移 / 登录 / 网络 / 校验 / 冲突）
- 新增 4 项「离线同步诊断」测试（401、2FA 重定向、待执行迁移、前端防护断言），全套 86 项测试通过

## [0.6.0] - 2026-11-27

安心版本 / Peace-of-mind release.

### Added

- 同步冲突防护：`entries.revision` + `entry_conflicts` 表；在线编辑器、自动保存与 PWA 离线草稿都携带版本号，冲突时返回 409 并保留副本，可恢复、删除或强制覆盖
- 备份健康看板：`backup_audits.kind` 区分备份与演练，首页与设置页显示状态、阈值与最近时间；失败或过期通过邮件 / Webhook 告警
- `diary:health` 自检命令（SQLite 完整性、FTS5 索引、孤立附件、备份新鲜度）与 `diary:remind` 每日写作提醒，均接入动态调度
- 连续写作天数徽标、通知设置（含「发送测试通知」）、Webhook 仅允许 http/https
- 暗色主题（自动/浅色/深色，跟随系统并本地持久化）与编辑器专注模式；CSS 升至 v5、Service Worker 缓存升至 v2
- 11 项新测试，全套 82 项测试通过（455 断言）

### Changed

- 备份命令现在会写审计记录并在失败时通知；恢复演练审计显式标记 `kind=verify`
- 编辑器自动保存成功后同步更新本机版本号与草稿状态，避免重复冲突

## [0.5.0] - 2026-11-27

部署与离线版本 / Deployment & offline release.

### Added

- Docker Compose：nginx + PHP-FPM + 定时任务三容器，命名卷持久化 SQLite 与 `storage/`，启动时自动生成密钥并迁移
- GitHub Actions CI：PHP 8.4 下安装依赖、迁移、运行全套测试、依赖审计与 Docker 镜像构建校验
- PWA：本地生成的图标与 manifest、Service Worker、离线写作页与本机草稿队列；联网登录后按日期幂等同步
- 4 项 PWA 测试，全套 71 项测试通过

### Security

- Service Worker 只缓存公开静态资源白名单；日记正文、附件、搜索结果与所有非 GET 请求不进入缓存

## [0.4.0] - 2026-11-27

配置与体验版本 / Configuration & polish release.

### Added

- 心情/天气 SVG 图标：编辑器改为带图标的单选卡片，列表与阅读页标签同步显示；不依赖 emoji 或外部 CDN
- `/settings` 后台设置页：配置 S3/COS/R2 凭证、备份磁盘与目录、保留份数、加密口令
- 定时任务可视化配置：每日备份与季度演练的启停、时间、演练日与时区，`schedule:list` 实时反映设置
- 存储连接测试、立即备份、最近 5 次演练审计记录；修改敏感设置需验证当前登录密码
- 8 项新测试，全套 67 项测试通过

### Changed

- 敏感设置用 `APP_KEY` 加密存于 `settings` 表，页面不回显；`.env` 中的 `BACKUP_*` / `AWS_*` 退为默认值
- 导航新增「设置」，样式表升级到 v3

## [0.3.0] - 2026-11-27

记录增强版本 / Richer journaling release.

### Added

- 心情与天气：编辑器选择、自动保存同步、列表/阅读页展示及筛选（选项在 `config/diary.php` 中维护）
- 搜索高亮：列表标题与摘要中的命中词用 `<mark>` 标出，先切分后转义，避免 HTML 注入
- 日期范围筛选：支持起止日期，与关键词、标签、心情、天气组合使用，非法日期与倒序范围会被拒绝

### Changed

- 导出格式升级为 `private-diary/2`，JSON 与 Markdown 头部包含心情/天气；导入仍兼容 v1 旧备份
- 9 项新测试，全套 59 项测试通过

## [0.2.0] - 2026-11-27

数据闭环版本 / Data portability release.

### Added

- JSON / ZIP 导入：按日期幂等、冲突时跳过或覆盖、标签合并、ZIP 图片恢复与链接重写
- 导入预览：先显示新增 / 冲突 / 附件数量与警告，再确认执行
- ZIP 安全校验：路径穿越防护、文件数量与解压体积限制、图片 MIME 校验
- 年度统计页：篇数、字数、写作日、连续天数、热力图、每月篇数与常用标签
- 7 项新测试，全套 50 项测试通过

### Changed

- 导出页加入「导入数据」入口，导航加入「统计」

## [0.1.0] - 2026-11-27

首个可用版本 / First usable release.

### Added

- 单用户认证：登录/退出、无注册、限速、会话加密、生产环境强制 HTTPS
- 日记核心：按日期一篇、Markdown 编辑与预览、防抖自动保存、标签、中文全文搜索
- 私有图片附件：鉴权访问、上传限制、删除同步
- 导出：Markdown ZIP 与 JSON
- 日历视图与「去年今日」回顾
- TOTP 二重验证与一次性恢复码
- AES-256-GCM 加密备份、异地磁盘、恢复演练与审计
- 每日备份与每季度演练的调度配置
- 43 项自动化测试
