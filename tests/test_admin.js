// Перевіряє екран налаштувань і позначку у статті на трьох пробних сайтах. Перед цим: compose.sh і seed.php (див. README).
// Запуск: node tests/test_admin.js [назва сайту]
const { chromium } = require('playwright');
const { execFileSync } = require('child_process');
const SITES = { wp50: 8150, wp64: 8164, wp72: 8172 };
let bad = 0;
const ok = (site, name, cond, info = '') => { if (!cond) { bad++; console.log(`ПОМИЛКА ${site}: ${name} ${info}`); } };
const php = (site, code) => execFileSync('docker', ['exec', '-e', `WPDB=${site}`, site, 'php', '-r',
	`$_SERVER["HTTP_HOST"]="localhost:${SITES[site]}";$_SERVER["REQUEST_URI"]="/";require "/var/www/html/wp-load.php";` + code]).toString().trim();
const sh = (site, cmd) => execFileSync('docker', ['exec', site, 'sh', '-c', cmd]).toString();

async function run(browser, site) {
	const base = `http://localhost:${SITES[site]}`, settings = base + '/wp-admin/options-general.php?page=polygon-ua';
	const ctx = await browser.newContext({ viewport: { width: 1280, height: 900 } });
	const page = await ctx.newPage();
	const errors = [];
	// Лише наш екран: у редакторі статті старий WordPress сам сипле помилками, коли немає інтернету.
	page.on('pageerror', (e) => { if (page.url().includes('page=polygon-ua')) { errors.push(String(e)); } });
	const titles = async () => [...(await (await ctx.request.get(base + '/polygon.xml')).text()).matchAll(/<item>\s*<title>([^<]*)/g)].map((m) => m[1]);
	const feed = async () => (await ctx.request.get(base + '/polygon.xml')).text();
	const save = () => Promise.all([page.waitForNavigation(), page.click('#submit')]);

	await page.goto(base + '/wp-login.php');
	await page.fill('#user_login', 'admin'); await page.fill('#user_pass', 'test');
	await Promise.all([page.waitForNavigation(), page.click('#wp-submit')]);

	// Екран налаштувань.
	await page.goto(settings);
	const text = await page.innerText('.polygon-ua');
	ok(site, 'стрічка працює', text.includes('Стрічка працює') && /У ній 8 останніх статей\. Найновіша вийшла (сьогодні о \d|\d\d\.\d\d\.\d{4})/.test(text), text.slice(0, 300));
	ok(site, 'адреса', await page.inputValue('#polygon-ua-address') === base + '/polygon.xml');
	ok(site, 'рубрики', (await page.locator('.polygon-ua-cats label').count()) === 4 && (await page.locator('.polygon-ua-cats input:checked').count()) === 4);
	ok(site, 'посилання у списку плагінів', (await (await ctx.request.get(base + '/wp-admin/plugins.php')).text()).includes('options-general.php?page=polygon-ua'));

	// Зняли позначку з рубрики: стаття, яка стоїть і в ній, і в іншій, зникає.
	await page.locator('.polygon-ua-cats label', { hasText: 'Спорт' }).locator('input[type=checkbox]').uncheck();
	await save();
	ok(site, 'збережено', (await page.locator('.polygon-ua-cats input:checked').count()) === 3);
	let t = await titles();
	ok(site, 'рубрику вимкнено', t.length === 7 && !t.some((x) => x.startsWith('Звичайна')), t.join('|'));
	ok(site, 'число на екрані', (await page.innerText('#polygon-ua-state')).includes('У ній 7 останніх статей'));
	// Нова рубрика передається сама.
	const cid = php(site, '$t=wp_insert_term("Нова рубрика","category")["term_id"]; global $wpdb; $wpdb->update($wpdb->terms,array("name"=>"Нова <b>рубрика</b>"),array("term_id"=>$t)); echo $t;');
	const pid0 = php(site, `echo wp_insert_post(array("post_title"=>"У НОВІЙ РУБРИЦІ","post_content"=>"Текст статті у новій рубриці, достатньо довгий для перевірки.","post_status"=>"publish","post_category"=>array(${cid})));`);
	ok(site, 'нова рубрика передається', (await titles()).includes('У НОВІЙ РУБРИЦІ'));
	await page.goto(settings);
	ok(site, 'назва рубрики знешкоджена', (await page.locator('.polygon-ua-cats b').count()) === 0 && (await page.innerText('.polygon-ua-cats')).includes('Нова <b>рубрика</b>'));
	php(site, `wp_delete_post(${pid0},true); wp_delete_term(${cid},"category");`);
	await page.goto(settings);
	await page.locator('.polygon-ua-cats label', { hasText: 'Спорт' }).locator('input[type=checkbox]').check();
	await save();
	ok(site, 'рубрику повернули', (await titles()).length === 8);

	// Аватарка.
	ok(site, 'аватарки ще немає', !(await feed()).includes('<image>') && (await page.innerText('#polygon-ua-avatar-note')).includes('Аватарки ще немає'));
	await page.click('#polygon-ua-choose');
	await page.locator('.media-modal .media-router .media-menu-item').nth(1).click();
	await page.locator('.media-modal .attachments .attachment').first().click();
	await page.click('.media-modal .media-button-select');
	ok(site, 'аватарка показана одразу', (await page.locator('#polygon-ua-big img').count()) === 1 && (await page.innerText('#polygon-ua-avatar-note')).includes('Зберегти зміни'));
	await save();
	let x = await feed();
	ok(site, 'аватарка у стрічці', /<image>\s*<url>[^<]*foto-\d+\.jpg</.test(x), x.slice(0, 900));
	ok(site, 'не квадратна', (await page.innerText('#polygon-ua-avatar-note')).includes('не квадратна'));
	await page.click('#polygon-ua-remove');
	await save();
	ok(site, 'аватарку прибрали', !(await feed()).includes('<image>'));

	// Шкідливі дані у формі.
	const nonce = await page.inputValue('input[name=_wpnonce]');
	const post = (form) => ctx.request.post(base + '/wp-admin/options.php', { form, maxRedirects: 0 });
	await post({ option_page: 'polygon_ua', action: 'update', _wpnonce: nonce, 'polygon_ua_settings[shown][]': '<script>alert(1)</script>', 'polygon_ua_settings[avatar]': '"><script>alert(2)</script>', 'polygon_ua_settings[cats][]': "1' OR 1=1" });
	let saved = php(site, 'echo json_encode(get_option("polygon_ua_settings"));');
	ok(site, 'шкідливий код не зберігся', saved === '{"skip_cats":[],"avatar":0}', saved);
	const notImage = php(site, 'echo get_page_by_path("stattia-2",OBJECT,"post")->ID;');
	await post({ option_page: 'polygon_ua', action: 'update', _wpnonce: nonce, 'polygon_ua_settings[shown][]': '1', 'polygon_ua_settings[cats][]': '1', 'polygon_ua_settings[avatar]': notImage });
	ok(site, 'аватаркою може бути лише картинка', php(site, 'echo get_option("polygon_ua_settings")["avatar"];') === '0');
	let r = await post({ option_page: 'polygon_ua', action: 'update', _wpnonce: 'bad', 'polygon_ua_settings[shown][]': '1' });
	ok(site, 'без захисного коду форма не приймається', r.status() === 403, r.status());
	r = await ctx.request.post(base + '/wp-admin/admin-ajax.php', { form: { action: 'polygon_ua_address', nonce: 'bad', plain: 1 } });
	ok(site, 'перевірка адреси без коду не приймається', r.status() === 403 && php(site, 'echo (int) get_option("polygon_ua_plain");') === '0', r.status());

	// Позначка у статті: новий редактор.
	// Своя стаття: редактор під час збереження переписує текст, а пробні статті мають лишитися як були.
	const pid = php(site, 'echo wp_insert_post(array("post_title"=>"ДЛЯ РЕДАКТОРА","post_name"=>"dlia-redaktora","post_content"=>"<!-- wp:paragraph -->\n<p>Текст статті для перевірки редактора, досить довгий, щоб його було видно.</p>\n<!-- /wp:paragraph -->","post_status"=>"publish","post_category"=>array(get_term_by("name","Політика","category")->term_id)));');
	ok(site, 'стаття для редактора у стрічці', (await titles()).includes('ДЛЯ РЕДАКТОРА'));
	const skipped = () => php(site, `wp_cache_flush(); echo get_post_meta(${pid},"_polygon_ua_skip",true);`);
	await page.goto(`${base}/wp-admin/post.php?post=${pid}&action=edit`);
	await page.waitForSelector('#polygon_ua_box input[type=checkbox]', { state: 'attached' });
	await page.evaluate(() => { try { wp.data.dispatch('core/nux') && wp.data.dispatch('core/nux').disableTips(); } catch (e) {} });
	const guide = page.locator('.components-modal__frame button[aria-label="Close"], .components-modal__frame button[aria-label="Close dialog"]').first();
	const box = page.locator('#polygon_ua_box input[type=checkbox]');
	for (let i = 0; i < 10 && !(await box.isChecked()); i++) {
		if (await guide.isVisible()) { await guide.click(); } // Вітальне вікно редактора з'являється не одразу.
		await box.check({ timeout: 2000 }).catch(() => {});
	}
	await page.locator('.editor-post-publish-button, .editor-post-publish-button__button').first().click();
	await page.waitForFunction(() => !wp.data.select('core/editor').isSavingPost() && !wp.data.select('core/edit-post').isSavingMetaBoxes(), null, { timeout: 20000 });
	await page.waitForTimeout(1500);
	ok(site, 'новий редактор: позначка збереглася', skipped() === '1', skipped());
	t = await titles();
	ok(site, 'новий редактор: статті немає у стрічці', t.length === 8 && !t.includes('ДЛЯ РЕДАКТОРА'), t.join('|'));

	// Швидка правка у списку позначку не знімає.
	await page.goto(base + '/wp-admin/edit.php');
	const row = page.locator(`#post-${pid}`);
	await row.hover();
	await row.locator('.editinline').click();
	await page.fill(`#edit-${pid} input[name=post_title]`, 'ПІСЛЯ ШВИДКОЇ ПРАВКИ');
	await page.click(`#edit-${pid} .save`);
	await page.waitForSelector(`#post-${pid} .row-title:has-text("ПІСЛЯ ШВИДКОЇ")`);
	ok(site, 'швидка правка позначку не знімає', skipped() === '1' && (await titles()).length === 8);
	php(site, `wp_update_post(array("ID"=>${pid},"post_title"=>"ДЛЯ РЕДАКТОРА"));`);
	ok(site, 'збереження програмою позначку не знімає', skipped() === '1');

	// Класичний редактор: знімаємо позначку.
	await page.goto(`${base}/wp-admin/post.php?post=${pid}&action=edit&staryi=1`);
	const old = page.locator('#polygon_ua_box input[type=checkbox]');
	ok(site, 'класичний редактор: позначка стоїть', await old.isChecked());
	await old.uncheck();
	await Promise.all([page.waitForNavigation(), page.click('#publish')]);
	ok(site, 'класичний редактор: позначку знято', skipped() === '' && (await titles()).includes('ДЛЯ РЕДАКТОРА'));

	// Сервер не віддає polygon.xml: екран сам перемикає адресу на запасну і назад.
	sh(site, `sed -i '2i RewriteRule ^polygon\\\\.xml$ - [R=404,L]' /var/www/html/.htaccess`);
	await page.goto(settings);
	await page.waitForFunction((a) => document.querySelector('#polygon-ua-address').value === a, base + '/?polygon_feed=1', { timeout: 15000 }).catch(() => {});
	ok(site, 'запасна адреса на екрані', await page.inputValue('#polygon-ua-address') === base + '/?polygon_feed=1', await page.inputValue('#polygon-ua-address'));
	ok(site, 'запасна адреса на сторінках сайту', (await (await ctx.request.get(base + '/dlia-redaktora/')).text()).includes('title="POLYGON.UA" href="' + base + '/?polygon_feed=1"'));
	sh(site, `sed -i '2d' /var/www/html/.htaccess`);
	await page.goto(settings);
	await page.waitForFunction((a) => document.querySelector('#polygon-ua-address').value === a, base + '/polygon.xml', { timeout: 15000 }).catch(() => {});
	ok(site, 'адреса повернулася', await page.inputValue('#polygon-ua-address') === base + '/polygon.xml' && php(site, 'echo (int) get_option("polygon_ua_plain");') === '0');

	// Не адміністратор налаштувань не бачить.
	php(site, 'if(!username_exists("redaktor")) wp_insert_user(array("user_login"=>"redaktor","user_pass"=>"test","role"=>"editor"));');
	const ctx2 = await browser.newContext();
	const p2 = await ctx2.newPage();
	await p2.goto(base + '/wp-login.php');
	await p2.fill('#user_login', 'redaktor'); await p2.fill('#user_pass', 'test');
	await Promise.all([p2.waitForNavigation(), p2.click('#wp-submit')]);
	r = await p2.goto(settings);
	ok(site, 'редактор не бачить налаштувань', r.status() === 403 && !(await p2.content()).includes('polygon-ua-card'), r.status());
	ok(site, 'редактор бачить позначку у статті', (await (await ctx2.request.get(`${base}/wp-admin/post.php?post=${pid}&action=edit&staryi=1`)).text()).includes('polygon_ua_skip'));
	await ctx2.close();

	php(site, `wp_delete_post(${pid},true);`);
	ok(site, 'без помилок у браузері', errors.length === 0, errors.join(' | ').slice(0, 400));
	const log = sh(site, 'grep -h polygon-ua /tmp/wp-debug.log /var/www/html/wp-content/debug.log 2>/dev/null | sort | uniq -c || true');
	ok(site, 'журнал без зауважень до плагіна', !log.trim(), log.slice(0, 600));
	await ctx.close();
}

(async () => {
	const browser = await chromium.launch();
	const sites = process.argv[2] ? [process.argv[2]] : Object.keys(SITES);
	await Promise.all(sites.map((s) => run(browser, s).catch((e) => { bad++; console.log(`ПОМИЛКА ${s}: ${String(e).slice(0, 700)}`); })));
	await browser.close();
	console.log(bad ? `Помилок: ${bad}` : 'Усе гаразд');
	process.exit(bad ? 1 : 0);
})();
