# e家记 V6.0.202612 —— 轻量自托管家庭图文记忆册
FROM php:8.2-apache-bookworm

ENV DEBIAN_FRONTEND=noninteractive

# GD（JPEG/PNG/WebP/FreeType）、Zip、SQLite 所需依赖
# pkg-config 必装：GD 的 configure 靠它探测 libjpeg / libwebp / freetype2
# libheif-examples 提供 heif-convert，用于把苹果 HEIC/HEIF 转成浏览器可看的 JPEG 预览
RUN apt-get -o Acquire::Retries=3 -o Acquire::http::Timeout=60 update \
    && apt-get install -y --no-install-recommends \
        pkg-config \
        libjpeg62-turbo-dev \
        libpng-dev \
        libwebp-dev \
        libfreetype6-dev \
        libsqlite3-dev \
        libzip-dev \
        libheif-examples \
    && rm -rf /var/lib/apt/lists/*

# 单独配置并编译 GD，便于定位每一步
RUN docker-php-ext-configure gd \
        --with-jpeg \
        --with-webp \
        --with-freetype \
    && docker-php-ext-install -j"$(nproc)" gd

# 官方 php:8.2 镜像已静态编译 mbstring / pdo_sqlite / sqlite3，
# 重复安装会失败；这里只补装缺失的 zip、exif，并逐个检测
RUN set -eux; \
    for ext in zip exif; do \
        if ! php -m | grep -qi "^${ext}$"; then \
            docker-php-ext-install -j"$(nproc)" "$ext"; \
        fi; \
    done; \
    php -m | grep -Ei '^(gd|zip|exif|mbstring|pdo_sqlite|sqlite3)$'

# 与 phpstudy 环境对齐的 PHP 参数
RUN { \
        echo 'upload_max_filesize=100M'; \
        echo 'post_max_size=100M'; \
        echo 'memory_limit=512M'; \
        echo 'max_execution_time=300'; \
        echo 'max_input_time=300'; \
        echo 'max_file_uploads=50'; \
        echo 'date.timezone=Asia/Shanghai'; \
        echo 'session.gc_maxlifetime=86400'; \
        echo 'opcache.enable=1'; \
    } > /usr/local/etc/php/conf.d/eblog.ini

# 启用 .htaccess、缓存头、过期头
RUN a2enmod rewrite headers expires mime \
    && sed -ri 's/AllowOverride None/AllowOverride All/' /etc/apache2/apache2.conf

# 站点安全配置：禁止直接访问数据库；photo-public / photo-private 允许图片直连，禁止列目录和执行脚本
COPY docker/apache-eblog.conf /etc/apache2/conf-available/eblog.conf
RUN a2enconf eblog

WORKDIR /var/www/html
COPY . /var/www/html/

# 挂载卷权限自动修复（适配飞牛等 NAS 的宿主机目录属主）
COPY docker/entrypoint.sh /usr/local/bin/eblog-entrypoint
RUN chmod +x /usr/local/bin/eblog-entrypoint

EXPOSE 80
ENTRYPOINT ["/usr/local/bin/eblog-entrypoint"]
CMD ["apache2-foreground"]
