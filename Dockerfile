# e家记 V4.0.202612 —— 轻量自托管家庭图文记忆册
FROM php:8.2-apache-bookworm

# GD（JPEG/PNG/WebP/FreeType）、Zip、SQLite 所需依赖
RUN apt-get update && apt-get install -y --no-install-recommends \
        libjpeg62-turbo-dev \
        libpng-dev \
        libwebp-dev \
        libfreetype6-dev \
        libsqlite3-dev \
        libzip-dev \
    && docker-php-ext-configure gd --with-jpeg --with-webp --with-freetype \
    && docker-php-ext-install -j"$(nproc)" \
        gd pdo_sqlite sqlite3 zip exif mbstring \
    && rm -rf /var/lib/apt/lists/*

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

# 站点安全配置：即使挂载空目录也禁止直接访问数据库、禁止 photo 执行脚本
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
