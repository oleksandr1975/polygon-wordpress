<?php
/**
 * Позначка «Не передавати в POLYGON» у статті.
 *
 * @package PolygonUA
 */

defined( 'ABSPATH' ) || exit;

/**
 * Блок із позначкою в редакторі статті. Один і той самий для нового і класичного редактора.
 */
class Polygon_UA_Post {

	const META  = '_polygon_ua_skip';
	const NONCE = 'polygon_ua_post_nonce';

	/**
	 * Підключає блок до WordPress.
	 */
	public static function start() {
		add_action( 'add_meta_boxes_post', array( __CLASS__, 'add_box' ) );
		add_action( 'save_post_post', array( __CLASS__, 'save' ) );
	}

	/**
	 * Чи стоїть позначка у статті.
	 *
	 * @param int $post_id Номер статті.
	 * @return bool
	 */
	public static function skipped( int $post_id ): bool {
		return '1' === get_post_meta( $post_id, self::META, true );
	}

	/**
	 * Додає блок у бічну колонку редактора.
	 */
	public static function add_box() {
		add_meta_box( 'polygon_ua_box', 'POLYGON.UA', array( __CLASS__, 'box' ), 'post', 'side', 'default', array( '__block_editor_compatible_meta_box' => true ) );
	}

	/**
	 * Малює блок.
	 *
	 * @param WP_Post $post Стаття.
	 */
	public static function box( $post ) {
		wp_nonce_field( 'polygon_ua_post_' . $post->ID, self::NONCE );
		echo '<p><label><input type="checkbox" name="polygon_ua_skip" value="1" ' . checked( self::skipped( $post->ID ), true, false ) . ' /> '
			. esc_html__( 'Не передавати в POLYGON', 'rss-for-polygon-ua' ) . '</label></p>';
		echo '<p class="description">' . esc_html__( 'Статті не буде у стрічці для POLYGON. Якщо POLYGON її вже забрав, напишіть у підтримку для партнерів, і її приберуть.', 'rss-for-polygon-ua' ) . '</p>';
	}

	/**
	 * Зберігає позначку. Тільки коли статтю зберігають із редактора, де є наш блок:
	 * швидка правка у списку, масові дії та публікація за розкладом позначку не чіпають.
	 *
	 * @param int $post_id Номер статті.
	 */
	public static function save( $post_id ) {
		if ( ! isset( $_POST[ self::NONCE ] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ self::NONCE ] ) ), 'polygon_ua_post_' . $post_id ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		if ( ! empty( $_POST['polygon_ua_skip'] ) ) {
			update_post_meta( $post_id, self::META, '1' );
		} else {
			delete_post_meta( $post_id, self::META );
		}
	}
}
