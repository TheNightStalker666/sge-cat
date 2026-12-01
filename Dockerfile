FROM node:22-bookworm-slim AS unpack
WORKDIR /tmp
COPY sge-cat-web-upload.zip /tmp/project.zip
RUN apt-get update \
    && apt-get install -y --no-install-recommends unzip \
    && unzip -q /tmp/project.zip -d /tmp \
    && rm -f /tmp/project.zip

FROM node:22-bookworm-slim AS node-deps
WORKDIR /build
COPY --from=unpack /tmp/sge-cat/package.json ./package.json
COPY --from=unpack /tmp/sge-cat/package-lock.json ./package-lock.json
RUN npm ci --omit=dev

FROM node:22-bookworm-slim AS node-runtime

FROM php:8.4-apache
RUN apt-get update \
    && apt-get install -y --no-install-recommends supervisor libstdc++6 libatomic1 unzip \
    && docker-php-ext-install mysqli \
    && a2enmod rewrite \
    && rm -rf /var/lib/apt/lists/*

COPY --from=node-runtime /usr/local/bin/node /usr/local/bin/node
COPY --from=node-deps /build/node_modules /var/www/html/node_modules
COPY --from=unpack /tmp/sge-cat/ /var/www/html/

RUN unzip -q /var/www/html/assets.zip -d /var/www/html \
    && rm /var/www/html/assets.zip \
    && php -r '$p="/var/www/html/banco/instalar.php"; $s=file_get_contents($p); $a="    \'tabelas/cardapios.php\',\n    \'tabelas/cardapio_itens.php\',\n    \'tabelas/estoque.php\',"; $b="    \'tabelas/cardapios.php\',\n    \'tabelas/estoque.php\',\n    \'tabelas/cardapio_itens.php\',"; if (strpos($s,$a)===false) { fwrite(STDERR,"Não foi possível localizar a ordem das tabelas no instalador.\\n"); exit(1); } file_put_contents($p,str_replace($a,$b,$s));'

COPY --from=unpack /tmp/sge-cat/deploy/supervisord.conf /etc/supervisor/conf.d/sge-cat.conf
COPY --from=unpack /tmp/sge-cat/deploy/docker-entrypoint.sh /usr/local/bin/sge-cat-entrypoint

RUN chmod +x /usr/local/bin/sge-cat-entrypoint \
    && mkdir -p /var/www/html/uploads /var/www/html/logs \
    && chown -R www-data:www-data /var/www/html/uploads /var/www/html/logs

ENV APP_ENV=production \
    APP_DEBUG=false \
    API_PORT=3000 \
    HOST=127.0.0.1 \
    NODE_API_URL=http://127.0.0.1:3000/api

EXPOSE 8080
ENTRYPOINT ["/usr/local/bin/sge-cat-entrypoint"]
