FROM php:8.4-cli

WORKDIR /var/www/html

# Cài đặt các extension PHP cần thiết, Composer và Stockfish binary
RUN apt-get update && apt-get install -y --no-install-recommends \
    git \
    unzip \
    curl \
    libpq-dev \
    libzip-dev \
    libonig-dev \
    libxml2-dev \
    stockfish \
    && docker-php-ext-install pdo pdo_pgsql pdo_mysql zip mbstring xml bcmath \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Copy composer files trước để tận dụng layer cache (bỏ qua scripts vì chưa có artisan/app)
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --no-scripts

# Copy toàn bộ mã nguồn Laravel rồi tối ưu autoloader
COPY . .
RUN composer dump-autoload --optimize

# Đảm bảo quyền ghi cho storage, bootstrap/cache và quyền thực thi cho start.sh
RUN chmod -R 775 storage bootstrap/cache \
    && chmod +x /var/www/html/start.sh

EXPOSE 8000

CMD ["/var/www/html/start.sh"]