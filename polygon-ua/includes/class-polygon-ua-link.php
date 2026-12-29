<?php
/**
 * Перевірка зв'язку з POLYGON.
 *
 * @package PolygonUA
 */

defined( 'ABSPATH' ) || exit;

/**
 * Кнопка «Перевірити зв'язок»: питає POLYGON, чи бачить він стрічку сайту.
 *
 * Плагін звертається до polygon.ua лише тоді, коли адміністратор натиснув кнопку, і надсилає тільки адресу сайту,
 * адресу стрічки та разовий код. За цим кодом POLYGON «передзвонює» сайту: так про видання дізнається лише його власний сайт.
 */
class Polygon_UA_Link {

	const SERVER = 'https://polygon.ua/api/v1/plugin/check';
	const HELP   = 'https://polygon.ua/help/for-media/support';
	const CODE   = 'polygon_ua_code';
	const RESULT = 'polygon_ua_link';
	const ANSWER = 'polygon-ua:';

	/**
	 * Підключає перевірку до WordPress.
	 */
	public static function start() {
		add_action( 'wp_ajax_polygon_ua_check', array( __CLASS__, 'ajax' ) );
	}

	/**
	 * Чи схоже значення на разовий код.
	 *
	 * @param mixed $value Значення з адреси.
	 * @return bool
	 */
	public static function is_code( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[A-Za-z0-9]{24,64}$/', $value );
	}

	/**
	 * POLYGON «передзвонив»: відповідаємо кодом, лише якщо самі щойно його придумали.
	 *
	 * @param string $code Код з адреси.
	 */
	public static function answer( string $code ) {
		$mine = get_transient( self::CODE );
		while ( ob_get_level() && ob_end_clean() ) {
			continue;
		}
		if ( ! headers_sent() ) {
			nocache_headers();
			header( 'Content-Type: text/plain; charset=UTF-8' );
			header( 'X-Robots-Tag: noindex' );
			status_header( is_string( $mine ) && hash_equals( $mine, $code ) ? 200 : 404 );
		}
		if ( is_string( $mine ) && hash_equals( $mine, $code ) ) {
			echo esc_html( self::ANSWER . $code );
		}
		exit;
	}

