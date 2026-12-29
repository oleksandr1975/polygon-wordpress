<?php
/**
 * Плагін видалили: прибираємо за собою.
 *
 * @package PolygonUA
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Прибирає все, що плагін зберіг на одному сайті.
 */
function polygon_ua_clean_site() {
	delete_transient( 'polygon_ua_feed' );
	delete_transient( 'polygon_ua_code' );
	delete_option( 'polygon_ua_settings' );
	delete_option( 'polygon_ua_plain' );
	delete_option( 'polygon_ua_link' );
	delete_option( 'polygon_ua_form' );
	delete_post_meta_by_key( '_polygon_ua_skip' );
}

if ( is_multisite() ) {
	// У мережі сайтів прибираємо на кожному сайті. Дуже великі мережі WordPress віддає частинами.
	$polygon_ua_offset = 0;
	do {
		$polygon_ua_sites = get_sites(
			array(
				'fields' => 'ids',
				'number' => 100,
				'offset' => $polygon_ua_offset,
			)
		);
		foreach ( $polygon_ua_sites as $polygon_ua_site ) {
			switch_to_blog( $polygon_ua_site );
			polygon_ua_clean_site();
			restore_current_blog();
		}
		$polygon_ua_offset += 100;
		$polygon_ua_got     = count( $polygon_ua_sites );
	} while ( 100 === $polygon_ua_got );
} else {
	polygon_ua_clean_site();
}
