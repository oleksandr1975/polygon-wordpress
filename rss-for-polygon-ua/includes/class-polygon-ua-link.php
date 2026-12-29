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
	const RULES  = 'https://polygon.ua/help/for-media';
	const CODE   = 'polygon_ua_code';
	const RESULT = 'polygon_ua_link';
	const FORM   = 'polygon_ua_form'; // Поля останньої заявки: щоб не набирати їх удруге. Зберігаються лише на цьому сайті.
	const ANSWER = 'polygon-ua:';

	/**
	 * Підключає перевірку до WordPress.
	 */
	public static function start() {
		add_action( 'wp_ajax_polygon_ua_check', array( __CLASS__, 'ajax' ) );
		add_action( 'wp_ajax_polygon_ua_apply', array( __CLASS__, 'ajax_apply' ) );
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
	 * Подали заявку на підключення.
	 */
	public static function ajax_apply() {
		check_ajax_referer( 'polygon_ua_check', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		$form = array();
		foreach ( array(
			'outlet'    => 200,
			'publisher' => 300,
			'contact'   => 100,
			'phone'     => 50,
		) as $field => $max ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- позначку перевірено вище.
			$form[ $field ] = isset( $_POST[ $field ] ) ? self::text( sanitize_text_field( wp_unslash( $_POST[ $field ] ) ), $max ) : '';
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- позначку перевірено вище.
		$form['email'] = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- позначку перевірено вище.
		$form['agree'] = ! empty( $_POST['agree'] );
		// Називаємо саме те поле, з яким щось не так (Олександр, 29.12.2026).
		$missing = array(
			'outlet'    => __( 'Впишіть назву видання.', 'rss-for-polygon-ua' ),
			'publisher' => __( 'Впишіть видавця: назву компанії або ім’я та прізвище.', 'rss-for-polygon-ua' ),
			'contact'   => __( 'Впишіть контактну особу.', 'rss-for-polygon-ua' ),
		);
		foreach ( $missing as $field => $message ) {
			if ( '' === $form[ $field ] ) {
				self::wrong( $field, $message );
			}
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- позначку перевірено вище.
		if ( ! isset( $_POST['email'] ) || '' === trim( (string) wp_unslash( $_POST['email'] ) ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- лише перевіряємо, чи порожньо.
			self::wrong( 'email', __( 'Впишіть пошту для відповіді.', 'rss-for-polygon-ua' ) );
		}
		if ( ! is_email( $form['email'] ) ) {
			self::wrong( 'email', __( 'Перевірте адресу пошти: вона записана з помилкою.', 'rss-for-polygon-ua' ) );
		}
		if ( ! $form['agree'] ) {
			self::wrong( 'agree', __( 'Поставте позначку «Приймаю правила для видань».', 'rss-for-polygon-ua' ) );
		}
		list( $status, $data ) = self::send( 'apply', $form );
		$state                 = is_array( $data ) && isset( $data['state'] ) ? $data['state'] : '';
		if ( 200 === $status && in_array( $state, array( 'sent', 'already' ), true ) ) {
			$keep = $form;
			unset( $keep['agree'] ); // Згоду з правилами щоразу дають заново.
			update_option( self::FORM, $keep, false );
			$result = get_option( self::RESULT );
			$result = is_array( $result ) ? $result : array();
			$result = array_merge(
				$result,
				array(
					'time'    => time(),
					'state'   => 'unknown',
					'applied' => true,
				)
			);
			update_option( self::RESULT, $result, false );
		} elseif ( 200 === $status && 'refused' === $state && isset( $data['check'] ) && is_array( $data['check'] ) && isset( $data['check']['state'] ) ) {
			// Поки заповнювали форму, щось змінилося: показуємо, що POLYGON бачить зараз.
			$result = array_merge( array( 'time' => time() ), self::clean( $data['check'] ) );
			update_option( self::RESULT, $result, false );
		} else {
			$why = in_array( $status, array( 422, 429 ), true ) && is_array( $data ) && isset( $data['detail'] ) && is_string( $data['detail'] ) ? self::text( $data['detail'] ) : __( 'Не вдалося зв’язатися з POLYGON. Спробуйте пізніше.', 'rss-for-polygon-ua' );
			wp_send_json_error( array( 'message' => $why ) );
		}
		ob_start();
		self::card( $result );
		wp_send_json_success( array( 'html' => ob_get_clean() ) );
	}

	/**
	 * Відповідь форми заявки: яке поле виправити і що з ним не так.
	 *
	 * @param string $field   Поле форми.
	 * @param string $message Що не так.
	 */
	private static function wrong( string $field, string $message ) {
		wp_send_json_error(
			array(
				'field'   => $field,
				'message' => $message,
			)
		);
	}

	/**
	 * Надсилає запит до POLYGON: адресу сайту, адресу стрічки, разовий код і, для заявки, поля форми.
	 *
	 * @param string $what  check або apply.
	 * @param array  $extra Поля форми заявки.
	 * @return array Код відповіді (0 — відповіді немає) і розібрана відповідь.
	 */
	private static function send( string $what, array $extra = array() ): array {
		$code = wp_generate_password( 32, false );
		set_transient( self::CODE, $code, 5 * MINUTE_IN_SECONDS );
		$server   = defined( 'POLYGON_UA_SERVER' ) ? POLYGON_UA_SERVER : self::SERVER;
		$response = wp_remote_post(
			'apply' === $what ? preg_replace( '#/check$#', '/apply', $server ) : $server,
			array(
				'timeout' => 60,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode(
					array_merge(
						$extra,
						array(
							'site' => home_url( '/' ),
							'feed' => Polygon_UA_Feed::address(),
							'code' => $code,
						)
					)
				),
			)
		);
		delete_transient( self::CODE );
		if ( is_wp_error( $response ) ) {
			return array( 0, null );
		}
		return array( (int) wp_remote_retrieve_response_code( $response ), json_decode( wp_remote_retrieve_body( $response ), true ) );
	}

	/**
	 * Питає POLYGON і повертає перевірену відповідь.
	 *
	 * @return array
	 */
	private static function ask(): array {
		list( $status, $data ) = self::send( 'check' );
		$out                   = array(
			'time'  => time(),
			'state' => 'no_server',
		);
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
		$out['applied']    = isset( $data['applied'] ) && true === $data['applied'];
		// Що редакція POLYGON вирішила щодо останньої заявки з цього сайту.
		$out['application'] = array();
		$app                = isset( $data['application'] ) && is_array( $data['application'] ) ? $data['application'] : array();
		if ( isset( $app['stage'] ) && in_array( $app['stage'], array( 'new', 'review', 'joined', 'refused' ), true ) ) {
			$out['application'] = array(
				'stage'  => $app['stage'],
				'sent'   => isset( $app['sent_at'] ) && is_string( $app['sent_at'] ) ? (int) strtotime( $app['sent_at'] ) : 0,
				'staged' => isset( $app['stage_at'] ) && is_string( $app['stage_at'] ) ? (int) strtotime( $app['stage_at'] ) : 0,
				'reason' => 'refused' === $app['stage'] ? self::text( $app['reason'] ?? '', 400 ) : '',
			);
		}
		$out['our_feed'] = isset( $data['our_feed'] ) && is_string( $data['our_feed'] ) ? esc_url_raw( $data['our_feed'], array( 'http', 'https' ) ) : '';
		$out['verdict']  = isset( $data['verdict'] ) && in_array( $data['verdict'], array( 'ok', 'fix', 'no' ), true ) ? $data['verdict'] : '';
		$out['points']   = array();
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
		return '<a href="' . esc_url( self::HELP ) . '" target="_blank" rel="noopener">' . esc_html__( 'Підтримку для партнерів', 'rss-for-polygon-ua' ) . '</a>';
	}

	/**
	 * Малює вміст блоку «Зв'язок із POLYGON».
	 *
	 * @param array|null $r Остання відповідь; порожньо — ще не перевіряли.
	 */
	public static function card( $r = null ) {
		$r     = null === $r ? get_option( self::RESULT ) : $r;
		$again = __( 'Перевірити ще раз', 'rss-for-polygon-ua' );
		if ( ! is_array( $r ) || empty( $r['state'] ) ) {
			self::line( 'ask', __( 'Зв’язок ще не перевіряли', 'rss-for-polygon-ua' ), esc_html__( 'Натисніть кнопку, і POLYGON спробує відкрити вашу стрічку.', 'rss-for-polygon-ua' ) );
			echo '<p><button type="button" class="button button-primary" id="polygon-ua-check">' . esc_html__( 'Перевірити зв’язок', 'rss-for-polygon-ua' ) . '</button></p>';
			echo '<p class="description">' . esc_html__( 'Плагін надішле нам лише адресу сайту та адресу стрічки. Дані читачів не передаються.', 'rss-for-polygon-ua' ) . '</p>';
			return;
		}
		$fits = array(
			'ok'  => __( 'Стрічка плагіна нам підходить.', 'rss-for-polygon-ua' ),
			'fix' => __( 'Стрічка плагіна нам підходить, але дещо варто виправити.', 'rss-for-polygon-ua' ),
			'no'  => __( 'Стрічка плагіна нам поки не підходить. Чому — нижче.', 'rss-for-polygon-ua' ),
			''    => '',
		);
		$fit  = esc_html( $fits[ $r['verdict'] ?? '' ] );
		switch ( $r['state'] ) {
			case 'collecting':
				/* translators: %s: коли, наприклад «сьогодні о 12:43». */
				self::line( 'ok', __( 'POLYGON бачить стрічку', 'rss-for-polygon-ua' ), esc_html( empty( $r['polled'] ) ? __( 'Скоро забере її вперше.', 'rss-for-polygon-ua' ) : sprintf( __( 'Останній раз забирав її %s.', 'rss-for-polygon-ua' ), Polygon_UA_Settings::when( (int) $r['polled'] ) ) ) );
				if ( ! empty( $r['feed_error'] ) ) {
					self::line( 'warn', __( 'Останнього разу стрічка нам не відкрилася', 'rss-for-polygon-ua' ), esc_html__( 'Якщо це повториться, перевірте, чи захист сайту не блокує PolygonBot.', 'rss-for-polygon-ua' ) );
				}
				break;
			case 'other_feed':
				$other = empty( $r['our_feed'] ) ? '' : '<code>' . esc_html( $r['our_feed'] ) . '</code><br />';
				/* translators: %s: посилання «Підтримку для партнерів». */
				self::line( 'warn', __( 'POLYGON бере ваші новини з іншої стрічки', 'rss-for-polygon-ua' ), $other . $fit . ' ' . sprintf( esc_html__( 'Щоб ми перейшли на неї, напишіть у %s.', 'rss-for-polygon-ua' ), self::help() ) );
				break;
			case 'paused':
				/* translators: %s: посилання «Підтримку для партнерів». */
				self::line( 'warn', __( 'Видання є в POLYGON, але зараз ми не беремо його новини', 'rss-for-polygon-ua' ), sprintf( esc_html__( 'Щоб дізнатися чому, напишіть у %s.', 'rss-for-polygon-ua' ), self::help() ) );
				break;
			case 'unknown':
				$fits_us = 'no' !== ( $r['verdict'] ?? '' );
				$app     = isset( $r['application'] ) && is_array( $r['application'] ) ? $r['application'] : array();
				$stage   = $app['stage'] ?? '';
				$sent    = empty( $app['sent'] ) ? '' : Polygon_UA_Settings::when( (int) $app['sent'] );
				$refused = 'refused' === $stage;
				if ( $refused ) {
					$why = '' === ( $app['reason'] ?? '' ) ? '' : esc_html__( 'Причина:', 'rss-for-polygon-ua' ) . ' ' . esc_html( $app['reason'] ) . '<br />';
					/* translators: %s: коли, наприклад «вчора о 12:43». */
					$title = empty( $app['staged'] ) ? __( 'Заявку розглянули. Поки не підключаємо', 'rss-for-polygon-ua' ) : sprintf( __( 'Заявку розглянули %s. Поки не підключаємо', 'rss-for-polygon-ua' ), Polygon_UA_Settings::when( (int) $app['staged'] ) );
					self::line( 'warn', $title, $why . ( $fits_us ? esc_html__( 'Коли виправите, подайте заявку ще раз.', 'rss-for-polygon-ua' ) : esc_html__( 'Коли виправите це і зауваги до стрічки нижче, перевірте ще раз, і тут з’явиться кнопка заявки.', 'rss-for-polygon-ua' ) ) );
					$form = $fits_us;
				} elseif ( 'review' === $stage ) {
					/* translators: %s: коли, наприклад «вчора о 12:43». */
					self::line( 'ok', __( 'Заявку розглядає редакція POLYGON', 'rss-for-polygon-ua' ), ( '' === $sent ? '' : esc_html( sprintf( __( 'Ви подали її %s.', 'rss-for-polygon-ua' ), $sent ) ) . ' ' ) . esc_html__( 'Рішення з’явиться тут. Писати нам окремо не потрібно.', 'rss-for-polygon-ua' ) );
				} elseif ( 'new' === $stage ) {
					/* translators: %s: коли, наприклад «вчора о 12:43». */
					self::line( 'ok', __( 'Заявку подано, вона чекає розгляду', 'rss-for-polygon-ua' ), ( '' === $sent ? '' : esc_html( sprintf( __( 'Ви подали її %s.', 'rss-for-polygon-ua' ), $sent ) ) . ' ' ) . esc_html__( 'Рішення редакції POLYGON з’явиться тут. Писати нам окремо не потрібно.', 'rss-for-polygon-ua' ) );
				} elseif ( ! empty( $r['applied'] ) ) {
					self::line( 'ok', __( 'Заявку на підключення надіслано', 'rss-for-polygon-ua' ), esc_html__( 'Редакція POLYGON розгляне її і відповість на пошту, яку ви вказали. Коли видання підключать, тут з’явиться «POLYGON бачить стрічку».', 'rss-for-polygon-ua' ) );
				} elseif ( $fits_us ) {
					self::line( 'ok', __( 'Стрічка відкривається, але видання ще немає в POLYGON', 'rss-for-polygon-ua' ), $fit . ' ' . esc_html__( 'Подайте заявку: це коротка форма. Чи показувати видання, вирішує редакція POLYGON.', 'rss-for-polygon-ua' ) );
					$form = true;
				} else {
					self::line( 'warn', __( 'Стрічка відкривається, але видання ще немає в POLYGON', 'rss-for-polygon-ua' ), $fit . ' ' . esc_html__( 'Виправте це, перевірте ще раз, і тут з’явиться кнопка заявки.', 'rss-for-polygon-ua' ) );
				}
				break;
			case 'unreachable':
				self::line( 'bad', __( 'POLYGON не може відкрити стрічку', 'rss-for-polygon-ua' ), esc_html( $r['reason'] ?? '' ) );
				break;
			case 'unverified':
				self::line( 'bad', __( 'Не вдалося підтвердити, що запит надіслав цей сайт', 'rss-for-polygon-ua' ), esc_html( $r['reason'] ?? '' ) );
				break;
			case 'refused':
				self::line( 'bad', __( 'Перевірити не вдалося', 'rss-for-polygon-ua' ), esc_html( $r['reason'] ?? '' ) );
				break;
			default:
				/* translators: %s: посилання «Підтримку для партнерів». */
				self::line( 'bad', __( 'Не вдалося зв’язатися з POLYGON', 'rss-for-polygon-ua' ), sprintf( esc_html__( 'Можливо, хостинг не дозволяє сайту звертатися до інших сайтів або polygon.ua зараз не відповідає. Спробуйте пізніше. Якщо не допоможе, напишіть у %s.', 'rss-for-polygon-ua' ), self::help() ) );
		}
		foreach ( isset( $r['points'] ) && is_array( $r['points'] ) ? $r['points'] : array() as $point ) {
			self::line( $point['state'], $point['title'], esc_html( $point['text'] ) );
		}
		if ( ! empty( $r['no_photo'] ) && is_array( $r['no_photo'] ) ) {
			$links = array();
			foreach ( $r['no_photo'] as $article ) {
				$links[] = '<a href="' . esc_url( $article['url'] ) . '" target="_blank" rel="noopener">' . esc_html( '' !== $article['title'] ? $article['title'] : $article['url'] ) . '</a>';
			}
			self::line( 'warn', __( 'Статті без головного фото', 'rss-for-polygon-ua' ), implode( '<br />', $links ) );
		}
		if ( ! empty( $form ) ) {
			self::form();
		}
		echo '<p><button type="button" class="button" id="polygon-ua-check">' . esc_html( $again ) . '</button> <span class="description">';
		/* translators: %s: коли, наприклад «сьогодні о 12:43». */
		echo esc_html( sprintf( __( 'Перевірено %s.', 'rss-for-polygon-ua' ), Polygon_UA_Settings::when( (int) $r['time'] ) ) ) . '</span></p>';
	}

	/**
	 * Форма заявки на підключення. Спершу видно лише кнопку «Подати заявку».
	 */
	private static function form() {
		$user   = wp_get_current_user();
		$saved  = get_option( self::FORM );
		$saved  = is_array( $saved ) ? $saved : array();
		$was    = static function ( $field, $otherwise ) use ( $saved ) {
			return isset( $saved[ $field ] ) && is_string( $saved[ $field ] ) && '' !== $saved[ $field ] ? $saved[ $field ] : $otherwise;
		};
		$fields = array(
			'outlet'    => array( __( 'Назва видання', 'rss-for-polygon-ua' ), $was( 'outlet', get_bloginfo( 'name' ) ), 200, 'text', '' ),
			'publisher' => array( __( 'Видавець', 'rss-for-polygon-ua' ), $was( 'publisher', '' ), 300, 'text', __( 'Назва компанії та ЄДРПОУ або ім’я та прізвище, якщо видавець — приватна особа.', 'rss-for-polygon-ua' ) ),
			'contact'   => array( __( 'Контактна особа', 'rss-for-polygon-ua' ), $was( 'contact', $user->display_name ), 100, 'text', '' ),
			'email'     => array( __( 'Пошта для відповіді', 'rss-for-polygon-ua' ), $was( 'email', $user->user_email ), 200, 'email', '' ),
			'phone'     => array( __( 'Телефон (необов’язково)', 'rss-for-polygon-ua' ), $was( 'phone', '' ), 50, 'tel', '' ),
		);
		echo '<p><button type="button" class="button button-primary" id="polygon-ua-apply-open">' . esc_html__( 'Подати заявку', 'rss-for-polygon-ua' ) . '</button></p>';
		echo '<div id="polygon-ua-apply" hidden>';
		foreach ( $fields as $name => $field ) {
			echo '<p><label for="polygon-ua-' . esc_attr( $name ) . '">' . esc_html( $field[0] ) . '</label><br />';
			echo '<input type="' . esc_attr( $field[3] ) . '" class="regular-text" id="polygon-ua-' . esc_attr( $name ) . '" data-field="' . esc_attr( $name ) . '" maxlength="' . esc_attr( $field[2] ) . '" value="' . esc_attr( $field[1] ) . '" />';
			if ( '' !== $field[4] ) {
				echo '<br /><span class="description">' . esc_html( $field[4] ) . '</span>';
			}
			echo '</p>';
		}
		echo '<p><label><input type="checkbox" data-field="agree" /> ';
		$rules = '<a href="' . esc_url( self::RULES ) . '" target="_blank" rel="noopener">' . esc_html__( 'правила для видань', 'rss-for-polygon-ua' ) . '</a>';
		/* translators: %s: посилання «правила для видань». */
		$agree = sprintf( esc_html__( 'Приймаю %s POLYGON.', 'rss-for-polygon-ua' ), $rules );
		echo wp_kses(
			$agree,
			array(
				'a' => array(
					'href'   => array(),
					'target' => array(),
					'rel'    => array(),
				),
			)
		);
		echo '</label></p>';
		echo '<p class="description">' . esc_html__( 'Разом із цими полями плагін надішле нам адресу сайту та адресу стрічки. Більше нічого.', 'rss-for-polygon-ua' ) . '</p>';
		echo '<p><button type="button" class="button button-primary" id="polygon-ua-apply-send">' . esc_html__( 'Надіслати заявку', 'rss-for-polygon-ua' ) . '</button> <span class="polygon-ua-apply-error" role="alert"></span></p>';
		echo '</div>';
	}
}
