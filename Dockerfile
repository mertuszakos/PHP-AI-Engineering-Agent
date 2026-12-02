FROM php:8.6-cli

WORKDIR /var/www

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        libcurl4-openssl-dev \
        libonig-dev \
        git \
        unzip \
    && docker-php-ext-install curl mbstring \
    && git config --system --add safe.directory /var/www \
    && git config --system --add safe.directory /var/www/workspace \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

CMD ["bash"]