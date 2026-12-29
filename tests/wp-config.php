<?php
// Лише для пробних сайтів у контейнері.
$host = trim( (string) getenv( 'WPDB' ) );
$name = $host ? $host : ( isset( $_SERVER['SERVER_PORT'] ) ? array( '8150' => 'wp50', '8164' => 'wp64', '8172' => 'wp72' )[ substr( strrchr( $_SERVER['HTTP_HOST'], ':' ), 1 ) ] : '' );
define( 'DB_NAME', $name );
define( 'DB_USER', 'root' );
define( 'DB_PASSWORD', 'test' );
define( 'DB_HOST', 'wpdb' );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'WP_DEBUG', true );
define( 'WP_DEBUG_LOG', '/tmp/wp-debug.log' );
define( 'WP_DEBUG_DISPLAY', false );
define( 'WP_HTTP_BLOCK_EXTERNAL', true );
define( 'WP_ACCESSIBLE_HOSTS', 'polygon.test' ); // Підставний POLYGON: tests/stub.py.
define( 'POLYGON_UA_SERVER', 'http://polygon.test:8199/v1/plugin/check' );
define( 'DISABLE_WP_CRON', true );
$table_prefix = 'wp_';
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
require_once ABSPATH . 'wp-settings.php';
