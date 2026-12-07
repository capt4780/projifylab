/* Local, bounded image/video timeline. No local media bytes leave this browser. */
(function () {
    'use strict';
    const LIMIT = 6, MAX_BYTES = 8 * 1024 * 1024, MAX_PIXELS = 4000000;
    const MAX_VIDEO_BYTES=32*1024*1024, MAX_VIDEO_TOTAL=64*1024*1024, MAX_SOURCE_SECONDS=60;
    const sizes = {'16:9':[1280,720], '9:16':[720,1280], '1:1':[720,720]};
    function kind(bytes) {
        if (bytes.length >= 8 && [137,80,78,71,13,10,26,10].every((v,i)=>bytes[i]===v)) return 'image/png';
        if (bytes[0]===255 && bytes[1]===216 && bytes[2]===255) return 'image/jpeg';
        if (bytes.length>=12 && String.fromCharCode(...bytes.slice(0,4))==='RIFF' && String.fromCharCode(...bytes.slice(8,12))==='WEBP') return 'image/webp';
        return '';
    }
    function container(bytes){
        if(bytes.length>=4&&[26,69,223,163].every((v,i)=>bytes[i]===v))return 'webm';
        if(bytes.length>=12&&String.fromCharCode(...bytes.slice(4,8))==='ftyp')return 'mp4';
        return '';
    }
    function audioKind(bytes){
        if(bytes.length>=12&&String.fromCharCode(...bytes.slice(0,4))==='RIFF'&&String.fromCharCode(...bytes.slice(8,12))==='WAVE')return 'audio/wav';
        if(bytes.length>=3&&(String.fromCharCode(...bytes.slice(0,3))==='ID3'||(bytes[0]===255&&(bytes[1]&224)===224)))return 'audio/mpeg';
        return '';
    }
    function waitMedia(el,event,predicate,action,timeout=5000){
        return new Promise((resolve,reject)=>{
            const finish=(err)=>{clearTimeout(timer);el.removeEventListener(event,check);el.removeEventListener('error',fail);err?reject(err):resolve();};
            const check=()=>{if(predicate())finish();};
            const fail=()=>finish(Error('Không đọc được media.'));
            const timer=setTimeout(()=>finish(Error('Media không phản hồi đúng hạn.')),timeout);
            el.addEventListener(event,check);el.addEventListener('error',fail);
            try{action();check();}catch(e){finish(e);}
        });
    }
    function mount(host, cloud=null) {
        host.innerHTML = `<div class="stack">
            <p class="muted">Dựng video ngay trên thiết bị. Ảnh, video và nhạc cục bộ không tải lên máy chủ, Drive hay AI. Chỉ timeline dùng ảnh thương hiệu và không có nhạc nền mới có thể lưu phiên bản trên Drive. Bản nháp chưa lưu sẽ mất khi đóng.</p>
            <label class="field">Tỷ lệ khung hình<select data-media="ratio"><option>16:9</option><option>9:16</option><option>1:1</option></select></label>
            <canvas data-media="canvas" class="media-canvas" aria-label="Khung xem trước video"></canvas>
            <label class="field">Vị trí phát<input data-media="seek" type="range" min="0" max="0" step="0.05" value="0"></label>
            <div class="row wraprow"><button type="button" class="btn outline" data-media="play">Phát xem trước</button><button type="button" class="btn outline" data-media="stop" disabled>Dừng</button><span data-media="time">0.0 / 0.0 giây</span></div>
            <label class="field">Thêm ảnh (PNG, JPEG, WebP; tối đa 6 cảnh, 8 MiB/ảnh, 4 MP/ảnh)<input data-media="files" type="file" multiple accept="image/png,image/jpeg,image/webp"></label>
            <label class="field">Thêm video (MP4/WebM; 32 MiB/clip, tối đa 60 giây nguồn)<input data-media="videos" type="file" multiple accept="video/mp4,video/webm"></label>
            <small>Cảnh video lấy đoạn 1–5 giây, cắt giữa các cảnh, không dùng âm thanh gốc.</small>
            <section class="card stack">
                <h3>Nhạc nền</h3>
                <label class="field">Thêm âm thanh WAV/MP3 (8 MiB, tối đa 60 giây)<input data-media="audio" type="file" accept="audio/wav,audio/mpeg,.wav,.mp3"></label>
                <span data-media="audio-name">Chưa có nhạc nền</span>
                <label class="field">Âm lượng nhạc nền<input data-media="volume" type="range" min="0" max="100" value="70"></label>
                <button type="button" class="btn outline" data-media="audio-remove">Bỏ nhạc nền</button>
                <small>Nhạc phát từ đầu, dừng khi hết timeline hoặc hết bản nhạc. Không lặp.</small>
            </section>
            <section class="card stack" data-media="cloud" hidden>
                <h3>Timeline trên Google Drive</h3>
                <label class="field">Ảnh thương hiệu của dự án<select data-media="brand"></select></label>
                <button type="button" class="btn outline" data-media="brand-add">Thêm ảnh thương hiệu</button>
                <label class="field">Tên timeline<input data-media="title" maxlength="200" type="text"></label>
                <label class="field">Phiên bản đã lưu<select data-media="versions"></select></label>
                <button type="button" class="btn outline" data-media="load-version">Mở phiên bản đã chọn</button>
                <button type="button" class="btn primary" data-media="save">Lưu phiên bản timeline</button>
                <small>Chỉ lưu cấu trúc timeline và tham chiếu checksum ảnh thương hiệu, không tải video hay ảnh cục bộ lên Drive. Mở lại sẽ kiểm tra từng ảnh gốc.</small>
            </section>
            <section class="stack" data-media="timeline" aria-label="Timeline"></section>
            <label class="field">Định dạng xuất<select data-media="format"><option value="webm">WebM</option><option value="mp4">MP4 (nếu trình duyệt hỗ trợ)</option></select></label>
            <div class="row wraprow"><button type="button" class="btn primary" data-media="export">Xuất video WebM</button><a class="btn outline" data-media="download" hidden>Tải video đã kiểm tra</a></div>
            <small>Video tối đa 30 giây, xuất theo thời gian thực. MP4 chỉ dùng encoder gốc của trình duyệt; nếu không hỗ trợ có thể chọn WebM.</small>
            <p data-media="status" role="status" aria-live="polite"></p>
        </div>`;
        const get = name => host.querySelector('[data-media="'+name+'"]');
        const canvas=get('canvas'), ctx=canvas.getContext('2d'), clips=[];
        const overlay=document.createElement('canvas'), layer=overlay.getContext('2d');
        let alive=true, loading=false, mode='', raf=0, deadline=0, stream=null, recorder=null, output='', playbackToken=0;
        let pos=0, saved=cloud?.saved||null, activeVideo=null;
        let audioCtx=null,soundtrack=null,audioSource=null,audioGain=null,audioDestination=null;
        const duration=()=>clips.reduce((n,c)=>n+c.seconds,0);
        const say=s=>{if(alive)get('status').textContent=s;};
        function mimeFor(format){
            if(typeof canvas.captureStream!=='function'||typeof window.MediaRecorder!=='function')return '';
            const list=format==='mp4'?(soundtrack?['video/mp4;codecs=avc1.42001f,mp4a.40.2','video/mp4']:['video/mp4;codecs=avc1.42001f','video/mp4']):
                soundtrack?['video/webm;codecs=vp8,opus','video/webm;codecs=vp9,opus','video/webm']:['video/webm;codecs=vp8','video/webm;codecs=vp9','video/webm'];
            return list.find(m=>MediaRecorder.isTypeSupported(m))||'';
        }
        const supported=()=>!!mimeFor(get('format').value);
        function updateFormat(){
            for(const option of get('format').options)option.disabled=!mimeFor(option.value);
            get('export').textContent='Xuất video '+get('format').value.toUpperCase();
            if(!supported())say('Định dạng chưa được trình duyệt hỗ trợ; chọn định dạng khả dụng khác.');
        }

        function clearOutput(){if(output)URL.revokeObjectURL(output);output='';get('download').hidden=true;get('download').removeAttribute('href');}
        function syncTime(){get('seek').max=duration();get('seek').value=pos;get('time').textContent=pos.toFixed(1)+' / '+duration().toFixed(1)+' giây';}
        function sync(){
            syncTime();
            const locked=!!mode||loading;
            get('play').disabled=locked||!clips.length;get('stop').disabled=!mode;
            get('export').disabled=locked||!clips.length||!supported();
            for(const el of host.querySelectorAll('[data-media="ratio"],[data-media="files"],[data-media="videos"],[data-media="audio"],[data-media="volume"],[data-media="format"],[data-media="seek"],[data-media="timeline"] input,[data-media="timeline"] select,[data-media="timeline"] button'))el.disabled=locked||el.dataset.boundary==='true';
            get('files').disabled=locked||clips.length>=LIMIT;get('videos').disabled=locked||clips.length>=LIMIT;
            get('audio-remove').disabled=locked||!soundtrack;
            get('audio-name').textContent=soundtrack?soundtrack.name+' · '+soundtrack.buffer.duration.toFixed(1)+' giây':'Chưa có nhạc nền';
            if(cloud){
                get('brand').disabled=locked||!cloud.brands.length;
                get('brand-add').disabled=locked||!cloud.brands.length||clips.length>=LIMIT;
                get('title').disabled=locked;
                get('versions').disabled=locked||!saved;
                get('load-version').disabled=locked||!saved;
                get('save').disabled=locked||!clips.length||!!soundtrack||clips.some(c=>!c.ref);
            }
        }
        function locate(t){
            let remaining=Math.min(t,Math.max(0,duration()-0.001)),index=0;
            while(index<clips.length-1&&remaining>=clips[index].seconds){remaining-=clips[index].seconds;index++;}
            return {clip:clips[index],index,remaining};
        }
        const fadeAllowed=i=>!clips[i]?.video&&!clips[i+1]?.video;
        function draw(t) {
            const w=canvas.width,h=canvas.height;
            ctx.fillStyle='#101010';ctx.fillRect(0,0,w,h);
            const {clip,index,remaining}=locate(t);if(!clip)return;
            function paint(target,c){
                target.fillStyle='#101010';target.fillRect(0,0,w,h);
                const source=c.video||c.image, iw=c.video?source.videoWidth:source.naturalWidth, ih=c.video?source.videoHeight:source.naturalHeight;
                if(c.video&&(source.seeking||source.readyState<2))return;
                if(!iw||!ih)return;
                const scale=Math.min(w/iw,h/ih),sw=iw*scale,sh=ih*scale;
                target.drawImage(source,(w-sw)/2,(h-sh)/2,sw,sh);
                if(c.caption){
                    target.font='600 '+Math.round(Math.min(w,h)*0.045)+'px system-ui,sans-serif';
                    target.textAlign='center';target.textBaseline='middle';target.fillStyle='rgba(0,0,0,.7)';
                    target.fillRect(w*.05,h*.84,w*.9,h*.11);target.fillStyle='#fff';
                    target.fillText(c.caption,w/2,h*.895,w*.86);
                }
            }
            paint(ctx,clip);
            if(clip.transition==='fade'&&fadeAllowed(index)&&clips[index+1]&&remaining>clip.seconds-.5){
                paint(layer,clips[index+1]);ctx.globalAlpha=(remaining-clip.seconds+.5)/.5;
                ctx.drawImage(overlay,0,0);ctx.globalAlpha=1;
            }
        }
        function update(t,controls=true){pos=Math.max(0,Math.min(t,duration()));draw(pos);if(controls)sync();else syncTime();}
        function previewAt(t){
            const {clip,remaining}=locate(t);
            if(clip?.video){
                const target=clip.start+remaining;
                try{if(Math.abs(clip.video.currentTime-target)>.04)clip.video.currentTime=target;}catch{}
            }
            update(t);
        }
        function changed(){clearOutput();previewAt(Math.min(pos,duration()));}
        function rows(){
            const list=get('timeline');list.replaceChildren();
            clips.forEach((clip,i)=>{
                const row=document.createElement('article');row.className='card stack';
                row.innerHTML='<strong></strong><div class="row wraprow"><label class="field">Thời lượng (giây)<input type="number" min="1" max="5" step="1" value="2"></label><label class="field">Chuyển cảnh<select><option value="cut">Cắt</option><option value="fade">Hòa tan 0.5 giây</option></select></label></div><label class="field">Chú thích<input type="text" maxlength="80"></label><div class="row wraprow"><button class="btn small" type="button">Lên</button><button class="btn small" type="button">Xuống</button><button class="btn small" type="button">Xóa</button></div>';
                row.querySelector('strong').textContent=(i+1)+'. '+clip.name+(clip.video?' · Video':'');
                if(!fadeAllowed(i))clip.transition='cut';
                const [seconds,caption]=row.querySelectorAll('input'),select=row.querySelector('select');
                seconds.value=clip.seconds;caption.value=clip.caption;select.value=clip.transition;
                select.querySelector('[value=fade]').disabled=!fadeAllowed(i);
                if(clip.video)seconds.max=Math.min(5,Math.floor(clip.video.duration));
                seconds.addEventListener('change',()=>{clip.seconds=Math.max(1,Math.min(Number(seconds.max),Math.round(Number(seconds.value)||1)));seconds.value=clip.seconds;if(clip.video){clip.start=Math.min(clip.start,Math.max(0,clip.video.duration-clip.seconds));rows();}changed();});
                caption.addEventListener('input',()=>{clip.caption=caption.value;changed();});
                select.addEventListener('change',()=>{clip.transition=select.value;changed();});
                if(clip.video){
                    const trim=document.createElement('label');trim.className='field';trim.textContent='Bắt đầu lấy từ (giây)';
                    const input=document.createElement('input');input.type='number';input.min='0';input.max=String(Math.max(0,Math.floor((clip.video.duration-clip.seconds)*10)/10));input.step='0.1';input.value=clip.start;
                    input.addEventListener('change',()=>{clip.start=Math.max(0,Math.min(Number(input.max),Math.round((Number(input.value)||0)*10)/10));input.value=clip.start;changed();});trim.append(input);row.querySelector('strong').after(trim);
                }
                const [up,down,remove]=row.querySelectorAll('button');
                up.dataset.boundary=String(i===0);down.dataset.boundary=String(i===clips.length-1);
                function move(j){[clips[i],clips[j]]=[clips[j],clips[i]];rows();changed();}
                up.addEventListener('click',()=>{if(i>0)move(i-1);});
                down.addEventListener('click',()=>{if(i<clips.length-1)move(i+1);});
                remove.addEventListener('click',()=>{clips.splice(i,1);releaseClip(clip);rows();changed();});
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
        function releaseClip(c){
            if(c.video){c.video.pause();c.video.removeAttribute('src');c.video.load();}
            else c.image.src='';
            URL.revokeObjectURL(c.url);
        }
        async function addVideos(files){
            if(loading||mode||!alive)return;
            loading=true;sync();let added=0,failed=0;
            for(const file of files.slice(0,LIMIT-clips.length)){
                let url='',video;
                try{
                    if(file.size<12||file.size>MAX_VIDEO_BYTES||clips.reduce((n,c)=>n+(c.video?c.bytes:0),0)+file.size>MAX_VIDEO_TOTAL)throw Error('size');
                    const type=container(new Uint8Array(await file.slice(0,12).arrayBuffer()));if(!type||!alive)throw Error('format');
                    url=URL.createObjectURL(file.slice(0,file.size,'video/'+type));
                    video=document.createElement('video');video.muted=true;video.playsInline=true;video.preload='auto';
                    await waitMedia(video,'loadedmetadata',()=>video.readyState>=1,()=>{video.src=url;});
                    if(!alive||!Number.isFinite(video.duration)||video.duration<1||video.duration>MAX_SOURCE_SECONDS||!video.videoWidth||video.videoWidth*video.videoHeight>MAX_PIXELS)throw Error('metadata');
                    await waitMedia(video,'loadeddata',()=>video.readyState>=2,()=>{});
                    if(!alive)throw Error('closed');
                    const clip={name:file.name,video,url,bytes:file.size,start:0,seconds:Math.min(2,Math.floor(video.duration)),caption:'',transition:'cut'};
                    video.addEventListener('seeked',()=>{if(alive&&!mode&&locate(pos).clip===clip)draw(pos);});
                    clips.push(clip);added++;url='';
                }catch{failed++;if(video){video.pause();video.removeAttribute('src');video.load();}}
                finally{if(url)URL.revokeObjectURL(url);}
                if(!alive)break;
            }
            if(!alive)return;
            loading=false;get('videos').value='';rows();changed();say('Đã thêm '+added+' video'+(failed?'; từ chối '+failed+' video không hợp lệ hoặc quá giới hạn.':'.'));
        }
        async function addAudio(file){
            if(!file||loading||mode||!alive)return;
            loading=true;sync();let url='',probe;
            try{
                if(file.size<12||file.size>MAX_BYTES)throw Error('Âm thanh vượt giới hạn tệp.');
                const mime=audioKind(new Uint8Array(await file.slice(0,12).arrayBuffer()));if(!mime)throw Error('Chỉ hỗ trợ WAV/MP3.');
                url=URL.createObjectURL(file.slice(0,file.size,mime));probe=document.createElement('audio');probe.preload='metadata';
                await waitMedia(probe,'loadedmetadata',()=>probe.readyState>=1,()=>{probe.src=url;});
                if(!alive||!Number.isFinite(probe.duration)||probe.duration<=0||probe.duration>MAX_SOURCE_SECONDS)throw Error('Âm thanh phải dài tối đa 60 giây.');
                const Audio=window.AudioContext||window.webkitAudioContext;if(!Audio)throw Error('Thiết bị không hỗ trợ Web Audio.');
                if(!audioCtx)audioCtx=new Audio({sampleRate:44100});
                const buffer=await audioCtx.decodeAudioData(await file.arrayBuffer());
                if(!alive||buffer.duration<=0||buffer.duration>MAX_SOURCE_SECONDS+.05||buffer.numberOfChannels>2||buffer.length*buffer.numberOfChannels>6000000)throw Error('Âm thanh vượt giới hạn giải mã.');
                soundtrack={name:file.name,buffer};changed();updateFormat();say('Đã thêm nhạc nền.');
            }catch(e){say(e.message||'Không đọc được âm thanh.');}
            finally{if(probe){probe.removeAttribute('src');probe.load();}if(url)URL.revokeObjectURL(url);if(alive){get('audio').value='';loading=false;sync();}}
        }

        async function readBrand(ref){
            if(!cloud||!Number.isSafeInteger(ref.file)||ref.file<1||!/^[a-f0-9]{64}$/.test(ref.sha256))throw Error('Tham chiếu ảnh không hợp lệ.');
            const result=await cloud.readBrand(ref.file);
            if(!alive)throw Error('Đã đóng Studio.');
            if(result.sha256!==ref.sha256||typeof result.base64!=='string'||result.base64.length>1400000||!['image/png','image/jpeg','image/webp'].includes(result.mime))throw Error('Ảnh thương hiệu không khớp tham chiếu.');
            if(!crypto.subtle)throw Error('Cần HTTPS để kiểm tra checksum ảnh.');
            const bytes=Uint8Array.from(atob(result.base64),c=>c.charCodeAt(0));
            if(bytes.length>1048576||kind(bytes.slice(0,12))!==result.mime)throw Error('Định dạng ảnh không hợp lệ.');
            const sha=Array.from(new Uint8Array(await crypto.subtle.digest('SHA-256',bytes)),c=>c.toString(16).padStart(2,'0')).join('');
            if(sha!==ref.sha256)throw Error('Checksum ảnh gốc không khớp.');
            const url=URL.createObjectURL(new Blob([bytes],{type:result.mime})),image=new Image();
            try{
                image.src=url;await image.decode();
                if(!alive||!image.naturalWidth||image.naturalWidth*image.naturalHeight>MAX_PIXELS)throw Error('Ảnh vượt giới hạn hoặc Studio đã đóng.');
                return {name:String(result.title),image,url,seconds:2,caption:'',transition:'cut',ref:{file:ref.file,sha256:sha}};
            }catch(e){URL.revokeObjectURL(url);image.src='';throw e;}
        }
        async function addBrand(){
            if(loading||mode||clips.length>=LIMIT)return;
            const brand=cloud.brands.find(b=>b.file===Number(get('brand').value));if(!brand)return;
            loading=true;sync();say('Đang kiểm tra ảnh gốc trên Drive…');
            try{
                const clip=await readBrand(brand);if(!alive){releaseClip(clip);return;}
                clips.push(clip);rows();changed();say('Đã thêm ảnh đã kiểm tra checksum.');
            }catch(e){say(e.message||'Không đọc được ảnh.');}
            finally{if(alive){loading=false;sync();}}
        }
        function versions(){
            const select=get('versions');select.replaceChildren();
            if(!saved)return;
            const list=[saved.data.version,...(saved.data.versions||[]).map(v=>v.version).reverse()];
            for(const value of list){const opt=document.createElement('option');opt.value=value;opt.textContent='v'+value+(value===saved.data.version?' · mới nhất':'');select.append(opt);}
        }
        async function loadVersion(version){
            if(!saved||loading||mode)return;
            loading=true;sync();say('Đang đọc timeline và kiểm tra ảnh gốc…');const pending=[];
            try{
                const result=await cloud.load(saved.id,version);
                if(!alive)return;
                if(!result.verified||result.format!=='media'||result.artifact.id!==saved.id)throw Error('Timeline chưa được xác minh.');
                const m=JSON.parse(result.content);
                if(m.schema!==1||!Object.hasOwn(sizes,m.ratio)||!Array.isArray(m.clips)||m.clips.length<1||m.clips.length>LIMIT)throw Error('Cấu trúc timeline không hợp lệ.');
                for(const ref of m.clips){
                    if(!Number.isInteger(ref.seconds)||ref.seconds<1||ref.seconds>5||!['cut','fade'].includes(ref.transition)||typeof ref.caption!=='string'||ref.caption.length>160)throw Error('Cảnh không hợp lệ.');
                    const clip=await readBrand(ref);pending.push({...clip,seconds:ref.seconds,transition:ref.transition,caption:ref.caption});
                    if(!alive)return;
                }
                if(!alive)return;
                clips.forEach(releaseClip);clips.splice(0,clips.length,...pending.splice(0));soundtrack=null;updateFormat();saved=result.artifact;
                get('title').value=saved.title;versions();get('versions').value=version;
                get('ratio').value=m.ratio;pos=0;rows();resize();say('Đã mở và kiểm tra v'+version+'. Lưu sẽ tạo phiên bản mới.');
            }catch(e){say(e.message||'Không thể mở timeline. Bản nháp hiện tại được giữ.');}
            finally{pending.forEach(releaseClip);if(alive){loading=false;sync();}}
        }
        async function saveTimeline(){
            if(loading||mode||!clips.length||soundtrack||clips.some(c=>!c.ref))return;
            const title=get('title').value.trim();if(!title){say('Nhập tên timeline.');return;}
            const manifest={schema:1,ratio:get('ratio').value,clips:clips.map(c=>({...c.ref,seconds:c.seconds,caption:c.caption,transition:c.transition}))};
            loading=true;sync();say('Đang lưu và đối chiếu phiên bản trên Drive…');
            try{
                const node=await cloud.save({id:saved?.id||0,base_version:saved?.data.version||0,base_lifecycle:saved?.data.lifecycle_revision||0,title,content:JSON.stringify(manifest)});
                if(!alive)return;
                saved=node;versions();say('Đã lưu và đối chiếu timeline v'+node.data.version+'.');
            }catch(e){say((e.message||'Không xác nhận được lưu.')+' Kiểm tra danh sách sản phẩm trước khi thử lại.');}
            finally{if(alive){loading=false;sync();}}
        }
        function stopAudio(){
            if(audioSource){try{audioSource.stop();}catch{}audioSource.disconnect();audioSource=null;}
            if(audioGain){audioGain.disconnect();audioGain=null;}
            if(audioDestination){audioDestination.stream.getTracks().forEach(t=>t.stop());audioDestination=null;}
        }
        function pauseVideos(){for(const c of clips)if(c.video)c.video.pause();activeVideo=null;}
        function stopTracks(){if(stream){stream.getTracks().forEach(track=>track.stop());stream=null;}}
        function stop(message='Đã dừng.'){
            playbackToken++;cancelAnimationFrame(raf);clearTimeout(deadline);pauseVideos();stopAudio();
            const old=recorder;recorder=null;if(old&&old.state!=='inactive'){try{old.stop();}catch{}}
            stopTracks();mode='';if(alive){sync();say(message);}
        }
        async function prepare(token){
            // Resume during the initiating click, before awaiting video seeks.
            if(soundtrack){
                if(!audioCtx)throw Error('Thiếu bộ giải mã âm thanh.');
                await Promise.race([audioCtx.resume(),new Promise((_,reject)=>setTimeout(()=>reject(Error('Không thể phát âm thanh.')),5000))]);
                if(audioCtx.state!=='running')throw Error('Không thể phát âm thanh.');
            }
            for(const c of clips){
                if(token!==playbackToken||!alive)return false;
                if(c.video){
                    c.video.pause();
                    await waitMedia(c.video,'seeked',()=>!c.video.seeking&&c.video.readyState>=2&&Math.abs(c.video.currentTime-c.start)<.04,()=>{c.video.currentTime=c.start;});
                }
            }
            return alive&&token===playbackToken;
        }
        function audioStart(exporting){
            if(!soundtrack)return;
            audioSource=audioCtx.createBufferSource();audioSource.buffer=soundtrack.buffer;
            audioGain=audioCtx.createGain();audioGain.gain.value=Number(get('volume').value)/100;
            audioSource.connect(audioGain);
            if(exporting){audioDestination=audioCtx.createMediaStreamDestination();audioGain.connect(audioDestination);for(const track of audioDestination.stream.getAudioTracks())stream.addTrack(track);}
            else audioGain.connect(audioCtx.destination);
        }
        function run(token,onEnd){
            const start=performance.now(),total=duration();
            function tick(now){
                if(!alive||token!==playbackToken)return;
                const t=Math.min((now-start)/1000,total),{clip,remaining}=locate(t);
                if(activeVideo!== (clip?.video||null)){
                    if(activeVideo)activeVideo.pause();
                    activeVideo=clip?.video||null;
                    if(activeVideo){const playing=activeVideo;playing.play().catch(()=>{if(token===playbackToken&&activeVideo===playing)stop('Trình duyệt không phát được cảnh video.');});}
                }
                if(activeVideo&&remaining>.7&&Math.abs(activeVideo.currentTime-(clip.start+remaining))>.5){
                    stop('Video nguồn bị trễ hoặc không giải mã kịp. Giảm kích thước clip rồi thử lại.');return;
                }
                update(t,false);
                if(t>=total){pauseVideos();onEnd();return;}raf=requestAnimationFrame(tick);
            }
            update(0);if(audioSource)audioSource.start();
            raf=requestAnimationFrame(tick);
            deadline=setTimeout(()=>{if(token===playbackToken)stop('Đã dừng vì quá thời gian. Vui lòng giữ cửa sổ ở phía trước.');},(total+8)*1000);
        }
        async function verify(blob,token,format){
            const url=URL.createObjectURL(blob),video=document.createElement('video');
            try{
                if(container(new Uint8Array(await blob.slice(0,12).arrayBuffer()))!==format)throw Error('container');
                video.preload='auto';video.muted=true;
                await waitMedia(video,'loadeddata',()=>video.readyState>=2,()=>{video.src=url;});
                if(video.videoWidth!==canvas.width||video.videoHeight!==canvas.height||!blob.size)throw Error('dimensions');
                if(!alive||token!==playbackToken){URL.revokeObjectURL(url);return;}
                output=url;get('download').href=url;get('download').download='projifylab-media.'+format;get('download').hidden=false;
                mode='';sync();say('Đã xuất và giải mã khung hình video '+video.videoWidth+' × '+video.videoHeight+'. '+Math.round(blob.size/1024)+' KiB.');
            }catch{URL.revokeObjectURL(url);if(alive&&token===playbackToken)stop('Không thể kiểm tra video đầu ra; không cung cấp file chưa xác minh.');}
            finally{video.removeAttribute('src');video.load();}
        }
        async function startPlayback(exporting){
            if(mode||loading||!clips.length||(exporting&&!supported()))return;
            if(exporting)clearOutput();
            mode='prepare';const token=++playbackToken;sync();say('Đang chuẩn bị media…');
            try{
                if(!await prepare(token))return;
                if(!exporting){mode='preview';audioStart(false);sync();run(token,()=>stop('Đã phát xong.'));return;}
                const format=get('format').value,mimeType=mimeFor(format);
                if(!mimeType)throw Error('Định dạng chưa hỗ trợ.');
                mode='export';const chunks=[];let bytes=0;update(0);stream=canvas.captureStream(24);
                audioStart(true);
                const current=new MediaRecorder(stream,{mimeType,videoBitsPerSecond:2000000});recorder=current;
                current.ondataavailable=e=>{if(token!==playbackToken||!e.data.size)return;bytes+=e.data.size;if(bytes>24*1024*1024){stop('Video vượt giới hạn bộ nhớ.');return;}chunks.push(e.data);};
                current.onerror=()=>{if(token===playbackToken)stop('Trình duyệt không thể mã hóa video.');};
                current.onstop=()=>{if(token!==playbackToken||!alive)return;stopAudio();stopTracks();recorder=null;mode='verify';sync();void verify(new Blob(chunks,{type:'video/'+format}),token,format);};
                current.start(250);say('Đang xuất video. Giữ cửa sổ hoạt động.');
                run(token,()=>{clearTimeout(deadline);if(current.state!=='inactive')current.stop();});
            }catch(e){if(token===playbackToken)stop(e.message||'Không thể khởi động trình xuất video trên thiết bị này.');}
        }
        const hidden=()=>{if(document.hidden&&mode)stop('Đã dừng vì cửa sổ không còn hoạt động.');};
        document.addEventListener('visibilitychange',hidden);
        get('ratio').addEventListener('change',resize);
        get('seek').addEventListener('input',()=>previewAt(Number(get('seek').value)));
        get('files').addEventListener('change',e=>void add(Array.from(e.target.files)));
        get('videos').addEventListener('change',e=>void addVideos(Array.from(e.target.files)));
        get('audio').addEventListener('change',e=>void addAudio(e.target.files[0]));
        get('audio-remove').addEventListener('click',()=>{soundtrack=null;changed();updateFormat();sync();});
        get('volume').addEventListener('input',changed);
        get('format').addEventListener('change',()=>{clearOutput();updateFormat();sync();});
        get('play').addEventListener('click',()=>void startPlayback(false));
        get('stop').addEventListener('click',()=>stop());
        get('export').addEventListener('click',()=>void startPlayback(true));
        if(cloud){
            get('cloud').hidden=false;
            for(const brand of cloud.brands){const option=document.createElement('option');option.value=brand.file;option.textContent=brand.title;get('brand').append(option);}
            get('title').value=saved?.title||'';
            versions();get('brand-add').addEventListener('click',()=>void addBrand());
            get('save').addEventListener('click',()=>void saveTimeline());
            get('load-version').addEventListener('click',()=>{if(!clips.length||confirm('Mở phiên bản sẽ bỏ chỉnh sửa chưa lưu. Tiếp tục?'))void loadVersion(Number(get('versions').value));});
        }
        updateFormat();resize();rows();if(saved)void loadVersion(saved.data.version);
        if(!supported())say('Thiết bị này chưa hỗ trợ định dạng đã chọn; vẫn có thể chỉnh sửa và xem trước.');
        return ()=>{if(!alive)return;alive=false;stop();clearOutput();clips.forEach(releaseClip);clips.length=0;soundtrack=null;if(audioCtx){void audioCtx.close().catch(()=>{});audioCtx=null;}document.removeEventListener('visibilitychange',hidden);};
    }
    window.PLA_MEDIA_STUDIO={mount};
})();
