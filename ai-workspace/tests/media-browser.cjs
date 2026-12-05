const assert = require('node:assert/strict');
const path = require('node:path');
const { chromium } = require('playwright');
(async()=>{
    const browser=await chromium.launch({executablePath:process.env.PLA_TEST_CHROMIUM||undefined,headless:true,args:['--no-sandbox']});
    try{
        const page=await browser.newPage({viewport:{width:320,height:640}});
        const errors=[];page.on('pageerror',e=>errors.push(e.message));
        await page.route('http://localhost/media-fixture',route=>route.fulfill({contentType:'text/html',body:'<main id="host"></main>'}));
        await page.goto('http://localhost/media-fixture');
        await page.addStyleTag({path:path.join(__dirname,'../wp-content/themes/projifylab/assets/app.css')});
        await page.addScriptTag({path:path.join(__dirname,'../wp-content/themes/projifylab/assets/media-studio.js')});
        const images=await page.evaluate(()=>{
            window.disposeMedia=window.PLA_MEDIA_STUDIO.mount(document.querySelector('#host'));
            const c=document.createElement('canvas');c.width=c.height=16;const ctx=c.getContext('2d');
            return ['red','blue'].map(color=>{ctx.fillStyle=color;ctx.fillRect(0,0,16,16);return c.toDataURL('image/png').split(',')[1];});
        });
        const input=page.locator('[data-media="files"]'),status=page.locator('[data-media="status"]'),rows=page.locator('[data-media="timeline"] article');
        await input.setInputFiles([{name:'invalid.svg',mimeType:'image/png',buffer:Buffer.from('<svg onload="alert(1)">bad</svg>')},{name:'red.png',mimeType:'image/png',buffer:Buffer.from(images[0],'base64')},{name:'blue.png',mimeType:'image/png',buffer:Buffer.from(images[1],'base64')}]);
        await page.waitForFunction(()=>document.querySelector('[data-media="status"]').textContent.includes('từ chối 1'));
        assert.equal(await rows.count(),2);
        await rows.nth(0).getByLabel('Thời lượng (giây)').fill('1');
        await rows.nth(1).getByLabel('Thời lượng (giây)').fill('1');
        await rows.nth(1).getByLabel('Thời lượng (giây)').press('Tab');
        await page.getByLabel('Tỷ lệ khung hình').selectOption('1:1');
        await rows.nth(0).getByRole('button',{name:'Xuống'}).click();
        assert.ok((await rows.nth(0).innerText()).includes('blue.png'));
        const pixel=()=>page.locator('canvas').evaluate(c=>Array.from(c.getContext('2d').getImageData(c.width/2,c.height/2,1,1).data));
        assert.deepEqual(await pixel(),[0,0,255,255]);
        await page.locator('[data-media="seek"]').evaluate(e=>{e.value=1.5;e.dispatchEvent(new Event('input'));});
        assert.deepEqual(await pixel(),[255,0,0,255]);
        await rows.nth(0).getByLabel('Chuyển cảnh').selectOption('fade');
        await page.locator('[data-media="seek"]').evaluate(e=>{e.value=.75;e.dispatchEvent(new Event('input'));});
        const mix=await pixel();assert.ok(mix[0]>100&&mix[2]>100,'crossfade actually composites frames');
        const exportButton=page.getByRole('button',{name:'Xuất video WebM'});
        assert.ok(await exportButton.isEnabled(),'Chromium supports real WebM capture');
        await exportButton.click();
        await page.getByRole('button',{name:'Dừng',exact:true}).click();
        assert.equal(await page.locator('[data-media="download"]').isVisible(),false);
        await exportButton.click();
        await page.waitForFunction(()=>!document.querySelector('[data-media="download"]').hidden,{},{timeout:15000});
        assert.match(await status.innerText(),/720 × 720/);
        const result=await page.locator('[data-media="download"]').evaluate(async a=>{
            const b=await (await fetch(a.href)).arrayBuffer();
            return {size:b.byteLength,header:Array.from(new Uint8Array(b.slice(0,4))),name:a.download};
        });
        assert.ok(result.size>1000);
        assert.deepEqual(result.header,[26,69,223,163]); // EBML container, not a renamed image
        assert.equal(result.name,'projifylab-media.webm');
        await rows.nth(0).getByLabel('Chú thích').fill('Sửa để vô hiệu kết quả cũ');
        assert.equal(await page.locator('[data-media="download"]').isVisible(),false);
        await exportButton.click();
        await page.evaluate(()=>{window.disposeMedia();document.querySelector('#host').remove();});
        await page.waitForTimeout(300);
        // Cloud fixture: actual browser SHA verification, version read and reference-only writes.
        await page.evaluate(({image,sha})=>{
            const host=document.createElement('main');host.id='host';document.body.append(host);
            const data={title:'Brand fixture',mime:'image/png',base64:image,sha256:sha};
            const manifest={schema:1,ratio:'9:16',clips:[{file:123,sha256:sha,seconds:2,caption:'Saved caption',transition:'cut'}]};
            window.mediaWrites=[];window.badBrand=false;
            const node={id:900,title:'Saved timeline',data:{version:2,versions:[{version:1}]}};
            window.disposeMedia=window.PLA_MEDIA_STUDIO.mount(host,{
                saved:node,brands:[{file:123,title:'Brand fixture',sha256:sha}],
                readBrand:async()=>window.badBrand?{...data,base64:'YWJj'}:data,
                load:async()=>({verified:true,format:'media',artifact:node,content:JSON.stringify(manifest)}),
                save:async d=>{window.mediaWrites.push(d);return {...node,data:{version:3,versions:[{version:1},{version:2}]}};}
            });
        },{image:images[0],sha:require('node:crypto').createHash('sha256').update(Buffer.from(images[0],'base64')).digest('hex')});
        await page.waitForFunction(()=>document.querySelector('[data-media="status"]').textContent.includes('Đã mở và kiểm tra v2'));
        assert.equal(await rows.count(),1);
        assert.equal(await rows.nth(0).getByLabel('Chú thích').inputValue(),'Saved caption');
        await rows.nth(0).getByLabel('Chú thích').fill('Edited');
        await page.getByRole('button',{name:'Lưu phiên bản timeline'}).click();
        await page.waitForFunction(()=>document.querySelector('[data-media="status"]').textContent.includes('timeline v3'));
        const write=await page.evaluate(()=>window.mediaWrites[0]);
        assert.equal(write.base_version,2);assert.equal(write.id,900);
        assert.equal(JSON.parse(write.content).clips[0].caption,'Edited');
        assert.equal(Object.keys(JSON.parse(write.content).clips[0]).length,5);
        assert.ok(!write.content.includes(images[0]));
        await page.evaluate(()=>window.badBrand=true);
        await page.getByRole('button',{name:'Thêm ảnh thương hiệu'}).click();
        await page.waitForFunction(()=>document.querySelector('[data-media="status"]').textContent.includes('Định dạng ảnh không hợp lệ'));
        assert.equal(await rows.count(),1);
        await input.setInputFiles([{name:'local.png',mimeType:'image/png',buffer:Buffer.from(images[1],'base64')}]);
        await page.waitForFunction(()=>document.querySelector('[data-media="status"]').textContent.includes('Đã thêm 1'));
        assert.ok(await page.getByRole('button',{name:'Lưu phiên bản timeline'}).isDisabled());
        await page.evaluate(()=>window.disposeMedia());
        assert.deepEqual(errors,[]);
        console.log('PASS Media Studio: import rejection, reorder, seek, crossfade, cancellation, real WebM bytes and decode, stale output invalidation and disposal');
    }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
