<?php
/**
 * Чистий текст статті для стрічки.
 *
 * @package PolygonUA
 */

defined( 'ABSPATH' ) || exit;

/**
 * Готує текст статті: виконує блоки й шорткоди, прибирає все, що не є текстом статті.
 */
class Polygon_UA_Text {

	/** Теги, які прибираємо разом із вмістом. */
	const DROP = array( 'script', 'style', 'noscript', 'template', 'form', 'button', 'input', 'select', 'textarea', 'svg', 'canvas', 'object', 'embed', 'nav', 'figcaption', 'audio', 'video' );

	/** Теги, які лишаємо. Решту розгортаємо: тег зникає, текст лишається. */
	const KEEP = array( 'p', 'br', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'li', 'blockquote', 'pre', 'a', 'strong', 'b', 'em', 'i', 'u', 's', 'sub', 'sup', 'img', 'iframe', 'table', 'thead', 'tbody', 'tr', 'th', 'td', 'hr', 'div', 'figure' );

	/** Блоки, які показують не статтю, а щось інше з сайту. */
	const SKIP_BLOCKS = array( 'core/latest-posts', 'core/latest-comments', 'core/query', 'core/categories', 'core/archives', 'core/calendar', 'core/rss', 'core/search', 'core/tag-cloud', 'core/social-links', 'core/navigation', 'core/buttons', 'core/button', 'core/page-list', 'core/loginout', 'jetpack/related-posts', 'jetpack/subscriptions', 'jetpack/sharing-buttons' );

	/** Рядок-посилання на іншу новину. Після нього обов'язково двокрапка, щоб не зачепити речення самої статті. */
	const READ_ALSO = '/^\W*(?:також\s+)?(?:читайте|читай|дивіться|дивись)(?:\s+(?:також|ще|більше))?(?:\s+(?:на\s+цю|по|за)\s+тем[уіи])?\s*:/iu';

	const YOUTUBE = '~(?:youtube(?:-nocookie)?\.com/(?:embed/|shorts/|live/|v/|watch\?(?:\S*?&(?:amp;)?)?v=)|youtu\.be/)([\w-]{11})~i';

	/**
	 * HTML статті без зайвого.
	 *
	 * @param WP_Post $post Стаття.
	 * @return string
	 */
	public static function html( WP_Post $post ): string {
		return self::clean( self::render( $post ), get_permalink( $post ) );
	}

	/**
	 * Виконує блоки й шорткоди. Фільтр the_content навмисно не викликаємо: через нього інші плагіни
	 * додають у статтю кнопки «Поділитися», рекламу й добірки.
	 *
	 * @param WP_Post $post Стаття.
	 * @return string
	 */
	private static function render( WP_Post $post ): string {
		$raw = preg_replace( '/<!--(?:more.*?|nextpage|noteaser)-->/s', '', $post->post_content );
		if ( false === stripos( $raw, '<pre' ) ) {
			// Конструктори сторінок (Elementor) зберігають текст із відступами-табуляціями. Без цього з відступів виходять зайві розриви рядків.
			$raw = preg_replace( '/[ \n]*\t[ \t\n]*/', ' ', $raw );
		}

		$previous        = isset( $GLOBALS['post'] ) ? $GLOBALS['post'] : null;
		$GLOBALS['post'] = $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- блоки й шорткоди читають поточну статтю звідси, нижче повертаємо.
		setup_postdata( $post );
		add_filter( 'pre_render_block', array( __CLASS__, 'skip_block' ), 10, 2 );
		$level = ob_get_level();
		ob_start(); // Деякі шорткоди друкують замість того, щоб повернути текст. Їхній друк зламав би стрічку.
		try {
			$html = has_blocks( $raw ) ? do_blocks( $raw ) : wpautop( $raw );
			$html = do_shortcode( shortcode_unautop( $html ) );
		} catch ( Throwable $e ) {
			// Чужий блок або шорткод зламався: беремо текст без них.
			$html = wpautop( strip_shortcodes( excerpt_remove_blocks( $raw ) ) );
		}
		while ( ob_get_level() > $level ) {
			ob_end_clean();
		}
		remove_filter( 'pre_render_block', array( __CLASS__, 'skip_block' ), 10 );
		$GLOBALS['post'] = $previous; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		if ( $previous instanceof WP_Post ) {
			setup_postdata( $previous );
		}
		return self::drop_dead_shortcodes( (string) $html );
	}

