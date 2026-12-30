# e家记

轻量自托管家庭图文记忆册 · 当前版本 **V8.5**

一个给一家人记录旅行与日常的地方：按时间轴整理照片和文字，手机、电脑、NAS 都能随时翻阅。PHP + SQLite 单文件架构，无需独立数据库，一台 NAS 即可长期运行。

官网：https://www.ejia.link · 意见反馈：binco830@163.com

## 主要功能

- 全站登录门禁与账号体系：注册/登录、昵称与邮箱资料、多管理员、开放注册开关、管理员增删账号
- 文章分享范围：分享给所有用户 / 仅分享给指定账号 / 仅自己可见；严格按分享范围过滤，管理员也不越权查看未分享文章
- 照片分权限存放：`photo-public/` 存全员公开文章的照片包，`photo-private/` 存未公开或指定账号文章的照片包；生成的浏览图/缩略图独立放在 `photo-cache/public|private`，不混入原图文件夹
- 时间轴首页、照片墙（按人物/地点/标签/年份找照片）、栏目分类、搜索、归档、草稿箱
- 导出离线相册包：把所有可见照片与静态 HTML 打包成 ZIP，解压双击即可离线翻阅，方便传给家人长期保存
- 富文本编辑：颜色、字号、对齐、离线表情、粘贴/拖拽上传、图片等比缩放
- 照片保留原文件名 + 3 位随机数，读取 EXIF 拍摄时间排序；5MB 以内原图无损保留，超过 5MB 高画质压缩至约 70%；支持 HEIC/HEIF 预览
- 1MB 以内静态图片直接显示原图，超过 1MB 生成高画质浏览图（2000px / 质量 92）；缩略图提质至 400px / 质量 88；动图原样保留；支持 mp4/webm/mov 等视频（≤100MB）
- 封面默认首图且可改选；灯箱支持缩略图列、键盘/左右箭头、手机滑动切图与双指缩放、电脑滚轮缩放与拖动、灯箱内直接切换原图、实时显示尺寸与容量
- 上传进度条与速率显示；一键全站备份、单篇文章照片包下载；手机端悬浮标题栏与抽屉菜单

## 一键部署（推荐，不需要下载源码）

在 NAS 上建一个空文件夹（例如 `/vol1/1000/docker/eblog`），在里面新建 `compose.yml`：

```yaml
services:
  eblog:
    image: ghcr.io/binco830/eblog:latest
    container_name: eblog
    restart: unless-stopped
    ports:
      - "8088:80"
    environment:
      TZ: Asia/Shanghai
    volumes:
      - ./data:/var/www/html/data
      - ./photo-public:/var/www/html/photo-public
      - ./photo-private:/var/www/html/photo-private
      - ./photo-cache:/var/www/html/photo-cache
```

> 如需把公开照片与私有照片放在不同硬盘/不同共享目录，只需分别修改 `./photo-public` 和 `./photo-private` 的宿主机路径即可，例如 `- /vol1/1000/public/photo-public:/var/www/html/photo-public`。

然后在该目录执行：

```bash
docker compose up -d
```

访问 `http://NAS的IP:8088` 即可。

> 默认镜像托管在 GitHub Container Registry（GHCR），无需注册 Docker Hub；首次发布后需将 GHCR 包设为 Public，别人才能免登录拉取。
> 若后续额外发布了 Docker Hub 镜像，可把地址换为 `binco830/eblog:latest`，国内 NAS 拉取通常更快。
> 国内 GHCR 拉取缓慢时，可临时改用加速前缀 `ghcr.1ms.run/binco830/eblog:latest`。
> 端口冲突时把 `8088:80` 左边改成其他端口，例如 `8089:80`。

### 飞牛 / 群晖 / 绿联图形界面

1. 在共享目录新建 `eblog` 文件夹，放入上面的 `compose.yml`
2. 飞牛：Docker → Compose / 项目 → 新建 → 选择该文件夹 → 构建并启动
3. 群晖：Container Manager → 项目 → 新增 → 选择该文件夹 → 启动
4. 绿联：Docker → 项目 → 新建 → 导入 compose 文件 → 启动

