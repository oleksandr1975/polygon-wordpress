<?php
// Встановлює пробний WordPress і наповнює його вигаданими статтями, зокрема незручними.
$port = $argv[1];
$_SERVER['HTTP_HOST'] = "localhost:$port"; $_SERVER['SERVER_PORT'] = $port; $_SERVER['REQUEST_URI'] = '/';
define( 'WP_INSTALLING', true );
require '/var/www/html/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/upgrade.php';
require_once ABSPATH . 'wp-admin/includes/image.php';
wp_install( 'Приклад Новини & Ко', 'admin', 'test@example.com', true, '', 'test' );
update_option( 'home', "http://localhost:$port" ); update_option( 'siteurl', "http://localhost:$port" );
update_option( 'timezone_string', 'Europe/Kyiv' );
if ( 'Europe/Kyiv' !== get_option( 'timezone_string' ) ) { update_option( 'timezone_string', 'Europe/Kiev' ); }
update_option( 'permalink_structure', '/%postname%/' );
update_option( 'rss_use_excerpt', 1 ); // «Віддавати лише анонс»: наша стрічка має давати повний текст.
update_option( 'active_plugins', array( 'rss-for-polygon-ua/rss-for-polygon-ua.php' ) );
kses_remove_filters(); // Як у адміністратора: інакше WordPress сам вичистить небезпечний код до збереження.
wp_delete_post( 1, true );
$cat = array();
foreach ( array( 'Політика', 'Спорт & дозвілля', 'Гороскопи' ) as $n ) { $cat[] = wp_insert_term( $n, 'category' )['term_id']; }

$file = wp_upload_dir()['path'] . '/foto.jpg';
$im = imagecreatetruecolor( 1600, 900 ); imagefilledrectangle( $im, 0, 0, 1600, 900, 0x336699 );
function photo( $i ) {
	global $im; $up = wp_upload_dir(); $f = $up['path'] . "/foto-$i.jpg";
	imagestring( $im, 5, 20 + $i * 30, 20 + $i * 30, "foto $i", 0xffffff ); imagejpeg( $im, $f );
	$id = wp_insert_attachment( array( 'post_mime_type' => 'image/jpeg', 'post_title' => "f$i", 'post_status' => 'inherit' ), $f );
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $f ) );
	return $id;
}
$para = 'Міська рада на сьогоднішньому засіданні розглянула питання ремонту доріг і виділила кошти на п’ять вулиць. Роботи почнуться навесні, щойно дозволить погода, а підрядника оберуть на відкритих торгах. Мешканці просили додати до переліку ще дві вулиці біля школи.';
$long = str_repeat( "$para\n\n", 4 );
function art( $title, $body, $more = array(), $photo = true ) {
	static $n = 0; $n++;
	global $cat;
	$id = wp_insert_post( wp_slash( array_merge( array( 'post_title' => $title, 'post_content' => $body, 'post_status' => 'publish', 'post_name' => "stattia-$n", 'post_category' => array( $cat[0] ),
		'post_date' => date( 'Y-m-d H:i:s', current_time( 'timestamp' ) - 3600 * $n ) ), $more ) ), true );
	if ( is_wp_error( $id ) ) { die( $id->get_error_message() ); }
	if ( $photo ) { set_post_thumbnail( $id, photo( $n ) ); }
	return $id;
}
art( 'Звичайна стаття «з лапками» & знаком', $long, array( 'post_excerpt' => 'Анонс, який написала редакція.', 'post_category' => array( $cat[0], $cat[1] ) ) );
art( 'Блоки', "<!-- wp:paragraph -->\n<p class=\"x\" style=\"color:red\" onclick=\"a()\">Перший абзац блоків. $para</p>\n<!-- /wp:paragraph -->\n<!-- wp:image -->\n<figure class=\"wp-block-image\"><img src=\"/wp-content/a.jpg\" alt=\"опис\"/><figcaption>ПІДПИС ПІД ФОТО</figcaption></figure>\n<!-- /wp:image -->\n<!-- wp:latest-posts /-->\n<!-- wp:embed {\"url\":\"https://www.youtube.com/watch?v=dQw4w9WgXcQ\"} -->\n<figure class=\"wp-block-embed\"><div class=\"wp-block-embed__wrapper\">\nhttps://www.youtube.com/watch?v=dQw4w9WgXcQ\n</div></figure>\n<!-- /wp:embed -->\n<!-- wp:paragraph -->\n<p><strong>Читайте також:</strong> <a href=\"/stattia-1/\">ЧУЖИЙ ЗАГОЛОВОК</a></p>\n<!-- /wp:paragraph -->\n<!-- wp:paragraph -->\n<p>Останній абзац із <a href=\"/stattia-1/\">посиланням</a> і <a href=\"javascript:alert(1)\">пасткою</a>. $para</p>\n<!-- /wp:paragraph -->" );
art( 'Шорткоди', "[vc_row][vc_column_text css=\"1\"]Текст усередині мертвого шорткоду. $para\[/vc_column_text][/vc_row]\n\n[друкує] він сказав [сміється] і пішов […]\n\n[caption id=\"a\" width=\"300\"]<img src=\"http://localhost:$port/b.jpg\" /> ПІДПИС СТАРИЙ[/caption]\n\n[echo_it]\n\nhttps://youtu.be/abcdefghijk\n\nhttps://twitter.com/a/status/1\n\n$para" );
art( 'Зламаний шорткод', "[boom]\n\n$long" );
art( "Дивні символи \x0B і 🎉", "Кінець CDATA ]]> і символ\x08 тут. 🎉 <script>alert(1)</script><form><input>ФОРМА</form>\n\n$long" );
art( 'Читайте також у школах', "Читайте також у школах більше українських книжок, радить міністерство, і <a href=\"/stattia-1/\">посилання</a>.\n\n$long", array(), false );
art( 'Гороскоп', $long, array( 'post_category' => array( 1 ) ) );
art( 'ЧЕРНЕТКА', $long, array( 'post_status' => 'draft' ) );
art( 'ПРИВАТНА', $long, array( 'post_status' => 'private' ) );
art( 'ПІД ПАРОЛЕМ', $long, array( 'post_password' => 'x' ) );
art( 'МАЙБУТНЯ', $long, array( 'post_date' => date( 'Y-m-d H:i:s', current_time( 'timestamp' ) + 86400 ), 'post_status' => 'future' ) );
stick_post( art( 'Стара стаття трирічної давнини', $long, array( 'post_date' => '2023-07-01 12:00:00' ) ) );
@mkdir( WP_CONTENT_DIR . '/mu-plugins' );
file_put_contents( WP_CONTENT_DIR . '/mu-plugins/chuzhi.php', '<?php
add_shortcode("echo_it", function(){ echo "НАДРУКОВАНО"; return ""; });
add_shortcode("boom", function(){ throw new Error("чужий плагін зламався"); });
add_filter("the_content", function($c){ return $c . "<p>ПОДІЛИТИСЯ У FACEBOOK</p>"; });
add_action("after_setup_theme", function(){ if ( ! is_admin() && false === strpos( $_SERVER["REQUEST_URI"], "wp-login" ) ) { echo "\n\n"; } }); // Порожні рядки від «теми». В адмінці їх немає, інакше туди не ввійти.
add_filter("use_block_editor_for_post", function($v){ return isset($_GET["staryi"]) ? false : $v; });
' );
echo get_bloginfo( 'version' ), ' PHP ', PHP_VERSION, " готово\n";
