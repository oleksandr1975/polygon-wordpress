<?php
/**
 * Плагін видалили: прибираємо за собою.
 *
 * @package PolygonUA
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_transient( 'polygon_ua_feed' );
delete_option( 'polygon_ua_settings' );
delete_option( 'polygon_ua_plain' );
delete_post_meta_by_key( '_polygon_ua_skip' );
delete_option( 'polygon_ua_link' );
delete_transient( 'polygon_ua_code' );
delete_option( 'polygon_ua_form' );
