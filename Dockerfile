FROM php:8.5-cli
RUN apt-get update && apt-get install -y --no-install-recommends git unzip libxml2-dev libonig-dev && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
RUN curl -fsSL https://github.com/DataDog/dd-trace-php/releases/download/2.0.0/datadog-setup.php -o /tmp/dd.php && php /tmp/dd.php --php-bin=all && php -r 'exit(phpversion("ddtrace") === "2.0.0" ? 0 : 1);'
WORKDIR /app
