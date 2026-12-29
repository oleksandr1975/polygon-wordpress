<?php
/**
 * Екран «Налаштування → POLYGON.UA».
 *
 * @package PolygonUA
 */

defined( 'ABSPATH' ) || exit;

/**
 * Налаштування плагіна: які рубрики передавати й аватарка видання.
 */
class Polygon_UA_Settings {

	const OPTION = 'polygon_ua_settings';
	const PLAIN  = 'polygon_ua_plain'; // 1 — адреса polygon.xml на цьому сервері не відкривається, даємо запасну.
	const PAGE   = 'polygon-ua';
	const HELP   = Polygon_UA_Link::HELP;

	/**
	 * Підключає екран до WordPress.
	 */
	public static function start() {
		foreach ( array( self::OPTION, self::PLAIN ) as $option ) {
			add_action( 'add_option_' . $option, array( 'Polygon_UA_Feed', 'forget' ), 10, 0 );
			add_action( 'update_option_' . $option, array( 'Polygon_UA_Feed', 'forget' ), 10, 0 );
		}
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_ajax_polygon_ua_address', array( __CLASS__, 'ajax_address' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( POLYGON_UA_FILE ), array( __CLASS__, 'plugin_link' ) );
	}

	/**
	 * Збережені налаштування.
	 *
	 * @return array{skip_cats:int[],avatar:int}
	 */
	public static function get(): array {
		return self::clean( get_option( self::OPTION, array() ) );
	}

	/**
	 * Приводить налаштування до єдиного вигляду.
	 *
	 * @param mixed $value Те, що лежить у базі.
	 * @return array{skip_cats:int[],avatar:int}
	 */
	private static function clean( $value ): array {
		$value = is_array( $value ) ? $value : array();
		$cats  = isset( $value['skip_cats'] ) && is_array( $value['skip_cats'] ) ? $value['skip_cats'] : array();
		$cats  = array_values( array_unique( array_filter( array_map( 'absint', $cats ) ) ) );
		sort( $cats );
		$avatar = isset( $value['avatar'] ) ? absint( $value['avatar'] ) : 0;
		if ( $avatar && ! wp_attachment_is_image( $avatar ) ) {
			$avatar = 0; // Аватаркою може бути лише картинка з медіафайлів цього сайту.
		}
		return array(
			'skip_cats' => $cats,
			'avatar'    => $avatar,
		);
	}

	/**
	 * Перевіряє те, що прийшло з форми. Жодного тексту з форми не зберігаємо: тільки номери рубрик і картинки.
	 *
	 * @param mixed $input Дані форми або вже готові налаштування.
	 * @return array
	 */
	public static function sanitize( $input ): array {
		if ( ! is_array( $input ) || ! isset( $input['shown'] ) ) {
			return self::clean( $input ); // WordPress інколи викликає перевірку вдруге, уже для готових налаштувань.
		}
		$shown = array_map( 'absint', (array) $input['shown'] );
		$on    = isset( $input['cats'] ) ? array_map( 'absint', (array) $input['cats'] ) : array();
		// Рубрики, яких на екрані не було, лишаються як були.
		$skip = array_merge( array_diff( self::get()['skip_cats'], $shown ), array_diff( $shown, $on ) );
		return self::clean(
			array(
				'skip_cats' => $skip,
				'avatar'    => isset( $input['avatar'] ) ? $input['avatar'] : 0,
			)
		);
	}

	/**
	 * Адреса аватарки: обрана тут, а якщо її немає — іконка сайту.
	 *
	 * @return string
	 */
	public static function avatar_url(): string {
		$id  = self::get()['avatar'];
		$url = $id ? wp_get_attachment_image_url( $id, 'full' ) : '';
		return $url ? $url : (string) get_site_icon_url( 512 );
	}

	/**
	 * Пункт меню.
	 */
	public static function menu() {
		add_options_page( 'POLYGON.UA', 'POLYGON.UA', 'manage_options', self::PAGE, array( __CLASS__, 'page' ) );
	}

	/**
	 * Реєструє налаштування.
	 */
	public static function register() {
		register_setting( 'polygon_ua', self::OPTION, array( 'sanitize_callback' => array( __CLASS__, 'sanitize' ) ) );
	}

	/**
	 * Посилання «Налаштування» у списку плагінів.
	 *
	 * @param string[] $links Посилання.
	 * @return string[]
	 */
	public static function plugin_link( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=' . self::PAGE ) ) . '">' . esc_html__( 'Налаштування', 'rss-for-polygon-ua' ) . '</a>' );
		return $links;
	}

