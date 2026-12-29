#!/bin/sh
# Піднімає три пробні сайти: старий, середній і новий WordPress. Код WordPress лежить у $WP/<версія>.
# Порти: 8150, 8164, 8172. Прибрати: sh compose.sh down
set -e
WP=${WP:-/tmp/wp}
HERE=$(cd "$(dirname "$0")/.." && pwd)
docker rm -f wpdb wp50 wp64 wp72 >/dev/null 2>&1 || true
docker network rm wpnet >/dev/null 2>&1 || true
[ "$1" = down ] && exit 0
docker network create wpnet >/dev/null
docker run -d --name wpdb --network wpnet -e MARIADB_ROOT_PASSWORD=test mariadb:10.11 >/dev/null
until docker exec wpdb mariadb -h127.0.0.1 -uroot -ptest -e 'select 1' >/dev/null 2>&1; do sleep 1; done
up() { # назва, версія WordPress, образ PHP, порт
	docker exec wpdb mariadb -uroot -ptest -e "create database $1 character set utf8mb4"
	docker run -d --name "$1" --network wpnet --add-host polygon.test:host-gateway -p "$4:80" --entrypoint sh \
		-v "$HERE/tests:/tests:ro" -v "$WP/$2:/src:ro" -v "$HERE/rss-for-polygon-ua:/plugin:ro" "$3" -c \
		'cp -r /src/. /var/www/html/ && cp /tests/wp-config.php /var/www/html/ && cp /tests/htaccess /var/www/html/.htaccess && cp -r /plugin /var/www/html/wp-content/plugins/rss-for-polygon-ua && a2enmod rewrite >/dev/null; mkdir -p /var/www/html/wp-content/uploads; chown -R www-data: /var/www/html/wp-content; exec apache2-foreground' >/dev/null
}
up wp50 5.0.32 wordpress:5.9-php7.4-apache 8150
up wp64 6.4.15 wordpress:php8.3-apache 8164
up wp72 7.2 wordpress:php8.4-apache 8172