	/**
	 * Порожній вміст для блоків зі списку SKIP_BLOCKS.
	 *
	 * @param string|null $result Готовий вміст.
	 * @param array       $block  Блок.
	 * @return string|null
	 */
	public static function skip_block( $result, $block ) {
		return in_array( $block['blockName'], self::SKIP_BLOCKS, true ) ? '' : $result;
	}

	/**
	 * Прибирає шорткоди, плагін яких уже видалили: [vc_row], [box color="red"]…[/box]. Текст усередині лишається,
	 * звичайні дужки «[…]» і «[сміється]» теж.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	private static function drop_dead_shortcodes( string $html ): string {
		$name = '[a-z][a-z0-9]*(?:[_-][a-z0-9]+)*';
		$html = preg_replace( "/\[($name)(?:\s[^\[\]]*)?\](?=.*?\[\/\\1\])/is", '', $html );
		return preg_replace( array( "/\[\/$name\]/i", "/\[$name(?:\s+[\w-]+=[^\[\]]*)\]/i", '/\[[a-z0-9]+_[a-z0-9_]+\]/i' ), '', $html );
	}

	/**
	 * Прибирає зайві теги й рядки.
	 *
	 * @param string $html HTML.
	 * @param string $base Адреса статті.
	 * @return string
	 */
	private static function clean( string $html, string $base ): string {
		if ( '' === trim( $html ) ) {
			return '';
		}
		$doc    = new DOMDocument();
		$errors = libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="utf-8"?><html><body><div>' . $html . '</div></body></html>', LIBXML_NONET );
		libxml_clear_errors();
		libxml_use_internal_errors( $errors );
		$body = $doc->getElementsByTagName( 'body' )->item( 0 );
		if ( ! $body ) {
			return '';
		}
		$xpath = new DOMXPath( $doc );

		self::remove( $xpath->query( '//comment() | //' . implode( ' | //', self::DROP ), $body ) );
		// Підпис під фото у старому редакторі.
		self::remove( $xpath->query( '//*[contains(concat(" ", normalize-space(@class), " "), " wp-caption-text ")]', $body ) );

		self::videos( $doc, $xpath, $body );

		foreach ( iterator_to_array( $xpath->query( '//p | //li | //h2 | //h3 | //h4 | //h5 | //h6 | //blockquote | //div[not(.//p)]', $body ) ) as $el ) {
			$text = trim( preg_replace( '/[\s\x{00A0}]+/u', ' ', $el->textContent ) );
			if ( '' !== $text && mb_strlen( $text ) <= 300 && $el->getElementsByTagName( 'a' )->length && preg_match( self::READ_ALSO, $text ) && $el->parentNode ) {
				$el->parentNode->removeChild( $el );
			}
		}

		foreach ( iterator_to_array( $body->getElementsByTagName( '*' ) ) as $el ) {
			self::tidy( $el, $base );
		}

		$out = '';
		foreach ( $body->childNodes as $node ) {
			$out .= $doc->saveHTML( $node );
		}
		$out = preg_replace( array( '~<(p|div|li|h[1-6]|figure|blockquote)>(?:\s|&nbsp;|\x{00A0}|<br>)*</\1>~u', '/\n{2,}/' ), array( '', "\n" ), $out );
		return trim( $out );
	}