容器首次启动会自动修复 `data/`、`photo-public/`、`photo-private/`、`photo-cache/` 的属主权限，适配 NAS 的 UID，一般不需要手动 `chown`。

## 首次登录与安全提醒

- 首位注册账号自动成为管理员并自动关闭开放注册；管理员可在「系统设置」中重新开启
- 建议开启 VPN 或 NAS 反向代理 + HTTPS 后再对外访问
- 关于页面与意见反馈邮箱为官方固定内容，不在系统设置中修改
- NAS 部署、忘记管理员密码及常见问题，见 [NAS 安装与找回密码 FAQ](NAS-FAQ.md)

## 数据与备份

所有数据都在宿主机当前目录的几个文件夹里，与镜像完全分离：

- `data/eblog.sqlite`：文章、分类、账号、评论等全部数据库内容
- `photo-public/`：全员公开文章的相片包（每篇文章一个以日期与标题命名的文件夹）
- `photo-private/`：未公开或指定账号文章的相片包（含发布前临时上传区 `_tmp/`）
- `photo-cache/`：自动生成的浏览图与缩略图缓存，分 `public/` 和 `private/`；删除后系统会在下次访问/上传时重建

升级镜像只需 `docker compose pull && docker compose up -d`，数据不会丢失。

备份方式二选一：
- 压缩上述目录（`tar -czf eblog-backup.tgz data photo-public photo-private photo-cache`）
- 或登录网页，点管理菜单的「一键备份」下载完整包

> SQLite 处于 WAL 模式：若直接从运行中的容器拷贝 `eblog.sqlite`，请一并拷走同目录的 `-wal` / `-shm` 文件，或先停容器再拷，避免漏掉最近写入。

## 从源码自己构建

```bash
git clone https://github.com/binco830/eblog.git
cd eblog
docker compose -f compose.local.yml up -d --build
```

`compose.local.yml` 使用本地 `Dockerfile` 构建；分发给别人请用只含 `image:` 的 `compose.yml`。

环境要求（仅源码构建时需要）：PHP 7.3+ / 8.x，扩展 `pdo_sqlite`、`sqlite3`、`gd`（JPEG/PNG/WebP）、`zip`、`exif`、`mbstring`，上传上限建议 100M、内存 512M、超时 300s。

## 维护者：版本维护与发布新镜像

**版本号只改一处**：`inc/config.php` 中的 `EBLOG_VERSION`（例如 `V8.1`）。登录页、关于页、系统设置、备份说明都实时读取该常量；静态资源缓存串按文件修改时间自动生成，无需手改。改完版本号后运行一次同步脚本，把 README、Dockerfile、`compose.local.yml` 中的版本标记同步过去：

```bash
php tools/sync_version.php
php tools/sync_version.php --check   # 校验一致（CI 也会检查）
```

**用 Git 推送替代网页上传**：

```bash
git add -A
git commit -m "e家记版本更新"
git push origin main
git tag v8.5
git push origin v8.5
```

> `.gitignore` 已排除 `data/`、`photo-public/`、`photo-private/`、`photo-cache/` 中的个人数据与照片，只提交程序文件。首次推送若提示凭据，用 GitHub 账号登录授权（或配置 Personal Access Token）即可。

tag 推送后，Actions 会校验 tag 与 `inc/config.php` 版本一致，再自动构建 `linux/amd64` + `linux/arm64` 双架构镜像并推送到 GHCR（标签为 `latest`、去掉 v 的版本号及其主版本号），无需额外密钥。

GHCR 镜像默认为私有，首次发布后到 GitHub 仓库右侧 `Packages` → 对应包 → `Package settings` → `Change visibility` → `Public`，别人才能免登录拉取。

**（可选）补充 Docker Hub 镜像**：注册 Docker Hub 并建 Access Token，在仓库 `Settings → Secrets and variables → Actions` 添加 `DOCKERHUB_USERNAME` 和 `DOCKERHUB_TOKEN`，再手动运行一次 Actions（或打新 tag），工作流会自动同时推送到 Docker Hub，无需改代码。

## 开源协议

MIT License，详见 [LICENSE](LICENSE)。
