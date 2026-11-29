#!/usr/bin/env bash
set -e

# Tạo thư mục cache/log nếu chưa có
mkdir -p storage/framework/{sessions,views,cache} storage/logs bootstrap/cache
chmod -R 775 storage bootstrap/cache

# Cache config & route cho production (bỏ qua lỗi nếu chưa đủ env lúc build)
php artisan config:clear || true
php artisan route:cache || true

# Chạy migration tự động (an toàn với --force)
php artisan migrate --force || true

# Chạy Queue Worker ngầm để xử lý job phân tích Stockfish
php artisan queue:work --tries=3 --sleep=2 --timeout=300 &

# Khởi chạy Laravel server lắng nghe cổng $PORT của Render (mặc định 8000)
PORT="${PORT:-8000}"
exec php artisan serve --host=0.0.0.0 --port="$PORT"