	/**
	 * Стилі та скрипт лише для нашого екрана.
	 *
	 * @param string $hook Назва екрана.
	 */
	public static function assets( $hook ) {
		if ( 'settings_page_' . self::PAGE !== $hook ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_style( 'polygon-ua-admin', plugins_url( 'assets/admin.css', POLYGON_UA_FILE ), array(), POLYGON_UA_VERSION );
		wp_enqueue_script( 'polygon-ua-admin', plugins_url( 'assets/admin.js', POLYGON_UA_FILE ), array( 'jquery' ), POLYGON_UA_VERSION, true );
		wp_localize_script(
			'polygon-ua-admin',
			'polygonUa',
			array(
				'pretty'   => get_option( 'permalink_structure' ) ? home_url( '/' . Polygon_UA_Feed::FILE ) : '',
				'spare'    => home_url( '/?' . Polygon_UA_Feed::PARAM . '=1' ),
				'plain'    => (int) get_option( self::PLAIN, 0 ),
				'ajax'     => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'polygon_ua_address' ),
				'check'    => wp_create_nonce( 'polygon_ua_check' ),
				'checking' => __( 'Перевіряю… Це може тривати до хвилини.', 'rss-for-polygon-ua' ),
				'failed'   => __( 'Перевірка не завершилася. Оновіть сторінку і спробуйте ще раз.', 'rss-for-polygon-ua' ),
				'icon'     => (string) get_site_icon_url( 512 ),
				'copied'   => __( 'Скопійовано', 'rss-for-polygon-ua' ),
				'choose'   => __( 'Аватарка видання', 'rss-for-polygon-ua' ),
				'use'      => __( 'Обрати', 'rss-for-polygon-ua' ),
				'unsaved'  => __( 'Щоб аватарка змінилася, натисніть «Зберегти зміни».', 'rss-for-polygon-ua' ),
				'broken'   => __( 'Стрічка не відкривається', 'rss-for-polygon-ua' ),
				'brokenAt' => __( 'Сайт не віддає стрічку за цією адресою. Напишіть нам у підтримку для партнерів, допоможемо.', 'rss-for-polygon-ua' ),
			)
		);
	}

