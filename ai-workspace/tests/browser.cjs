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
                if ((width === 320 && mode === 'light') || (width === 1440 && mode === 'dark')) {
                    await page.getByRole('button', { name: 'Chuyên môn', exact: true }).click();
                    await page.getByRole('button', { name: 'Bài thử chuyên môn', exact: true }).click();
                    const bench = page.getByRole('dialog');
                    await bench.getByText('Chưa có bài thử chuyên môn.').waitFor();
                    await bench.getByText('Phát triển phần mềm · 2 bài', {exact:true}).click();
                    await checkLayout(page, 'Workforce role exercises');
                    await page.keyboard.press('Escape');
                    assert.equal(await bench.count(), 0);
                }
                if ((width === 320 && mode === 'light') || (width === 1440 && mode === 'dark')) {
                    await page.getByRole('button', { name: 'Hoạt động', exact: true }).click();
                    await page.getByRole('button', { name: 'Bằng chứng thực thi', exact: true }).click();
                    const evidence = page.getByRole('dialog');
                    await evidence.getByText('Chưa có dữ liệu phù hợp.').waitFor();
                    await checkLayout(page, 'Workforce evidence');
                    await evidence.getByRole('button', { name: 'Xem toàn doanh nghiệp' }).click();
                    await evidence.getByRole('button', { name: 'Xem dự án hiện tại' }).waitFor();
                    await page.keyboard.press('Escape');
                    assert.equal(await evidence.count(), 0);
                }
                if ((width === 320 && mode === 'light') || (width === 1440 && mode === 'dark')) {
                    await page.locator('.panel .tabs button').filter({hasText:'Kiến thức'}).click();
                    await page.getByRole('button',{name:'Quản lý kiến thức',exact:true}).click();
                    const kd=page.getByRole('dialog');
                    await kd.getByRole('button',{name:'Tìm nguồn phù hợp'}).waitFor();
                    if(width===320){
                        await kd.getByText('Thêm ghi chú chuyên môn',{exact:true}).click();
                        const form=kd.locator('#agent-knowledge-save-0');
                        await form.locator('[name=title]').fill('Chăm sóc khách hàng');
                        await form.locator('[name=source]').fill('Fixture');
                        await form.locator('[name=content]').fill('Quy trình chăm sóc');
                        await form.locator('[name=tags]').fill('chăm sóc, vận hành');
                        await form.locator('[name=share_ai]').check();
                        await form.getByRole('button',{name:'Thêm ghi chú',exact:true}).click();
                        await kd.locator('#agent-knowledge-task input[name=knowledge]').waitFor();
                    }
                    await kd.locator('#agent-knowledge-recommend [name=query]').fill('CHAM SOC');
                    await kd.getByRole('button',{name:'Tìm nguồn phù hợp'}).click();
                    await kd.locator('#knowledge-recommendations').getByText('Chăm sóc khách hàng',{exact:true}).waitFor();
                    assert.equal(await kd.locator('#agent-knowledge-task input[name=knowledge]:checked').count(),0);
                    await checkLayout(page,'Private knowledge recommendation');
                    await page.keyboard.press('Escape');
                    assert.equal(await kd.count(),0);
                }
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
        await page.setViewportSize({ width: 1440, height: 900 });
        await page.locator('[data-act="nav"][data-id="settings"]').click();
        const embedding = page.getByRole('textbox', { name: 'Model embedding OpenRouter' });
        await embedding.fill('test/ui-embedding');
        await page.getByRole('button', { name: 'Lưu điều phối' }).click();
        await page.getByRole('status').filter({ hasText: 'Đã lưu.' }).waitFor();
        assert.equal((await rest(page, 'advanced-settings')).embedding_model, 'test/ui-embedding');
        await page.reload();
        await page.locator('[data-act="nav"][data-id="settings"]').click();
        assert.equal(await embedding.inputValue(), 'test/ui-embedding');
        await embedding.fill('');
        await page.getByRole('button', { name: 'Lưu điều phối' }).click();
        await page.getByRole('status').filter({ hasText: 'Đã lưu.' }).waitFor();
        assert.equal((await rest(page, 'advanced-settings')).embedding_model, '');
        console.log('PASS PLA-UI embedding settings saved, loaded and disabled');
        await page.locator('[name="cross_review"]').check();
        await page.locator('[name="parallel_review"]').check();
        await page.getByRole('button',{name:'Lưu điều phối'}).click();
        await page.getByRole('status').filter({hasText:'Đã lưu.'}).waitFor();
        assert.equal((await rest(page,'advanced-settings')).parallel_review,true);
        await page.reload();
        await page.locator('[data-act="nav"][data-id="settings"]').click();
        assert.equal(await page.locator('[name="parallel_review"]').isChecked(),true);
        await page.locator('[name="cross_review"]').uncheck();
        await page.getByRole('button',{name:'Lưu điều phối'}).click();
        await page.getByRole('status').filter({hasText:'Đã lưu.'}).waitFor();
        assert.equal((await rest(page,'advanced-settings')).parallel_review,false);
        console.log('PASS PLA-UI parallel review opt-in and cross-review dependency');
        // Knowledge Center: create and edit a company-wide record on a narrow viewport.
        await page.setViewportSize({width:320,height:640});
        await page.locator('.mobile-only').click();
        await page.locator('[data-act="nav"][data-id="knowledge"]').first().click();
        await page.locator('[data-act="record-new"][data-id="memory-enterprise"]').click();
        const memoryDialog=page.getByRole('dialog');
        await memoryDialog.waitFor();
        await checkLayout(page,'Enterprise memory modal at 320px');
        await memoryDialog.locator('[name="title"]').fill('Company-wide UI fixture');
        await memoryDialog.locator('[name="content"]').fill('Shared knowledge test');
        await memoryDialog.locator('[name="share_ai"]').check();
        await memoryDialog.locator('button[type="submit"]').click();
        await page.getByRole('status').filter({hasText:'Đã lưu.'}).waitFor();
        const memorySection=page.locator('section.card').filter({has:page.getByRole('heading',{name:'Bộ nhớ doanh nghiệp',exact:true})});
        const memoryRow=memorySection.locator('.advanced-record').filter({hasText:'Company-wide UI fixture'});
        await memoryRow.waitFor();
        await checkLayout(page,'Enterprise memory list at 320px');
        await memoryRow.locator('[data-act="record-edit"]').click();
        assert.equal(await memoryDialog.locator('[name="title"]').inputValue(),'Company-wide UI fixture');
        assert.equal(await memoryDialog.locator('[name="share_ai"]').isChecked(),true);
        await memoryDialog.locator('[name="share_ai"]').uncheck();
        await memoryDialog.locator('button[type="submit"]').click();
        await memoryDialog.waitFor({state:'hidden'});
        const memoryState=await rest(page,'state?enterprise='+started.enterprise+'&project='+started.projects[0]);
        const shared=memoryState.memory.find(x=>x.title==='Company-wide UI fixture');
        assert.equal(shared.parent,started.enterprise);
        assert.equal(shared.data.version,2);
        assert.equal(shared.data.share_ai,false);
        await page.setViewportSize({width:1440,height:900});
        await checkLayout(page,'Enterprise memory desktop');
        console.log('PASS PLA-UI enterprise memory creation, revision and consent at mobile and desktop widths');
        // Actual WordPress REST and UI flow: sign off an objective task without an AI call.
        await page.setViewportSize({width:390,height:844});
        await page.locator('.mobile-only').click();
        await page.locator('[data-act="nav"][data-id="tasks"]').first().click();
        await page.getByRole('button',{name:'Lập tác vụ',exact:true}).click();
        const taskDialog=page.getByRole('dialog');
        await taskDialog.waitFor();
        await checkLayout(page,'RACI-VS objective form mobile');
        const objectiveState=await rest(page,'state?enterprise='+started.enterprise+'&project='+started.projects[0]);
        const executor=String(objectiveState.agent[0].id);
        await taskDialog.locator('[name="title"]').fill('Objective signoff UI fixture');
        await taskDialog.locator('[name="R"]').selectOption([executor]);
        await taskDialog.locator('[name="A"]').selectOption(executor);
        await taskDialog.locator('[name="C"]').selectOption([executor]);
        await taskDialog.locator('[name="I"]').selectOption([executor]);
        await taskDialog.locator('[name="S"]').selectOption([executor]);
        await taskDialog.locator('[name="require_signoff"]').check();
        await taskDialog.locator('[name="criteria"]').fill('[{"field":"failures","op":"equals","value":0}]');
        await taskDialog.getByRole('button',{name:'Lưu tác vụ'}).click();
        await taskDialog.getByRole('button',{name:'Nộp bằng chứng'}).click();
        await taskDialog.locator('[name="source"]').fill('Disposable CI fixture');
        await taskDialog.locator('[name="evidence"]').fill('{"failures":0}');
        await taskDialog.getByRole('button',{name:'Chạy tiêu chí kiểm định'}).click();
        await taskDialog.getByRole('button',{name:'Nghiệm thu',exact:true}).click();
        await checkLayout(page,'Owner signoff mobile');
        await taskDialog.locator('[name="reason"]').fill('Evidence checked in test fixture');
        await taskDialog.locator('[name="verified_evidence"]').check();
        await taskDialog.getByRole('button',{name:'Xác nhận nghiệm thu'}).click();
        await taskDialog.getByText('Evidence checked in test fixture',{exact:true}).waitFor();
        const finalState=await rest(page,'state?enterprise='+started.enterprise+'&project='+started.projects[0]);
        const completed=finalState.task.find(x=>x.title==='Objective signoff UI fixture');
        assert.equal(completed.state,'done');
        assert.equal(completed.data.signoff.basis,'owner_attested_external_evidence');
        assert.deepEqual(completed.data.raci.S,[Number(executor)]);
        await page.keyboard.press('Escape');
        await page.setViewportSize({width:1440,height:900});
        await checkLayout(page,'Objective tasks desktop');
        console.log('PASS PLA-UI objective RACI-VS, measured evidence and explicit signoff on mobile');
        await page.getByRole('button',{name:'Kho tác vụ',exact:true}).click();
        const lifeDialog=page.getByRole('dialog');
        const taskCard=lifeDialog.locator('article').filter({hasText:'Objective signoff UI fixture'});
        await taskCard.locator('[name="reason"]').fill('UI archive fixture');
        await taskCard.locator('[name="confirm"]').check();
        await taskCard.getByRole('button',{name:'Lưu trữ',exact:true}).click();
        await taskCard.waitFor({state:'detached'});
        await lifeDialog.getByRole('button',{name:'Đã lưu trữ',exact:true}).click();
        await taskCard.locator('[name="reason"]').fill('UI restore fixture');
        await taskCard.locator('[name="confirm"]').check();
        await page.setViewportSize({width:390,height:844});
        await checkLayout(page,'Task archive mobile');
        await taskCard.getByRole('button',{name:'Khôi phục hiển thị',exact:true}).click();
        await lifeDialog.getByText('Không có tác vụ trong danh sách này.',{exact:true}).waitFor();
        await page.keyboard.press('Escape');
        await page.setViewportSize({width:1440,height:900});
        console.log('PASS PLA-UI task archive and restore on mobile');

        // Owner can edit a scoped matrix and see the policy revision using the real UI.
        await page.locator('[data-act="nav"][data-id="workforce"]').first().click();
        await page.getByRole('button',{name:'Ma trận quyền',exact:true}).click();
        const policyDialog=page.getByRole('dialog');
        await policyDialog.locator('#workforce-policy-form').waitFor();
        await page.setViewportSize({width:390,height:844});
        await policyDialog.locator('[data-policy-member]').first().locator('summary').click();
        await checkLayout(page,'Workforce permission editor mobile');
        await policyDialog.getByRole('button',{name:'Dùng gợi ý chức danh'}).first().click();
        const policyMember=policyDialog.locator('[data-policy-member]').first();
        const policyMemberId=Number(await policyMember.getAttribute('data-policy-member'));
        await policyMember.locator('input[name="project_tool"][value="drive.create_text_artifact"]').check();
        await policyDialog.locator('[name="confirm"]').check();
        await policyDialog.getByRole('button',{name:'Lưu ma trận'}).click();
        await policyDialog.locator('#workforce-policy-form').waitFor();
        await policyDialog.getByText('Phiên bản',{exact:true}).waitFor();
        // Wait for the persisted revision, not the original form.
        await policyDialog.locator('.detailrow').filter({hasText:'Phiên bản'}).getByText('1',{exact:true}).waitFor();
        const policy=await rest(page,'workforce-policy/'+started.projects[0]+'?enterprise='+started.enterprise);
        assert.equal(policy.revision,1);assert.equal(policy.enabled,false);
        assert.deepEqual(policy.roster.find(m=>m.id===policyMemberId).configured_tools,['drive.create_text_artifact']);
        await page.keyboard.press('Escape');
        console.log('PASS PLA-UI workforce matrix editing and versioning');
        // Manual knowledge evolution with the real REST API, exact approval and rollback.
        const evoRecord=await rest(page,'records','POST',{project:started.projects[0],kind:'skill',title:'UI evolution fixture',content:'Original procedure',share_ai:false});
        await rest(page,'records','POST',{project:started.projects[0],kind:'skill',title:'UI executable fixture',content:'Validate quality',share_ai:false});
        const historyInput={project:started.projects[0],kind:'decision',title:'UI history fixture',content:'Initial decision',share_ai:true};
        const historyRecord=await rest(page,'records','POST',historyInput);
        await rest(page,'records','POST',{...historyInput,id:historyRecord.id,version:1,content:'Updated decision',share_ai:false});
        await page.setViewportSize({width:390,height:844});
        await page.reload();
        await page.locator('.composer').waitFor();
        await page.locator('.mobile-only').click();
        await page.locator('[data-act="nav"][data-id="knowledge"]').first().click();
        await page.locator('.advanced-record').filter({hasText:'UI history fixture'}).getByRole('button',{name:'Lịch sử phiên bản',exact:true}).click();
        const historyDialog=page.getByRole('dialog');
        await historyDialog.getByRole('button',{name:'Khôi phục v1',exact:true}).waitFor();
        await checkLayout(page,'Record history mobile');
        await historyDialog.locator('[name="reason"]').fill('Owner fixture restore');
        await historyDialog.locator('[name="confirm"]').check();
        await historyDialog.getByRole('button',{name:'Khôi phục v1',exact:true}).click();
        await historyDialog.getByText(/v3 · Đang hiệu lực/).waitFor();
        const restoredHistory=await rest(page,'record-history/'+historyRecord.id+'?project='+started.projects[0]);
        assert.equal(restoredHistory.current.content,'Initial decision');
        assert.equal(restoredHistory.current.shared,false);
        await page.keyboard.press('Escape');
        await page.getByRole('button',{name:'Quản lý lưu trữ',exact:true}).click();
        await page.getByRole('dialog').getByRole('button',{name:'Đã lưu trữ',exact:true}).click();
        await page.getByRole('dialog').locator('button.primary[data-id="file:archived:0"]:has-text("Đã lưu trữ")').waitFor();
        await page.getByRole('dialog').getByRole('button',{name:'Thương hiệu',exact:true}).click();
        await page.getByRole('dialog').locator('button.primary[data-id="brand_asset:archived:0"]:has-text("Thương hiệu")').waitFor();
        await page.getByRole('dialog').getByText('Không có mục trong trang này.',{exact:true}).waitFor();
        await checkLayout(page,'Resource archive mobile');
        await page.keyboard.press('Escape');
        await page.getByRole('button',{name:'Thư viện thương hiệu',exact:true}).click();
        const brandCatalogDialog=page.getByRole('dialog');
        await brandCatalogDialog.getByRole('button',{name:'Tạo mục',exact:true}).waitFor();
        await checkLayout(page,'Brand catalog mobile');
        await page.keyboard.press('Escape');
        // UI fixture only; the corresponding exact-byte REST route is exercised with MariaDB in integration.php.
        const versionFixtureId=419991, originalFixtureId=419992;
        const originalBytes='iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO9B0AsAAAAASUVORK5CYII=';
        const originalHash=require('node:crypto').createHash('sha256').update(Buffer.from(originalBytes,'base64')).digest('hex');
        const pin={version:1,file:originalFixtureId,width:1,height:1,mime:'image/png',sha256:originalHash,reason:'Original fixture'};
        const catalogRoute=url=>url.pathname.endsWith('/pla/v1/brand-catalog');
        const versionRoute=url=>url.pathname.endsWith('/pla/v1/brand-catalog/'+versionFixtureId+'/version/1');
        await page.route(catalogRoute, route=>route.fulfill({json:{items:[{id:versionFixtureId,title:'Catalog fixture',data:{version:1,versions:[pin]}}],complete:true}}));
        await page.route(versionRoute, route=>{
            assert.equal(new URL(route.request().url()).searchParams.get('project'),String(started.projects[0]));
            return route.fulfill({json:{...pin,catalog:versionFixtureId,catalog_title:'Catalog fixture',base64:originalBytes}});
        });
        await page.getByRole('button',{name:'Thư viện thương hiệu',exact:true}).click();
        await page.getByRole('dialog').getByRole('button',{name:'Xem ảnh phiên bản',exact:true}).click();
        const versionDialog=page.getByRole('dialog',{name:'Ảnh thương hiệu · v1'});
        await versionDialog.getByRole('img',{name:'Catalog fixture'}).waitFor();
        assert.equal(await versionDialog.getByRole('img').getAttribute('src'),'data:image/png;base64,'+originalBytes);
        assert.equal(await versionDialog.getByRole('link',{name:'Tải ảnh gốc'}).getAttribute('download'),'brand-'+versionFixtureId+'-v1.png');
        await checkLayout(page,'Historical brand version mobile');
        await versionDialog.getByRole('button',{name:'Về thư viện thương hiệu'}).click();
        await page.getByRole('dialog',{name:'Thư viện thương hiệu'}).waitFor();
        await page.keyboard.press('Escape');
        await page.unroute(catalogRoute);
        await page.unroute(versionRoute);
        await rest(page,'records','POST',{project:started.projects[0],kind:'decision',title:'UI brand decision',content:'Brand code: ALPHA',share_ai:false});
        await rest(page,'records','POST',{enterprise:started.enterprise,kind:'memory',title:'UI brand memory',content:'Brand code = BETA',share_ai:false});
        await page.getByRole('button',{name:'Rà soát mâu thuẫn',exact:true}).click();
        await page.getByRole('dialog').getByText(/Đã rà soát/).waitFor();
        await page.getByRole('dialog').getByRole('heading',{name:'Đối chiếu trường dữ liệu',exact:true}).waitFor();
        await page.getByRole('dialog').getByText('Brand code: ALPHA',{exact:true}).waitFor();
        await page.getByRole('dialog').getByText('Brand code = BETA',{exact:true}).waitFor();
        await checkLayout(page,'Knowledge conflicts mobile');
        await page.keyboard.press('Escape');
        const evoRow=page.locator('.advanced-record').filter({hasText:'UI evolution fixture'});
        await page.locator('.advanced-record').filter({hasText:'UI executable fixture'}).getByRole('button',{name:'Cấu hình kiểm định'}).click();
        const skillDialog=page.getByRole('dialog');
        await skillDialog.locator('#skill-runtime-configure input[name="confirm"]').check();
        await skillDialog.getByRole('button',{name:'Kiểm thử và lưu phiên bản'}).click();
        await skillDialog.locator('#skill-runtime-run').waitFor();
        await checkLayout(page,'Executable skill mobile');
        await skillDialog.getByRole('button',{name:'Chạy kiểm định'}).click();
        await skillDialog.getByText('Đạt toàn bộ tiêu chí',{exact:true}).waitFor();
        await skillDialog.locator('[name="input"]').fill('{"quality":50}');
        await skillDialog.getByRole('button',{name:'Chạy kiểm định'}).click();
        await skillDialog.getByText('Chưa đạt toàn bộ tiêu chí',{exact:true}).waitFor();
        assert.equal(await page.evaluate(()=>document.activeElement?.id),'skill-runtime-result');
        await page.keyboard.press('Escape');
        await evoRow.locator('[data-act="evo-open"]').click();
        const evoDialog=page.getByRole('dialog');
        await evoDialog.waitFor();
        await checkLayout(page,'Evolution mobile');
        await evoDialog.locator('[name="source"]').fill('Owner fixture');
        await evoDialog.locator('[name="evidence"]').fill('Observed fixture');
        await evoDialog.locator('[name="value"]').fill('Improved procedure');
        await evoDialog.locator('[name="reason"]').fill('Clarify process');
        await evoDialog.getByRole('button',{name:'Tạo đề xuất cải tiến'}).click();
        await evoDialog.getByRole('button',{name:'Áp dụng',exact:true}).click();
        await evoDialog.locator('[name="reason"]').fill('Owner confirms fixture');
        await evoDialog.locator('[name="confirmed"]').check();
        await evoDialog.getByRole('button',{name:'Xác nhận',exact:true}).click();
        await evoDialog.getByRole('button',{name:'Khôi phục',exact:true}).waitFor();
        let evoState=await rest(page,'evolution/'+evoRecord.id+'?enterprise='+started.enterprise+'&project='+started.projects[0]);
        assert.equal(evoState.snapshot.values.content,'Improved procedure');
        await evoDialog.getByRole('button',{name:'Khôi phục',exact:true}).click();
        await evoDialog.locator('[name="reason"]').fill('Restore fixture');
        await evoDialog.locator('[name="confirmed"]').check();
        await evoDialog.getByRole('button',{name:'Xác nhận',exact:true}).click();
        await evoDialog.getByText('Đã khôi phục',{exact:true}).waitFor();
        evoState=await rest(page,'evolution/'+evoRecord.id+'?enterprise='+started.enterprise+'&project='+started.projects[0]);
        assert.equal(evoState.snapshot.values.content,'Original procedure');
        assert.equal(evoState.snapshot.revision,3);
        await page.setViewportSize({width:1440,height:900});
        await checkLayout(page,'Evolution desktop');
        await page.keyboard.press('Escape');
        console.log('PASS PLA-UI scoped evolution proposal, approval and rollback on mobile');
        // Real read-only performance evidence preview; never submit a paid model call in Chromium.
        await page.setViewportSize({width:390,height:844});
        await page.locator('.mobile-only').click();
        await page.locator('[data-act="nav"][data-id="intelligence"]').first().click();
        await page.getByRole('button',{name:'Sức khỏe vận hành',exact:true}).click();
        const healthDialog=page.getByRole('dialog');
        await healthDialog.getByRole('button',{name:'AI phân tích & đề xuất tối ưu'}).click();
        await healthDialog.getByText('Kế hoạch tối ưu gần đây',{exact:true}).waitFor();
        await healthDialog.getByText('Xem đầy đủ số liệu gửi AI',{exact:true}).click();
        await checkLayout(page,'Performance evidence mobile');
        await page.setViewportSize({width:1440,height:900});
        await checkLayout(page,'Performance evidence desktop');
        await healthDialog.getByRole('button',{name:'Thử nghiệm A/B & điều phối model',exact:true}).click();
        await healthDialog.getByText('Lịch sử thử nghiệm',{exact:true}).waitFor();
        await healthDialog.getByText('Bảo vệ điều phối tự động',{exact:true}).waitFor();
        await page.setViewportSize({width:390,height:844});
        await healthDialog.getByText('Xem 3 nhiệm vụ giả lập',{exact:true}).click();
        await checkLayout(page,'A/B trial preview mobile');
        await page.keyboard.press('Escape');
        console.log('PASS PLA-UI scoped system health, performance evidence and A/B trial preview');
        await page.getByRole('button',{name:'Mô phỏng khách hàng & phản biện',exact:true}).click();
        const customerDialog=page.getByRole('dialog');
        await customerDialog.getByText('Lịch sử mô phỏng của dự án',{exact:true}).waitFor();
        await checkLayout(page,'Customer simulation mobile');
        await page.keyboard.press('Escape');
        console.log('PASS PLA-UI customer simulation read-only entrypoint');
        await page.reload();
        await page.locator('.composer').waitFor();
        await page.getByRole('button',{name:'Họp nhân sự AI',exact:true}).click();
        await page.getByRole('dialog').getByText('Họp đa nhân sự AI',{exact:true}).waitFor();
        await page.getByRole('dialog').getByText('Yêu cầu khóa gửi đến AI',{exact:true}).waitFor();
        await checkLayout(page,'AI meeting mobile preview');
        await page.keyboard.press('Escape');
        console.log('PASS PLA-UI meeting preview from chat');
        // Fixture only supplies provider bytes and UI state; integration.php exercises actual server routes.
        const afid=420002, arid=420003, amid=420004, afpdf=420005, aHash='b'.repeat(64);
        const afTitle='Tài liệu đính kèm dài '+('nội-dung-'.repeat(18))+'.txt';
        const afContent='File text '+('dữ-liệu-'.repeat(80));
        const reviewFixture={id:arid,parent:conversation.id,kind:'task',state:'needs_review',title:'Chat advisory fixture',data:{type:'chat',answer_message:amid,chat_review_digest:aHash,gate:'needs_review',attachment_refs:[{id:afid,sha256:aHash}]}};
        let reviewed=false;
        const statePattern=url=>url.pathname.endsWith('/pla/v1/state');
        const historyPattern=url=>url.pathname.endsWith('/pla/v1/messages/'+conversation.id);
        const attachmentPattern=url=>url.pathname.endsWith('/pla/v1/chat-attachment/'+afid);
        const pdfPattern=url=>url.pathname.endsWith('/pla/v1/chat-attachment/'+afpdf);
        const reviewPattern=url=>url.pathname.endsWith('/pla/v1/chat-review/'+arid);
        await page.route(statePattern,async route=>{
            const response=await route.fetch(),state=await response.json();
            state.file.push({id:afpdf,parent:started.projects[0],kind:'file',state:'active',title:'PDF fixture',data:{category:'knowledge',mime:'application/pdf',size:1000}});
            state.file.push({id:afid,parent:started.projects[0],kind:'file',state:'active',title:afTitle,data:{category:'knowledge',mime:'text/plain',size:1000}});
            state.task.push(reviewed?{...reviewFixture,state:'done',data:{...reviewFixture.data,chat_decision:{decision:'reject',reason:'UI reason'}}}:reviewFixture);
            await route.fulfill({response,json:state});
        });
        await page.route(historyPattern,async route=>{
            const response=await route.fetch(),history=await response.json();
            await route.fulfill({response,json:[...history,{id:amid,role:'assistant',content:'Synthetic advisory for UI review',model:'gemini-fixture'}]});
        });
        await page.route(attachmentPattern,async route=>{
            assert.equal(new URL(route.request().url()).searchParams.get('conversation'),String(conversation.id));
            await route.fulfill({json:{conversation:conversation.id,reference:{id:afid,version:0,sha256:aHash},title:afTitle,format:'txt',size:1000,content:afContent}});
        });
        await page.route(pdfPattern,async route=>{
            await route.fulfill({json:{conversation:conversation.id,reference:{id:afpdf,version:0,sha256:aHash},title:'PDF fixture',format:'pdf',mode:'native',size:1000,data_uri:'data:application/pdf;base64,JVBERi0xLjQKJSVFT0Y='}});
        });
        await page.route(reviewPattern,async route=>{
            const input=route.request().postDataJSON();
            assert.deepEqual(input,{conversation:conversation.id,digest:aHash,decision:'reject',reason:'UI reason',confirm:true});
            reviewed=true;await route.fulfill({json:{id:arid,state:'done'}});
        });
        await page.setViewportSize({width:320,height:640});
        await page.reload();await page.locator('.composer').waitFor();
        await page.getByRole('button',{name:'Thêm tài liệu vào dự án',exact:true}).click();
        await page.getByRole('button',{name:'Chọn tệp đưa vào chat',exact:true}).click();
        const attachmentDialog=page.getByRole('dialog');
        await attachmentDialog.getByText('Đính kèm tài liệu vào chat',{exact:true}).waitFor();
        await attachmentDialog.locator('section.card').filter({hasText:afTitle}).getByRole('button',{name:'Xem nội dung'}).click();
        await attachmentDialog.getByText(aHash,{exact:true}).waitFor();
        await checkLayout(page,'Attachment full preview mobile');
        await attachmentDialog.locator('input[name="confirm"]').check();
        await attachmentDialog.getByRole('button',{name:'Đính kèm vào yêu cầu'}).click();
        await page.locator('.composer').getByText('Đính kèm: '+afTitle,{exact:true}).waitFor();
        await checkLayout(page,'Attached long name mobile');
        await page.locator('.composer').getByRole('button',{name:'Bỏ tệp',exact:true}).click();
        assert.equal(await page.locator('.composer').getByRole('button',{name:'Bỏ tệp',exact:true}).count(),0);
        await page.getByRole('button',{name:'Thêm tài liệu vào dự án',exact:true}).click();
        await page.getByRole('button',{name:'Chọn tệp đưa vào chat',exact:true}).click();
        await attachmentDialog.locator('section.card').filter({hasText:'PDF fixture'}).getByRole('button',{name:'Xem nội dung'}).click();
        await attachmentDialog.getByRole('link',{name:'Tải PDF gốc'}).waitFor();
        assert.equal(await attachmentDialog.getByRole('link',{name:'Tải PDF gốc'}).getAttribute('download'),'attachment.pdf');
        await checkLayout(page,'PDF consent mobile');
        await attachmentDialog.locator('input[name="confirm"]').check();
        await attachmentDialog.getByRole('button',{name:'Đính kèm vào yêu cầu'}).click();
        await page.locator('.composer').getByText('Đính kèm: PDF fixture',{exact:true}).waitFor();
        await page.locator('.composer').getByRole('button',{name:'Bỏ tệp',exact:true}).click();
        await page.locator('.message').filter({hasText:'Synthetic advisory for UI review'}).getByRole('button',{name:'Xem và quyết định'}).click();
        const reviewDialog=page.getByRole('dialog');
        await reviewDialog.getByText('Synthetic advisory for UI review',{exact:true}).waitFor();
        await checkLayout(page,'Chat review mobile');
        await reviewDialog.locator('select[name="decision"]').selectOption('reject');
        await reviewDialog.locator('textarea[name="reason"]').fill('UI reason');
        await reviewDialog.locator('input[name="confirm"]').check();
        await reviewDialog.getByRole('button',{name:'Lưu quyết định'}).click();
        await page.getByText('Đã bác bỏ bản tư vấn · UI reason',{exact:true}).waitFor();
        assert.equal(reviewed,true);
        await page.unroute(statePattern);await page.unroute(historyPattern);await page.unroute(attachmentPattern);await page.unroute(pdfPattern);await page.unroute(reviewPattern);
        console.log('PASS PLA-UI full attachment consent and inline chat decision');
        // Archive browser: provider fixture, scoped to the selected conversation, long content on mobile.
        await rest(page,'node/'+started.enterprise,'PATCH',{ai_allowed:true});
        const archiveId=420001,archiveHash='a'.repeat(64);
        const archiveSource=await rest(page,'conversation','POST',{project:started.projects[0],title:'Archived source fixture'});
        const archivePattern=url=>[conversation.id,archiveSource.id].some(id=>url.pathname.endsWith('/pla/v1/memory-archive/'+id));
        await page.route(archivePattern,async route=>{
            const url=new URL(route.request().url());
            if(url.searchParams.has('segment')){
                assert.equal(url.searchParams.get('segment'),String(archiveId));
                return route.fulfill({json:{segment:archiveId,sha256:archiveHash,compacted:true,messages:[{role:'user',content:'Archived '+('dữ-liệu-'.repeat(90)),created:'2026-12-04 10:00:00',model:''}]}});
            }
            return route.fulfill({json:{segments:[{id:archiveId,title:'Archive fixture',data:{verified_at:'2026-12-04',sha256:archiveHash,compacted_at:'2026-12-04'}}],next_before:null,retain_local:100}});
        });
        await page.setViewportSize({width:320,height:640});
        await page.reload();
        await page.locator('.composer').waitFor();
        await page.locator('.mobile-only').click();
        await page.locator('[data-act="nav"][data-id="knowledge"]').first().click();
        await page.getByRole('button',{name:'Lịch sử lưu trên Drive'}).click();
        const archiveDialog=page.getByRole('dialog');
        await archiveDialog.getByText('Archive fixture',{exact:true}).waitFor();
        await checkLayout(page,'Archive index mobile');
        assert.equal(await archiveDialog.getByRole('button',{name:'Giải phóng bản sao'}).count(),0);
        const searchPattern=url=>url.pathname.endsWith('/pla/v1/memory-search/'+conversation.id);
        await page.route(searchPattern,async route=>{
            const body=route.request().postDataJSON();
            assert.equal(body.query,'Archive phrase');
            if(body.before===0)return route.fulfill({json:{status:'unreadable',segment:archiveId+1,conversation:conversation.id,conversation_title:'Unreadable fixture',matches:[],match_count:0,next_before:archiveId+1}});
            assert.equal(body.before,archiveId+1);
            return route.fulfill({json:{status:'verified',segment:archiveId,conversation:archiveSource.id,conversation_title:'Archive fixture',sha256:archiveHash,match_count:1,next_before:null,matches:[{message:1,role:'user',created:'2026-12-04 10:00:00',excerpt:'Archive phrase '+('dữ-liệu-'.repeat(30))}]}});
        });
        await archiveDialog.getByRole('button',{name:'Tìm lịch sử trong dự án'}).click();
        await archiveDialog.getByRole('textbox',{name:'Từ khóa'}).fill('Archive phrase');
        await archiveDialog.getByRole('button',{name:'Tìm từ đoạn mới nhất'}).click();
        await archiveDialog.getByText('Không đọc được hoặc checksum không hợp lệ',{exact:false}).waitFor();
        await archiveDialog.getByRole('button',{name:'Tìm trong đoạn cũ hơn'}).click();
        await archiveDialog.getByText('Archive phrase '+('dữ-liệu-'.repeat(30)),{exact:true}).waitFor();
        await checkLayout(page,'Archive search mobile');
        await archiveDialog.getByRole('button',{name:'Mở đoạn đã xác minh'}).click();
        await archiveDialog.getByText('SHA-256: '+archiveHash,{exact:true}).waitFor();
        await page.unroute(searchPattern);
        await archiveDialog.getByText('Nguồn: hội thoại khác cùng dự án #'+archiveSource.id+'.',{exact:true}).waitFor();
        await checkLayout(page,'Archived long content mobile');
        await page.setViewportSize({width:1440,height:900});
        await checkLayout(page,'Archive desktop');
        page.once('dialog',dialog=>dialog.accept());
        await archiveDialog.getByRole('button',{name:'Dùng cho yêu cầu chat tiếp theo'}).click();
        await page.locator('.composer').getByText('Đoạn Drive #'+archiveId+' · dùng cho yêu cầu tiếp theo',{exact:true}).waitFor();
        await page.setViewportSize({width:320,height:640});
        await checkLayout(page,'Archive attachment mobile');
        await page.getByRole('button',{name:'Bỏ lịch sử',exact:true}).click();
        assert.equal(await page.locator('.composer').getByRole('button',{name:'Bỏ lịch sử',exact:true}).count(),0);
        await page.setViewportSize({width:1440,height:900});
        await rest(page,'node/'+started.enterprise,'PATCH',{ai_allowed:false});
        await page.unroute(archivePattern);
        console.log('PASS PLA-UI scoped archive index and long content on mobile and desktop');
        // Explicit carryover picker: same-project source, full preview, selection and removal.
        const carrySource=await rest(page,'conversation','POST',{project:started.projects[0],title:'Carry source browser fixture'});
        const carryText='Nội dung kế thừa '+('dài-'.repeat(100));
        await page.route(url=>url.pathname.endsWith('/pla/v1/conversation-context/'+conversation.id),async route=>{
            assert.equal(new URL(route.request().url()).searchParams.get('source'),String(carrySource.id));
            return route.fulfill({json:{target:conversation.id,source:carrySource.id,messages:[{reference:{source:carrySource.id,message:420010,sha256:'c'.repeat(64)},role:'user',content:carryText,created:'2026-12-06 12:00:00',model:''}],max_messages:3,max_bytes:9000}});
        });
        await page.reload();await page.locator('.composer').waitFor();
        await page.setViewportSize({width:320,height:640});
        await page.getByRole('button',{name:'Kế thừa hội thoại',exact:true}).click();
        const carryDialog=page.getByRole('dialog');
        await carryDialog.getByText('Carry source browser fixture',{exact:true}).locator('..').getByRole('button',{name:'Xem tin nhắn'}).click();
        await carryDialog.getByText(carryText,{exact:true}).waitFor();
        await checkLayout(page,'Carry preview mobile');
        await carryDialog.locator('input[name=carry]').check();
        await carryDialog.locator('input[name=confirm]').check();
        await carryDialog.getByRole('button',{name:'Dùng ngữ cảnh đã chọn'}).click();
        await page.locator('.composer').getByText('1 tin nhắn kế thừa · yêu cầu tiếp theo',{exact:true}).waitFor();
        await checkLayout(page,'Carry selection mobile');
        await page.getByRole('button',{name:'Bỏ kế thừa'}).click();
        assert.equal(await page.getByRole('button',{name:'Bỏ kế thừa'}).count(),0);
        await page.setViewportSize({width:1440,height:900});
        await page.unroute(url=>url.pathname.endsWith('/pla/v1/conversation-context/'+conversation.id));
        console.log('PASS PLA-UI explicit conversation carryover picker');
        // Exercise real Developer Studio draft editing and isolated static preview.
        await page.reload();
        await page.locator('[data-act="nav"][data-id="artifacts"]').click();
        await page.getByRole('button',{name:'Media Studio',exact:true}).click();
        await page.getByRole('dialog',{name:'Professional Media Studio · Video ảnh'}).waitFor();
        await page.setViewportSize({width:320,height:640});
        await checkLayout(page,'Media Studio mobile');
        await page.keyboard.press('Escape');
        assert.equal(await page.locator('#media-studio-host').count(),0);
        await page.setViewportSize({width:1440,height:900});
        await page.getByRole('button',{name:'Developer Studio',exact:true}).click();
        const developer=page.getByRole('dialog');
        await developer.getByRole('button',{name:'Tạo gói mã',exact:true}).click();
        await developer.getByLabel('Tên gói mã').fill('Developer browser fixture');
        const devContent=developer.locator('[name="content"]');
        await devContent.fill('<link rel="stylesheet" href="style.css"><h1 id="fixture">Static preview fixture</h1><script>document.body.innerHTML="SCRIPT_EXECUTED"</script><img src="https://preview.invalid/pixel"><a href="https://preview.invalid/navigation">Link</a>');
        await developer.getByRole('button',{name:'style.css',exact:true}).click();
        await devContent.fill('h1{color:rgb(12,34,56)}');
        await developer.getByLabel('Đường dẫn file mới').fill('assets/'+('long-name-'.repeat(12))+'file.js');
        await developer.getByRole('button',{name:'Thêm file',exact:true}).click();
        await devContent.fill('console.log("not executed")');
        await developer.getByRole('button',{name:'index.html',exact:true}).click();
        assert.ok((await devContent.inputValue()).includes('Static preview fixture'));
        let unexpectedPreviewRequests=0;
        await page.route('https://preview.invalid/**',async route=>{unexpectedPreviewRequests++;await route.abort();});
        await developer.getByRole('button',{name:'Xem HTML tĩnh',exact:true}).click();
        const previewFrame=developer.frameLocator('#code-preview iframe');
        await previewFrame.getByText('Static preview fixture',{exact:true}).waitFor();
        assert.equal(await previewFrame.locator('#fixture').evaluate(el=>getComputedStyle(el).color),'rgb(12, 34, 56)');
        assert.equal(await previewFrame.locator('script').count(),0);
        assert.equal(await previewFrame.locator('img').getAttribute('src'),null);
        assert.equal(await previewFrame.locator('a').getAttribute('href'),null);
        assert.equal(await developer.locator('#code-preview iframe').getAttribute('sandbox'),'');
        assert.equal(unexpectedPreviewRequests,0);
        await page.setViewportSize({width:320,height:640});
        await checkLayout(page,'Developer source editor mobile');
        await page.setViewportSize({width:1440,height:900});
        await checkLayout(page,'Developer source editor desktop');
        await page.unroute('https://preview.invalid/**');
        await page.keyboard.press('Escape');
        console.log('PASS PLA-UI multi-file draft and isolated HTML/CSS preview');
        // Browser fixture for GitHub import/build evidence; backend validation is covered by MariaDB integration.
        const ghSnapshot=420010,ghCommit='a'.repeat(40),ghBlob='b'.repeat(40);
        const githubRepo='fixture-org/web';
        await page.route(url=>url.pathname.includes('/pla/v1/github-snapshots'),async route=>{
            const u=new URL(route.request().url());
            if(u.pathname.endsWith('/github-snapshots')){
                assert.equal(u.searchParams.get('project'),String(started.projects[0]));
                return route.fulfill({json:[{id:ghSnapshot,data:{repo:githubRepo,commit:ghCommit,files:[{path:'index.html',blob:ghBlob,size:30}]}}]});
            }
            if(u.pathname.endsWith('/file')){
                assert.equal(u.searchParams.get('path'),'index.html');assert.equal(u.searchParams.get('project'),String(started.projects[0]));
                return route.fulfill({json:{snapshot:ghSnapshot,commit:ghCommit,path:'index.html',blob:ghBlob,content:'<h1>Imported fixture</h1>'}});
            }
            if(u.pathname.endsWith('/builds'))return route.fulfill({json:[{id:420011,data:{repo:githubRepo,run_id:901,run_attempt:1,commit:ghCommit,workflow:'.github/workflows/build.yml',status:'completed',conclusion:'success',checked_at:'2026-12-04T08:00:00Z',artifact_listing:'complete',artifacts:[{name:'fixture.zip',bytes:100,expired:false,digest:'sha256:'+'c'.repeat(64),bytes_verified:false}]}}]});
            return route.fulfill({status:404,json:{}});
        });
        await page.getByRole('button',{name:'Developer Studio',exact:true}).click();
        await page.getByRole('button',{name:'Nguồn GitHub & Build',exact:true}).click();
        const githubDialog=page.getByRole('dialog');
        await githubDialog.getByText(githubRepo,{exact:true}).waitFor();
        await page.setViewportSize({width:320,height:640});
        await checkLayout(page,'GitHub source selection mobile');
        await githubDialog.getByRole('button',{name:'Kiểm tra build',exact:true}).click();
        await githubDialog.getByText('Run #901 · attempt 1',{exact:true}).waitFor();
        await checkLayout(page,'GitHub build metadata mobile');
        await githubDialog.getByRole('button',{name:'Quay lại nguồn GitHub',exact:true}).click();
        await githubDialog.getByRole('button',{name:'Nhập vào bản nháp',exact:true}).click();
        await githubDialog.getByLabel('Tên gói mã').waitFor();
        assert.equal(await githubDialog.locator('[name="content"]').inputValue(),'<h1>Imported fixture</h1>');
        await checkLayout(page,'GitHub imported draft mobile');
        await page.setViewportSize({width:1440,height:900});
        await checkLayout(page,'GitHub imported draft desktop');
        await page.keyboard.press('Escape');
        await page.unroute(url=>url.pathname.includes('/pla/v1/github-snapshots'));
        console.log('PASS PLA-UI GitHub source import and build evidence on mobile and desktop');
        const brandId = 420000;
        const encodedPhoto = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO9B0AsAAAAASUVORK5CYII=';
        const selectedProject = started.projects[0];
        await page.route(url => url.pathname.endsWith('/pla/v1/state'), async route => {
            const response = await route.fetch();
            const state = await response.json();
            state.file.push({ id:brandId, parent:selectedProject, state:'active', title:'Ảnh thương hiệu thử nghiệm',
                data:{ category:'brand', mime:'image/png', size:68, drive_id:'fixture' } });
            await route.fulfill({ response, json:state });
        });
        await page.route(url => url.pathname.endsWith('/pla/v1/brand-image/'+brandId), async route => {
            const scope = new URL(route.request().url()).searchParams.get('project');
            if (scope !== String(selectedProject)) return route.fulfill({ status:404, json:{} });
            return route.fulfill({ json: { title:'Ảnh thương hiệu thử nghiệm', mime:'image/png', width:1, height:1, base64:encodedPhoto } });
        });
        await page.reload();
        await page.locator('[data-act="nav"][data-id="artifacts"]').click();
        await page.getByRole('button', { name: 'Tạo sản phẩm' }).click();
        const artifact = page.getByRole('dialog');
        await artifact.getByLabel('Định dạng').selectOption('svg');
        const file = 'data:image/png;base64,' + encodedPhoto;
        const svgSource = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><g id="layer-shape" style="opacity:0.5"><rect width="20" height="20"/></g><defs id="paint"/><image id="layer-photo" width="20" height="20" href="${file}"/></svg>`;
        const source = artifact.getByRole('textbox', { name: 'Nội dung' });
        await source.fill(svgSource);
        await artifact.getByRole('button', { name: 'Chỉnh lớp SVG' }).click();
        await checkLayout(page, 'SVG layers');
        const shape = artifact.locator('[data-layer-row="0"]');
        await shape.getByRole('textbox').fill('Hình nền');
        await shape.getByRole('button', { name: 'Ẩn lớp' }).click();
        assert.match(await source.inputValue(), /display: none !important/);
        await shape.getByRole('button', { name: 'Hiện lớp' }).click();
        assert.match(await source.inputValue(), /opacity: 0.5/);
        assert.doesNotMatch(await source.inputValue(), /display: none/);
        await shape.getByRole('button', { name: 'Đưa lên trên' }).click();
        const edited = await source.evaluate(element => {
            const document = new DOMParser().parseFromString(element.value, 'image/svg+xml');
            return {
                order: Array.from(document.documentElement.children, node => node.id),
                photo: document.getElementById('layer-photo').getAttribute('href'),
                name: document.getElementById('layer-shape').getAttribute('data-pla-layer-name')
            };
        });
        assert.deepEqual(edited, { order: ['layer-photo', 'paint', 'layer-shape'], photo: file, name: 'Hình nền' });
        await artifact.locator('iframe[sandbox]').waitFor();
        await artifact.getByRole('button', { name: 'Chèn ảnh thương hiệu' }).click();
        await artifact.locator('[data-layer-row="2"]').waitFor();
        const inserted = await source.evaluate(element => {
            const design = new DOMParser().parseFromString(element.value, 'image/svg+xml');
            const photo = design.documentElement.lastElementChild;
            return { original:photo.getAttribute('href'), label:photo.getAttribute('data-pla-layer-name') };
        });
        assert.deepEqual(inserted, { original:file, label:'Ảnh thương hiệu thử nghiệm' });
        await artifact.getByRole('button',{name:'Thêm hình tròn'}).click();
        const properties=artifact.locator('#svg-properties');
        await properties.locator('[data-svg-property="cx"]').fill('12');
        await properties.locator('[data-svg-property="fill"]').fill('#ff8800');
        await properties.locator('[data-svg-property="opacity"]').fill('0.6');
        await properties.getByRole('button',{name:'Áp dụng thuộc tính'}).click();
        const vector=await source.evaluate(el=>{
            const xml=new DOMParser().parseFromString(el.value,'image/svg+xml'),circle=xml.documentElement.lastElementChild;
            return {kind:circle.localName,cx:circle.getAttribute('cx'),fill:circle.style.fill,opacity:circle.style.opacity,photo:xml.getElementById('layer-photo').getAttribute('href')};
        });
        assert.equal(vector.kind,'circle');
        assert.equal(vector.cx,'12');assert.ok(['#ff8800','rgb(255, 136, 0)'].includes(vector.fill));assert.equal(vector.opacity,'0.6');assert.equal(vector.photo,file);
        const changedSvg=await source.inputValue();
        await artifact.getByRole('button',{name:'Hoàn tác',exact:true}).click();
        assert.notEqual(await source.inputValue(),changedSvg);
        await artifact.getByRole('button',{name:'Làm lại',exact:true}).click();
        assert.equal(await source.inputValue(),changedSvg);
        await artifact.getByLabel('Chiều rộng xem trước').selectOption('1440');
        assert.equal(await artifact.locator('iframe[sandbox]').evaluate(el=>el.style.width),'1440px');
        await artifact.getByLabel('Chiều rộng xem trước').selectOption('auto');
        await page.setViewportSize({width:320,height:640});
        await checkLayout(page,'Vector properties mobile');
        await page.setViewportSize({width:1440,height:900});
        await checkLayout(page,'Vector properties desktop');
        await source.fill('<!DOCTYPE svg><svg xmlns="http://www.w3.org/2000/svg"/>');
        await artifact.getByRole('button', { name: 'Chỉnh lớp SVG' }).click();
        await page.getByRole('status').filter({ hasText: 'DOCTYPE' }).waitFor();
        console.log('PASS PLA-UI SVG layer edits and brand asset insertion retain original pixels and sandboxed preview');
        await page.keyboard.press('Escape');
        await page.locator('[data-act="nav"][data-id="enterprises"]').first().click();
        await page.getByRole('button',{name:'Tạo doanh nghiệp',exact:true}).click();
        const setupDialog=page.getByRole('dialog');
        await setupDialog.locator('[name="name"]').fill('Template fixture');
        page.once('dialog',dialog=>dialog.accept());
        await setupDialog.locator('#setup-document').setInputFiles({name:'setup-fixture.txt',mimeType:'text/plain',buffer:Buffer.from('Setup authorized local excerpt')});
        await setupDialog.locator('.card').filter({hasText:'setup-fixture.txt'}).getByText('Xem đoạn trích',{exact:true}).click();
        await setupDialog.getByText('Setup authorized local excerpt',{exact:true}).waitFor();
        await setupDialog.locator('#setup-document-offset').fill('7');
        page.once('dialog',dialog=>dialog.accept());
        await setupDialog.locator('#setup-document').setInputFiles({name:'setup-offset.txt',mimeType:'text/plain',buffer:Buffer.from('prefix LATE_EXCERPT')});
        await setupDialog.locator('.card').filter({hasText:'setup-offset.txt'}).getByText('Xem đoạn trích',{exact:true}).click();
        await setupDialog.getByText('LATE_EXCERPT',{exact:true}).waitFor();
        await setupDialog.getByRole('button',{name:'Tiếp tục'}).click();
        await setupDialog.getByRole('button',{name:'AI gợi ý câu hỏi'}).waitFor();
        await setupDialog.getByRole('button',{name:'Tiếp tục'}).click();
        await setupDialog.getByRole('button',{name:'Mẫu chức danh theo ngành'}).click();
        await setupDialog.getByText('Logistics / phân phối',{exact:true}).waitFor();
        await setupDialog.locator('.card').filter({hasText:'Nha khoa / phòng khám'}).getByRole('button',{name:'Xem mẫu'}).click();
        await setupDialog.getByRole('button',{name:'Dùng mẫu này'}).waitFor();
        await page.setViewportSize({width:390,height:844});
        await checkLayout(page,'Industry catalog mobile');
        await setupDialog.getByRole('button',{name:'Dùng mẫu này'}).click();
        await setupDialog.getByText('Điều phối trải nghiệm bệnh nhân',{exact:true}).waitFor();
        await setupDialog.getByRole('button',{name:'Tiếp tục'}).click();
        await setupDialog.getByText('CRM và trải nghiệm bệnh nhân',{exact:true}).waitFor();
        await checkLayout(page,'Industry project proposal mobile');
        await page.keyboard.press('Escape');
        console.log('PASS PLA-UI local industry template selection without AI or activation');
        assert.deepEqual(errors, []);
        console.log('PASS PLA-UI system color scheme, installable manifest assets, worker and JavaScript errors');
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
