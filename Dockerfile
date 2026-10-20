FROM dunglas/frankenphp:1-php8.3

WORKDIR /app

# Install required PHP extensions
RUN install-php-extensions \
    pdo_pgsql \
    pgsql \
    intl \
    zip \
    gd \
    bcmath \
    opcache \
    mbstring

# Set upload limits
RUN echo "upload_max_filesize = 12M" > /usr/local/etc/php/conf.d/sigapp.ini \
    && echo "post_max_size = 12M" >> /usr/local/etc/php/conf.d/sigapp.ini

# Copy Composer binary
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Copy composer files for cached layer installation
COPY composer.json composer.lock ./

# Install production dependencies
RUN composer install --no-dev --no-interaction --no-scripts --prefer-dist --optimize-autoloader

# Copy backend application source
COPY . .

# Set permissions for storage and cache directories
RUN chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache \
    && chmod +x docker/start.sh

# Port fallback (Railway provides PORT dynamically)
ENV PORT=8080
EXPOSE 8080

ENTRYPOINT ["docker/start.sh"]
