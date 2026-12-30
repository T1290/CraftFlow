# CraftFlow Backend Dockerfile for Render Web Service
# PHP-FPM + Nginx, Doctrine DBAL, PostgreSQL (Neon) support

FROM php:8.4-fpm

# Install system dependencies
RUN apt-get update && apt-get install -y \
    nginx \
    libpng-dev \
    libonig-dev \
    libxml2-dev \
    libzip-dev \
    libpq-dev \
    unzip \
    curl \
    git \
    && docker-php-ext-install pdo pdo_mysql pdo_pgsql mbstring exif pcntl bcmath gd zip \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

# Install Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# Set working directory
WORKDIR /var/www/html

# Copy application files
COPY . .

# Install production Composer dependencies (no dev)
RUN composer install --no-dev --optimize-autoloader --no-interaction

# Create writable directories
RUN mkdir -p storage/cache storage/logs storage/backups storage/locks \
    && chown -R www-data:www-data storage /var/www/html

# Copy Nginx configuration template and PHP settings
COPY docker/nginx.conf /etc/nginx/conf.d/default.conf.template
COPY docker/php.ini /usr/local/etc/php/conf.d/custom.ini

# Expose Render's PORT (Nginx will listen on it)
EXPOSE 10000

# Substitute PORT into Nginx config, start Nginx + PHP-FPM
CMD sh -c 'export PORT=${PORT:-10000}; sed "s/\${PORT}/$PORT/g" /etc/nginx/conf.d/default.conf.template > /etc/nginx/conf.d/default.conf && service nginx start && php-fpm'
