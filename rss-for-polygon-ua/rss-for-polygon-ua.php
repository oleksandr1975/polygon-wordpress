<?php
/**
 * Plugin Name:       RSS for POLYGON.UA
 * Plugin URI:        https://github.com/oleksandr1975/polygon-wordpress
 * Description:       Створює на сайті стрічку новин для агрегатора POLYGON. Працює одразу після активації. Рубрики та аватарка: «Налаштування → POLYGON.UA».
 * Version:           0.5.2
 * Requires at least: 5.0
 * Requires PHP:      7.4
 * Author:            POLYGON
 * Author URI:        https://polygon.ua
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       rss-for-polygon-ua
 *
 * Цей файл навмисно написаний так, щоб його міг прочитати і дуже старий PHP:
 * тоді плагін не ламає сайт, а пояснює, чому не увімкнувся.
 *
 * @package PolygonUA
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'POLYGON_UA_VERSION', '0.5.2' );
define( 'POLYGON_UA_FILE', __FILE__ );

/**
 * Чого бракує сайту для роботи плагіна. Порожній рядок — усе гаразд.
 *
 * @return string
 */
function polygon_ua_problem() {
	if ( version_compare( PHP_VERSION, '7.4', '<' ) ) {
		/* translators: %s: версія PHP на сайті. */
		return sprintf( __( 'Потрібен PHP 7.4 або новіший, а на сайті %s. Зверніться до того, хто обслуговує сайт.', 'rss-for-polygon-ua' ), PHP_VERSION );
	}
	if ( version_compare( get_bloginfo( 'version' ), '5.0', '<' ) ) {
		/* translators: %s: версія WordPress на сайті. */
		return sprintf( __( 'Потрібен WordPress 5.0 або новіший, а на сайті %s.', 'rss-for-polygon-ua' ), get_bloginfo( 'version' ) );
	}
	if ( ! class_exists( 'DOMDocument' ) || ! function_exists( 'mb_strlen' ) ) {
		return __( 'На сервері вимкнені розширення PHP «dom» або «mbstring». Попросіть хостинг їх увімкнути.', 'rss-for-polygon-ua' );
	}
	return '';
}

/**
 * Повідомлення в адмінці, якщо плагін не може працювати.
 */
function polygon_ua_notice() {
	if ( current_user_can( 'activate_plugins' ) ) {
		echo '<div class="notice notice-error"><p><strong>POLYGON.UA:</strong> ' . esc_html( polygon_ua_problem() ) . '</p></div>';
	}
}

if ( '' !== polygon_ua_problem() ) {
	add_action( 'admin_notices', 'polygon_ua_notice' );
	return;
}

require_once __DIR__ . '/includes/class-polygon-ua-text.php';
require_once __DIR__ . '/includes/class-polygon-ua-feed.php';
require_once __DIR__ . '/includes/class-polygon-ua-post.php';
require_once __DIR__ . '/includes/class-polygon-ua-link.php';
require_once __DIR__ . '/includes/class-polygon-ua-settings.php';

Polygon_UA_Feed::start();
Polygon_UA_Post::start();
Polygon_UA_Settings::start();
Polygon_UA_Link::start();
