# e家记 · NAS 安装与找回密码 FAQ

一页搞定安装、升级与密码恢复。官网：https://www.ejia.link · 反馈：binco830@163.com

## 一、5 分钟安装（飞牛 / 群晖 / 绿联通用）

1. 在 NAS 共享目录新建一个空文件夹，例如 `docker/eblog`。
2. 在该文件夹新建 `compose.yml`，内容如下：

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

3. 图形界面启动：
   - **飞牛**：Docker → Compose / 项目 → 新建 → 选择该文件夹 → 构建并启动
   - **群晖**：Container Manager → 项目 → 新增 → 选择该文件夹 → 启动
   - **绿联**：Docker → 项目 → 新建 → 导入 compose 文件 → 启动
   - **命令行**：在该目录执行 `docker compose up -d`

4. 浏览器打开 `http://NAS的IP:8088`，**首位注册账号自动成为管理员**，并自动关闭开放注册。

> 四个挂载分别存数据库、全员公开照片、私有照片、派生图缓存（浏览图/缩略图），与程序镜像完全分离。容器首次启动会自动调整目录属主权限，一般无需手动 `chown`。
> **从 V8.1 升级到 V8.5 时，请在 compose.yml 里新增 `./photo-cache:/var/www/html/photo-cache` 这一行**，否则重启后缓存会写在容器内部，重建容器时丢失（原图与数据库不受影响）。

## 二、忘记管理员密码怎么办

系统密码使用 PHP `password_hash` 不可逆加密，无法直接"看出"旧密码，但可以用内置 CLI 工具直接重置，不需要重装、不影响任何数据。

**第 1 步：先查看现有账号**

```bash
docker exec -it eblog php tools/reset_password.php --list
```

输出示例：`admin   阿华   管理员` / `mama   妈妈   成员`。

**第 2 步：重置指定账号密码**（密码 6～100 位）

```bash
docker exec -it eblog php tools/reset_password.php admin 新密码
```

看到「密码已重置」即可用新密码登录。建议随后执行 `docker compose restart` 让旧登录会话失效。

> 如果是在 phpstudy / 本机源码环境，进入网站根目录执行 `php tools/reset_password.php admin 新密码` 即可。
> 该工具仅命令行可运行，网页直接访问会被拒绝；已注销账号不能重置密码。

## 三、常见问题

**Q：GHCR 镜像拉取很慢或超时？**
把镜像地址临时换成国内加速前缀：`ghcr.1ms.run/binco830/eblog:latest`，其余配置不变；之后 `docker compose pull && docker compose up -d`。

**Q：8088 端口被占用？**
把 `ports` 里的 `8088:80` 改为 `8089:80`（或其他未占用端口），再重新部署。

**Q：为什么不能把整个 NAS 目录挂载到 `/var/www/html`？**
那样会用宿主机空目录覆盖容器里的程序代码，导致打不开页面。只挂载 `data`、`photo-public`、`photo-private`、`photo-cache` 四个目录。

**Q：升级镜像会丢失文章和照片吗？**
不会。数据都在上述四个挂载目录里，升级只需 `docker compose pull && docker compose up -d`（V8.5 起记得补上 `photo-cache` 挂载）。

**Q：怎么查看当前版本号？**
登录页登录按钮下方、关于页都显示当前版本（统一读取 `inc/config.php` 的 `EBLOG_VERSION`）。

**Q：怎么备份最稳妥？**
网页管理菜单的「一键备份」可下载完整包；更推荐在 NAS 上设定时任务，把 `data`、`photo-public`、`photo-private`、`photo-cache` 打包同步到另一块硬盘或云盘，保留最近 3～5 份。SQLite 为 WAL 模式，直接拷贝运行中的 `eblog.sqlite` 时需连同同目录 `-wal` / `-shm` 一起拷，或先停容器再拷。

**Q：怎么把照片传给不在 NAS 上的家人？**
管理首页或照片墙点「导出离线相册」，会生成包含静态 HTML 与原图的 ZIP；解压后双击 `index.html` 即可离线浏览，按年份筛选、点击大图查看，整包发给家人即可长期保存。

**Q：照片上传失败？**
检查 `docker/apache-eblog.conf` 中 `post_max_size` / `upload_max_filesize`（单张原图上限 25MB、视频 100MB），以及 NAS 目录是否可写；HEIC 转换依赖容器内 `libheif-examples`，使用官方镜像已内置。

**Q：站点名、关于页可以自己改吗？**
不可以，e家记与官网信息为官方固定内容，以保证所有人版本一致。意见反馈请发邮件至 binco830@163.com。
