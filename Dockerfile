FROM php:8.2-cli

# Instalar utilidades y Composer
RUN apt-get update && apt-get install -y \
    git \
    unzip \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# Establecer directorio de trabajo
WORKDIR /app

# Copiar todos los archivos del proyecto
COPY . .

# Instalar dependencias de PHP (ANTLR runtime, etc.)
RUN composer install --no-dev --optimize-autoloader

# Exponer el puerto que asigna Render (por defecto 10000)
ENV PORT=10000
EXPOSE 10000

# Levantar el servidor integrado de PHP apuntando a la carpeta public/
CMD ["sh", "-c", "php -S 0.0.0.0:${PORT} -t public"]