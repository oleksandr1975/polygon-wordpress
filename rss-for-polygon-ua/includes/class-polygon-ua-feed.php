<?php
/**
 * Стрічка для POLYGON.
 *
 * @package PolygonUA
 */

defined( 'ABSPATH' ) || exit;

/**
 * Відповідає за адресу стрічки, її вміст і готову копію.
 */
class Polygon_UA_Feed {

	const FILE  = 'polygon.xml';
	const PARAM = 'polygon_feed'; // Запасна адреса: /?polygon_feed=1. Працює, навіть якщо на сайті вимкнені гарні посилання.
	const CACHE = 'polygon_ua_feed';
	const LIMIT = 50;

	/**
	 * Підключає плагін до WordPress.
	 */
	public static function start() {
		if ( self::is_request() ) {
			ob_start(); // Порожні рядки, які друкують тема чи інші плагіни, не мають потрапити в початок стрічки.
		}
		// Без правил перенаправлення WordPress: їх треба оновлювати, і саме тому стрічка в подібних плагінах давала 404.
		add_action( 'parse_request', array( __CLASS__, 'maybe_send' ), 0 );
		add_action( 'wp_head', array( __CLASS__, 'head_link' ), 1 );

		foreach ( array( 'save_post', 'deleted_post', 'trashed_post', 'transition_post_status', 'set_object_terms', 'edited_term', 'added_post_meta', 'updated_post_meta', 'deleted_post_meta', 'update_option_blogname', 'update_option_blogdescription', 'update_option_site_icon', 'update_option_home', 'update_option_permalink_structure', 'switch_theme', 'activated_plugin', 'deactivated_plugin' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'forget' ), 10, 0 );
		}
		register_activation_hook( POLYGON_UA_FILE, array( __CLASS__, 'forget' ) );
		register_deactivation_hook( POLYGON_UA_FILE, array( __CLASS__, 'forget' ) );
	}

	/**
	 * Адреса стрічки.
	 *
	 * @return string
	 */
	public static function address(): string {
		$pretty = get_option( 'permalink_structure' ) && ! get_option( Polygon_UA_Settings::PLAIN );
		return $pretty ? home_url( '/' . self::FILE ) : home_url( '/?' . self::PARAM . '=1' );
	}

	/**
	 * Чи просять зараз стрічку.
	 *
	 * @return bool
	 */
	private static function is_request(): bool {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput -- лише порівнюємо, нічого не зберігаємо й не показуємо.
		if ( isset( $_GET[ self::PARAM ] ) ) {
			return true;
		}
		$path = isset( $_SERVER['REQUEST_URI'] ) ? wp_parse_url( 'http://x' . wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH ) : '';
		// phpcs:enable
		$home = rtrim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
		return $home . '/' . self::FILE === $path;
	}

	/**
	 * Віддає стрічку, якщо просять саме її.
	 */
	public static function maybe_send() {
		if ( ! self::is_request() ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput -- значення лише порівнюємо з власним кодом.
		$code = isset( $_GET[ self::PARAM ] ) ? wp_unslash( $_GET[ self::PARAM ] ) : '';
		if ( Polygon_UA_Link::is_code( $code ) ) {
			Polygon_UA_Link::answer( $code ); // POLYGON «передзвонює» під час перевірки зв'язку.
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- загальна стала плагінів кешу: вони не мають віддавати стару стрічку.
		}
		$feed = self::get();
		while ( ob_get_level() && ob_end_clean() ) {
			continue;
		}
		$xml = $feed['xml'];
		if ( headers_sent() ) {
			// Хтось уже надрукував порожній рядок. Без першого рядка <?xml …> така стрічка лишається правильною.
			$xml = preg_replace( '/^<\?xml[^>]*\?>\s*/', '', $xml );
		} else {
			$etag = '"' . $feed['etag'] . '"';
			header( 'Content-Type: application/rss+xml; charset=UTF-8' );
			header( 'Cache-Control: no-cache, must-revalidate' );
			header( 'X-Robots-Tag: noindex' );
			header( 'ETag: ' . $etag );
			header( 'Last-Modified: ' . gmdate( 'D, d M Y H:i:s', $feed['modified'] ) . ' GMT' );
			$known = isset( $_SERVER['HTTP_IF_NONE_MATCH'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_IF_NONE_MATCH'] ) ) : '';
			if ( false !== strpos( $known, $feed['etag'] ) ) {
				status_header( 304 );
				exit;
			}
			status_header( 200 );
		}
		echo $xml; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- це готовий XML, усе в ньому екрановано під час складання.
		exit;
	}

	/**
	 * Посилання на стрічку в коді сторінок, щоб її можна було знайти за адресою сайту. Читачі його не бачать.
	 */
	public static function head_link() {
		printf( '<link rel="alternate" type="application/rss+xml" title="POLYGON.UA" href="%s" />' . "\n", esc_url( self::address() ) );
	}

	/**
	 * Забуває готову копію: вийшла нова стаття або щось виправили.
	 */
	public static function forget() {
		delete_transient( self::CACHE );
	}

	/**
	 * Стрічка: готова копія або нова.
	 *
	 * @return array{xml:string,etag:string,modified:int}
	 */
	public static function get(): array {
		$feed = get_transient( self::CACHE );
		if ( is_array( $feed ) && isset( $feed['xml'], $feed['etag'], $feed['modified'], $feed['version'] ) && POLYGON_UA_VERSION === $feed['version'] ) {
			return $feed;
		}
		$feed = self::build();
		set_transient( self::CACHE, $feed, 10 * MINUTE_IN_SECONDS );
		return $feed;
	}

	/**
	 * Останні статті. Скільки їм днів, неважливо: стрічка не буває порожньою, якщо на сайті є хоч одна.
	 *
	 * @return WP_Post[]
	 */
	private static function posts(): array {
		$args = array(
			'post_type'           => 'post',
			'post_status'         => 'publish',
			'has_password'        => false,
			'posts_per_page'      => self::LIMIT,
			'orderby'             => 'date',
			'order'               => 'DESC',
			'ignore_sticky_posts' => true,
			'no_found_rows'       => true,
			// Статті з позначкою «Не передавати в POLYGON».
			'meta_query'          => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- лише 50 статей, і готова копія зберігається.
				array(
					'key'     => Polygon_UA_Post::META,
					'compare' => 'NOT EXISTS',
				),
			),
		);
		// Рубрики, з яких у налаштуваннях зняли позначку.
		$skip = Polygon_UA_Settings::get()['skip_cats'];
		if ( $skip ) {
			$args['category__not_in'] = $skip;
		}

		// Сайт кількома мовами: беремо лише українську. Polylang.
		if ( function_exists( 'pll_languages_list' ) ) {
			$slugs   = pll_languages_list( array( 'fields' => 'slug' ) );
			$locales = pll_languages_list( array( 'fields' => 'locale' ) );
			foreach ( (array) $locales as $i => $locale ) {
				if ( 'uk' === strtolower( substr( $locale, 0, 2 ) ) && isset( $slugs[ $i ] ) ) {
					$args['lang'] = $slugs[ $i ];
				}
			}
		}
		// WPML.
		$wpml = defined( 'ICL_SITEPRESS_VERSION' );
		if ( $wpml ) {
			$current = apply_filters( 'wpml_current_language', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- це хук плагіна WPML.
			do_action( 'wpml_switch_language', 'uk' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- це хук плагіна WPML.
		}
		$query = new WP_Query( $args );
		if ( $wpml ) {
			do_action( 'wpml_switch_language', $current ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- це хук плагіна WPML.
		}
		return $query->posts;
	}

	/**
	 * Скільки статей у стрічці і коли вийшла найновіша. Для екрана налаштувань.
	 *
	 * @return array{count:int,newest:int}
	 */
	public static function summary(): array {
		$posts = self::posts();
		return array(
			'count'  => count( $posts ),
			'newest' => $posts ? self::time( $posts[0], 'date' ) : 0,
		);
	}

	/**
	 * Складає стрічку.
	 *
	 * @return array{xml:string,etag:string,modified:int,version:string}
	 */
	private static function build(): array {
		$items    = '';
		$modified = 0;
		foreach ( self::posts() as $post ) {
			$items   .= self::item( $post );
			$modified = max( $modified, self::time( $post, 'modified' ) );
		}
		$icon = Polygon_UA_Settings::avatar_url();
		$name = Polygon_UA_Text::line( get_bloginfo( 'name' ) );

		$xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
			. '<rss version="2.0" xmlns:content="http://purl.org/rss/1.0/modules/content/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:atom="http://www.w3.org/2005/Atom">' . "\n<channel>\n"
			. self::tag( 'title', $name )
			. self::tag( 'link', home_url( '/' ) )
			. self::tag( 'description', Polygon_UA_Text::line( get_bloginfo( 'description' ) ) )
			. self::tag( 'language', 'uk' )
			. '<atom:link href="' . self::esc( self::address() ) . '" rel="self" type="application/rss+xml"/>' . "\n"
			. ( $modified ? self::tag( 'lastBuildDate', self::rfc( $modified ) ) : '' )
			. self::tag( 'generator', 'POLYGON.UA WordPress ' . POLYGON_UA_VERSION )
			. ( $icon ? "<image>\n" . self::tag( 'url', $icon ) . self::tag( 'title', $name ) . self::tag( 'link', home_url( '/' ) ) . "</image>\n" : '' )
			. $items . "</channel>\n</rss>\n";

		return array(
			'xml'      => $xml,
			'etag'     => md5( $xml ),
			'modified' => $modified,
			'version'  => POLYGON_UA_VERSION,
		);
	}

	/**
	 * Одна стаття.
	 *
	 * @param WP_Post $post Стаття.
	 * @return string
	 */
	private static function item( WP_Post $post ): string {
		$title = Polygon_UA_Text::line( $post->post_title );
		if ( '' === $title ) {
			return '';
		}
		$html = Polygon_UA_Text::html( $post );
		$lead = Polygon_UA_Text::lead( $post, $html );
		$xml  = "<item>\n"
			. self::tag( 'title', $title )
			. self::tag( 'link', get_permalink( $post ) )
			. '<guid isPermaLink="false">' . self::esc( $post->guid ? $post->guid : home_url( '/?p=' . $post->ID ) ) . "</guid>\n"
			. self::tag( 'pubDate', self::rfc( self::time( $post, 'date' ) ) )
			. self::tag( 'dcterms:modified', gmdate( 'Y-m-d\TH:i:s\Z', self::time( $post, 'modified' ) ) );
		foreach ( self::categories( $post ) as $name ) {
			$xml .= self::tag( 'category', $name );
		}
		if ( '' !== $lead ) {
			$xml .= self::tag( 'description', $lead );
		}
		$xml .= self::photo( $post );
		if ( '' !== $html ) {
			$xml .= '<content:encoded><![CDATA[' . str_replace( ']]>', ']]]]><![CDATA[>', self::valid( $html ) ) . "]]></content:encoded>\n";
		}
		return $xml . "</item>\n";
	}

	/**
	 * Рубрики статті. Головну (Yoast, Rank Math) ставимо першою, «Без категорії» не передаємо.
	 *
	 * @param WP_Post $post Стаття.
	 * @return string[]
	 */
	private static function categories( WP_Post $post ): array {
		$terms = get_the_terms( $post, 'category' );
		if ( ! is_array( $terms ) ) {
			return array();
		}
		$main = (int) get_post_meta( $post->ID, '_yoast_wpseo_primary_category', true );
		$main = $main ? $main : (int) get_post_meta( $post->ID, 'rank_math_primary_category', true );
		$out  = array();
		foreach ( $terms as $term ) {
			$name = Polygon_UA_Text::line( $term->name );
			if ( 'uncategorized' === $term->slug || preg_match( '/^(?:без категорії|без рубрики|uncategorized)$/iu', $name ) ) {
				continue;
			}
			if ( $term->term_id === $main ) {
				array_unshift( $out, $name );
			} else {
				$out[] = $name;
			}
		}
		return $out;
	}

	/**
	 * Головне фото в найбільшому розмірі.
	 *
	 * @param WP_Post $post Стаття.
	 * @return string
	 */
	private static function photo( WP_Post $post ): string {
		$id  = get_post_thumbnail_id( $post );
		$src = $id ? wp_get_attachment_image_src( $id, 'full' ) : false;
		if ( ! $src || 0 !== strpos( $src[0], 'http' ) ) {
			return '';
		}
		$type = get_post_mime_type( $id );
		$file = get_attached_file( $id );
		$size = $file && file_exists( $file ) ? filesize( $file ) : 0;
		return '<enclosure url="' . self::esc( $src[0] ) . '" length="' . (int) $size . '" type="' . self::esc( $type ? $type : 'image/jpeg' ) . '"/>' . "\n";
	}

	/**
	 * Час статті за Гринвічем. Так він не зсувається, хоч би який пояс стояв на сервері.
	 *
	 * @param WP_Post $post  Стаття.
	 * @param string  $field date або modified.
	 * @return int
	 */
	private static function time( WP_Post $post, string $field ): int {
		$gmt = $post->{"post_{$field}_gmt"};
		if ( ! $gmt || '0000-00-00 00:00:00' === $gmt ) {
			$gmt = get_gmt_from_date( $post->{"post_{$field}"} );
		}
		return (int) strtotime( $gmt . ' +0000' );
	}

	/**
	 * Час у вигляді, якого вимагає RSS.
	 *
	 * @param int $time Час.
	 * @return string
	 */
	private static function rfc( int $time ): string {
		return gmdate( 'D, d M Y H:i:s', $time ) . ' +0000';
	}

	/**
	 * Тег із текстом.
	 *
	 * @param string $name  Назва.
	 * @param string $value Текст.
	 * @return string
	 */
	private static function tag( string $name, string $value ): string {
		return "<$name>" . self::esc( $value ) . "</$name>\n";
	}

	/**
	 * Екранує текст для XML.
	 *
	 * @param string $value Текст.
	 * @return string
	 */
	private static function esc( string $value ): string {
		return htmlspecialchars( self::valid( $value ), ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE, 'UTF-8' );
	}

	/**
	 * Прибирає символи, яких не може бути в XML.
	 *
	 * @param string $value Текст.
	 * @return string
	 */
	private static function valid( string $value ): string {
		$value = wp_check_invalid_utf8( $value, true );
		return (string) preg_replace( '/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $value );
	}
}