	/**
	 * Натиснули «Перевірити зв'язок».
	 */
	public static function ajax() {
		check_ajax_referer( 'polygon_ua_check', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		$result = self::ask();
		update_option( self::RESULT, $result, false );
		ob_start();
		self::card( $result );
		wp_send_json_success( array( 'html' => ob_get_clean() ) );
	}

	/**
	 * Питає POLYGON і повертає перевірену відповідь.
	 *
	 * @return array
	 */
	private static function ask(): array {
		$code = wp_generate_password( 32, false );
		set_transient( self::CODE, $code, 5 * MINUTE_IN_SECONDS );
		$response = wp_remote_post(
			defined( 'POLYGON_UA_SERVER' ) ? POLYGON_UA_SERVER : self::SERVER,
			array(
				'timeout' => 60,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode(
					array(
						'site' => home_url( '/' ),
						'feed' => Polygon_UA_Feed::address(),
						'code' => $code,
					)
				),
			)
		);
		delete_transient( self::CODE );
		$out = array(
			'time'  => time(),
			'state' => 'no_server',
		);
		if ( is_wp_error( $response ) ) {
			return $out;
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		$data   = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( in_array( $status, array( 422, 429 ), true ) && is_array( $data ) && isset( $data['detail'] ) && is_string( $data['detail'] ) ) {
			$out['state']  = 'refused';
			$out['reason'] = self::text( $data['detail'] );
			return $out;
		}
		if ( 200 !== $status || ! is_array( $data ) || ! isset( $data['state'] ) ) {
			return $out;
		}
		return array_merge( $out, self::clean( $data ) );
	}

	/**
	 * Короткий текст без розмітки.
	 *
	 * @param mixed $value Значення.
	 * @param int   $max   Найбільша довжина.
	 * @return string
	 */
	private static function text( $value, int $max = 600 ): string {
		return is_string( $value ) ? mb_substr( sanitize_text_field( $value ), 0, $max ) : '';
	}

	/**
	 * Залишає з відповіді POLYGON лише те, що ми вміємо показати, і лише у безпечному вигляді.
	 *
	 * @param array $data Відповідь.
	 * @return array
	 */
	private static function clean( array $data ): array {
		$out = array( 'state' => in_array( $data['state'], array( 'collecting', 'other_feed', 'paused', 'unknown', 'unreachable', 'unverified' ), true ) ? $data['state'] : 'no_server' );

		$out['reason']     = self::text( $data['reason'] ?? '' );
		$out['polled']     = isset( $data['polled_at'] ) && is_string( $data['polled_at'] ) ? (int) strtotime( $data['polled_at'] ) : 0;
		$out['feed_error'] = ! empty( $data['feed_error'] );
		$out['our_feed']   = isset( $data['our_feed'] ) && is_string( $data['our_feed'] ) ? esc_url_raw( $data['our_feed'], array( 'http', 'https' ) ) : '';
		$out['verdict']    = isset( $data['verdict'] ) && in_array( $data['verdict'], array( 'ok', 'fix', 'no' ), true ) ? $data['verdict'] : '';
		$out['points']     = array();
		foreach ( array_slice( isset( $data['points'] ) && is_array( $data['points'] ) ? $data['points'] : array(), 0, 12 ) as $point ) {
			if ( is_array( $point ) && isset( $point['state'] ) && in_array( $point['state'], array( 'tip', 'warn', 'bad' ), true ) ) {
				$out['points'][] = array(
					'state' => $point['state'],
					'title' => self::text( $point['title'] ?? '', 200 ),
					'text'  => self::text( $point['text'] ?? '' ),
				);
			}
		}
		// Статті без фото: посилання лише на цей сайт.
		$home            = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$out['no_photo'] = array();
		foreach ( array_slice( isset( $data['no_photo'] ) && is_array( $data['no_photo'] ) ? $data['no_photo'] : array(), 0, 5 ) as $article ) {
			$url = is_array( $article ) && isset( $article['url'] ) && is_string( $article['url'] ) ? esc_url_raw( $article['url'], array( 'http', 'https' ) ) : '';
			if ( $url && wp_parse_url( $url, PHP_URL_HOST ) === $home ) {
				$out['no_photo'][] = array(
					'title' => self::text( $article['title'] ?? '', 200 ),
					'url'   => $url,
				);
			}
		}
		return $out;
	}

	/**
	 * Один рядок стану: значок, заголовок і пояснення.
	 *
	 * @param string $kind  ok, warn, bad або ask.
	 * @param string $title Заголовок.
	 * @param string $text  Пояснення, вже безпечний HTML.
	 */
	private static function line( string $kind, string $title, string $text = '' ) {
		$icons = array(
			'ok'   => 'yes-alt polygon-ua-ok',
			'warn' => 'warning polygon-ua-warn',
			'tip'  => 'info polygon-ua-tip',
			'bad'  => 'dismiss polygon-ua-bad',
			'ask'  => 'editor-help polygon-ua-ask',
		);
		echo '<div class="polygon-ua-state"><span class="dashicons dashicons-' . esc_attr( $icons[ $kind ] ) . '"></span><div><strong>' . esc_html( $title ) . '</strong>';
		if ( '' !== $text ) {
			echo '<br />' . wp_kses(
				$text,
				array(
					'a'    => array(
						'href'   => array(),
						'target' => array(),
						'rel'    => array(),
					),
					'br'   => array(),
					'code' => array(),
				)
			);
		}
		echo '</div></div>';
	}

	/**
	 * Посилання на підтримку для партнерів.
	 *
	 * @return string
	 */
	private static function help(): string {
		return '<a href="' . esc_url( self::HELP ) . '" target="_blank" rel="noopener">' . esc_html__( 'Підтримку для партнерів', 'polygon-ua' ) . '</a>';
	}

	/**
	 * Малює вміст блоку «Зв'язок із POLYGON».
	 *
	 * @param array|null $r Остання відповідь; порожньо — ще не перевіряли.
	 */
	public static function card( $r = null ) {
		$r     = null === $r ? get_option( self::RESULT ) : $r;
		$again = __( 'Перевірити ще раз', 'polygon-ua' );
		if ( ! is_array( $r ) || empty( $r['state'] ) ) {
			self::line( 'ask', __( 'Зв’язок ще не перевіряли', 'polygon-ua' ), esc_html__( 'Натисніть кнопку, і POLYGON спробує відкрити вашу стрічку.', 'polygon-ua' ) );
			echo '<p><button type="button" class="button button-primary" id="polygon-ua-check">' . esc_html__( 'Перевірити зв’язок', 'polygon-ua' ) . '</button></p>';
			echo '<p class="description">' . esc_html__( 'Плагін надішле нам лише адресу сайту та адресу стрічки. Дані читачів не передаються.', 'polygon-ua' ) . '</p>';
			return;
		}
		$fits = array(
			'ok'  => __( 'Стрічка плагіна нам підходить.', 'polygon-ua' ),
			'fix' => __( 'Стрічка плагіна нам підходить, але дещо варто виправити.', 'polygon-ua' ),
			'no'  => __( 'Стрічка плагіна нам поки не підходить. Чому — нижче.', 'polygon-ua' ),
			''    => '',
		);
		$fit  = esc_html( $fits[ $r['verdict'] ?? '' ] );
		switch ( $r['state'] ) {
			case 'collecting':
				/* translators: %s: коли, наприклад «сьогодні о 12:43». */
				self::line( 'ok', __( 'POLYGON бачить стрічку', 'polygon-ua' ), esc_html( empty( $r['polled'] ) ? __( 'Скоро забере її вперше.', 'polygon-ua' ) : sprintf( __( 'Останній раз забирав її %s.', 'polygon-ua' ), Polygon_UA_Settings::when( (int) $r['polled'] ) ) ) );
				if ( ! empty( $r['feed_error'] ) ) {
					self::line( 'warn', __( 'Останнього разу стрічка нам не відкрилася', 'polygon-ua' ), esc_html__( 'Якщо це повториться, перевірте, чи захист сайту не блокує PolygonBot.', 'polygon-ua' ) );
				}
				break;
			case 'other_feed':
				$other = empty( $r['our_feed'] ) ? '' : '<code>' . esc_html( $r['our_feed'] ) . '</code><br />';
				/* translators: %s: посилання «Підтримку для партнерів». */
				self::line( 'warn', __( 'POLYGON бере ваші новини з іншої стрічки', 'polygon-ua' ), $other . $fit . ' ' . sprintf( esc_html__( 'Щоб ми перейшли на неї, напишіть у %s.', 'polygon-ua' ), self::help() ) );
				break;
			case 'paused':
				/* translators: %s: посилання «Підтримку для партнерів». */
				self::line( 'warn', __( 'Видання є в POLYGON, але зараз ми не беремо його новини', 'polygon-ua' ), sprintf( esc_html__( 'Щоб дізнатися чому, напишіть у %s.', 'polygon-ua' ), self::help() ) );
				break;
			case 'unknown':
				/* translators: %s: посилання «Підтримку для партнерів». */
				self::line( 'no' === ( $r['verdict'] ?? '' ) ? 'warn' : 'ok', __( 'Стрічка відкривається, але видання ще немає в POLYGON', 'polygon-ua' ), $fit . ' ' . sprintf( esc_html__( 'Щоб подати заявку, напишіть у %s. Чи показувати видання, вирішує редакція POLYGON.', 'polygon-ua' ), self::help() ) );
				break;
			case 'unreachable':
				self::line( 'bad', __( 'POLYGON не може відкрити стрічку', 'polygon-ua' ), esc_html( $r['reason'] ?? '' ) );
				break;
			case 'unverified':
				self::line( 'bad', __( 'Не вдалося підтвердити, що запит надіслав цей сайт', 'polygon-ua' ), esc_html( $r['reason'] ?? '' ) );
				break;
			case 'refused':
				self::line( 'bad', __( 'Перевірити не вдалося', 'polygon-ua' ), esc_html( $r['reason'] ?? '' ) );
				break;
			default:
				/* translators: %s: посилання «Підтримку для партнерів». */
				self::line( 'bad', __( 'Не вдалося зв’язатися з POLYGON', 'polygon-ua' ), sprintf( esc_html__( 'Можливо, хостинг не дозволяє сайту звертатися до інших сайтів або polygon.ua зараз не відповідає. Спробуйте пізніше. Якщо не допоможе, напишіть у %s.', 'polygon-ua' ), self::help() ) );
		}
		foreach ( isset( $r['points'] ) && is_array( $r['points'] ) ? $r['points'] : array() as $point ) {
			self::line( $point['state'], $point['title'], esc_html( $point['text'] ) );
		}
		if ( ! empty( $r['no_photo'] ) && is_array( $r['no_photo'] ) ) {
			$links = array();
			foreach ( $r['no_photo'] as $article ) {
				$links[] = '<a href="' . esc_url( $article['url'] ) . '" target="_blank" rel="noopener">' . esc_html( '' !== $article['title'] ? $article['title'] : $article['url'] ) . '</a>';
			}
			self::line( 'warn', __( 'Статті без головного фото', 'polygon-ua' ), implode( '<br />', $links ) );
		}
		echo '<p><button type="button" class="button" id="polygon-ua-check">' . esc_html( $again ) . '</button> <span class="description">';
		/* translators: %s: коли, наприклад «сьогодні о 12:43». */
		echo esc_html( sprintf( __( 'Перевірено %s.', 'polygon-ua' ), Polygon_UA_Settings::when( (int) $r['time'] ) ) ) . '</span></p>';
	}
}
