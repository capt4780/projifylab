const assert = require('node:assert/strict');
const { chromium } = require('playwright');

async function rest(page, path, method = 'GET', data) {
    return page.evaluate(async ({ path, method, data }) => {
        const { api, nonce } = window.PLA_CONFIG;
        const response = await fetch(api + path, {
            method,
            headers: { 'X-WP-Nonce': nonce, 'Content-Type': 'application/json' },
            body: data === undefined ? undefined : JSON.stringify(data)
        });
        const result = await response.json();
        if (!response.ok) throw Error(result.message || response.status);
        return result;
    }, { path, method, data });
}

async function checkLayout(page, label) {
    const dimensions = await page.evaluate(() => ({
        screen: document.documentElement.clientWidth,
        doc: document.documentElement.scrollWidth,
        overflowing: [...document.querySelectorAll('.main,.page,.composer,.modal,.panel')]
            .filter(node => node.clientWidth > 0 && node.scrollWidth > node.clientWidth + 2)
            .map(node => {
                const bounds = node.getBoundingClientRect();
                const children = [...node.querySelectorAll('*')].filter(child => child.getBoundingClientRect().right > bounds.right + 2);
                return node.className + ' ' + node.scrollWidth + '/' + node.clientWidth + ' ' + children.slice(0, 6).map(child => child.tagName + '.' + child.className).join(', ');
            })
    }));
    assert.ok(dimensions.doc <= dimensions.screen + 1, label + ' document overflow');
    assert.deepEqual(dimensions.overflowing, [], label + ' local overflow');
}

(async () => {
    const base = process.env.PLA_TEST_BASE;
    const user = process.env.PLA_TEST_USER;
    const password = process.env.PLA_TEST_PASSWORD;
    assert.ok(base && user && password, 'Disposable WordPress URL and login are required.');
    const browser = await chromium.launch({
        executablePath: process.env.PLA_TEST_CHROMIUM || undefined,
        headless: true,
        args: ['--no-sandbox']
    });
    const context = await browser.newContext();
    const page = await context.newPage();
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    try {
        await page.goto(base);
        await page.locator('#user_login').fill(user);
        await page.locator('#user_pass').fill(password);
        await page.locator('#wp-submit').click();
        await page.locator('.app .composer').waitFor();
        const longName = 'Nghiên cứu thị trường và triển khai chiến lược sản phẩm ' + 'URL'.repeat(45);
        const started = await rest(page, 'setup', 'POST', {
            name: longName,
            approved: true,
            industry: 'Tư vấn tổ chức và phân tích thị trường',
            roles: [{ role: 'Chuyên gia cải thiện quy trình vận hành', group: 'DEV' }],
            projects: [{ name: 'Kế hoạch dự án ' + 'MãDài'.repeat(28), on: true }]
        });
        const conversation = await rest(page, 'conversation', 'POST', { project: started.projects[0], title: 'Hội thoại ' + 'dữ-liệu-'.repeat(28) });
        const manifest = await (await page.request.get(base + '?projifylab_pwa=manifest')).json();
        assert.equal(manifest.display, 'standalone');
        for (const icon of manifest.icons) {
            assert.equal((await page.request.get(icon.src)).status(), 200);
            const colored = await page.evaluate(async source => {
                const image = new Image();
                image.src = source;
                await image.decode();
                const canvas = document.createElement('canvas');
                canvas.width = image.naturalWidth;
                canvas.height = image.naturalHeight;
                const graphics = canvas.getContext('2d');
                graphics.drawImage(image, 0, 0);
                const pixels = graphics.getImageData(0, 0, canvas.width, canvas.height).data;
                for (let index = 0; index < pixels.length; index += 4) if (pixels[index] > 140) return true;
                return false;
            }, icon.src);
            assert.equal(colored, true, 'App icon must contain the light brain mark.');
        }
        await page.evaluate(ids => localStorage.setItem('pla_context', JSON.stringify(ids)), [started.enterprise, started.projects[0], conversation.id]);
        for (const [width, height] of [[320,640],[360,800],[390,844],[768,1024],[1024,768],[1440,900]]) {
            await page.setViewportSize({ width, height });
            for (const mode of ['light', 'dark']) {
                await page.evaluate(mode => localStorage.setItem('pla_theme', mode), mode);
                await page.reload();
                await page.locator('.composer').waitFor();
                assert.equal(await page.locator('.app').evaluate(node => node.classList.contains('light')), mode === 'light');
                await checkLayout(page, 'Chat');
                await page.locator('#prompt').fill('https://example.test/' + 'đường-dẫn-dài-'.repeat(70));
                if (width <= 760) await page.locator(".mobile-only").click();
                await page.locator('[data-act="nav"][data-id="workforce"]').click();
                await page.getByRole('button', { name: 'Xem hồ sơ' }).click();
                assert.equal(await page.locator('.panel .tabs button').count(), 8);
                await checkLayout(page, 'Workforce profile');
                await page.locator('.panel [data-act="close-panel"]').click();
                if (width <= 760) await page.locator('.mobile-only').click();
                await page.locator('[data-act="nav"][data-id="enterprises"]').first().click();
                await page.getByRole('button', { name: 'Tạo doanh nghiệp' }).first().click();
                const modal = page.getByRole('dialog');
                await modal.waitFor();
                await checkLayout(page, 'Setup modal');
                await page.keyboard.press('Shift+Tab');
                assert.equal(await modal.locator('button[type="submit"]').evaluate(el => el === document.activeElement), true);
                await page.keyboard.press('Escape');
                assert.equal(await modal.count(), 0);
                console.log('PASS PLA-UI ' + width + 'x' + height + ' ' + mode);
            }
        }
        await page.setViewportSize({ width: 720, height: 450 });
        await page.reload();
        await page.locator('.composer').waitFor();
        await checkLayout(page, '720 CSS pixels at a 1440 desktop width and 200% zoom');
        const sendTarget = await page.locator('.send').boundingBox();
        assert.ok(sendTarget.width >= 44 && sendTarget.height >= 44);
        console.log('PASS PLA-UI 200% effective viewport and primary touch target');
        await page.emulateMedia({ colorScheme: 'dark' });
        await page.evaluate(() => localStorage.setItem('pla_theme', 'system'));
        await page.reload();
        await page.locator('.app').waitFor();
        assert.equal(await page.locator('.app').evaluate(node => node.classList.contains('light')), false);
        await page.emulateMedia({ colorScheme: 'light' });
        await page.locator('.app.light').waitFor();
        await page.evaluate(() => navigator.serviceWorker.ready);
        assert.ok((await page.evaluate(async () => (await navigator.serviceWorker.getRegistration()).scope)).startsWith(base));
        const privateCached = await page.evaluate(async () => {
            for (const key of await caches.keys()) {
                if (!key.startsWith('projifylab-')) continue;
                for (const request of await (await caches.open(key)).keys()) {
                    if (!/\/(?:brain|icon-192|icon-512)\.png$/.test(new URL(request.url).pathname)) return true;
                }
            }
            return false;
        });
        assert.equal(privateCached, false);
        assert.deepEqual(errors, []);
        console.log('PASS PLA-UI system color scheme, installable manifest assets, worker and JavaScript errors');
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
