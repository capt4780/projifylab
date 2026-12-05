/* Local, bounded image timeline. No media bytes leave this browser. */
(function () {
    'use strict';
    const LIMIT = 6, MAX_BYTES = 8 * 1024 * 1024, MAX_PIXELS = 4000000;
    const sizes = {'16:9':[1280,720], '9:16':[720,1280], '1:1':[720,720]};
    function kind(bytes) {
        if (bytes.length >= 8 && [137,80,78,71,13,10,26,10].every((v,i)=>bytes[i]===v)) return 'image/png';
        if (bytes[0]===255 && bytes[1]===216 && bytes[2]===255) return 'image/jpeg';
        if (bytes.length>=12 && String.fromCharCode(...bytes.slice(0,4))==='RIFF' && String.fromCharCode(...bytes.slice(8,12))==='WEBP') return 'image/webp';
        return '';
    }
    function mount(host) {
        host.innerHTML = `<div class="stack">
            <p class="muted">Dựng video ảnh ngay trên thiết bị. Không tải ảnh lên máy chủ, không gửi AI. Bản nháp chỉ tồn tại trong cửa sổ này; đóng sẽ mất nội dung chưa tải xuống.</p>
            <label class="field">Tỷ lệ khung hình<select data-media="ratio"><option>16:9</option><option>9:16</option><option>1:1</option></select></label>
            <canvas data-media="canvas" class="media-canvas" aria-label="Khung xem trước video"></canvas>
            <label class="field">Vị trí phát<input data-media="seek" type="range" min="0" max="0" step="0.05" value="0"></label>
            <div class="row wraprow"><button type="button" class="btn outline" data-media="play">Phát xem trước</button><button type="button" class="btn outline" data-media="stop" disabled>Dừng</button><span data-media="time">0.0 / 0.0 giây</span></div>
            <label class="field">Thêm ảnh (PNG, JPEG, WebP; tối đa 6 ảnh, 8 MiB/ảnh, 4 MP/ảnh)<input data-media="files" type="file" multiple accept="image/png,image/jpeg,image/webp"></label>
            <section class="stack" data-media="timeline" aria-label="Timeline"></section>
            <div class="row wraprow"><button type="button" class="btn primary" data-media="export">Xuất video WebM</button><a class="btn outline" data-media="download" hidden>Tải video đã kiểm tra</a></div>
            <small>Video không âm thanh, tối đa 30 giây, xuất theo thời gian thực. Trình duyệt phải hỗ trợ Canvas Capture và MediaRecorder.</small>
            <p data-media="status" role="status" aria-live="polite"></p>
        </div>`;
        const get = name => host.querySelector('[data-media="'+name+'"]');
        const canvas=get('canvas'), ctx=canvas.getContext('2d'), clips=[];
        const overlay=document.createElement('canvas'), layer=overlay.getContext('2d');
        let alive=true, loading=false, mode='', raf=0, deadline=0, stream=null, recorder=null, output='', playbackToken=0;
        let pos=0;
        const duration=()=>clips.reduce((n,c)=>n+c.seconds,0);
        const say=s=>{if(alive)get('status').textContent=s;};
        const supported=()=>typeof canvas.captureStream==='function' && typeof window.MediaRecorder==='function' && ['video/webm;codecs=vp8','video/webm;codecs=vp9','video/webm'].some(m=>MediaRecorder.isTypeSupported(m));
        function clearOutput(){if(output)URL.revokeObjectURL(output);output='';get('download').hidden=true;get('download').removeAttribute('href');}
        function sync(){
            get('seek').max=duration();get('seek').value=pos;get('time').textContent=pos.toFixed(1)+' / '+duration().toFixed(1)+' giây';
            const locked=!!mode||loading;
            get('play').disabled=locked||!clips.length;get('stop').disabled=!mode;
            get('export').disabled=locked||!clips.length||!supported();
            for(const el of host.querySelectorAll('[data-media="ratio"],[data-media="files"],[data-media="seek"],[data-media="timeline"] input,[data-media="timeline"] select,[data-media="timeline"] button'))el.disabled=locked||el.dataset.boundary==='true';
            get('files').disabled=locked||clips.length>=LIMIT;
        }
        function draw(t) {
            const w=canvas.width,h=canvas.height;
            ctx.fillStyle='#101010';ctx.fillRect(0,0,w,h);
            let remaining=Math.min(t,Math.max(0,duration()-0.001)), index=0;
            while(index<clips.length-1&&remaining>=clips[index].seconds){remaining-=clips[index].seconds;index++;}
            const clip=clips[index];if(!clip)return;
            function paint(target,c){
                target.fillStyle='#101010';target.fillRect(0,0,w,h);
                const scale=Math.min(w/c.image.naturalWidth,h/c.image.naturalHeight);
                const sw=c.image.naturalWidth*scale,sh=c.image.naturalHeight*scale;
                target.drawImage(c.image,(w-sw)/2,(h-sh)/2,sw,sh);
                if(c.caption){
                    target.font='600 '+Math.round(Math.min(w,h)*0.045)+'px system-ui,sans-serif';
                    target.textAlign='center';target.textBaseline='middle';target.fillStyle='rgba(0,0,0,.7)';
                    target.fillRect(w*.05,h*.84,w*.9,h*.11);target.fillStyle='#fff';
                    target.fillText(c.caption,w/2,h*.895,w*.86);
                }
            }
            paint(ctx,clip);
            if(clip.transition==='fade'&&clips[index+1]&&remaining>clip.seconds-.5){
                paint(layer,clips[index+1]);ctx.globalAlpha=(remaining-clip.seconds+.5)/.5;
                ctx.drawImage(overlay,0,0);ctx.globalAlpha=1;
            }
        }
        function update(t){pos=Math.max(0,Math.min(t,duration()));draw(pos);sync();}
        function changed(){clearOutput();update(Math.min(pos,duration()));}
        function rows(){
            const list=get('timeline');list.replaceChildren();
            clips.forEach((clip,i)=>{
                const row=document.createElement('article');row.className='card stack';
                row.innerHTML='<strong></strong><div class="row wraprow"><label class="field">Thời lượng (giây)<input type="number" min="1" max="5" step="1" value="2"></label><label class="field">Chuyển cảnh<select><option value="cut">Cắt</option><option value="fade">Hòa tan 0.5 giây</option></select></label></div><label class="field">Chú thích<input type="text" maxlength="80"></label><div class="row wraprow"><button class="btn small" type="button">Lên</button><button class="btn small" type="button">Xuống</button><button class="btn small" type="button">Xóa</button></div>';
                row.querySelector('strong').textContent=(i+1)+'. '+clip.name;
                const [seconds,caption]=row.querySelectorAll('input'),select=row.querySelector('select');
                seconds.value=clip.seconds;caption.value=clip.caption;select.value=clip.transition;
                seconds.addEventListener('change',()=>{clip.seconds=Math.max(1,Math.min(5,Math.round(Number(seconds.value)||1)));seconds.value=clip.seconds;changed();});
                caption.addEventListener('input',()=>{clip.caption=caption.value;changed();});
                select.addEventListener('change',()=>{clip.transition=select.value;changed();});
                const [up,down,remove]=row.querySelectorAll('button');
                up.dataset.boundary=String(i===0);down.dataset.boundary=String(i===clips.length-1);
                function move(j){[clips[i],clips[j]]=[clips[j],clips[i]];rows();changed();}
                up.addEventListener('click',()=>{if(i>0)move(i-1);});
                down.addEventListener('click',()=>{if(i<clips.length-1)move(i+1);});
                remove.addEventListener('click',()=>{clips.splice(i,1);URL.revokeObjectURL(clip.url);clip.image.src='';rows();changed();});
                list.append(row);
            });
            sync();
        }
        function resize(){[canvas.width,canvas.height]=sizes[get('ratio').value]||sizes['16:9'];overlay.width=canvas.width;overlay.height=canvas.height;changed();}
        async function add(files){
            if(loading||mode||!alive)return;
            loading=true;sync();let added=0,failed=0;
            for(const file of files.slice(0,LIMIT-clips.length)){
                let url='',image;
                try{
                    if(file.size>MAX_BYTES||file.size<12)throw Error('size');
                    const mime=kind(new Uint8Array(await file.slice(0,12).arrayBuffer()));if(!mime)throw Error('format');
                    if(!alive)break;
                    url=URL.createObjectURL(file.slice(0,file.size,mime));image=new Image();image.src=url;await image.decode();
                    if(!alive||!image.naturalWidth||image.naturalWidth*image.naturalHeight>MAX_PIXELS)throw Error('dimensions');
                    clips.push({name:file.name,image,url,seconds:2,caption:'',transition:'cut'});added++;url='';
                }catch{failed++;if(image)image.src='';}finally{if(url)URL.revokeObjectURL(url);}
                if(!alive)break;
            }
            if(!alive)return;
            loading=false;get('files').value='';rows();changed();say('Đã thêm '+added+' ảnh'+(failed?'; từ chối '+failed+' ảnh không hợp lệ hoặc quá giới hạn.':'.')+(files.length>added+failed?' Đã đạt giới hạn timeline.':''));
        }
        function stopTracks(){if(stream){stream.getTracks().forEach(track=>track.stop());stream=null;}}
        function stop(message='Đã dừng.'){
            playbackToken++;cancelAnimationFrame(raf);clearTimeout(deadline);
            const old=recorder;recorder=null;if(old&&old.state!=='inactive'){try{old.stop();}catch{}}
            stopTracks();mode='';if(alive){sync();say(message);}
        }
        function run(token,onEnd){
            const start=performance.now(),total=duration();
            function tick(now){
                if(!alive||token!==playbackToken)return;
                const t=(now-start)/1000;update(Math.min(t,total));
                if(t>=total){onEnd();return;}raf=requestAnimationFrame(tick);
            }
            update(0);raf=requestAnimationFrame(tick);
            deadline=setTimeout(()=>{if(token===playbackToken)stop('Đã dừng vì quá thời gian. Vui lòng giữ cửa sổ ở phía trước.');},(total+8)*1000);
        }
        async function verify(blob,token){
            const url=URL.createObjectURL(blob),video=document.createElement('video');
            try{
                video.preload='auto';video.muted=true;
                await new Promise((resolve,reject)=>{
                    const timeout=setTimeout(()=>reject(Error('decode')),5000);
                    video.onloadeddata=()=>{clearTimeout(timeout);resolve();};
                    video.onerror=()=>{clearTimeout(timeout);reject(Error('decode'));};video.src=url;
                });
                if(video.videoWidth!==canvas.width||video.videoHeight!==canvas.height||!blob.size)throw Error('dimensions');
                if(!alive||token!==playbackToken){URL.revokeObjectURL(url);return;}
                output=url;get('download').href=url;get('download').download='projifylab-media.webm';get('download').hidden=false;
                mode='';sync();say('Đã xuất và giải mã khung hình video '+video.videoWidth+' × '+video.videoHeight+'. '+Math.round(blob.size/1024)+' KiB.');
            }catch{URL.revokeObjectURL(url);if(alive&&token===playbackToken)stop('Không thể kiểm tra video đầu ra; không cung cấp file chưa xác minh.');}
            finally{video.removeAttribute('src');video.load();}
        }
        function exportVideo(){
            if(mode||!clips.length||!supported())return;clearOutput();
            mode='export';const token=++playbackToken,chunks=[];let bytes=0;
            try{
                update(0);stream=canvas.captureStream(24);
                const mimeType=['video/webm;codecs=vp8','video/webm;codecs=vp9','video/webm'].find(m=>MediaRecorder.isTypeSupported(m));
                const current=new MediaRecorder(stream,{mimeType,videoBitsPerSecond:2000000});recorder=current;
                current.ondataavailable=e=>{if(token!==playbackToken||!e.data.size)return;bytes+=e.data.size;if(bytes>24*1024*1024){stop('Video vượt giới hạn bộ nhớ.');return;}chunks.push(e.data);};
                current.onerror=()=>{if(token===playbackToken)stop('Trình duyệt không thể mã hóa video.');};
                current.onstop=()=>{if(token!==playbackToken||!alive)return;stopTracks();recorder=null;mode='verify';sync();void verify(new Blob(chunks,{type:'video/webm'}),token);};
                current.start(250);say('Đang xuất video. Giữ cửa sổ hoạt động.');
                run(token,()=>{clearTimeout(deadline);if(current.state!=='inactive')current.stop();});
            }catch{stop('Không thể khởi động trình xuất video trên thiết bị này.');}
        }
        const hidden=()=>{if(document.hidden&&mode)stop('Đã dừng vì cửa sổ không còn hoạt động.');};
        document.addEventListener('visibilitychange',hidden);
        get('ratio').addEventListener('change',resize);
        get('seek').addEventListener('input',()=>update(Number(get('seek').value)));
        get('files').addEventListener('change',e=>void add(Array.from(e.target.files)));
        get('play').addEventListener('click',()=>{if(mode||!clips.length)return;mode='preview';sync();run(++playbackToken,()=>stop('Đã phát xong.'));});
        get('stop').addEventListener('click',()=>stop());
        get('export').addEventListener('click',exportVideo);
        resize();rows();if(!supported())say('Thiết bị này chưa hỗ trợ xuất WebM; vẫn có thể chỉnh sửa và xem trước.');
        return ()=>{if(!alive)return;alive=false;stop();clearOutput();for(const c of clips){URL.revokeObjectURL(c.url);c.image.src='';}clips.length=0;document.removeEventListener('visibilitychange',hidden);};
    }
    window.PLA_MEDIA_STUDIO={mount};
})();
