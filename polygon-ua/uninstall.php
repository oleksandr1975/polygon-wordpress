<?php
/**
 * Плагін видалили: прибираємо за собою.
 *
 * @package PolygonUA
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_transient( 'polygon_ua_feed' );
