// Перевіряє кнопку «Перевірити зв'язок» на трьох пробних сайтах. POLYGON тут підставний: спершу запустіть python3 tests/stub.py.
// Запуск: node tests/test_link.js [назва сайту]
const { chromium } = require('playwright');
const { execFileSync } = require('child_process');
const fs = require('fs');
const SITES = { wp50: 8150, wp64: 8164, wp72: 8172 };
const DIR = '/tmp/polygon_stub';
let bad = 0;
const ok = (site, name, cond, info = '') => { if (!cond) { bad++; console.log(`ПОМИЛКА ${site}: ${name} ${info}`); } };
const php = (site, code) => execFileSync('docker', ['exec', '-e', `WPDB=${site}`, site, 'php', '-r',
	`$_SERVER["HTTP_HOST"]="localhost:${SITES[site]}";$_SERVER["REQUEST_URI"]="/";require "/var/www/html/wp-load.php";` + code]).toString().trim();
const sh = (site, cmd) => execFileSync('docker', ['exec', site, 'sh', '-c', cmd]).toString();
const last = () => JSON.parse(fs.readFileSync(DIR + '/last.json', 'utf8'));

async function run(browser, site) {
	const base = `http://localhost:${SITES[site]}`, settings = base + '/wp-admin/options-general.php?page=polygon-ua';
	const ctx = await browser.newContext({ viewport: { width: 1280, height: 900 } });
	const page = await ctx.newPage();
	const errors = [], outside = [];
	page.on('pageerror', (e) => errors.push(String(e)));
	page.on('request', (r) => { if (/polygon\.(ua|test)/.test(new URL(r.url()).host)) { outside.push(r.url()); } });
	sh(site, ': > /tmp/wp-debug.log 2>/dev/null || true');
	php(site, 'delete_option("polygon_ua_link");');
	fs.rmSync(DIR + '/last.json', { force: true });

	await page.goto(base + '/wp-login.php');
	await page.fill('#user_login', 'admin'); await page.fill('#user_pass', 'test');
	await Promise.all([page.waitForNavigation(), page.click('#wp-submit')]);
	await page.goto(settings);
	const box = page.locator('#polygon-ua-link');
	const check = async (mode) => {
		fs.writeFileSync(DIR + '/mode', mode);
		await page.click('#polygon-ua-check');
		await page.waitForFunction(() => !document.querySelector('#polygon-ua-check[disabled]') && !document.querySelector('.polygon-ua-wait'), null, { timeout: 90000 });
		return box.innerText();
	};

	// Поки кнопку не натиснули, плагін нікуди не звертається.
	let t = await box.innerText();
	ok(site, 'ще не перевіряли', t.includes('Зв’язок ще не перевіряли') && t.includes('надішле нам лише адресу сайту та адресу стрічки'), t);
	ok(site, 'без натискання нічого не надсилаємо', !fs.existsSync(DIR + '/last.json'));
	ok(site, 'браузер сам до POLYGON не звертається', outside.length === 0, outside.join(' '));

	// Видання ще немає в POLYGON.
	t = await check('unknown');
	ok(site, 'видання немає', t.includes('Стрічка відкривається, але видання ще немає в POLYGON') && t.includes('Стрічка плагіна нам підходить.') && t.includes('Перевірено сьогодні о'), t);
	ok(site, 'посилання на підтримку', await box.locator('a[href="https://polygon.ua/help/for-media/support"]').count() === 1);
	const q = last();
	ok(site, 'що надсилаємо', Object.keys(q).sort().join() === 'code,echo,echo_wrong,feed,path,site,type' && q.site === base + '/' && q.feed === base + '/polygon.xml' && /^[A-Za-z0-9]{32}$/.test(q.code) && q.type === 'application/json', JSON.stringify(q));
	ok(site, 'сайт підтверджує свій код', q.echo[0] === 200 && q.echo[1] === 'polygon-ua:' + q.code && q.echo[2].startsWith('text/plain'), JSON.stringify(q.echo));
	ok(site, 'чужий код не підтверджує', q.echo_wrong[0] === 404 && q.echo_wrong[1] === '', JSON.stringify(q.echo_wrong));
	// Після перевірки код більше не діє; стрічка за запасною адресою працює, як раніше.
	let r = await ctx.request.get(`${base}/?polygon_feed=${q.code}`);
	ok(site, 'код разовий', r.status() === 404 && (await r.text()) === '');
	r = await ctx.request.get(base + '/?polygon_feed=1');
	ok(site, 'запасна адреса стрічки', r.status() === 200 && (await r.text()).includes('<rss'));
	r = await ctx.request.get(base + '/?polygon_feed=' + 'a'.repeat(24));
	ok(site, 'вигаданий код', r.status() === 404 && (await r.text()) === '');
	// Результат зберігається: після оновлення сторінки він на місці.
	await page.reload();
	ok(site, 'результат зберігся', (await box.innerText()).includes('видання ще немає в POLYGON'));

	t = await check('unknown_no');
	ok(site, 'не підходить', t.includes('поки не підходить') && t.includes('У стрічці немає повного тексту') && t.includes('0 з 10'), t);
	t = await check('collecting');
	ok(site, 'бачить стрічку', t.includes('POLYGON бачить стрічку') && t.includes('Останній раз забирав її сьогодні о 12:43.') && t.includes('Фото є не в усіх статтях') && t.includes('Статті без головного фото') && t.includes('Стаття без фото'), t);
	ok(site, 'посилання на статті без фото', await box.locator(`a[href="${base}/2026/12/bez-foto/"]`).count() === 1 && await box.locator(`a[href="${base}/?p=5"]`).innerText() === base + '/?p=5');
	t = await check('collecting_new');
	ok(site, 'ще не забирали', t.includes('Скоро забере її вперше.') && t.includes('Останнього разу стрічка нам не відкрилася'), t);
	t = await check('other_feed');
	ok(site, 'інша стрічка', t.includes('POLYGON бере ваші новини з іншої стрічки') && t.includes(base + '/feed/') && t.includes('Щоб ми перейшли на неї'), t);
	t = await check('paused');
	ok(site, 'на паузі', t.includes('зараз ми не беремо його новини'), t);
	t = await check('unreachable');
	ok(site, 'не відкривається', t.includes('POLYGON не може відкрити стрічку') && t.includes('PolygonBot'), t);
	t = await check('unverified');
	ok(site, 'не підтверджено', t.includes('Не вдалося підтвердити, що запит надіслав цей сайт') && t.includes('кеш'), t);
	t = await check('429');
	ok(site, 'забагато', t.includes('Перевірити не вдалося') && t.includes('Забагато перевірок'), t);
	for (const mode of ['422', '500', 'garbage', 'drop', 'evil_state']) {
		t = await check(mode);
		ok(site, 'немає відповіді: ' + mode, t.includes('Не вдалося зв’язатися з POLYGON') && t.includes('Перевірити ще раз'), t);
	}

	// Зла відповідь сервера: нічого не виконується, чужих посилань немає.
	for (const mode of ['evil', 'evil_other', '429']) {
		await check(mode);
		const html = await box.innerHTML();
		ok(site, 'зла відповідь: ' + mode, !/<script|<img|onerror=|javascript:/i.test(html) && !html.includes('evil.test') && !(await page.evaluate(() => window.hacked)), html.slice(0, 600));
	}
	fs.writeFileSync(DIR + '/mode', 'evil');
	await page.click('#polygon-ua-check');
	await page.waitForFunction(() => !document.querySelector('.polygon-ua-wait'));
	ok(site, 'зла відповідь: не більше 12 зауваг і 5 статей', await box.locator('.polygon-ua-state').count() <= 14 && await box.locator('a[target=_blank]').count() <= 6, String(await box.locator('.polygon-ua-state').count()));
	const stored = php(site, 'echo wp_json_encode(get_option("polygon_ua_link"));');
	ok(site, 'зла відповідь у базі', !/<script|<img|javascript:|evil\.test/i.test(stored), stored.slice(0, 400));
	await page.reload();
	ok(site, 'зла відповідь після оновлення', !(await page.evaluate(() => window.hacked)) && !/<script|<img/i.test(await box.innerHTML()));

	// Чужі не можуть запустити перевірку.
	fs.rmSync(DIR + '/last.json', { force: true });
	r = await ctx.request.post(base + '/wp-admin/admin-ajax.php', { form: { action: 'polygon_ua_check', nonce: 'bad' } });
	ok(site, 'без позначки безпеки', r.status() === 403 || (await r.text()) === '-1', String(r.status()));
	const anon = await browser.newContext();
	r = await anon.request.post(base + '/wp-admin/admin-ajax.php', { form: { action: 'polygon_ua_check', nonce: await page.evaluate(() => window.polygonUa.check) } });
	ok(site, 'без входу', [400, 403].includes(r.status()) || ['0', '-1'].includes(await r.text()), String(r.status()));
	await anon.close();
	ok(site, 'чужі перевірку не запускають', !fs.existsSync(DIR + '/last.json'));

	await check('unknown');
	ok(site, 'браузер сам до POLYGON не звертається (після перевірок)', outside.length === 0, outside.join(' '));
	ok(site, 'помилок JavaScript немає', errors.length === 0, errors.join(' | '));
	const log = sh(site, 'grep -i polygon /tmp/wp-debug.log 2>/dev/null || true');
	ok(site, 'у журналі WordPress чисто', log.trim() === '', log.slice(0, 500));
	await ctx.close();
}

(async () => {
	const browser = await chromium.launch();
	for (const site of process.argv[2] ? [process.argv[2]] : Object.keys(SITES)) {
		await run(browser, site);
	}
	await browser.close();
	console.log(bad ? `Помилок: ${bad}` : 'Усе гаразд');
	process.exit(bad ? 1 : 0);
})();