	/**
	 * Адреса ролика YouTube окремим рядком стає роликом, інші голі адреси (твіти тощо) прибираємо.
	 *
	 * @param DOMDocument $doc   Документ.
	 * @param DOMXPath    $xpath Пошук.
	 * @param DOMNode     $body  Тіло.
	 */
	private static function videos( DOMDocument $doc, DOMXPath $xpath, DOMNode $body ) {
		foreach ( iterator_to_array( $xpath->query( '//p[not(*)] | //div[not(*)]', $body ) ) as $el ) {
			$url = trim( $el->textContent );
			if ( ! preg_match( '~^https?://\S+$~i', $url ) ) {
				continue;
			}
			$el->textContent = '';
			if ( preg_match( self::YOUTUBE, $url, $m ) ) {
				$frame = $doc->createElement( 'iframe' );
				$frame->setAttribute( 'src', 'https://www.youtube.com/embed/' . $m[1] );
				$el->appendChild( $frame );
			}
		}
		foreach ( iterator_to_array( $body->getElementsByTagName( 'iframe' ) ) as $el ) {
			if ( ! preg_match( self::YOUTUBE, $el->getAttribute( 'src' ) ) ) {
				$el->parentNode->removeChild( $el );
			}
		}
	}

	/**
	 * Лишає тегу тільки потрібне: адресу посилання, адресу й опис картинки.
	 *
	 * @param DOMElement $el   Тег.
	 * @param string     $base Адреса статті.
	 */
	private static function tidy( DOMElement $el, string $base ) {
		if ( ! in_array( $el->nodeName, self::KEEP, true ) ) {
			while ( $el->firstChild ) {
				$el->parentNode->insertBefore( $el->firstChild, $el );
			}
			$el->parentNode->removeChild( $el );
			return;
		}
		$keep = array();
		if ( 'a' === $el->nodeName ) {
			$keep['href'] = self::url( $el->getAttribute( 'href' ), $base );
		} elseif ( 'img' === $el->nodeName ) {
			// Плагіни відкладеного завантаження ховають справжню адресу в data-src.
			$src         = $el->getAttribute( 'data-src' ) ? $el->getAttribute( 'data-src' ) : $el->getAttribute( 'src' );
			$keep['src'] = self::url( $src, $base );
			$keep['alt'] = $el->getAttribute( 'alt' );
			if ( '' === $keep['src'] ) {
				$el->parentNode->removeChild( $el );
				return;
			}
		} elseif ( 'iframe' === $el->nodeName ) {
			$keep['src'] = self::url( $el->getAttribute( 'src' ), $base );
		}
		while ( $el->attributes->length ) {
			$el->removeAttributeNode( $el->attributes->item( 0 ) );
		}
		foreach ( array_filter( $keep, 'strlen' ) as $name => $value ) {
			$el->setAttribute( $name, $value );
		}
	}

	/**
	 * Повна адреса http(s) або порожній рядок (javascript:, data: тощо).
	 *
	 * @param string $url  Адреса.
	 * @param string $base Адреса статті.
	 * @return string
	 */
	private static function url( string $url, string $base ): string {
		$url = trim( $url );
		if ( '' === $url || '#' === $url[0] || ( preg_match( '~^[a-z][a-z0-9+.-]*:~i', $url ) && ! preg_match( '~^https?://~i', $url ) ) ) {
			return '';
		}
		$url = WP_Http::make_absolute_url( $url, $base );
		return preg_match( '~^https?://~i', $url ) ? $url : '';
	}

	/**
	 * Прибирає вузли з документа.
	 *
	 * @param DOMNodeList $nodes Вузли.
	 */
	private static function remove( DOMNodeList $nodes ) {
		foreach ( iterator_to_array( $nodes ) as $node ) {
			if ( $node->parentNode ) {
				$node->parentNode->removeChild( $node );
			}
		}
	}

	/**
	 * Текст без тегів одним рядком.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function line( string $html ): string {
		$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return trim( preg_replace( '/[\s\x{00A0}]+/u', ' ', $text ) );
	}

	/**
	 * Короткий опис: анонс, який написала редакція, інакше перший абзац статті.
	 *
	 * @param WP_Post $post Стаття.
	 * @param string  $html Чистий текст статті.
	 * @return string
	 */
	public static function lead( WP_Post $post, string $html ): string {
		$lead = self::line( strip_shortcodes( $post->post_excerpt ) );
		if ( '' === $lead && preg_match_all( '~<p>(.*?)</p>~s', $html, $m ) ) {
			foreach ( $m[1] as $p ) {
				$lead = self::line( $p );
				if ( '' !== $lead ) {
					break;
				}
			}
		}
		return $lead;
	}
}
