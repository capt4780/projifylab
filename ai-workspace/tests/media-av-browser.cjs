const assert = require('node:assert/strict');
const path = require('node:path');
const fs = require('node:fs');
const os = require('node:os');
const {execFileSync} = require('node:child_process');
const {chromium} = require('playwright');
const tmp=fs.mkdtempSync(path.join(os.tmpdir(),'pla-av-'));
function ffmpeg(args){return execFileSync('ffmpeg',['-hide_banner','-loglevel','error','-y',...args],{maxBuffer:10*1024*1024});}
function probe(file){return JSON.parse(execFileSync('ffprobe',['-v','error','-show_streams','-show_format','-of','json',file],{encoding:'utf8'}));}
(async()=>{
    let browser;
    try{
        const source=path.join(tmp,'source.webm'),audio=path.join(tmp,'tone.wav');
        ffmpeg(['-f','lavfi','-i','color=c=red:s=160x120:r=24:d=1','-f','lavfi','-i','color=c=blue:s=160x120:r=24:d=2','-filter_complex','[0:v][1:v]concat=n=2:v=1:a=0','-c:v','libvpx','-threads','1',source]);
        ffmpeg(['-f','lavfi','-i','sine=frequency=440:sample_rate=44100:duration=4','-c:a','pcm_s16le',audio]);
        browser=await chromium.launch({executablePath:process.env.PLA_TEST_CHROMIUM||undefined,headless:true,args:['--no-sandbox']});
        const page=await browser.newPage({viewport:{width:320,height:640}});
        const errors=[];page.on('pageerror',e=>errors.push(e.message));
        await page.route('http://localhost/media-av',route=>route.fulfill({contentType:'text/html',body:'<main id="host"></main>'}));
        await page.goto('http://localhost/media-av');
        await page.addStyleTag({path:path.join(__dirname,'../wp-content/themes/projifylab/assets/app.css')});
        await page.addScriptTag({path:path.join(__dirname,'../wp-content/themes/projifylab/assets/media-studio.js')});
        await page.evaluate(()=>window.disposeMedia=window.PLA_MEDIA_STUDIO.mount(document.querySelector('#host')));
        const status=page.locator('[data-media="status"]'),row=page.locator('[data-media="timeline"] article');
        const videos=page.locator('[data-media="videos"]');
        await videos.setInputFiles([{name:'fake.webm',mimeType:'video/webm',buffer:Buffer.from('this is not a video file')},{name:'source.webm',mimeType:'video/webm',buffer:fs.readFileSync(source)}]);
        await page.waitForFunction(()=>document.querySelector('[data-media="status"]').textContent.includes('Đã thêm 1 video'));
        assert.match(await status.innerText(),/từ chối 1/);
        assert.equal(await row.count(),1);
        assert.equal(await row.locator('option[value=fade]').evaluate(el=>el.disabled),true);
        assert.equal(await row.locator('select').inputValue(),'cut');
        // Trim the red first second; center must decode blue from the source.
        await row.getByLabel('Bắt đầu lấy từ (giây)').fill('1');
        await row.getByLabel('Bắt đầu lấy từ (giây)').press('Tab');
        await page.waitForFunction(()=>{const c=document.querySelector('canvas');const p=c.getContext('2d').getImageData(c.width/2,c.height/2,1,1).data;return p[2]>180&&p[0]<60;});
        // Add an image after the video, making a mixed timeline.
        const image=await page.evaluate(()=>{const c=document.createElement('canvas');c.width=c.height=16;const x=c.getContext('2d');x.fillStyle='#00ff00';x.fillRect(0,0,16,16);return c.toDataURL('image/png').split(',')[1];});
        await page.locator('[data-media="files"]').setInputFiles([{name:'green.png',mimeType:'image/png',buffer:Buffer.from(image,'base64')}]);
        await page.waitForFunction(()=>document.querySelectorAll('[data-media="timeline"] article').length===2);
        await row.nth(1).getByLabel('Thời lượng (giây)').fill('1');
        await row.nth(1).getByLabel('Thời lượng (giây)').press('Tab');
        await page.locator('[data-media="audio"]').setInputFiles(audio);
        await page.waitForFunction(()=>document.querySelector('[data-media="status"]').textContent.includes('Đã thêm nhạc nền'));
        assert.match(await page.locator('[data-media="audio-name"]').innerText(),/tone.wav/);
        await page.getByLabel('Tỷ lệ khung hình').selectOption('1:1');
        const output=page.locator('[data-media="download"]');
        async function exportFile(format){
            await page.getByLabel('Định dạng xuất').selectOption(format);
            await page.getByRole('button',{name:'Xuất video '+format.toUpperCase()}).click();
            await page.waitForFunction(()=>!document.querySelector('[data-media="download"]').hidden||document.querySelector('[data-media="stop"]').disabled,{},{timeout:20000});
            if(!await output.isVisible())throw Error(await status.innerText());
            const result=await output.evaluate(async a=>({name:a.download,bytes:Array.from(new Uint8Array(await(await fetch(a.href)).arrayBuffer()))}));
            assert.equal(result.name,'projifylab-media.'+format);
            const file=path.join(tmp,result.name);fs.writeFileSync(file,Buffer.from(result.bytes));return file;
        }
        function verify(file){
            const meta=probe(file),video=meta.streams.find(s=>s.codec_type==='video'),track=meta.streams.find(s=>s.codec_type==='audio');
            assert.ok(video&&track,'output contains both real video and audio streams');
            assert.equal(video.width,720);assert.equal(video.height,720);
            const pcm=ffmpeg(['-i',file,'-vn','-ac','1','-f','s16le','pipe:1']);
            assert.ok(pcm.length>44100*2,'output has audio samples');
            let peak=0;for(let i=0;i+1<pcm.length;i+=2)peak=Math.max(peak,Math.abs(pcm.readInt16LE(i)));
            assert.ok(peak>300,'audio is not silent');
            const frame=(time)=>ffmpeg(['-i',file,'-ss',String(time),'-frames:v','1','-vf','crop=2:2:359:359','-f','rawvideo','-pix_fmt','rgb24','pipe:1']);
            const blue=frame(.5),green=frame(2.5);
            assert.ok(blue[2]>150&&blue[0]<80,'trimmed blue video is in encoded output');
            assert.ok(green[1]>150&&green[0]<80,'mixed image is in encoded output');
        }
        const webm=await exportFile('webm');verify(webm);
        console.log('PASS Media AV: real trimmed video + image + non-silent audio in WebM');
        const mp4=page.locator('[data-media="format"] option[value=mp4]');
        if(!await mp4.evaluate(el=>el.disabled)){
            // Native MP4 is platform-dependent; verify real bytes when an encoder succeeds.
            // A runtime encoder failure must leave the download hidden, not relabel WebM as MP4.
            let file;
            try{file=await exportFile('mp4');}
            catch(e){assert.ok(!await output.isVisible(),'failed native MP4 must not offer a file');console.log('MP4 native encoder unavailable at runtime:',String(e.message));}
            if(file){verify(file);assert.ok(probe(file).format.format_name.includes('mp4'));console.log('PASS Media AV: native MP4 with video and audio');}
        }else console.log('MP4 not advertised by CI Chromium; option disabled');
        await page.getByRole('button',{name:'Bỏ nhạc nền'}).click();
        assert.equal(await output.isVisible(),false);
        await page.evaluate(()=>window.disposeMedia());
        assert.deepEqual(errors,[]);
    }finally{if(browser)await browser.close();fs.rmSync(tmp,{recursive:true,force:true});}
})().catch(e=>{console.error(e);process.exitCode=1;});