	/**
	 * Скрипт екрана повідомляє, яка адреса стрічки справді відкривається на цьому сервері.
	 */
	public static function ajax_address() {
		check_ajax_referer( 'polygon_ua_address', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		update_option( self::PLAIN, empty( $_POST['plain'] ) ? 0 : 1 );
		wp_send_json_success( array( 'address' => Polygon_UA_Feed::address() ) );
	}

	/**
	 * Слово після числа: 1 стаття, 2 статті, 5 статей.
	 *
	 * @param int      $n     Число.
	 * @param string[] $forms Три форми.
	 * @return string
	 */
	private static function plural( int $n, array $forms ): string {
		$a = $n % 10;
		$b = $n % 100;
		if ( 1 === $a && 11 !== $b ) {
			return $forms[0];
		}
		return ( $a >= 2 && $a <= 4 && ( $b < 12 || $b > 14 ) ) ? $forms[1] : $forms[2];
	}

	/**
	 * Коли вийшла стаття, словами: «сьогодні о 12:41».
	 *
	 * @param int $time Час за Гринвічем.
	 * @return string
	 */
	public static function when( int $time ): string {
		$gmt = gmdate( 'Y-m-d H:i:s', $time );
		$day = get_date_from_gmt( $gmt, 'Y-m-d' );
		if ( current_time( 'Y-m-d' ) === $day ) {
			/* translators: %s: час, наприклад 12:41. */
			return sprintf( __( 'сьогодні о %s', 'rss-for-polygon-ua' ), get_date_from_gmt( $gmt, 'H:i' ) );
		}
		return get_date_from_gmt( $gmt, 'd.m.Y' );
	}

	/**
	 * Малює екран.
	 */
	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$options = self::get();
		$summary = Polygon_UA_Feed::summary();
		$address = Polygon_UA_Feed::address();
		$avatar  = self::avatar_url();
		$name    = get_bloginfo( 'name' );
		$cats    = get_categories( array( 'hide_empty' => false ) );
		$meta    = $options['avatar'] ? wp_get_attachment_metadata( $options['avatar'] ) : array();
		$square  = empty( $meta['width'] ) || empty( $meta['height'] ) || abs( $meta['width'] - $meta['height'] ) <= 0.05 * max( $meta['width'], $meta['height'] );
		?>
		<div class="wrap polygon-ua">
			<h1><svg xmlns="http://www.w3.org/2000/svg" viewBox="-49 -49 98 98" aria-hidden="true"><path fill="#ff730a" d="M4-45.4Q4-46.7 5.3-46.5C17-45.5 25-37.4 31.2-31.2C37.4-25 45.5-17 46.5-5.3Q46.7-4 45.4-4H28C15-4 4-15 4-28Z"/><path d="M-4 -45.4Q-4 -46.7 -5.3 -46.5C-17 -45.5 -25 -37.4 -31.2 -31.2C-37.4 -25 -45.5 -17 -46.5 -5.3Q-46.7 -4 -45.4 -4H-28C-15 -4 -4 -15 -4 -28ZM-4 45.4Q-4 46.7 -5.3 46.5C-17 45.5 -25 37.4 -31.2 31.2C-37.4 25 -45.5 17 -46.5 5.3Q-46.7 4 -45.4 4H-28C-15 4 -4 15 -4 28ZM4 45.4Q4 46.7 5.3 46.5C17 45.5 25 37.4 31.2 31.2C37.4 25 45.5 17 46.5 5.3Q46.7 4 45.4 4H28C15 4 4 15 4 28Z"/></svg> <?php esc_html_e( 'POLYGON.UA — стрічка новин', 'rss-for-polygon-ua' ); ?></h1>
			<p><?php esc_html_e( 'Плагін передає ваші новини до агрегатора POLYGON. Читати статтю людина переходить на ваш сайт.', 'rss-for-polygon-ua' ); ?></p>
			<?php settings_errors(); ?>

			<div class="polygon-ua-card">
				<h2><?php esc_html_e( 'Ваша стрічка', 'rss-for-polygon-ua' ); ?></h2>
				<div class="polygon-ua-state" id="polygon-ua-state">
					<?php if ( $summary['count'] ) : ?>
						<span class="dashicons dashicons-yes-alt polygon-ua-ok"></span>
						<div><strong><?php esc_html_e( 'Стрічка працює', 'rss-for-polygon-ua' ); ?></strong><br />
						<?php
						if ( 1 === $summary['count'] ) {
							/* translators: %s: коли вийшла стаття. */
							echo esc_html( sprintf( __( 'У ній 1 стаття. Вона вийшла %s.', 'rss-for-polygon-ua' ), self::when( $summary['newest'] ) ) );
						} else {
							/* translators: 1: число, 2: «останні статті» в потрібній формі, 3: коли вийшла найновіша. */
							echo esc_html( sprintf( __( 'У ній %1$d %2$s. Найновіша вийшла %3$s.', 'rss-for-polygon-ua' ), $summary['count'], self::plural( $summary['count'], array( 'остання стаття', 'останні статті', 'останніх статей' ) ), self::when( $summary['newest'] ) ) );
						}
						?>
						</div>
					<?php else : ?>
						<span class="dashicons dashicons-warning polygon-ua-warn"></span>
						<div><strong><?php esc_html_e( 'У стрічці ще немає статей', 'rss-for-polygon-ua' ); ?></strong><br />
						<?php esc_html_e( 'Опублікуйте статтю або перевірте нижче, чи не знято позначки з усіх рубрик.', 'rss-for-polygon-ua' ); ?></div>
					<?php endif; ?>
				</div>
				<div class="polygon-ua-url">
					<input type="text" readonly class="code" id="polygon-ua-address" value="<?php echo esc_attr( $address ); ?>" onfocus="this.select()" />
					<button type="button" class="button" id="polygon-ua-copy"><?php esc_html_e( 'Копіювати', 'rss-for-polygon-ua' ); ?></button>
					<a class="button" id="polygon-ua-open" href="<?php echo esc_url( $address ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Відкрити', 'rss-for-polygon-ua' ); ?></a>
				</div>
				<p class="description"><?php esc_html_e( 'Нові статті та виправлення потрапляють сюди самі.', 'rss-for-polygon-ua' ); ?></p>
			</div>

			<div class="polygon-ua-card">
				<h2><?php esc_html_e( 'Зв’язок із POLYGON', 'rss-for-polygon-ua' ); ?></h2>
				<div id="polygon-ua-link"><?php Polygon_UA_Link::card(); ?></div>
			</div>

			<form method="post" action="options.php">
				<?php settings_fields( 'polygon_ua' ); ?>

				<div class="polygon-ua-card">
					<h2><?php esc_html_e( 'Аватарка видання', 'rss-for-polygon-ua' ); ?></h2>
					<p><?php esc_html_e( 'Так її побачать читачі POLYGON.', 'rss-for-polygon-ua' ); ?></p>
					<div class="polygon-ua-avatar">
						<span class="polygon-ua-big" id="polygon-ua-big"><?php echo $avatar ? '<img src="' . esc_url( $avatar ) . '" alt="" />' : esc_html( mb_strtoupper( mb_substr( $name, 0, 1 ) ) ); ?></span>
						<div>
							<input type="hidden" name="<?php echo esc_attr( self::OPTION ); ?>[avatar]" id="polygon-ua-avatar" value="<?php echo esc_attr( (string) $options['avatar'] ); ?>" />
							<button type="button" class="button" id="polygon-ua-choose"><?php esc_html_e( 'Обрати зображення', 'rss-for-polygon-ua' ); ?></button>
							<button type="button" class="button-link polygon-ua-remove" id="polygon-ua-remove" <?php echo $options['avatar'] ? '' : 'hidden'; ?>><?php esc_html_e( 'Прибрати', 'rss-for-polygon-ua' ); ?></button>
							<p class="description" id="polygon-ua-avatar-note">
							<?php
							if ( $options['avatar'] ) {
								echo esc_html( $square ? __( 'Підійде квадратна картинка, краще від 512 × 512. Кути ми трохи заокруглимо.', 'rss-for-polygon-ua' ) : __( 'Ця картинка не квадратна, тому краї обріжуться. Краще взяти квадратну, від 512 × 512.', 'rss-for-polygon-ua' ) );
							} elseif ( $avatar ) {
								esc_html_e( 'Зараз це іконка вашого сайту. Підійде квадратна картинка, краще від 512 × 512. Кути ми трохи заокруглимо.', 'rss-for-polygon-ua' );
							} else {
								esc_html_e( 'Аватарки ще немає. Підійде квадратна картинка, краще від 512 × 512. Кути ми трохи заокруглимо.', 'rss-for-polygon-ua' );
							}
							?>
							</p>
							<p class="polygon-ua-sample"><span class="polygon-ua-small" id="polygon-ua-small"><?php echo $avatar ? '<img src="' . esc_url( $avatar ) . '" alt="" />' : esc_html( mb_strtoupper( mb_substr( $name, 0, 1 ) ) ); ?></span> <strong><?php echo esc_html( $name ); ?></strong> <span class="polygon-ua-time"><?php echo esc_html( current_time( 'H:i' ) ); ?></span></p>
						</div>
					</div>
				</div>

				<div class="polygon-ua-card">
					<h2><?php esc_html_e( 'Які рубрики передавати', 'rss-for-polygon-ua' ); ?></h2>
					<p><?php esc_html_e( 'Зніміть позначку там, де не новини: реклама, гороскопи, привітання.', 'rss-for-polygon-ua' ); ?></p>
					<div class="polygon-ua-cats">
						<?php foreach ( $cats as $cat ) : ?>
							<label><input type="hidden" name="<?php echo esc_attr( self::OPTION ); ?>[shown][]" value="<?php echo esc_attr( (string) $cat->term_id ); ?>" /><input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[cats][]" value="<?php echo esc_attr( (string) $cat->term_id ); ?>" <?php checked( ! in_array( (int) $cat->term_id, $options['skip_cats'], true ) ); ?> /> <?php echo esc_html( $cat->name ); ?></label>
						<?php endforeach; ?>
					</div>
					<p class="description"><?php esc_html_e( 'Нові рубрики передаються самі, поки ви не знімете позначку. Якщо стаття стоїть у кількох рубриках і хоч з однієї позначку знято, вона не передається.', 'rss-for-polygon-ua' ); ?></p>
				</div>

				<?php submit_button( __( 'Зберегти зміни', 'rss-for-polygon-ua' ) ); ?>
			</form>
			<p class="description"><?php esc_html_e( 'Чи показувати видання, вирішує редакція POLYGON. Питання:', 'rss-for-polygon-ua' ); ?> <a href="<?php echo esc_url( self::HELP ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Підтримка для партнерів', 'rss-for-polygon-ua' ); ?></a></p>
		</div>
		<?php
	}
}
