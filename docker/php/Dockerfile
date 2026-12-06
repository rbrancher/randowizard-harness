# PHP image for running randowizard locally: tests now, the full site later.
# Extensions cover CodeIgniter 4 (intl, mbstring), the MySQL database (mysqli),
# and PDF generation (gd for FPDF images, dom for Dompdf waivers).
FROM php:8.3-cli

RUN apt-get update \
 && apt-get install -y --no-install-recommends git unzip libicu-dev libzip-dev \
      libpng-dev libjpeg-dev libfreetype6-dev \
 && docker-php-ext-configure gd --with-jpeg --with-freetype \
 && docker-php-ext-install -j"$(nproc)" intl mysqli gd zip \
 && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# The container runs as the host user (see compose.yaml), so give it a writable HOME
# and tell git the bind-mounted repos are safe to use.
ENV HOME=/tmp/home COMPOSER_HOME=/tmp/home/.composer
RUN mkdir -p /tmp/home && chmod 1777 /tmp/home \
 && git config --system --add safe.directory '*'

WORKDIR /work
