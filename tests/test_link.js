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
	php(site, 'delete_option("polygon_ua_link");delete_option("polygon_ua_form");');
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
	ok(site, 'видання немає', t.includes('Стрічка відкривається, але видання ще немає в POLYGON') && t.includes('Стрічка плагіна нам підходить.') && t.includes('Перевірено сьогодні о') && t.includes('Подати заявку'), t);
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
	ok(site, 'не підходить: заявки немає', await box.locator('#polygon-ua-apply-open').count() === 0);
	t = await check('other_feed');
	ok(site, 'посилання на підтримку', await box.locator('a[href="https://polygon.ua/help/for-media/support"]').count() === 1);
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

	// Заявка на підключення.
	const fill = async (v) => { for (const [k, x] of Object.entries(v)) { await box.locator(`#polygon-ua-apply [data-field="${k}"]`).fill(x); } };
	const sendForm = async (mode) => {
		fs.writeFileSync(DIR + '/mode', mode);
		await page.click('#polygon-ua-apply-send');
		await page.waitForFunction(() => { const b = document.querySelector('#polygon-ua-apply-send'); return !b || !b.disabled; }, null, { timeout: 90000 });
		return box.innerText();
	};
	await check('unknown');
	ok(site, 'форма спершу схована', await box.locator('#polygon-ua-apply').isHidden());
	await page.click('#polygon-ua-apply-open');
	ok(site, 'форма: назва й пошта підставлені', await box.locator('[data-field="outlet"]').inputValue() !== '' && (await box.locator('[data-field="email"]').inputValue()).includes('@') && await box.locator('[data-field="publisher"]').inputValue() === '');
	ok(site, 'форма: посилання на правила', await box.locator('#polygon-ua-apply a[href="https://polygon.ua/help/for-media"]').count() === 1);
	fs.rmSync(DIR + '/last.json', { force: true });
	t = await sendForm('unknown');
	ok(site, 'форма: без видавця', t.includes('Впишіть видавця') && !t.includes('назву видання') && !t.includes('пошт') && !fs.existsSync(DIR + '/last.json') && await box.locator('[data-field="publisher"].polygon-ua-wrong').count() === 1, t);
	await fill({ publisher: 'ТОВ «Приклад», ЄДРПОУ 12345678', phone: '+380 44 000 00 00' });
	t = await sendForm('unknown');
	ok(site, 'форма: без згоди — лише про позначку', t.includes('Поставте позначку «Приймаю правила для видань».') && !t.includes('Впишіть') && !t.includes('пошт') && !fs.existsSync(DIR + '/last.json') && await box.locator('[data-field="agree"].polygon-ua-wrong').count() === 1 && await box.locator('.polygon-ua-wrong').count() === 1, t);
	await box.locator('[data-field="agree"]').check();
	await fill({ email: 'не пошта' });
	t = await sendForm('unknown');
	ok(site, 'форма: погана пошта', t.includes('Перевірте адресу пошти') && !fs.existsSync(DIR + '/last.json') && await box.locator('[data-field="email"].polygon-ua-wrong').count() === 1 && await box.locator('.polygon-ua-wrong').count() === 1, t);
	for (const [field, word] of [['outlet', 'Впишіть назву видання.'], ['contact', 'Впишіть контактну особу.'], ['email', 'Впишіть пошту для відповіді.']]) {
		const was = await box.locator(`[data-field="${field}"]`).inputValue();
		await fill({ [field]: '  ' });
		t = await sendForm('unknown');
		ok(site, 'форма: порожнє поле ' + field, t.includes(word) && await box.locator(`[data-field="${field}"].polygon-ua-wrong`).count() === 1 && !fs.existsSync(DIR + '/last.json'), t);
		await fill({ [field]: field === 'email' ? 'не пошта' : was });
	}
	await fill({ email: 'red@example.com' });
	t = await sendForm('apply_422');
	ok(site, 'форма: відмова сервера видна, форма лишається', t.includes('Перевірте адресу пошти') && await box.locator('#polygon-ua-apply-send').count() === 1 && !/<script|<img/i.test(await box.innerHTML()) && await box.locator('[data-field="publisher"]').inputValue() !== '', t);
	t = await sendForm('apply_500');
	ok(site, 'форма: сервер мовчить', t.includes('Не вдалося зв’язатися з POLYGON') && await box.locator('#polygon-ua-apply-send').count() === 1, t);
	t = await sendForm('unknown');
	ok(site, 'заявку надіслано', t.includes('Заявку на підключення надіслано') && await box.locator('#polygon-ua-apply-open').count() === 0 && await box.locator('#polygon-ua-apply').count() === 0, t);
	const a = last();
	ok(site, 'заявка: що надсилаємо', a.path.endsWith('/v1/plugin/apply') && Object.keys(a).sort().join() === 'agree,code,contact,echo,echo_wrong,email,feed,outlet,path,phone,publisher,site,type'
		&& a.site === base + '/' && a.publisher === 'ТОВ «Приклад», ЄДРПОУ 12345678' && a.email === 'red@example.com' && a.agree === true && a.echo[1] === 'polygon-ua:' + a.code, JSON.stringify(a));
	await page.reload();
	ok(site, 'заявка: після оновлення сторінки', (await box.innerText()).includes('Заявку на підключення надіслано'));
	t = await check('unknown_applied');
	ok(site, 'заявка: сервер пам’ятає', t.includes('Заявку на підключення надіслано') && await box.locator('#polygon-ua-apply-open').count() === 0, t);
	// Сервер уже має заявку з цього сайту.
	await check('unknown'); await page.click('#polygon-ua-apply-open'); await fill({ publisher: 'ФОП' }); await box.locator('[data-field="agree"]').check();
	t = await sendForm('apply_already');
	ok(site, 'заявка вже є', t.includes('Заявку на підключення надіслано'), t);
	// Поки заповнювали форму, видання вже підключили з іншою стрічкою.
	await check('unknown'); await page.click('#polygon-ua-apply-open'); await fill({ publisher: 'ФОП' }); await box.locator('[data-field="agree"]').check();
	t = await sendForm('apply_refused');
	ok(site, 'заявка не потрібна', t.includes('POLYGON бере ваші новини з іншої стрічки') && await box.locator('#polygon-ua-apply').count() === 0, t);
	await check('unknown'); await page.click('#polygon-ua-apply-open'); await fill({ publisher: 'ФОП' }); await box.locator('[data-field="agree"]').check();
	await sendForm('apply_evil');
	ok(site, 'заявка: зла відповідь', !/<script|<img|javascript:/i.test(await box.innerHTML()) && !(await page.evaluate(() => window.hacked)));
	const anon2 = await browser.newContext();
	fs.rmSync(DIR + '/last.json', { force: true });
	let r2 = await anon2.request.post(base + '/wp-admin/admin-ajax.php', { form: { action: 'polygon_ua_apply', nonce: await page.evaluate(() => window.polygonUa.check), outlet: 'x', publisher: 'x', contact: 'x', email: 'a@b.test', agree: '1' } });
	ok(site, 'заявка: без входу', ([400, 403].includes(r2.status()) || ['0', '-1'].includes(await r2.text())) && !fs.existsSync(DIR + '/last.json'), String(r2.status()));
	await anon2.close();

	// Що редакція вирішила щодо заявки.
	t = await check('app_new');
	ok(site, 'заявка: чекає', t.includes('Заявку подано, вона чекає розгляду') && t.includes('Ви подали її сьогодні о 19:30.') && await box.locator('#polygon-ua-apply-open').count() === 0, t);
	t = await check('app_review');
	ok(site, 'заявка: розглядаємо', t.includes('Заявку розглядає редакція POLYGON') && await box.locator('#polygon-ua-apply-open').count() === 0, t);
	t = await check('app_review_reason');
	ok(site, 'заявка: причину показуємо лише при відмові', !t.includes('ТАЄМНА'), t);
	t = await check('app_refused');
	ok(site, 'заявка: відмова з причиною', t.includes('Заявку розглянули сьогодні о 20:10. Поки не підключаємо') && t.includes('Причина: На сайті немає сторінки з контактами редакції.') && t.includes('подайте заявку ще раз') && await box.locator('#polygon-ua-apply-open').count() === 1, t);
	await page.reload();
	ok(site, 'заявка: відмова після оновлення', (await box.innerText()).includes('Причина: На сайті немає сторінки з контактами'));
	// Після відмови форму не набирають заново: поля ті самі, що в минулій заявці, а позначку правил ставлять знову.
	await page.click('#polygon-ua-apply-open');
	ok(site, 'повторна заявка: поля підставлені', await box.locator('[data-field="publisher"]').inputValue() === 'ФОП' && await box.locator('[data-field="email"]').inputValue() === 'red@example.com'
		&& await box.locator('[data-field="phone"]').inputValue() === '+380 44 000 00 00' && !(await box.locator('[data-field="agree"]').isChecked()), await box.locator('[data-field="publisher"]').inputValue());
	ok(site, 'повторна заявка: поля лише на сайті', !php(site, 'echo wp_json_encode(get_option("polygon_ua_form"));').includes('agree') && php(site, 'global $wpdb; echo $wpdb->get_var("select autoload from $wpdb->options where option_name=\'polygon_ua_form\'");') !== 'yes');
	t = await check('app_refused_no');
	ok(site, 'заявка: відмова, а стрічка не підходить', t.includes('Заявку розглянули. Поки не підключаємо') && !t.includes('Причина:') && await box.locator('#polygon-ua-apply-open').count() === 0, t);
	for (const mode of ['app_evil', 'app_evil_stage']) {
		await check(mode);
		ok(site, 'заявка: зла відповідь ' + mode, !/<script|<img|onerror=/i.test(await box.innerHTML()) && !(await page.evaluate(() => window.hacked)));
	}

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
