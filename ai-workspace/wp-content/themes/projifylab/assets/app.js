(()=>{'use strict';
const C=window.PLA_CONFIG||{},root=document.getElementById('pla-root');if(!root)return;
const icons={activity:'M3 12h4l3-7 4 14 3-7h4',menu:'M4 6h16M4 12h16M4 18h16',plus:'M12 5v14M5 12h14',search:'M21 21l-5-5M10 17a7 7 0 1 0 0-14 7 7 0 0 0 0 14',home:'M3 10l9-7 9 7v10h-6v-7H9v7H3z',building:'M4 21V3h16v18M8 7h2m4 0h2M8 11h2m4 0h2M8 15h2m4 0h2M10 21v-3h4v3',folder:'M3 6h7l2 3h9v11H3z',chat:'M21 11a9 9 0 0 1-9 9H4l2-5a9 9 0 1 1 15-4z',history:'M3 11a9 9 0 1 1 3 7M3 4v7h7m2-5v6l4 2',users:'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8m13 10v-2a4 4 0 0 0-3-4m-3-12a4 4 0 0 1 0 8',book:'M4 4h6a3 3 0 0 1 2 2 3 3 0 0 1 2-2h6v16h-6a3 3 0 0 0-2 1 3 3 0 0 0-2-1H4zM12 6v15',file:'M5 3h9l5 5v13H5zM14 3v6h5M8 13h8m-8 4h8',tasks:'M8 5h12M8 12h12M8 19h12M3 5h1M3 12h1M3 19h1',brain:'M12 5a4 4 0 0 0-7 3 4 4 0 0 0 0 8 4 4 0 0 0 7 3V5zm0 0a4 4 0 0 1 7 3 4 4 0 0 1 0 8 4 4 0 0 1-7 3',gear:'M12 8a4 4 0 1 0 0 8 4 4 0 0 0 0-8zM12 2v3m0 14v3M2 12h3m14 0h3M5 5l2 2m10 10 2 2M5 19l2-2M17 7l2-2',bell:'M5 10a7 7 0 0 1 14 0v5l2 3H3l2-3zM9 21h6',sun:'M12 8a4 4 0 1 0 0 8 4 4 0 0 0 0-8zM12 2v2m0 16v2M2 12h2m16 0h2M5 5l2 2m10 10 2 2M5 19l2-2M17 7l2-2',moon:'M20 15A9 9 0 0 1 9 4a9 9 0 1 0 11 11z',arrow:'M12 19V5m-6 6 6-6 6 6',chevron:'m9 18 6-6-6-6',down:'m6 9 6 6 6-6',close:'M6 6l12 12M18 6 6 18',bolt:'m13 2-9 12h7l-1 8 10-12h-7z',code:'m8 6-6 6 6 6m8-12 6 6-6 6M14 3l-4 18',image:'M3 3h18v18H3zM3 17l6-6 4 4 3-3 5 5M15 7h.1',check:'m5 12 4 4L19 6',edit:'m4 16 12-12 4 4L8 20H4z',trash:'M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7m4-7v7',cloud:'M7 19h11a4 4 0 0 0 0-8 6 6 0 0 0-12-2 5 5 0 0 0 1 10',logout:'M10 3H4v18h6m4-15 6 6-6 6m-5-6h11',spark:'M12 2l2.5 7.5L22 12l-7.5 2.5L12 22l-2.5-7.5L2 12l7.5-2.5z',link:'M10 13a4 4 0 0 0 6 1l4-4a4 4 0 0 0-6-6l-2 2m2 5a4 4 0 0 0-6-1l-4 4a4 4 0 0 0 6 6l2-2',mic:'M9 5a3 3 0 0 1 6 0v7a3 3 0 0 1-6 0zM5 11v1a7 7 0 0 0 14 0v-1m-7 8v3',archive:'M3 3h18v5H3zM5 8v13h14V8m-9 4h4'};
const ico=n=>`<svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="${icons[n]||icons.file}"/></svg>`,brain=()=>'<span class="brain" aria-hidden="true"></span>',esc=x=>String(x??'').replace(/[&<>"']/g,m=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m])),attr=esc;
const btn=(s,act,ic='',cls='',id='')=>`<button type="button" class="btn ${cls}" data-act="${act}" ${id!==''?`data-id="${attr(id)}"`:''}>${ic?ico(ic):''}<span>${esc(s)}</span></button>`;
const ib=(ic,act,label,id='')=>`<button type="button" class="iconbtn" data-act="${act}" aria-label="${attr(label)}" title="${attr(label)}" ${id!==''?`data-id="${attr(id)}"`:''}>${ico(ic)}</button>`;
const field=(label,name,val='',type='text',placeholder='')=>`<label class="field">${esc(label)}<input name="${attr(name)}" type="${type}" value="${attr(val)}" placeholder="${attr(placeholder)}" ${type==='password'?'autocomplete="new-password"':''}></label>`;
const area=(label,name,val='',placeholder='')=>`<label class="field">${esc(label)}<textarea name="${attr(name)}" placeholder="${attr(placeholder)}">${esc(val)}</textarea></label>`;
const detail=(k,v)=>`<div class="detailrow"><span>${esc(k)}</span><span>${esc(v??'Chưa có')}</span></div>`;
const empty=(title,desc,action='')=>`<div class="empty">${ico('folder')}<h3>${esc(title)}</h3><p class="muted">${esc(desc)}</p>${action}</div>`;
const head=(title,desc,action='')=>`<div class="pagehead"><div><h1>${esc(title)}</h1><p class="muted">${esc(desc)}</p></div>${action}</div>`;
const types=['enterprise','project','conversation','agent','task','file','decision','requirement','skill','proposal','memory','automation','artifact'];
let db=Object.fromEntries(types.map(k=>[k,[]])),settings={},view='chat',eid=0,pid=0,cid=0,agentId=0,messages=[],drawer=false,panel=null,tab=0,modal=null,busy=false,bootError='',query='',draft='',pollTimer=0,toastTimer=0,selectedAgent=0,theme=localStorage.getItem('pla_theme')||'system',wizard=null;
const systemTheme=matchMedia('(prefers-color-scheme: dark)');
const isDark=()=>theme==='dark'||(theme==='system'&&systemTheme.matches);
const pwaReady=()=>{if(C.worker&&'serviceWorker' in navigator)navigator.serviceWorker.register(C.worker,{scope:C.scope}).catch(()=>{});};
let modalOpener=null, chatRequest=null, archiveSelection=null, attachmentSelection=[], attachmentPreview=null,carrySelection=null,carryPreview=null;
let workforceExhausted=false;
const nav=[['enterprises','building','Doanh nghiệp'],['workforce','users','Nhân sự AI'],['knowledge','book','Kho kiến thức'],['artifacts','file','Sản phẩm'],['tasks','tasks','Tác vụ & tự động hóa'],['intelligence','brain','Intelligence Center'],['settings','gear','Cài đặt']];
const active=(k)=>db[k].filter(x=>x.state==='active'),find=(k,id)=>(db[k]||[]).find(x=>x.id===Number(id)),ent=()=>find('enterprise',eid),prj=()=>find('project',pid),conv=()=>find('conversation',cid),projects=()=>active('project').filter(x=>x.parent===eid),convs=()=>active('conversation').filter(x=>x.parent===pid),agents=()=>active('agent').filter(x=>x.parent===eid),files=()=>active('file').filter(x=>pid?x.parent===pid:projects().some(p=>p.id===x.parent)),tasks=()=>db.task.filter(x=>x.data.enterprise===eid||x.parent===0),match=x=>!query||JSON.stringify(x).toLowerCase().includes(query.toLowerCase());
async function api(path,method='GET',body){const opts={method,headers:{'X-WP-Nonce':C.nonce||''},credentials:'same-origin'};if(body instanceof FormData)opts.body=body;else if(body!==undefined){opts.headers['Content-Type']='application/json';opts.body=JSON.stringify(body);}const r=await fetch(C.api+path,opts);let d;try{d=await r.json()}catch{throw Error('Máy chủ trả về dữ liệu không hợp lệ (HTTP '+r.status+').')}if(!r.ok)throw Error(d.message||'Lỗi HTTP '+r.status);return d;}
function toast(s){document.querySelector('.toast')?.remove();let t=document.createElement('div');t.className='toast';t.setAttribute('role','status');t.textContent=s;root.querySelector('.app')?.append(t);clearTimeout(toastTimer);toastTimer=setTimeout(()=>t.remove(),4500);}
function remember(){localStorage.setItem('pla_context',JSON.stringify([eid,pid,cid]));}
function normalize(){if(!active('enterprise').some(x=>x.id===eid))eid=active('enterprise')[0]?.id||0;if(!projects().some(x=>x.id===pid))pid=projects()[0]?.id||0;if(!convs().some(x=>x.id===cid))cid=0;remember();}
async function refresh(){workforceExhausted=false;db=Object.assign(Object.fromEntries(types.map(k=>[k,[]])),await api('state?'+new URLSearchParams({enterprise:eid,project:pid,conversation:cid})));normalize();}
async function history(){messages=cid?await api('messages/'+cid):[];}
function ctx(){return [ent()?.title,prj()?.title].filter(Boolean).join(' / ')||'Chưa chọn doanh nghiệp';}
function sidebar(){return `<aside class="sidebar ${drawer?'open':''}"><div class="brand">${brain()}<span>ProjifyLab</span></div><button class="contextselect row" data-act="select-enterprise">${ico('building')}<span class="grow" style="text-align:left;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">${esc(ent()?.title||'Chọn doanh nghiệp')}</span>${ico('down')}</button>${btn('Cuộc trò chuyện mới','new','plus','primary')}<div class="side-scroll"><button class="navitem" data-act="search">${ico('search')}<span>Tìm kiếm</span></button>${nav.slice(0,5).map(n=>`<button class="navitem ${view===n[0]?'selected':''}" data-act="nav" data-id="${n[0]}">${ico(n[1])}<span>${n[2]}</span></button>`).join('')}<div class="sectionlabel">Dự án ${ib('plus','add-project','Tạo dự án')}</div>${projects().map(p=>`<button class="projectitem ${p.id===pid?'selected':''}" data-act="project" data-id="${p.id}">${ico('folder')}<span>${esc(p.title)}</span></button>`).join('')||'<small style="padding:0 10px">Chưa có dự án</small>'}<div class="sectionlabel">Hội thoại</div>${convs().slice(0,30).map(c=>`<button class="projectitem ${c.id===cid&&view==='chat'?'selected':''}" data-act="conversation" data-id="${c.id}">${ico('chat')}<span>${esc(c.title)}</span></button>`).join('')||'<small style="padding:0 10px">Chưa có hội thoại</small>'}</div><div class="sidefoot">${nav.slice(5).map(n=>`<button class="navitem ${view===n[0]?'selected':''}" data-act="nav" data-id="${n[0]}">${ico(n[1])}<span>${n[2]}</span></button>`).join('')}<button class="navitem" data-act="theme">${ico(isDark()?'sun':'moon')}<span>${'Giao diện'}</span></button></div></aside>`;}
function top(){return `<header class="top"><button class="iconbtn mobile-only" data-act="menu" aria-label="Mở menu">${ico('menu')}</button><div class="crumb"><strong>${esc(view==='chat'?'ProjifyLab':nav.find(n=>n[0]===view)?.[2]||'ProjifyLab')}</strong><small>${esc(ctx())}</small></div><div class="row">${ib('history','history','Lịch sử hội thoại')}${ib('plus','new','Cuộc trò chuyện mới')}</div></header><button class="mobile-context hidden-mobile" style="display:none" data-act="select-enterprise">${esc(ctx())} ▾</button>`;}
function bottom(){return `<nav class="mobile-nav" aria-label="Điều hướng chính">${[['enterprises','home','Doanh nghiệp'],['search','search','Tìm kiếm'],['chat','brain','Chat'],['notifications','bell','Thông báo'],['history','chat','Hội thoại']].map(([k,i,l])=>`<button aria-label="${l}" title="${l}" data-act="${k==='enterprises'||k==='chat'?'nav':k}" data-id="${k}" class="${view===k?'selected':''}">${i==='brain'?brain():ico(i)}</button>`).join('')}</nav>`;}
function attachedFiles(){return attachmentSelection.filter(x=>x.conversation===cid&&x.project===pid);}
function chatMessageDecision(m){
    const t=db.task.find(x=>x.parent===cid&&x.data.type==='chat'&&Number(x.data.answer_message)===Number(m.id));
    if(!t)return '';
    const d=t.data;
    return `<div class="stack">${(d.conversation_refs||[]).length?`<small>Tin nhắn kế thừa: ${d.conversation_refs.map(r=>esc('#'+r.source+'/'+r.message+' · '+r.sha256.slice(0,12)+'…')).join(' · ')}</small>`:''}${(d.attachment_refs||[]).length?`<small>Tệp đã xác minh: ${d.attachment_refs.map(r=>esc('#'+r.id+' · SHA-256 '+r.sha256.slice(0,12)+'…')).join(' · ')}</small>`:''}
    ${d.chat_decision?`<small>${d.chat_decision.decision==='acknowledge'?'Đã ghi nhận bản tư vấn':'Đã bác bỏ bản tư vấn'} · ${esc(d.chat_decision.reason)}</small>`:t.state==='needs_review'&&d.chat_review_digest?btn('Xem và quyết định','chat-review','check','outline',t.id):''}</div>`;
}
function chatApprovalCards(){
    const tasks=db.task.filter(t=>t.parent===cid&&t.state==='needs_review'&&['objective','objective_plan','meeting'].includes(t.data.type));
    return tasks.length?`<div class="stack"><h3>Đang chờ bạn xem xét</h3>${tasks.map(t=>`<section class="card stack"><strong>${esc(t.title)}</strong><small>${t.data.type==='objective_plan'?'Kế hoạch mục tiêu':t.data.type==='meeting'?'Biên bản cuộc họp':'Tác vụ · Quality Gate'}</small>${btn('Xem và quyết định','task-detail','check','outline',t.id)}</section>`).join('')}</div>`:'';
}
function carriedMessages(){return carrySelection?.target===cid&&carrySelection?.project===pid?carrySelection.refs:[];}
function carryList(){
    if(!cid){toast('Mở hội thoại đích trước.');return;}
    show('Kế thừa hội thoại',`<div class="stack"><p class="muted">Chọn tối đa 3 tin nhắn còn lưu cục bộ từ một hội thoại khác trong cùng dự án. Chỉ cho yêu cầu tiếp theo và các bước kiểm định của yêu cầu đó.</p>
        ${active('conversation').filter(c=>c.parent===pid&&c.id!==cid).map(c=>`<div class="card stack"><strong>${esc(c.title)}</strong>${btn('Xem tin nhắn','carry-preview','history','outline',c.id)}</div>`).join('')||'<p>Không có hội thoại nguồn phù hợp.</p>'}</div>`);
}
async function previewCarry(source){
    const target=cid,project=pid,pending=modal;
    const x=await api('conversation-context/'+target+'?source='+source);
    if(cid!==target||pid!==project||modal!==pending||x.target!==target)return;
    carryPreview={...x,project};
    show('Chọn tin nhắn kế thừa',`<form id="carry-confirm" class="stack"><p class="muted">Chỉ hiện tối đa 20 tin nhắn gần nhất đủ nhỏ. Xem toàn văn trước khi chọn (không quá 9 KB). Đây không phải thông tin đã kiểm chứng.</p>
        ${x.messages.map(m=>`<div class="card stack"><label class="checkline"><input type="checkbox" name="carry" value="${m.reference.message}"> ${m.role==='user'?'Chủ sở hữu':'AI'} · ${esc(m.created)}</label><pre class="artifact-pre">${esc(m.content)}</pre></div>`).join('')||'<p>Không còn tin nhắn cục bộ phù hợp.</p>'}
        <label class="checkline"><input type="checkbox" name="confirm" required> Đồng ý gửi đúng các tin nhắn đã chọn đến GPT/Gemini trong yêu cầu chat tiếp theo.</label>
        <button type="submit" class="btn primary">Dùng ngữ cảnh đã chọn</button></form>`);
}
function attachmentList(){
    if(!cid){toast('Mở hội thoại trước khi đính kèm tài liệu.');return;}
    const office=['application/vnd.openxmlformats-officedocument.wordprocessingml.document','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','application/vnd.openxmlformats-officedocument.presentationml.presentation'];
    const raster=['image/png','image/jpeg','image/webp'],text=['text/plain','text/csv'];
    const selected=attachedFiles(),files=[...active('file').filter(x=>x.parent===pid&&x.data.size>0&&((x.data.category==='knowledge'&&(text.includes(x.data.mime)?x.data.size<=16000:[...office,'application/pdf',...raster].includes(x.data.mime)&&x.data.size<=1048576))||(x.data.category==='brand'&&raster.includes(x.data.mime)&&x.data.size<=1048576))),...active('artifact').filter(x=>x.parent===pid&&['md','txt','csv','json'].includes(x.data.format)&&x.data.size>0&&x.data.size<=16000)];
    show('Đính kèm tài liệu vào chat',`<div class="stack"><small>Tối đa hai tệp: văn bản 16 KB, Office/PDF/ảnh 1 MB mỗi tệp. Office trích văn bản có giới hạn 16 KB; PDF/ảnh gửi nguyên tệp tới ChatGPT hoặc Gemini có hỗ trợ. Xem trước và xác nhận cho yêu cầu tiếp theo.</small>
    ${files.map(x=>`<section class="card stack"><strong>${esc(x.title)}</strong><small>${esc(x.data.format||x.data.mime)} · ${esc(x.data.size)} byte</small>${selected.some(a=>a.reference.id===x.id)?'<small>Đã chọn</small>':btn('Xem nội dung','attachment-preview','file','outline',x.id)}</section>`).join('')||'<p>Chưa có tệp phù hợp trong dự án. Tải tệp lên Drive trước.</p>'}
    ${btn('Tải tệp lên Drive','upload','plus','outline')}</div>`);
}
async function previewAttachment(id){
    const scope={conversation:cid,project:pid},p=await api('chat-attachment/'+Number(id)+'?conversation='+cid);
    if(cid!==scope.conversation||pid!==scope.project||p.conversation!==cid)return;
    attachmentPreview={...p,project:pid};
    const native=p.mode==='native',office=p.mode==='office',isPdf=p.format==='pdf';
    let preview=`<pre class="artifact-pre">${esc(p.content)}</pre>`;
    if(native){
        const prefix=isPdf?'data:application/pdf;base64,':{png:'data:image/png;base64,',jpg:'data:image/jpeg;base64,',webp:'data:image/webp;base64,'}[p.format];
        if(!prefix||!p.data_uri?.startsWith(prefix)||!/^[A-Za-z0-9+/=]+$/.test(p.data_uri.slice(prefix.length)))throw Error('Không thể xác minh dữ liệu xem trước.');
        preview=isPdf?`<p>Tải đúng file PDF đã xác minh để tự xem trước khi đồng ý.</p><a class="btn outline" href="${attr(p.data_uri)}" download="attachment.pdf">Tải PDF gốc</a>`:`<img alt="Ảnh gốc đã xác minh" src="${attr(p.data_uri)}" style="max-width:100%;height:auto;object-fit:contain">`;
    }
    show('Kiểm tra nội dung tệp',`<div class="stack">${detail('Tệp',p.title)}${detail('Phiên bản',p.reference.version||'Tệp tải lên')}${detail('SHA-256',p.reference.sha256)}${office?'<small>Chỉ gửi văn bản trích xuất có hiển thị dưới đây, không gửi file Office gốc. Không tái hiện bố cục, ảnh, biểu đồ hoặc tính lại công thức.</small>':''}${preview}<form id="attachment-confirm" class="stack"><label class="checkline"><input type="checkbox" name="confirm" required> ${native?'Tôi đã xem tệp và đồng ý gửi toàn bộ tệp gốc đến model ChatGPT/Gemini tương thích, có thể phát sinh phí AI.':'Tôi đồng ý gửi toàn bộ văn bản đang hiển thị đến model AI cho yêu cầu chat tiếp theo.'} Phản hồi có thể trích nội dung vào lịch sử chat.</label><button type="submit" class="btn primary">Đính kèm vào yêu cầu</button></form></div>`);
}
function chatReview(id){
    const t=find('task',id),d=t?.data;
    if(!t||t.parent!==cid||t.state!=='needs_review'||!d.chat_review_digest)return;
    const m=messages.find(m=>Number(m.id)===Number(d.answer_message)&&m.role==='assistant');
    if(!m){toast('Không tìm thấy bản trả lời trong lịch sử hiện tại.');return;}
    show('Quyết định về bản tư vấn AI',`<div class="stack">${detail('Quality Gate',d.gate)}<pre class="artifact-pre">${esc(m.content)}</pre><small>Ghi nhận/bác bỏ chỉ là quyết định về bản tư vấn, không xác nhận kiểm thử thực tế, không thực thi nội dung.</small><form id="chat-review-form" class="stack" data-id="${t.id}" data-conversation="${cid}" data-digest="${attr(d.chat_review_digest)}"><label class="field">Quyết định<select name="decision"><option value="acknowledge">Ghi nhận</option><option value="reject">Bác bỏ</option></select></label>${area('Lý do','reason','')}<label class="checkline"><input type="checkbox" name="confirm" required> Xác nhận quyết định đối với đúng nội dung trên.</label><button type="submit" class="btn primary">Lưu quyết định</button></form></div>`);
}
function chatAgents(){const p=prj()?.data,policy=p?.workforce_policy;return agents().filter(a=>(!(p?.team||[]).length||p.team.includes(a.id))&&(!policy?.enabled||(policy.members?.[a.id]?.roles||[]).includes('R')));}
function chat(){let latestMeeting=db.task.find(t=>t.parent===cid&&t.data.type==='meeting'&&!t.data.task_archive?.archived),pending=db.task.find(t=>t.parent===cid&&['queued','running','cancelling'].includes(t.state)),failed=db.task.find(t=>t.parent===cid&&['chat'].includes(t.data.type));if(failed&&!['failed','interrupted'].includes(failed.state))failed=null;return `<section class="chat"><div class="chat-scroll" id="chat-scroll">${messages.length?`<div class="chat-inner">${messages.map(m=>`<div class="message ${m.role==='user'?'user':'assistant'}">${m.role==='assistant'?`<div class="messagehead">${brain()}<span>ProjifyLab</span>${m.model?`<small>${esc(m.model)}</small>`:''}</div>`:''}${esc(m.content)}${m.role==='assistant'?chatMessageDecision(m):''}</div>`).join('')}${pending?'<div class="status">Đang xử lý yêu cầu…</div>':''}${latestMeeting?btn('Xem cuộc họp AI','meeting-detail','users','outline',latestMeeting.id):''}${failed?`<div class="card"><p class="error">${esc(failed.data.error||'Tác vụ bị gián đoạn.')}</p><small>Có thể gửi lại yêu cầu sau khi kiểm tra cấu hình.</small></div>`:''}</div>`:`<div class="welcome">${brain()}${!eid?'<h1>Bắt đầu với ProjifyLab</h1><p class="muted">Tạo doanh nghiệp đầu tiên để xây dựng đội ngũ AI và dự án của bạn.</p>':!pid?'<h1>Khởi tạo dự án</h1><p class="muted">Chọn hoặc tạo dự án để bắt đầu trò chuyện.</p>':''}</div>`}${chatApprovalCards()?`<div class="chat-inner">${chatApprovalCards()}</div>`:''}</div><div class="composerarea">${!messages.length?`<div class="chips"><button class="chip accent" data-act="${eid?'select-enterprise':'setup'}">${ico('building')}${eid?'Chọn doanh nghiệp':'Khởi tạo doanh nghiệp'}</button>${[['search','Nghiên cứu chuyên sâu','Nghiên cứu chuyên sâu về '],['image','Thiết kế sáng tạo','Thiết kế '],['code','Phát triển ứng dụng','Phát triển ứng dụng ']].map(x=>`<button class="chip" data-act="prompt" data-id="${attr(x[2])}">${ico(x[0])}${x[1]}</button>`).join('')}</div>`:''}<form class="composer" id="chat-form">${archiveSelection?.conversation===cid?`<div class="row wraprow"><small>${archiveSelection.mode==='auto_semantic'?'Tự tìm ngữ nghĩa kho Drive':archiveSelection.mode==='auto_agent'?'Tự tìm cả kiến thức chuyên môn của R':archiveSelection.mode==='auto_all'?'Tự tìm hội thoại và kiến thức Drive':archiveSelection.mode==='auto'?'Tự tìm lịch sử Drive trong dự án':'Đoạn Drive #'+esc(archiveSelection.segment)} · dùng cho yêu cầu tiếp theo</small>${btn('Bỏ lịch sử','archive-detach','close','small')}</div>`:cid?`<div class="row">${btn('Tự tìm lịch sử Drive','archive-auto','history','small')}</div>`:''}${attachedFiles().map(x=>`<div class="row wraprow"><small>Đính kèm: ${esc(x.title)}</small>${btn('Bỏ tệp','attachment-remove','close','small',x.reference.id)}</div>`).join('')}${carriedMessages().length?`<div class="row wraprow"><small>${carriedMessages().length} tin nhắn kế thừa · yêu cầu tiếp theo</small>${btn('Bỏ kế thừa','carry-remove','close','small')}</div>`:cid?`<div class="row">${btn('Kế thừa hội thoại','carry-list','history','small')}</div>`:''}<textarea id="prompt" name="prompt" aria-label="Yêu cầu của bạn" placeholder="Hỏi bất kỳ điều gì" rows="2">${esc(draft)}</textarea><div class="controls">${ib('plus','upload','Thêm tài liệu vào dự án')}${btn(selectedAgent?find('agent',selectedAgent)?.data.code||'Tự động':'Tự động','choose-agent','bolt','')}${ib('users','meeting-new','Họp nhân sự AI')}${ib('mic','voice','Nhập giọng nói')}<button type="submit" class="send" aria-label="Gửi yêu cầu" ${pending||busy?'disabled':''}>${ico('arrow')}</button></div></form><div class="foot">ProjifyLab có thể mắc lỗi. Hãy kiểm tra thông tin quan trọng.</div></div></section>`;}
function enterprisesPage(){return head('Doanh nghiệp','Một tài khoản · Nhiều doanh nghiệp độc lập',btn('Tạo doanh nghiệp','setup','plus','primary'))+`<div class="grid">${active('enterprise').filter(match).map(e=>`<article class="card"><div class="row">${ico('building')}<h3 class="grow">${esc(e.title)}</h3>${ib('edit','edit-node','Chỉnh sửa',e.id)}</div><p class="muted">${esc(e.data.industry||'Chưa xác định ngành nghề')}</p><p>${esc(e.data.description||'')}</p><small>${active('agent').filter(a=>a.parent===e.id).length} nhân sự AI · ${active('project').filter(p=>p.parent===e.id).length} dự án</small>${btn('Mở doanh nghiệp','enterprise','chevron',e.id===eid?'primary':'',e.id)}</article>`).join('')}</div>${!active('enterprise').length?empty('Chưa có doanh nghiệp','Khởi tạo qua câu hỏi thông minh.',btn('Bắt đầu','setup','plus','primary')):''}${ent()?`<div class="pagehead"><div><h2>${esc(ent().title)} · Dự án</h2><p class="muted">Chọn dự án để mở hội thoại và đội ngũ riêng.</p></div>${btn('Thêm dự án','add-project','plus','outline')}</div><div class="grid">${projects().filter(match).map(p=>`<article class="card"><div class="row">${ico('folder')}<h3 class="grow">${esc(p.title)}</h3>${ib('edit','edit-node','Sửa dự án',p.id)}</div><p>${esc(p.data.description||'')}</p><small>${(p.data.team||[]).length} AI · ${active('conversation').filter(c=>c.parent===p.id).length} hội thoại</small>${btn('Mở dự án','project','chevron','',p.id)}</article>`).join('')}</div>${!projects().length?empty('Chưa có dự án','Tạo dự án và chọn nhân sự phù hợp.'):''}`:''}${db.enterprise.concat(db.project).some(x=>x.state!=='active')?`<h2>Đã lưu trữ / Thùng rác</h2>${db.enterprise.concat(db.project).filter(x=>x.state!=='active').map(x=>`<div class="listline"><div class="grow">${esc(x.title)}<br><small>${esc(x.state)}</small></div>${btn('Khôi phục','restore','','small',x.id)}</div>`).join('')}`:''}`;}
function workforcePage(){return head('Nhân sự AI',ent()?.title||'Chọn doanh nghiệp',eid?btn('Thêm nhân sự','agent-new','plus','primary'):'')+(pid?btn('Ma trận quyền','workforce-policy','users','outline',pid):'')+`<input class="searchbox" data-search placeholder="Tìm mã nhân sự, chức danh, chuyên môn…" value="${attr(query)}"><div class="grid">${agents().filter(match).map(a=>`<article class="card"><div class="row">${brain()}<div class="grow"><small>${esc(a.data.code)}</small><h3>${esc(a.title)}</h3></div></div><p class="muted">${esc(a.data.department)} · ${esc(a.data.level)}</p><p>${esc((a.data.summary||'').slice(0,160))}</p>${btn('Xem hồ sơ','profile','chevron','',a.id)}</article>`).join('')}</div>${!workforceExhausted&&db.agent.length>=100?btn('Tải thêm nhân sự','load-workforce','down','outline'):''}${!agents().filter(match).length?empty('Chưa có nhân sự phù hợp','Khởi tạo doanh nghiệp và phân tích tổ chức để tạo nhân sự.'):''}`;}
function profile(){const a=find('agent',agentId);if(!a)return '';const d=a.data,ts=['Tổng quan','Chuyên môn','Nhiệm vụ','Model AI','Công cụ','Kiến thức','Quyền hạn','Hoạt động'];let body='';switch(tab){case 0:body=[['Mã nhân sự',d.code],['UUID',d.uuid],['Chức danh',a.title],['Cấp bậc',d.level],['Doanh nghiệp',find('enterprise',a.parent)?.title],['Phòng ban',d.department],['Nhân sự thực tế',d.human||'Chưa liên kết'],['Model đã sử dụng',(d.models||[]).join(', ')||'Chưa thực thi']].map(x=>detail(...x)).join('')+`<p>${esc(d.summary)}</p>${btn('Chỉnh sửa hồ sơ','edit-node','edit','outline',a.id)}${btn('Cải tiến hồ sơ','evo-open','spark','outline',a.id)}`;break;case 1:body=(d.skills||[]).map(x=>`<div class="listline">${ico('check')}${esc(x)}</div>`).join('')||empty('Chưa có chuyên môn','Cần bổ sung hồ sơ.');body=btn('Bài thử chuyên môn','workforce-benchmark','tasks','outline',a.id)+(pid?btn('Rà soát bằng chứng','evo-workforce','search','outline',a.id):'')+body;break;case 2:body=(d.duties||[]).map(x=>`<div class="listline">${ico('tasks')}${esc(x)}</div>`).join('')+'<small>RACI-VS thực tế được ghi nhận tại Chi tiết tác vụ.</small>';break;case 3:body=(d.models||[]).map(x=>`<div class="listline">${ico('brain')}${esc(x)}</div>`).join('')||empty('Chưa sử dụng model','Model thực tế được ghi nhận khi nhân sự trả lời.');break;case 4:body=(d.tools||[]).map(x=>`<div class="listline">${ico('code')}${esc(x)}</div>`).join('')+detail('Tạo file Drive',d.drive_create_tool?'Đã cấp quyền':'Chưa cấp quyền')+btn(d.drive_create_tool?'Thu hồi quyền tạo file':'Cấp quyền tạo file','agent-drive-tool','gear','outline',a.id)+detail('Tạo tài liệu Google Workspace',d.office_create_tool?'Đã cấp quyền':'Chưa cấp quyền')+btn(d.office_create_tool?'Thu hồi quyền Workspace':'Cấp quyền Workspace','agent-office-tool','gear','outline',a.id)+detail('Tạo gói mã Developer Studio',d.code_create_tool?'Đã cấp quyền':'Chưa cấp quyền')+btn(d.code_create_tool?'Thu hồi quyền mã nguồn':'Cấp quyền mã nguồn','agent-code-tool','code','outline',a.id)+detail('Sửa phiên bản mã có sẵn',d.code_edit_tool?'Đã cấp quyền':'Chưa cấp quyền')+btn(d.code_edit_tool?'Thu hồi quyền sửa mã':'Cấp quyền sửa mã','agent-code-edit','code','outline',a.id)+'<small>Chỉ đề xuất tạo hoặc sửa gói đã chọn; mỗi thao tác vẫn cần chủ sở hữu duyệt.</small>';break;case 5:body=detail('Kiến thức riêng','Ghi chú chuyên môn theo nhân sự và dự án. Không tự đưa vào chat.')+btn('Quản lý kiến thức','agent-knowledge','book','outline',a.id);break;case 6:body=(pid?detail('Ma trận RACI-VS dự án',prj()?.data.workforce_policy?.enabled?'Đang áp dụng':'Mặc định theo đội dự án')+btn('Quản lý quyền và quan hệ','workforce-policy','users','outline',pid):'')+detail('Chat',chatAgents().some(x=>x.id===a.id)?'Được phép trong dự án':'Chưa có quyền R hoặc chưa thuộc đội dự án')+detail('Tự triển khai Production','Không cho phép')+detail('Truy cập doanh nghiệp khác','Không cho phép');break;case 7:body=db.task.filter(t=>t.data.agent===a.id||(t.data.logs||[]).some(l=>l.agent===a.id)).map(t=>`<div class="listline"><div class="grow">${esc(t.title)}<br><small>${esc(t.state)}</small></div></div>`).join('')||empty('Chưa có hoạt động','Lịch sử sẽ xuất hiện sau khi thực thi.');body=btn('Bằng chứng thực thi','workforce-evidence','tasks','outline',a.id)+body;}return `<aside class="panel"><div class="row between"><h2>Hồ sơ nhân sự</h2>${ib('close','close-panel','Đóng')}</div><div class="card"><div class="row">${brain()}<div class="grow"><h2>${esc(d.code)}</h2><h3>${esc(a.title)}</h3><small>${esc(d.department)}</small></div></div>${btn('Trò chuyện','agent-chat','chat','primary',a.id)}</div><div class="tabs">${ts.map((s,i)=>`<button class="${tab===i?'selected':''}" data-act="tab" data-id="${i}">${s}</button>`).join('')}</div><div class="stack">${body}</div></aside>`;}
function knowledgePage(art=false){return head(art?'Sản phẩm':'Kho kiến thức',`${prj()?.title||ent()?.title||'Chọn doanh nghiệp'} · Google Drive`,btn('Thêm file','upload','plus','primary'))+`<div class="card"><div class="row">${ico('cloud')}<div class="grow"><h3>Google Drive</h3><small>${settings.google_connected?'Đã lưu thông tin xác thực OAuth':'Chưa kết nối Google Drive'}</small></div>${btn('Kết nối','nav','gear','small','settings')}</div><p class="muted">File tải lên được lưu từ xa. Các đoạn hội thoại đồng bộ theo checkpoint và được đọc lại để kiểm tra checksum.</p></div><input class="searchbox" data-search placeholder="Tìm file…" value="${attr(query)}">${files().filter(match).map(f=>`<article class="card"><div class="row">${ico('file')}<div class="grow"><h3>${esc(f.title)}</h3><small>${f.data.category==='brand'?'Ảnh thương hiệu · ':''}${esc(f.data.mime)} · ${f.data.office_status?esc(({verified:'Đã xác minh nội dung',needs_review:'Cần đối chiếu nội dung',creation_unconfirmed:'Chưa xác nhận tạo file',writing:'Đang ghi',creating:'Đang tạo',done:'Đã ghi (chưa xác minh)'})[f.data.office_status]||f.data.office_status):Math.round((f.data.size||0)/1024)+" KB"}</small></div></div>${f.data.drive_id?`<a class="btn outline" href="https://drive.google.com/open?id=${encodeURIComponent(f.data.drive_id)}" target="_blank" rel="noopener noreferrer">Mở trên Google Drive</a>`:''}${f.data.office_kind&&f.data.drive_id?btn('Đối chiếu nội dung','office-recheck','check','outline',f.id):''}</article>`).join('')||empty('Chưa có file','Tải lên tài liệu sau khi kết nối Google Drive.')}${!art&&cid?btn('Đồng bộ hội thoại hiện tại','sync','cloud','outline')+btn('Lịch sử lưu trên Drive','memory-segments','history','outline'):''}${art?'<small>Studio HTML/SVG hỗ trợ chỉnh sửa mã nguồn và xem trước tĩnh. Có thể đặt tên, sắp xếp và ẩn hoặc hiện lớp SVG.</small>':''}`;}
const stateLabel={waiting:'Chờ tác vụ tiền đề',queued:'Đang chờ',running:'Đang xử lý',done:'Hoàn thành',failed:'Thất bại',interrupted:'Gián đoạn',dispatched:'Đã gửi GitHub',cancelling:'Đang hủy',cancelled:'Đã hủy',needs_review:'Cần kiểm định',planned:'Đã lập kế hoạch'};
function taskPage(){const visible=tasks().filter(t=>!t.data.task_archive?.archived);return head('Tác vụ & tự động hóa','Theo dõi tác vụ thật và trạng thái thực thi',btn('AI lập kế hoạch','objective-plan-new','plus','primary')+btn('Lập tác vụ','objective-new','plus','outline')+btn('GitHub workflow','workflow','code','outline')+btn('Kho tác vụ','task-lifecycle-open','history','outline','project:active:0'))+`<div class="grid">${[['waiting','Chờ tiền đề'],['queued','Đang chờ'],['running','Đang chạy'],['done','Hoàn thành']].map(([k,l])=>`<div class="card"><small>${l}</small><h1>${visible.filter(t=>t.state===k).length}</h1></div>`).join('')}</div>${visible.filter(match).map(t=>`<article class="card"><div class="row between"><h3 class="grow">${esc(t.title)}</h3><span class="tag">${stateLabel[t.state]||esc(t.state)}</span></div><small>${esc(t.data.model||t.data.type||'Tác vụ')} · ${esc(t.updated)}</small>${t.data.error?`<p class="error">${esc(t.data.error)}</p>`:''}${t.state==='queued'?btn('Chạy tác vụ','run','bolt','small',t.id):''}${btn('Chi tiết','task-detail','file','small',t.id)}</article>`).join('')||empty('Chưa có tác vụ','Gửi yêu cầu trong Chat để tạo tác vụ.')}`;}
function intelligencePage(){return head('Intelligence Center','Trí tuệ thích ứng · Giám sát hệ thống')+`<div class="grid"><div class="card"><div class="row">${ico('brain')}<h3>AI Model Hub</h3></div><p class="muted">Model hiện tại: ${esc(settings.model||'openrouter/auto')}</p>${btn('Xem danh mục model','models','chevron','outline')}</div><div class="card"><div class="row">${ico('gear')}<h3>System Health</h3></div>${detail('PHP',settings.php)}${detail('Memory limit',settings.memory)}${detail('Cron đã đăng ký',settings.cron?'Có':'Không')}${detail('Cron chạy lần gần nhất',settings.cron_last_run?new Date(settings.cron_last_run*1000).toLocaleString('vi-VN'):'Chưa ghi nhận')}${btn('Kiểm tra sẵn sàng hệ thống','preflight','shield-check','outline')}</div><div class="card"><div class="row">${ico('tasks')}<h3>Usage & Costs</h3></div>${detail('Token ghi nhận',db.task.reduce((s,t)=>s+Number(t.data.usage?.total_tokens||0),0))}<small>Chi phí chưa được đối soát từ nhà cung cấp.</small></div><div class="card"><div class="row">${ico('spark')}<h3>System Evolution</h3></div><p class="muted">Đề xuất cải tiến từ nhật ký và thông số được trình bày ở trên. Chưa tự sửa mã nguồn, phát hành hoặc cập nhật Production.</p><span class="tag">Phê duyệt đề xuất</span></div><div class="card"><h3>Workforce & Knowledge Evolution</h3><p class="muted">Đề xuất có nguồn, so sánh trước/sau, phê duyệt và khôi phục phiên bản. Mở hồ sơ hoặc bản ghi để cải tiến.</p>${btn('Kho kiến thức','nav','file','outline','knowledge')}${btn('Nhân sự AI','nav','users','outline','workforce')}${btn('Rà soát nhu cầu cải tiến','evo-scan','scan-search','outline')}</div><div class="card"><h3>Model Benchmark</h3>${btn('Kết quả và phép thử','benchmark','tasks','outline')}</div></div>`;}
function settingsPage(){return head('Cài đặt','Kết nối đám mây · Tài khoản chủ sở hữu')+`<form id="settings-form" class="stack"><div class="card"><h2>OpenRouter</h2><small>${settings.openrouter?'Đã lưu API key':'Chưa cấu hình'}</small>${field('API key','openrouter_key','','password','Nhập key mới để thay đổi')}${field('Model ID','model',settings.model||'openrouter/auto')}${btn('Danh mục model','models','search','outline')}</div><div class="card"><h2>Google Drive</h2><small>${settings.google_connected?'Đã lưu refresh token':'Chưa xác thực OAuth'}</small>${field('OAuth Client ID','google_client',settings.google_client)}${field('OAuth Client Secret','google_secret','','password','Nhập secret mới để thay đổi')}${detail('Redirect URI',settings.oauth_redirect)}<p class="muted">Lưu thông tin trước, sau đó xác thực Google.</p><a href="${attr((settings.oauth_url||C.admin).replace(/&amp;/g,'&'))}" class="btn outline">Xác thực Google Drive</a></div><div class="card"><h2>GitHub App</h2>${field('App ID','github_app',settings.github_app)}${field('Installation ID','github_installation',settings.github_installation)}${field('Webhook secret','github_webhook_secret','','password')}${detail('URL webhook GitHub',settings.github_webhook_url)}${area('Private key PEM (để trống nếu không đổi)','github_key','','-----BEGIN RSA PRIVATE KEY-----')}<small>${settings.github_key?'Đã lưu khóa mã hóa':'Chưa lưu khóa'}</small>${btn('Kiểm tra repository','github','code','outline')}</div><button class="btn primary" type="submit">Lưu cấu hình</button></form><div class="card"><h2>Giao diện & tài khoản</h2>${btn('Giao diện: '+({system:'Hệ thống',dark:'Tối',light:'Sáng'}[theme]||'Hệ thống'),'theme','sun','outline')}<a class="btn outline" href="${attr(C.logout)}">Đăng xuất</a><small>Phiên bản ${esc(settings.version||'0.2.0')}</small></div>`;}
function oldPageBody(){switch(view){case 'enterprises':return enterprisesPage();case 'workforce':return workforcePage();case 'knowledge':return knowledgePage();case 'artifacts':return knowledgePage(true);case 'tasks':return taskPage();case 'intelligence':return intelligencePage();case 'settings':return settingsPage();default:return '';}}
function pageBody(){let base=oldPageBody();if(view==='knowledge')return base+(pid?`<section class="card"><h2>Quản lý kiến thức & thương hiệu</h2>${btn('Thư viện thương hiệu','brand-catalog','image','outline')}${btn('Rà soát mâu thuẫn','knowledge-conflicts','search','outline')}${btn('Quản lý lưu trữ','resource-open','history','outline','file:active:0')}</section>`:'')+['decision','requirement','skill','memory','memory-enterprise'].map(recordsUI).join('');if(view==='artifacts')return artifactUI()+`<section class="card"><h2>Google Workspace</h2><p class="muted">Tạo tài liệu, bảng tính và slide gốc trên Drive.</p>${btn('Tạo Docs / Sheets / Slides','office-new','file','outline')}</section>`+base;if(view==='tasks')return `<section class="card"><h2>Thực thi Cloud</h2><p class="muted">Nghiên cứu web hoặc chạy Shell Sandbox OpenRouter theo yêu cầu xác nhận.</p>${btn('Giao tác vụ Cloud','cloud-new','bolt','primary')}</section>`+base+recordsUI('automation')+`<section class="card"><h2>Chi tiết thực thi</h2>${tasks().map(t=>`<div class="listline"><div class="grow">${esc(t.title)}<small>${esc(t.data.stage||t.state)}</small></div>${btn('Chi tiết','task-detail','','small',t.id)}</div>`).join('')}</section>`;if(view==='intelligence')return evolutionUI()+base+`<section class="card"><h2>Mô phỏng</h2>${btn('Mô phỏng quỹ','simulation','tasks','outline')}${btn('Mô phỏng khách hàng & phản biện','customer-simulations','brain','primary')}</section>`;if(view==='settings')return base+advancedSettingsUI();return base;}
function modalHtml(){if(!modal)return '';return `<div class="modalshade" role="presentation"><section class="modal" role="dialog" aria-modal="true" aria-label="${attr(modal.title)}"><div class="row"><h2>${esc(modal.title)}</h2>${ib('close','close-modal','Đóng')}</div>${modal.body||''}</section></div>`;}
let disposeMediaStudio=null;
function render(keep=false){if(disposeMediaStudio){disposeMediaStudio();disposeMediaStudio=null;}const previous=document.activeElement;const promptFocus=previous?.id==='prompt'?[previous.selectionStart,previous.selectionEnd]:null;let focus=previous?.matches('[data-search]')?previous.selectionStart:null;let y=keep?root.querySelector('.scroll')?.scrollTop:0;root.innerHTML=`<div class="app ${isDark()?'':'light'}">${sidebar()}<div class="drawer-shade ${drawer?'open':''}" data-act="menu"></div><main class="main">${top()}${bootError?`<section class="page"><div class="card"><h2>Chưa thể khởi động</h2><p class="error">${esc(bootError)}</p><a class="btn outline" href="${attr(C.admin)}">Quản trị WordPress</a>${btn('Thử lại','reload','history','primary')}</div></section>`:view==='chat'?chat():`<div class="scroll"><section class="page">${pageBody()}</section></div>`}${bottom()}</main>${panel==='profile'?profile():''}${modalHtml()}</div>`;if(y)root.querySelector('.scroll')?.scrollTo(0,y);if(focus!==null){let f=root.querySelector('[data-search]');f?.focus();f?.setSelectionRange(focus,focus);}if(promptFocus&&!modal){const input=root.querySelector('#prompt');input?.focus({preventScroll:true});input?.setSelectionRange(...promptFocus);}if(view==='chat'&&!keep){let v=root.querySelector('#chat-scroll');if(v)v.scrollTop=v.scrollHeight;}}
function show(title,body){
    const active=document.activeElement;
    if(!modal&&active?.dataset.act)modalOpener={act:active.dataset.act,id:active.dataset.id};
    modal={title,body};
    render(true);
    root.querySelector('.modal [data-act="close-modal"]')?.focus({preventScroll:true});
}
function close(){
    modal=null;
    render(true);
    const opener=modalOpener;
    modalOpener=null;
    if(opener)Array.from(root.querySelectorAll('[data-act]')).find(el=>el.dataset.act===opener.act&&el.dataset.id===opener.id)?.focus({preventScroll:true});
}
async function setupStart(){
    const stored=await api('setup-draft');
    wizard={step:0,name:'',industry:'',description:'',website:'',goals:'',answers:'',assumptions:'',sources:[],questions:[],roles:[],projects:[],...(stored.draft||{})};
    setupRender();
}
async function saveWizard(){captureWizard();await api('setup-draft','POST',wizard);}
function setupRender(){let w=wizard,steps=['Thông tin','Khảo sát','Tổ chức','Dự án','Xác nhận'];let b=`<div class="step">${steps.map((s,i)=>`<span class="${i===w.step?'selected':''}">${i+1}. ${s}</span>`).join('')}</div><form id="setup-form" class="stack">`;if(w.step===0)b+=field('Tên doanh nghiệp','name',w.name)+field('Ngành nghề','industry',w.industry)+field('Website (tùy chọn)','website',w.website)+area('Giới thiệu','description',w.description)+area('Mục tiêu','goals',w.goals)+area('Giả định cần xác minh','assumptions',w.assumptions)+`${btn('Đọc website công khai','setup-source','link','outline')}
        <label class="field">Vị trí bắt đầu đoạn trích (ký tự, chỉ văn bản/Office; mặc định 0)<input id="setup-document-offset" type="number" min="0" max="128000" value="0"></label><label class="field">Đọc trích đoạn tài liệu có quyền sử dụng<input type="file" id="setup-document" accept=".txt,.csv,.tsv,.md,.json,.html,.htm,.docx,.xlsx,.pptx,.odt,.ods,.odp,.pdf,.png,.jpg,.jpeg,.webp"></label><small>Văn bản ≤128 KB; Office/OpenDocument/PDF/ảnh ≤1 MB. UTF-8 hoặc UTF-16 có BOM. Tối đa 15.000 ký tự mỗi đoạn; chọn lại cùng tệp và vị trí để đọc phần tiếp. PDF/ảnh phiên âm AI chỉ sau khi đồng ý gửi tệp gốc, không chọn vị trí. Kết quả chưa kiểm chứng và có thể thiếu.</small>
        ${(w.sources||[]).map((source,index)=>`<div class="card"><div class="row"><strong class="grow">${esc(source.title)}</strong>${ib('trash','setup-source-remove','Bỏ nguồn',index)}</div><small>${esc(source.url||source.format||'Tài liệu đã chọn')}${source.excerpt_truncated?' · Trích đoạn giới hạn':''}${Number.isInteger(source.excerpt_end)?' · Ký tự '+source.excerpt_offset+'–'+source.excerpt_end+'/'+source.characters:''}${source.extraction==='ai_transcription_unverified'?' · Phiên âm AI: '+esc(source.extraction_model):''} · Chưa xác minh dữ kiện</small><details><summary>Xem đoạn trích</summary><pre style="white-space:pre-wrap;overflow-wrap:anywhere">${esc(source.excerpt)}</pre></details></div>`).join('')}`;if(w.step===1)b+=`<p class="muted">Trả lời các câu hỏi phù hợp với doanh nghiệp.</p>${w.questions.length?w.questions.map((q,i)=>`<div class="card"><h3>${esc(q.question)}</h3><div class="row wraprow">${(q.suggestions||[]).map(s=>btn(s,'answer','','small',JSON.stringify([i,s]))).join('')}</div>${area('Câu trả lời','q'+i,q.answer||'')}</div>`).join(''):area('Thông tin bổ sung','answers',w.answers,'Mô hình kinh doanh, khách hàng, nhu cầu…')}${btn('AI gợi ý câu hỏi','setup-questions','spark','outline')}`;if(w.step===2)b+=`<p class="muted">Xem và điều chỉnh bộ máy trước khi tạo. Giới hạn 45 chức danh mỗi lượt AI phân tích trong bản này.</p>${btn('AI phân tích tổ chức và dự án','setup-analyze','spark','primary')}${btn('Mẫu chức danh theo ngành','setup-catalog-open','file','outline')}${w.template?`<small>Mẫu khởi điểm: ${esc(w.template.label)} · v${esc(w.template.version)} (có thể sửa)</small>`:''}<div class="stack">${w.roles.map((a,i)=>`<div class="card"><div class="row"><h3 class="grow">${esc(a.role)}</h3>${ib('trash','remove-role','Bỏ chức danh',i)}</div><small>${esc(a.group)} · ${esc(a.department)}</small><p>${esc(a.summary)}</p></div>`).join('')}</div>${btn('Thêm chức danh','add-role','plus','outline')}${!w.roles.length?'<small>Nếu bỏ qua phân tích, chỉ tạo một nhân sự điều phối cơ bản.</small>':''}`;if(w.step===3)b+=`<p class="muted">Chọn, sửa hoặc bỏ dự án đề xuất.</p>${w.projects.map((p,i)=>`<div class="card"><label class="checkline"><input type="checkbox" name="project_${i}" ${p.on?'checked':''}><strong>${esc(p.name)}</strong></label><p>${esc(p.description)}</p><small>${(p.team_roles||[]).length} chức danh đề xuất</small><div class="row wraprow">${btn('Sửa','edit-suggested','edit','small',i)}${btn('Bỏ','remove-suggested','trash','small danger',i)}</div></div>`).join('')}${btn('Thêm dự án','add-suggested','plus','outline')}`;if(w.step===4)b+=`<div class="card"><h3>${esc(w.name)}</h3>${detail('Ngành nghề',w.industry)}${detail('Nhân sự dự kiến',w.roles.length||1)}${detail('Dự án được chọn',w.projects.filter(p=>p.on).length)}${w.projects.filter(p=>p.on).map(p=>`<p>${esc(p.name)}</p>`).join('')}</div><label class="checkline"><input type="checkbox" name="ai_allowed" ${w.ai_allowed?'checked':''}> Cho phép gửi ngữ cảnh đã chọn của doanh nghiệp tới OpenRouter để thực thi tác vụ AI</label>`;b+=`<div class="row between wraprow">${btn('Quay lại','setup-back','','outline')} ${btn('Lưu bản nháp','setup-save','archive','outline')}${btn('Kho bản nháp','setup-draft-history','history','outline',0)}<button type="submit" class="btn primary" ${busy?'disabled':''}>${w.step===4?'Xác nhận khởi tạo':'Tiếp tục'}${ico('chevron')}</button></div></form>`;show('Khởi tạo doanh nghiệp',b);}
function captureWizard(){const f=document.getElementById('setup-form');if(!f||!wizard)return;const d=Object.fromEntries(new FormData(f));if(wizard.step===0)Object.assign(wizard,d);if(wizard.step===1){if(wizard.questions.length)wizard.questions.forEach((q,i)=>q.answer=d['q'+i]||'');else wizard.answers=d.answers||'';}if(wizard.step===3)wizard.projects.forEach((p,i)=>p.on=!!d['project_'+i]);}
function setupPayload(){return {sources:wizard.sources,assumptions:wizard.assumptions,name:wizard.name,industry:wizard.industry,description:wizard.description,website:wizard.website,goals:wizard.goals,answers:[wizard.answers,...wizard.questions.map(q=>q.question+': '+(q.answer||'Chưa xác định'))].join('\n'),roles:wizard.roles,projects:wizard.projects,template:wizard.template||null};}
function projectForm(p=null){if(!eid)return setupStart();show(p?'Chỉnh sửa dự án':'Tạo dự án',`<form id="project-form" class="stack" data-id="${p?.id||''}">${field('Tên dự án','title',p?.title||'')}${area('Mục tiêu & nội dung','description',p?.data.description||'')}<h3>Nhân sự dự án</h3>${p?btn('Ma trận quyền và quan hệ','workforce-policy','users','outline',p.id):''}<small>Chọn từ bộ máy doanh nghiệp.</small>${btn('AI tối ưu đội ngũ','optimize-team','spark','outline')}<p id="team-reason" class="muted"></p><div class="stack">${agents().map(a=>`<label class="checkline"><input type="checkbox" name="team" value="${a.id}" ${(p?.data.team||[]).includes(a.id)?'checked':''}><span>${esc(a.data.code)} · ${esc(a.title)}</span></label>`).join('')}</div><button type="submit" class="btn primary">Lưu dự án</button>${p?btn('Lưu trữ','archive-node','archive','outline',p.id)+btn('Chuyển vào thùng rác','trash-node','trash','danger',p.id):''}</form>`);}
function editNode(id){
    const node=types.map(kind=>find(kind,id)).find(Boolean);
    if(!node)return;
    if(node.kind==='project'){projectForm(node);return;}
    const data=node.data;
    const agent=node.kind==='agent';
    let fields=field(agent?'Chức danh':'Tên','title',node.title);
    if(agent){
        fields+=field('Phòng ban','department',data.department)+field('Cấp bậc','level',data.level)
            +area('Tổng quan','summary',data.summary)+area('Mô tả công việc','jd',data.jd)
            +area('SOP','sop',data.sop)+area('Kỹ năng (mỗi dòng một mục)','skills',(data.skills||[]).join('\n'))
            +area('Nhiệm vụ (mỗi dòng một mục)','duties',(data.duties||[]).join('\n'))
            +field('Tham chiếu nhân sự thực tế (tùy chọn)','human',data.human)+field('Chức vụ thực tế','human_role',data.human_role);
    }else{
        fields+=area('Mô tả','description',data.description);
        if(node.kind==='enterprise')fields+=field('Ngành nghề','industry',data.industry)+area('Giả định','assumptions',data.assumptions)+`<label class="checkline"><input type="checkbox" name="ai_allowed" ${data.ai_allowed?'checked':''}> Cho phép gửi ngữ cảnh doanh nghiệp tới OpenRouter</label>`;
    }
    show('Chỉnh sửa',`<form id="edit-form" class="stack" data-id="${node.id}" data-kind="${node.kind}">${fields}<button class="btn primary" type="submit">Lưu</button>${btn('Lưu trữ','archive-node','archive','outline',node.id)}${btn('Chuyển vào thùng rác','trash-node','trash','danger',node.id)}</form>`);
}
function choices(kind){
    const enterprise=kind==='enterprise';
    const entries=enterprise?active('enterprise'):convs();
    const activeList=entries.map(entry=>`<div class="listline"><button class="navitem grow" data-act="${kind}" data-id="${entry.id}">${ico(enterprise?'building':'chat')}<span>${esc(entry.title)}</span></button>${enterprise?'':ib('edit','edit-node','Sửa hội thoại',entry.id)}</div>`).join('');
    const inactive=enterprise?[]:db.conversation.filter(c=>c.parent===pid&&c.state!=='active');
    show(enterprise?'Chọn doanh nghiệp':'Hội thoại',activeList+inactive.map(entry=>`<div class="listline"><span class="grow">${esc(entry.title)}</span>${btn('Khôi phục','restore','','small',entry.id)}</div>`).join('')+btn(enterprise?'Tạo doanh nghiệp':'Cuộc trò chuyện mới',enterprise?'setup':'new','plus','primary'));
}
function selectEnt(id){archiveSelection=null;attachmentSelection=[];attachmentPreview=null;carrySelection=null;carryPreview=null;eid=Number(id);pid=projects()[0]?.id||0;cid=0;selectedAgent=0;messages=[];remember();}
function selectProject(id){archiveSelection=null;attachmentSelection=[];attachmentPreview=null;carrySelection=null;carryPreview=null;const p=find('project',id);if(!p)return;eid=p.parent;pid=p.id;cid=0;selectedAgent=0;messages=[];remember();}
async function openConv(id){archiveSelection=null;attachmentSelection=[];attachmentPreview=null;carrySelection=null;carryPreview=null;let c=find('conversation',id),p=c&&find('project',c.parent);if(!p)return;eid=p.parent;pid=p.id;cid=c.id;selectedAgent=0;view='chat';panel=null;modal=null;drawer=false;draft='';remember();await history();render();}
function navigate(v){view=v;query='';drawer=false;modal=null;panel=null;render();}
async function runTask(id){try{await api('run/'+id,'POST',{});}catch(error){toast(error.message);}}
function poll(){
    clearInterval(pollTimer);
    pollTimer=setInterval(async()=>{
        if(document.hidden||busy||modal||view==='settings'||root.querySelector('[data-search]')===document.activeElement)return;
        const pending=db.task.filter(task=>['queued','running','cancelling'].includes(task.state));
        if(!pending.length)return;
        try{
            const latest=await Promise.all(pending.slice(0,5).map(task=>api('task/'+task.id)));
            if(!latest.some((task,index)=>task.state!==pending[index].state||task.updated!==pending[index].updated))return;
            latest.forEach(task=>{const index=db.task.findIndex(item=>item.id===task.id);if(index>=0)db.task[index]=task;});
            if(view==='chat')await history();
            render(true);
        }catch(error){toast(error.message);}
    },4000);
}
async function action(a,id){if(await advancedAction(a,id))return;switch(a){case 'menu':drawer=!drawer;render(true);break;case 'theme':show('Giao diện',[['system','Theo hệ thống'],['light','Sáng'],['dark','Tối']].map(([value,label])=>btn(label,'theme-select',theme===value?'check':'','outline',value)).join(''));break;case 'theme-select':theme=id;localStorage.setItem('pla_theme',theme);close();break;case 'nav':navigate(id);break;case 'new':archiveSelection=null;modal=null;drawer=false;panel=null;cid=0;messages=[];draft='';view='chat';remember();render();break;case 'select-enterprise':choices('enterprise');break;case 'enterprise':selectEnt(id);await refresh();navigate('enterprises');break;case 'project':selectProject(id);await refresh();navigate('chat');break;case 'conversation':await openConv(id);break;case 'history':choices('conversation');break;case 'setup':await setupStart();break;case 'setup-save':await saveWizard();toast('Đã lưu bản nháp.');break;
case 'setup-source':
    captureWizard();
    if(!wizard.website)throw Error('Nhập URL HTTPS của nguồn.');
    if(wizard.sources.length>=10)throw Error('Tối đa 10 nguồn trong một bản nháp.');
    if(!confirm('Bạn xác nhận có quyền đọc website này?'))break;
    wizard.sources.push(await api('setup-source','POST',{url:wizard.website,authorized:true}));
    setupRender();break;
case 'setup-source-remove':
    captureWizard();wizard.sources.splice(Number(id),1);setupRender();break;case 'setup-back':captureWizard();wizard.step=Math.max(0,wizard.step-1);setupRender();break;case 'setup-questions':case 'setup-analyze':captureWizard();if(!confirm('Bạn có đồng ý gửi thông tin thiết lập và trích đoạn giới hạn của các nguồn đã chọn tới OpenRouter? Không gửi tệp gốc.'))break;{const original=modal.body;modal.body='<p class="status">Đang yêu cầu model phân tích…</p><p class="muted">Quá trình phụ thuộc vào tốc độ API.</p>';render(true);try{const res=await api('assist','POST',{...setupPayload(),consent:true,mode:a==='setup-questions'?'questions':'analysis'});if(a==='setup-questions')wizard.questions=(Array.isArray(res.questions)?res.questions:[]).filter(x=>x&&typeof x.question==='string').slice(0,10).map(q=>({...q,suggestions:Array.isArray(q.suggestions)?q.suggestions.filter(x=>typeof x==='string').slice(0,6):[],answer:''}));else{wizard.template=null;wizard.roles=(Array.isArray(res.roles)?res.roles:[]).filter(x=>x&&typeof x.role==='string').slice(0,45);wizard.projects=(Array.isArray(res.projects)?res.projects:[]).filter(x=>x&&typeof x.name==='string').slice(0,25).map(p=>({...p,on:true}));}setupRender();}catch(e){if(modal)modal.body=original;render(true);toast(e.message);}break;}case 'answer':captureWizard();{let [i,s]=JSON.parse(id);wizard.questions[i].answer=s;setupRender();}break;case 'remove-role':captureWizard();wizard.roles.splice(Number(id),1);setupRender();break;case 'add-role':captureWizard();show('Thêm chức danh',`<form id="role-form" class="stack">${field('Chức danh','role')}${field('Mã nhóm chuyên môn','group','EXP')}${field('Phòng ban','department')}${area('Mô tả chuyên môn','summary')}<button class="btn primary">Thêm</button>${btn('Quay lại','setup-return')}</form>`);break;case 'setup-return':setupRender();break;case 'add-suggested':case 'edit-suggested':captureWizard();{let p=wizard.projects[Number(id)];show('Đề xuất dự án',`<form id="suggest-form" class="stack" data-id="${a==='add-suggested'?-1:id}">${field('Tên dự án','name',p?.name||'')}${area('Mô tả','description',p?.description||'')}<h3>Chọn chức danh</h3>${wizard.roles.map(r=>`<label class="checkline"><input type="checkbox" name="role" value="${attr(r.role)}" ${(p?.team_roles||[]).includes(r.role)?'checked':''}>${esc(r.role)}</label>`).join('')}<button class="btn primary">Lưu</button>${btn('Quay lại','setup-return')}</form>`);}break;case 'remove-suggested':captureWizard();wizard.projects.splice(Number(id),1);setupRender();break;case 'optimize-team':{const f=document.getElementById('project-form');if(!f)break;const d=Object.fromEntries(new FormData(f));if(!d.title.trim())throw Error('Nhập tên và mục tiêu dự án trước.');const reason=f.querySelector('#team-reason');reason.textContent='Đang phân tích đội ngũ…';if(!ent()?.data.ai_allowed)throw Error('Bật quyền AI tại hồ sơ doanh nghiệp trước.');const res=await api('assist','POST',{consent:true,mode:'project',name:d.title,description:d.description,enterprise:ent()?.title,agents:agents().map(a=>({id:a.id,role:a.title,summary:a.data.summary,skills:a.data.skills}))});const ids=Array.isArray(res.team)?res.team.map(Number):[];f.querySelectorAll('[name=team]').forEach(x=>x.checked=ids.includes(Number(x.value)));reason.textContent=res.reason||'Đã gợi ý đội ngũ. Kiểm tra trước khi lưu.';break;}case 'add-project':projectForm();break;case 'edit-node':editNode(id);break;case 'archive-node':case 'trash-node':if(!confirm(a==='trash-node'?'Chuyển vào thùng rác? Dữ liệu vẫn được giữ.':'Lưu trữ mục này?'))break;await api('node/'+id,'PATCH',{state:a==='trash-node'?'trash':'archived'});await refresh();await history();navigate('enterprises');break;case 'restore':await api('node/'+id,'PATCH',{state:'active'});await refresh();close();toast('Đã khôi phục.');break;case 'load-workforce':{
    const before=Math.min(...db.agent.map(agent=>agent.id));
    const page=await api('items?'+new URLSearchParams({kind:'agent',parent:eid,before}));
    db.agent.push(...page.items);workforceExhausted=!page.next;render(true);break;
}
case 'profile':agentId=Number(id);panel='profile';tab=0;render(true);break;case 'tab':tab=Number(id);render(true);break;case 'close-panel':panel=null;render(true);break;case 'agent-chat':if(!chatAgents().some(a=>a.id===Number(id))){toast('Nhân sự chưa có quyền R trong dự án.');break;}selectedAgent=Number(id);panel=null;view='chat';render();break;case 'choose-agent':show('Điều phối nhân sự',btn('Tự động','agent-select','bolt','outline','0')+chatAgents().map(a=>`<button class="navitem" data-act="agent-select" data-id="${a.id}">${brain()}<span>${esc(a.data.code)} · ${esc(a.title)}</span></button>`).join(''));break;case 'agent-select':selectedAgent=Number(id);close();break;case 'prompt':draft=(draft||'')+id;render(true);root.querySelector('#prompt')?.focus();break;case 'voice':{const SR=window.SpeechRecognition||window.webkitSpeechRecognition;if(!SR){toast('Trình duyệt chưa hỗ trợ nhận diện giọng nói.');break;}let r=new SR();r.lang='vi-VN';r.onresult=e=>{draft+=(draft?' ':'')+e.results[0][0].transcript;render(true);};r.onerror=()=>toast('Không nhận được giọng nói.');r.start();toast('Đang nghe…');break;}case 'search':show('Tìm kiếm',`<form id="search-form" class="stack">${field('Từ khóa','q',query)}<button class="btn primary">Tìm</button></form>`);break;case 'notifications':show('Thông báo',db.task.filter(t=>['failed','interrupted','done'].includes(t.state)).slice(0,20).map(t=>`<div class="listline"><div class="grow">${esc(t.title)}<br><small>${stateLabel[t.state]}</small></div></div>`).join('')||empty('Chưa có thông báo','Kết quả tác vụ sẽ xuất hiện ở đây.'));break;case 'upload':if(!pid){toast('Chọn dự án trước khi tải file.');break;}show('Thêm tài liệu',`<form id="upload-form" class="stack"><label class="field">File (tối đa 8 MB)<input type="file" name="file" required></label><label class="field">Loại tệp<select name="category"><option value="knowledge">Tài liệu</option><option value="brand">Ảnh thương hiệu (PNG, JPEG, WebP, tối đa 1 MB)</option></select></label><p class="muted">Tải trực tiếp lên Google Drive qua API; chưa đưa nội dung file vào ngữ cảnh AI.</p>${cid?btn('Chọn tệp đưa vào chat','attachment-list','file','outline'):''}<button class="btn primary">Tải lên</button></form>`);break;case 'sync':if(!cid){toast('Chọn hội thoại trước.');break;}const sync=await api('sync/'+cid,'POST',{});await refresh();toast(sync.pending?'Đã xác minh một đoạn. Còn tin nhắn chờ đồng bộ.':'Đã đồng bộ đến tin nhắn '+sync.checkpoint+'.');break;case 'models':show('Danh mục model','<p class="status">Đang tải từ OpenRouter…</p>');{let d=await api('models');show('Danh mục model',`<input id="model-search" class="searchbox" placeholder="Lọc model"><div id="model-list" class="stack">${(d.data||[]).slice(0,500).map(m=>`<div class="listline" data-model="${attr(m.id)}"><div class="grow"><strong>${esc(m.name||m.id)}</strong><br><small>${esc(m.id)}</small></div>${btn('Chọn','model-select','','small',m.id)}</div>`).join('')}</div>`);}break;case 'model-select':settings=await api('settings','POST',{model:id});close();toast('Đã lưu model.');break;case 'github':show('GitHub repositories','<p class="status">Đang kiểm tra kết nối…</p>');{let d=await api('github');show('GitHub repositories',(d.repositories||[]).map(r=>`<div class="listline"><div class="grow">${esc(r.name)}<br><small>${esc(r.branch)}</small></div></div>`).join('')||empty('Chưa có repo','Kiểm tra quyền GitHub App.'));}break;case 'workflow':show('Chạy GitHub workflow',`<form id="workflow-form" class="stack">${field('Repository','repo','','text','owner/repository')}${field('Workflow file hoặc ID','workflow','','text','build.yml')}${field('Branch / tag','ref','')}<label class="checkline"><input type="checkbox" name="confirm" required> Tôi xác nhận chạy workflow này.</label><button class="btn primary">Gửi GitHub</button></form>`);break;case 'run':await runTask(Number(id));break;case 'close-modal':close();break;case 'reload':location.reload();break;}}
root.addEventListener('input',e=>{if(e.target.matches('#advanced-artifact textarea[name=content]')){svgDraftHistory.delete(e.target.form);e.target.form.querySelector('#svg-layer-panel').hidden=true;}if(e.target.id==='prompt')draft=e.target.value;if(e.target.matches('[data-search]')){query=e.target.value;render(true);}if(e.target.id==='model-search'){let v=e.target.value.toLowerCase();root.querySelectorAll('[data-model]').forEach(x=>x.classList.toggle('hidden',!x.textContent.toLowerCase().includes(v)));}});
root.addEventListener('click',async e=>{let b=e.target.closest('[data-act]');if(!b||b.disabled)return;try{await action(b.dataset.act,b.dataset.id||'');}catch(err){if(modal&&modal.body.includes('Đang kiểm tra kết nối'))close();else if(modal&&modal.body.includes('Đang tải từ'))close();toast(err.message);}});
root.addEventListener('submit',async e=>{e.preventDefault();const f=e.target;if(busy)return;let fd=new FormData(f),d=Object.fromEntries(fd);try{busy=true;f.querySelectorAll('button[type=submit],button:not([type])').forEach(b=>b.disabled=true);if(await advancedSubmit(f,d,e.submitter))return;switch(f.id){case 'chat-form':{let text=(d.prompt||'').trim();if(!text)return;if(!eid){await setupStart();return;}if(!pid){await projectForm();return;}if(!ent()?.data.ai_allowed)throw Error('Bật quyền gửi dữ liệu tới OpenRouter trong hồ sơ doanh nghiệp trước.');if(!settings.openrouter){navigate('settings');toast('Cấu hình OpenRouter trước khi gửi.');return;}if(!cid){let c=await api('conversation','POST',{project:pid});cid=c.id;remember();}const mention=text.match(/(?:^|\s)@(PLA-[A-Z]+[0-9]+)\b/i);
let agent=selectedAgent;
if(mention){
    const candidate=agents().find(item=>item.data.code?.toUpperCase()===mention[1].toUpperCase());
    if(!candidate)throw Error('Không tìm thấy nhân sự ' + mention[1] + ' trong doanh nghiệp.');
    agent=candidate.id;
}
const archive_reference=archiveSelection?.conversation===cid?(['auto','auto_all','auto_agent','auto_semantic'].includes(archiveSelection.mode)?{mode:archiveSelection.mode,confirm:true}:{segment:archiveSelection.segment,sha256:archiveSelection.sha256,confirm:true,...(archiveSelection.source!==cid?{source:archiveSelection.source}:{})}):null;
const attachment_refs=attachedFiles().map(x=>({...x.reference,confirm:true}));
const conversation_refs=carriedMessages();
if(!chatRequest||chatRequest.cid!==cid||chatRequest.text!==text||chatRequest.agent!==agent||JSON.stringify(chatRequest.archive_reference)!==JSON.stringify(archive_reference)||JSON.stringify(chatRequest.attachment_refs)!==JSON.stringify(attachment_refs)||JSON.stringify(chatRequest.conversation_refs)!==JSON.stringify(conversation_refs))chatRequest={cid,text,agent,archive_reference,attachment_refs,conversation_refs,key:crypto.randomUUID()};
let j=await api('chat','POST',{conversation:cid,text,agent,request_key:chatRequest.key,archive_reference,attachment_refs,conversation_refs});chatRequest=null;archiveSelection=null;attachmentSelection=[];attachmentPreview=null;carrySelection=null;carryPreview=null;draft='';await refresh();await history();busy=false;render();runTask(j.task);break;}case 'setup-form':captureWizard();if(wizard.step===0&&!wizard.name.trim())throw Error('Nhập tên doanh nghiệp.');if(wizard.step<4){wizard.step++;busy=false;setupRender();}else{let r=await api('setup','POST',{...setupPayload(),approved:true,ai_allowed:!!d.ai_allowed});eid=r.enterprise;pid=r.projects[0]||0;cid=0;await refresh();messages=[];remember();wizard=null;navigate('enterprises');toast('Đã tạo doanh nghiệp.');}break;case 'role-form':if(!d.role.trim())throw Error('Cần chức danh.');wizard.roles.push({...d,skills:[],duties:[]});busy=false;setupRender();break;case 'suggest-form':if(!d.name.trim())throw Error('Cần tên dự án.');{let p={name:d.name,description:d.description,team_roles:fd.getAll('role'),on:true};let i=Number(f.dataset.id);if(i<0)wizard.projects.push(p);else wizard.projects[i]=p;busy=false;setupRender();}break;case 'project-form':{let payload={title:d.title,name:d.title,description:d.description,team:fd.getAll('team').map(Number),enterprise:eid};let p=await api(f.dataset.id?'node/'+f.dataset.id:'project',f.dataset.id?'PATCH':'POST',payload);if(!find('project',p.id))db.project.unshift(p);selectProject(p.id);await refresh();navigate('enterprises');toast('Đã lưu dự án.');break;}case 'edit-form':if(f.dataset.kind==='enterprise')d.ai_allowed=!!d.ai_allowed;await api('node/'+f.dataset.id,'PATCH',d);await refresh();close();toast('Đã lưu.');break;case 'settings-form':settings=await api('settings','POST',d);render();toast('Đã lưu cấu hình.');break;case 'upload-form':fd.append('project',pid);await api('upload','POST',fd);await refresh();close();toast('Đã tải lên Drive.');break;case 'workflow-form':await api('workflow','POST',{...d,confirm:!!d.confirm});await refresh();close();toast('Đã gửi workflow cho GitHub.');break;case 'search-form':{let q=(d.q||'').toLowerCase();show('Kết quả tìm kiếm',convs().filter(c=>c.title.toLowerCase().includes(q)).map(c=>`<button class="navitem" data-act="conversation" data-id="${c.id}">${ico('chat')}<span>${esc(c.title)}</span></button>`).join('')+projects().filter(p=>p.title.toLowerCase().includes(q)).map(p=>`<button class="navitem" data-act="project" data-id="${p.id}">${ico('folder')}<span>${esc(p.title)}</span></button>`).join('')+agents().filter(a=>JSON.stringify(a).toLowerCase().includes(q)).map(a=>`<button class="navitem" data-act="search-profile" data-id="${a.id}">${ico('users')}<span>${esc(a.data.code)} · ${esc(a.title)}</span></button>`).join('')+'<small>Chỉ tìm kiếm tiêu đề và hồ sơ thuộc doanh nghiệp hiện tại.</small>');break;}}}catch(err){toast(err.message);}finally{busy=false;f.querySelectorAll('button').forEach(b=>b.disabled=false);}});
root.addEventListener('click',e=>{let b=e.target.closest('[data-act="search-profile"]');if(b){modal=null;agentId=Number(b.dataset.id);panel='profile';tab=0;render();}});
let adv={mode:'adaptive',models:'',critic:'',embedding_model:'',daily_calls:80,key_budget:0,paused:false,auto_research:false};
const localRecords=k=>k==='memory-enterprise'?(db.memory||[]).filter(x=>x.parent===eid):(db[k]||[]).filter(x=>x.parent===pid),recNames={decision:'Quyết định',requirement:'Yêu cầu đã khóa',skill:'Kỹ năng & SOP',memory:'Bộ nhớ dự án','memory-enterprise':'Bộ nhớ doanh nghiệp',automation:'Tự động hóa'};
function recordsUI(k){return `<section class="card"><div class="row between wraprow"><h2>${recNames[k]}</h2>${btn('Thêm','record-new','plus','small',k)}</div>${localRecords(k).map(x=>`<div class="listline advanced-record"><div class="grow"><strong>${esc(x.title)}</strong><small>v${esc(x.data.version)} · ${x.state==='active'?'Đang hiệu lực':'Lưu trữ'}${x.data.locked?' · Đã khóa':''}</small><p class="record-snippet">${esc(x.data.content)}</p>${x.kind==='skill'&&x.state==='active'?btn(x.data.runtime?'Chạy kỹ năng':'Cấu hình kiểm định','skill-runtime','','small',x.id):''}</div>${ib('edit','record-edit','Sửa',x.id)}${ib('history','record-history','Lịch sử phiên bản',x.id)}${x.state==='active'&&['memory','skill'].includes(x.kind)?ib('spark','evo-open','Cải tiến',x.id):''}</div>`).join('')||`<p class="muted">Chưa có dữ liệu trong ${k==='memory-enterprise'?'doanh nghiệp':'dự án'} này.</p>`}</section>`;}
function skillRuntime(id,configure=false){
    const skill=localRecords('skill').find(x=>x.id===id&&x.state==='active');if(!skill)return;
    const v=skill.data.version,r=skill.data.runtime;
    const defaults=[{field:'quality',op:'min',value:80}];
    const sample=[{input:{quality:90},expected:[true]},{input:{quality:70},expected:[false]}];
    if(!r||configure){
        show('Cấu hình kỹ năng kiểm định',`<form id="skill-runtime-configure" class="stack" data-id="${id}" data-version="${v}" data-project="${pid}"><h3>${esc(skill.title)} · v${v}</h3><small>Quy tắc dữ liệu JSON (exists, equals, min, max), không chạy mã tùy ý. Mỗi tiêu chí cần ca đạt và không đạt. Chỉ dùng dữ liệu kiểm thử giả lập; không đưa dữ liệu cá nhân vào ca kiểm thử.</small>${area('Tiêu chí JSON','checks',JSON.stringify(r?.checks||defaults,null,2))}${area('Ca kiểm thử JSON','tests',JSON.stringify(r?.tests||sample,null,2))}<label class="checkline"><input type="checkbox" name="confirm" required> Xác nhận kích hoạt nếu toàn bộ ca kiểm thử đạt</label><button type="submit" class="btn primary">Kiểm thử và lưu phiên bản</button></form>`);
    }else{
        show('Chạy kỹ năng kiểm định',`<form id="skill-runtime-run" class="stack" data-id="${id}" data-version="${v}" data-project="${pid}" data-sha256="${attr(r.sha256)}"><h3>${esc(skill.title)} · v${v}</h3><small>${r.test_count} ca kiểm thử · SHA-256 ${esc(r.sha256)}</small><pre class="artifact-pre">${esc(JSON.stringify(r.checks,null,2))}</pre>${area('Dữ liệu JSON cần kiểm định','input',JSON.stringify(r.tests[0].input,null,2))}<small>Không gửi AI, không lưu dữ liệu đầu vào. Chạy đúng tiêu chí; không thay thế đối chiếu nguồn thực tế.</small><button type="submit" class="btn primary">Chạy kiểm định</button>${btn('Cấu hình phiên bản mới','skill-runtime-configure','','outline',id)}<div id="skill-runtime-result" tabindex="-1" aria-live="polite"></div></form>`);
    }
}
function recordForm(k,x=null){if(k==='memory-enterprise'?!eid:!pid){toast(k==='memory-enterprise'?'Chọn doanh nghiệp trước.':'Chọn dự án trước.');return;}show(recNames[k],`<form id="advanced-record" class="stack" data-kind="${attr(k)}" data-id="${x?.id||''}" data-scope="${k==='memory-enterprise'?eid:pid}"><input type="hidden" name="version" value="${x?.data.version||0}">${k==='memory-enterprise'?'<p class="muted">Dùng chung trong các dự án thuộc doanh nghiệp này. Chỉ gửi đến AI khi cả doanh nghiệp và bản ghi đều cho phép.</p>':''}${k==='skill'&&x?.data.runtime?'<small>Lưu chỉnh sửa SOP sẽ vô hiệu hóa hợp đồng đang chạy; cần cấu hình và kiểm thử lại.</small>':''}${field('Tiêu đề','title',x?.title||'')}${area(k==='automation'?'Nội dung thực hiện định kỳ':'Nội dung','content',x?.data.content||'')}${k==='requirement'?`<label class="checkline"><input type="checkbox" name="locked" ${x?.data.locked?'checked':''}> Khóa yêu cầu để đưa vào tiêu chí kiểm định</label>`:''}${field('Nguồn','source',x?.data.source||'')}${k!=='automation'?`<label class="checkline"><input type="checkbox" name="share_ai" ${x?.data.share_ai?'checked':''}> Cho phép đưa bản ghi này vào ngữ cảnh OpenRouter</label>`:''}${k==='requirement'&&x?.data.locked?`<label class="checkline"><input type="checkbox" name="approve_replacement"> Tôi phê duyệt thay đổi yêu cầu đã khóa</label>${field('Lý do thay đổi','reason')}`:''}${k==='automation'?`<label class="field">Hội thoại<select name="conversation">${convs().map(c=>`<option value="${c.id}" ${x?.data.conversation===c.id?'selected':''}>${esc(c.title)}</option>`).join('')}</select></label><label class="field">Chu kỳ<select name="interval">${[[3600,'Mỗi giờ'],[86400,'Mỗi ngày'],[604800,'Mỗi tuần']].map(([v,l])=>`<option value="${v}" ${(x?.data.interval||86400)===v?'selected':''}>${l}</option>`).join('')}</select></label><small>Chỉ chạy khi Cron và API hoạt động; có giới hạn lượt gọi. Nếu máy chủ gián đoạn, các chu kỳ bị lỡ gộp vào một lượt, không chạy dồn. Dừng hoặc đổi lịch sẽ chặn tác vụ chưa gửi AI. Không tự tạo hành động bên ngoài.</small>`:''}<label class="field">Trạng thái<select name="state"><option value="active">Đang hiệu lực</option><option value="archived" ${x?.state==='archived'?'selected':''}>Lưu trữ / dừng</option></select></label><button class="btn primary" type="submit">Lưu phiên bản</button></form>`);}
function artifactUI(){return `<section class="card"><div class="row between wraprow"><h2>Artifact Workspace</h2><div class="row wraprow">${btn('Developer Studio','code-bundles','code','outline')}${btn('Media Studio','media-studio','image','outline')}${btn('Tạo sản phẩm','artifact-new','plus','primary')}${btn('Quản lý lưu trữ','resource-open','history','outline','artifact:active:0')}</div></div><p class="muted">Tạo, chỉnh sửa và lưu phiên bản trên Google Drive. Hỗ trợ Markdown, HTML, SVG, CSV, JSON và văn bản.</p>${localRecords('artifact').filter(a=>a.state==='active').map(a=>`<div class="listline"><div class="grow"><strong>${esc(a.title)}</strong><small>v${a.data.version} · ${esc(a.data.format)}</small></div>${btn('Mở','artifact-edit','','small',a.id)}</div>`).join('')||'<small>Chưa có sản phẩm.</small>'}</section>`;}
function artifactForm(a=null,content=''){if(!pid){toast('Chọn dự án trước.');return;}show(a?'Chỉnh sửa sản phẩm':'Tạo sản phẩm',`<form id="advanced-artifact" class="stack" data-id="${a?.id||''}"><input type="hidden" name="base_version" value="${a?.data.version||0}"><input type="hidden" name="base_lifecycle" value="${a?.data.lifecycle_revision||0}">${field('Tên sản phẩm','title',a?.title||'')}${a?`<label class="field">Phiên bản để xem<select id="artifact-version" data-artifact="${a.id}"><option value="${a.data.version}">v${a.data.version} (mới nhất)</option>${(a.data.versions||[]).slice().reverse().map(v=>`<option value="${v.version}">v${v.version}</option>`).join('')}</select></label>`:''}<label class="field">Định dạng<select name="format">${['md','txt','html','svg','csv','json'].map(f=>`<option ${f===(a?.data.format||'md')?'selected':''}>${f}</option>`).join('')}</select></label><label class="field">Nội dung<textarea class="artifact-editor" name="content" spellcheck="false">${esc(content)}</textarea></label><div class="row wraprow">${btn('Xem trước','artifact-preview','file','outline')}<span id="svg-layer-control" ${a?.data.format==='svg'?'':'hidden'}>${btn('Chỉnh lớp SVG','svg-layers','image','outline')}</span>${a?btn('Tải phiên bản','artifact-download','file','outline',a.id)+btn('So sánh phiên bản','artifact-compare','history','outline',a.id)+btn('Khôi phục phiên bản cũ','artifact-restore','history','outline',a.id):''}${a?`<a class="btn outline" href="https://drive.google.com/open?id=${encodeURIComponent(a.data.drive_id)}" target="_blank" rel="noopener noreferrer">Google Drive</a>`:''}</div>${brandImageControls(a?.data.format==='svg')}<section id="svg-layer-panel" class="stack" aria-label="Lớp SVG" hidden></section><label class="field">Chiều rộng xem trước<select id="artifact-preview-size"><option value="auto">Vừa khung</option><option value="390">Mobile · 390px</option><option value="768">Tablet · 768px</option><option value="1440">Desktop · 1440px</option></select></label><div id="artifact-preview" class="artifact-preview-host"></div><button class="btn primary" type="submit" value="save">Lưu phiên bản mới lên Drive</button>${a?'<button class="btn outline" type="submit" value="branch">Lưu thành nhánh mới</button>':''}</form>`);}
function evolutionUI(){return `<section class="card"><div class="row between wraprow"><h2>System Evolution</h2>${btn('Sức khỏe vận hành','system-health','activity','primary')}${btn('Phân tích hệ thống','research','spark','outline')}${btn('Ứng viên nâng cấp','release-candidates','shield-check','outline')}${btn('Rà soát tự động','evo-monitor','search','outline')}${btn('R&D giao diện','rd-drafts','code','outline')}${specialHistoryButton('Kho đề xuất hệ thống','proposal')}</div><p class="muted">Phân tích thông số và lỗi đã ghi nhận; tự đề xuất cải tiến. Phê duyệt đề xuất không cấp quyền triển khai mã nguồn.</p>${(db.proposal||[]).map(p=>`<div class="card proposal"><div class="row between wraprow"><h3>${esc(p.title)}</h3><span class="tag">${esc(p.state)}</span></div><p>${esc(p.data.problem)}</p><p><strong>Giải pháp:</strong> ${esc(p.data.solution)}</p><div class="compare"><div><small>Trước</small><p>${esc(p.data.before)}</p></div><div><small>Sau</small><p>${esc(p.data.after)}</p></div></div><small>Rủi ro: ${esc(p.data.risk)}</small><p>Kiểm thử dự kiến: ${esc((p.data.tests||[]).join(' · '))}</p>${p.state==='pending'?`<div class="row wraprow">${btn('Duyệt đề xuất','approve-proposal','check','primary',p.id)}${btn('Từ chối','reject-proposal','close','outline',p.id)}</div>`:''}</div>`).join('')||'<small>Chưa có đề xuất. Có thể bật phân tích định kỳ tại Cài đặt.</small>'}</section>`;}
function advancedSettingsUI(){return `<section class="card"><h2>Điều phối AI & kiểm soát tài nguyên</h2><form id="advanced-settings-form" class="stack"><label class="field">Phương thức điều phối<select name="mode">${[['adaptive','Tự động theo độ phức tạp'],['quick','Trả lời nhanh'],['team','Nhóm chuyên gia + kiểm định']].map(([v,l])=>`<option value="${v}" ${adv.mode===v?'selected':''}>${l}</option>`).join('')}</select></label>${area('Model ID thực thi (mỗi dòng một ID, tối đa 6)','models',adv.models)}${field('Model phản biện (tùy chọn)','critic',adv.critic)}<label class="checkline"><input type="checkbox" name="cross_review" ${adv.cross_review?'checked':''}> Đối chứng kết quả với model thứ ba</label><label class="checkline"><input type="checkbox" name="parallel_review" ${adv.parallel_review?'checked':''}> Chạy hai model kiểm định song song (cần bật đối chứng)</label><label class="checkline"><input type="checkbox" name="parallel_objectives" ${adv.parallel_objectives?'checked':''}> Điều phối song song hai bản nháp tác vụ cùng dự án</label><small>Chỉ bản nháp văn bản đủ điều kiện, nhân sự R khác nhau; không chạy công cụ hoặc tự duyệt. Không tăng số lượt gọi.</small><small>Tối đa hai kết nối đồng thời, chỉ dùng khi hosting hỗ trợ cURL; nếu không, kiểm định tuần tự. Đối chứng thêm một lượt gọi có tính phí, yêu cầu 3 model cụ thể khác nhau. Benchmark JSON chỉ hỗ trợ chọn model cho bước lập kế hoạch và kiểm định.</small>
        ${field('Model embedding OpenRouter','embedding_model',adv.embedding_model)}
        <small>Để trống để tìm theo từ khóa. Khi chọn model, truy xuất kết hợp gửi câu hỏi và các nguồn đã được cấp quyền vào một lượt gọi OpenRouter trước khi trả lời.</small>${field('Giới hạn lượt gọi AI/ngày','daily_calls',adv.daily_calls,'number')}${field('Trần hạn mức của khóa OpenRouter (USD, 0 để tắt)','key_budget',adv.key_budget)}<label class="checkline"><input type="checkbox" name="auto_research" ${adv.auto_research?'checked':''}> Phân tích cải tiến định kỳ hàng ngày</label><label class="checkline"><input type="checkbox" name="paused" ${adv.paused?'checked':''}> Dừng nhận/chạy tác vụ AI</label><small>Ngân sách USD đối chiếu với hạn mức khóa do OpenRouter thực thi.</small><button class="btn primary" type="submit">Lưu điều phối</button></form></section>`;}
function retrievalDetails(value){
    if(!value)return '';
    if(value.mode==='hybrid')return detail('Truy xuất ngữ cảnh','Từ khóa + ngữ nghĩa')+detail('Số nguồn đã đối chiếu ngữ nghĩa',value.compared);
    const reasons={
        no_sources:'Chưa có nguồn được phép hoặc câu hỏi trống',budget:'Giới hạn sử dụng',
        connection:'Chưa kết nối OpenRouter',provider:'Lỗi dịch vụ embedding',
        invalid_response:'Phản hồi embedding không hợp lệ',vector_mismatch:'Chỉ mục embedding cần làm mới',
        permission:'Quyền chia sẻ đã thay đổi',settings_changed:'Cấu hình model đã thay đổi',invalid_model:'Model chưa hợp lệ'
    };
    return detail('Truy xuất ngữ cảnh','Từ khóa')+`<small>${esc(reasons[value.reason]||'')} ${value.remote_status?'(HTTP '+esc(value.remote_status)+')':''}</small>`;
}
function artifactHandoffField(project){
    const options=(db.artifact||[]).filter(a=>a.parent===project&&a.state==='active').flatMap(a=>
        [a.data,...(a.data.versions||[]).slice().reverse()].filter(v=>['md','txt','csv','json'].includes(v.format)&&/^[a-f0-9]{64}$/.test(v.sha256||'')).map(v=>
            `<option value="${attr(JSON.stringify({artifact:a.id,version:v.version,sha256:v.sha256}))}">${esc(a.title+' · v'+v.version+' · '+v.format+' · '+v.sha256.slice(0,12))}</option>`));
    return `<label class="checkline"><input type="checkbox" name="share_artifact"> Tôi đã kiểm tra đúng phiên bản file bên dưới và đồng ý bàn giao nội dung tới các bên nhận có cấp quyền, qua OpenRouter.</label>
        <label class="field">File Drive bàn giao<select name="artifact_handoff"><option value="">Không chọn file</option>${options.join('')}</select></label><small>Chỉ MD/TXT/CSV/JSON UTF-8 tối đa 16.000 byte. Kiểm tra nội dung trong Artifact Workspace trước khi chọn đúng phiên bản.</small>`;
}
function objectiveToolDetails(t){
    const d=t.data,p=d.tool_proposal;
    if(!p)return '';
    return `<h3>Công cụ AI</h3>${detail('Công cụ',p.name)}${detail('File',p.title+(p.format==='bundle'?' · '+p.file_count+' tệp mã':'.'+p.format))}${detail('Checksum',p.sha256)}${detail('Kích thước',p.bytes+' byte')}
        ${d.stage==='tool_proposed'&&t.state==='needs_review'?btn('Duyệt tạo file','objective-tool-approve','check','primary',t.id)+btn('Bỏ qua','objective-tool-reject','','outline',t.id):''}
        ${p.target?detail('Gói mã gốc','#'+p.target.bundle+' · v'+p.target.version+' · '+p.target.sha256)+detail('Tệp thay đổi',p.changes.map(c=>c.path).join(', '))+btn('So sánh mã trước / sau','objective-code-compare','code','outline',t.id):''}
        ${d.tool_rejected?detail('Quyết định','Đã bỏ qua công cụ'):''}
        ${d.tool_result?detail('File đã đọc lại và xác minh',d.tool_result.bundle?'Gói mã #'+d.tool_result.bundle+' · v'+d.tool_result.version:d.tool_result.file?'Google '+d.tool_result.kind+' · File #'+d.tool_result.file:'Artifact #'+d.tool_result.artifact+' · v'+d.tool_result.version):''}
        ${t.state==='done'&&p.name==='developer.revise_code_bundle'&&p.target?.snapshot&&d.tool_result?.bundle&&d.signoff?.digest?btn('Chuẩn bị commit sandbox từ kết quả AI','source-from-task','git-branch','outline',t.id):''}
        ${d.tool_intent&&!d.tool_result&&['failed','interrupted'].includes(t.state)?btn('Đối soát chỉ đọc','objective-tool-reconcile','history','outline',t.id):''}`;
}
function handoffDetails(d,id){
    return (d.auto_execute?detail('Nhận bàn giao',d.receive_handoffs?'Đã cấp quyền nhận nội dung được công bố':'Chỉ nhận tiêu đề tiền đề'):'')+
        (d.auto_execute?detail('Nhận file Drive',d.receive_artifacts?'Đã cấp quyền':'Không cấp quyền'):'')+
        (d.artifact_handoff_refs||[]).map(r=>detail('Tham chiếu file bàn giao',r.ref)).join('')+
        (d.artifact_handoff?detail('File nguồn đã cấp quyền',d.artifact_handoff.revoked_at?'Đã thu hồi':'Đang cấp quyền')+
        detail('Sản phẩm / phiên bản',d.artifact_handoff.pin.artifact+' / v'+d.artifact_handoff.pin.version)+detail('SHA-256',d.artifact_handoff.pin.sha256)+
        (!d.artifact_handoff.revoked_at?btn('Thu hồi quyền file','objective-revoke-artifact','','outline',id):''):'')+
        (d.handoff_refs||[]).map(r=>detail('Nguồn bàn giao',r.ref+' · '+r.characters+' ký tự')).join('')+
        (d.handoff?detail('Bàn giao đã công bố',d.handoff.revoked_at?'Đã thu hồi':'Đang cho phép các tác vụ phụ thuộc nhận')+
        `<pre class="artifact-pre">${esc(d.handoff.content)}</pre>`+detail('Mã kiểm tra',d.handoff.digest)+(!d.handoff.revoked_at?btn('Thu hồi quyền bàn giao','objective-revoke-handoff','','outline',id):''):'');
}
function taskDetail(id){let t=find('task',id);if(!t)return;let d=t.data;if(d.type==='meeting'){openMeetingDetail(id).catch(e=>toast(e.message));return;}if(d.type==='objective_plan'){objectivePlanDetail(t);return;}show('Chi tiết tác vụ',`<div class="stack">${detail('Tác vụ',t.title)}${detail('Trạng thái',stateLabel[t.state]||t.state)}${detail('Bước',d.stage||'Chưa phân bổ')}${detail('Quality Gate',d.gate||'Chưa kiểm định')}${d.locked_gate?detail('Yêu cầu khóa','Cần đối chiếu '+d.locked_gate.total+' yêu cầu đang hiệu lực'):''}${detail('Token',d.usage?.total_tokens||0)}${retrievalDetails(d.retrieval)}${d.archive_context?detail('Lịch sử Drive',(['auto_recent_project_segments','auto_project_archive_scan','auto_multilayer_archive_scan','auto_semantic_archive_scan'].includes(d.archive_context.selection)?'Tự tìm: '+d.archive_context.scanned+(d.archive_context.total!==undefined?'/'+d.archive_context.total:'')+' đoạn đã kiểm tra'+(d.archive_context.partial?' (chưa quét toàn kho)':'')+(d.archive_context.pending?' · đang đọc':''):'Đoạn '+d.archive_context.segment)+' · '+d.archive_context.count+' trích đoạn')+(d.archive_context.refs||[]).map(ref=>detail('Nguồn lịch sử',ref)).join(''):''}${d.agent_context?detail('Kiến thức nhân sự R',d.agent_context.scanned+'/'+d.agent_context.total+' nguồn · '+d.agent_context.refs.length+' trích đoạn')+(d.agent_context.refs||[]).map(ref=>detail('Nguồn chuyên môn',ref)).join(''):''}${d.plan?`<p>${esc(d.plan)}</p>`:''}${d.auto_execute?detail('Chế độ','Tự tạo bản kết quả AI · cần chủ sở hữu nghiệm thu')+detail('Chỉ dẫn',d.instructions||'')+(d.depends_on||[]).map(dep=>detail('Tiền đề #'+dep,(find('task',dep)?.title||'Không khả dụng')+' · '+(stateLabel[find('task',dep)?.state]||'Chưa xác nhận'))).join('')+(d.draft?`<h3>Bản kết quả AI</h3><pre class="artifact-pre">${esc(d.draft)}</pre><small>Chưa phải bằng chứng thực tế. Cần nộp bằng chứng và nghiệm thu.</small>`:''):''}<h3>RACI-VS</h3>${Object.entries(d.raci||{}).map(([k,v])=>detail(k,Array.isArray(v)?v.map(i=>find('agent',i)?.data.code||i).join(', '):(find('agent',v)?.data.code||v||'Chưa có'))).join('')||'<small>Không có phân vai chi tiết.</small>'}<h3>Tiêu chí</h3>${(d.criteria||[]).map(c=>`<div>${esc(c)}</div>`).join('')}${d.skill_ref?detail('Kỹ năng kiểm định','#'+d.skill_ref.id+' · v'+d.skill_ref.version)+detail('SHA-256',d.skill_ref.sha256):''}${(d.checks||[]).map(c=>detail(c.field,c.op+' '+JSON.stringify(c.value??''))).join('')}${(d.attempts||[]).map(a=>detail(a.source,a.results.map(r=>r.check.field+' '+(r.pass?'đạt':'chưa đạt')).join(', '))).join('')}${d.repair?detail('Self-Fix','Run #'+d.repair.report.run+' · attempt '+d.repair.report.attempt+' · lượt '+d.repair.report.depth+'/3')+(d.repair_diagnosis?'<h3>Phân tích AI (chưa xác minh)</h3><p>'+esc(d.repair_diagnosis)+'</p>':''):''}${d.type==='objective'?handoffDetails(d,id)+objectiveToolDetails(t):''}<h3>Nhật ký model</h3>${(d.logs||[]).map(l=>detail(l.step,`${l.model||l.model_requested}${l.routing?.reason?' · '+l.routing.reason:''} · ${l.remote_status?'HTTP '+l.remote_status:find('agent',l.agent)?.data.code||'Hệ thống'}`)).join('')}${d.review?`<h3>Kiểm định AI</h3><p>${esc(d.review.summary)}</p>${(Array.isArray(d.review.findings)?d.review.findings:[]).map(f=>`<p>• ${esc(f)}</p>`).join('')}<small>Không thay thế kiểm thử thực tế.</small>${d.cross_review?detail('Đối chứng model',d.cross_review.model||'Không đủ model')+detail('Kết quả',d.cross_review.pass&&d.cross_review.distinct_model?'Đồng thuận':'Cần kiểm tra')+`<p>${esc(d.cross_review.summary||'')}</p>`:''}`:''}${d.parallel_status?detail('Điều phối kiểm định',d.parallel_status==='returned'?'Song song đã trả phản hồi':d.parallel_status==='sequential_fallback'?'Tuần tự (fallback)':d.parallel_status):''}${(d.parallel_reviews||[]).map(v=>detail(v.model||v.requested_model,v.error||v.review?.summary||'Chưa xác nhận')).join('')}${d.result?`<pre class="artifact-pre">${esc(d.result)}</pre>`:''}${d.type==='cloud'&&d.result?detail('Trạng thái nhà cung cấp',d.provider_status||'Không xác định')+'<small>Kết quả từ nhà cung cấp, chưa xác minh công cụ đã thực hiện đúng yêu cầu.</small>'+btn('Lưu bản kết quả','cloud-artifact','file','outline',id):''}${d.error?`<p class="error">${esc(d.error)}</p>`:''}${['failed','interrupted'].includes(t.state)&&['chat','cloud'].includes(d.type)&&d.stage!=='provider_returned'?btn('Thử lại checkpoint','retry-task','history','outline',id):''}${['chat','cloud'].includes(d.type)&&['queued','running'].includes(t.state)?btn('Hủy tác vụ','cancel-task','','outline',id):''}${d.type==='objective'&&d.stage!=='tool_proposed'&&['planned','needs_review'].includes(t.state)?btn('Nộp bằng chứng','objective-verify','check','outline',id):''}${d.type==='objective'&&d.critical&&d.gate==='passed_objective_checks'&&d.evidence_digest&&!d.signoff_digest&&['needs_review','failed','interrupted'].includes(t.state)?btn('Gửi kiểm định AI','objective-review','check','outline',id):''}${d.type==='objective'&&t.state==='needs_review'&&d.signoff_digest?btn('Nghiệm thu','objective-signoff','check','primary',id):''}${d.type==='objective'&&['waiting','planned','needs_review','queued','running','failed','interrupted'].includes(t.state)?btn('Hủy tác vụ','cancel-task','','outline',id):''}${d.signoff?detail('Nghiệm thu',d.signoff.reason)+detail('Căn cứ','Chủ sở hữu xác nhận bằng chứng'):''}${d.run_id?btn('Kiểm tra GitHub','workflow-status','history','outline',id):''}</div>`);}
function simulationForm(){show('Mô phỏng quỹ',`<form id="advanced-simulation" class="stack">${field('Doanh thu (đồng)','revenue','500000000','number')}${field('Tỷ lệ trích quỹ (%)','rate','30','number')}${field('Chi phí (đồng)','cost','120000000','number')}<button class="btn primary" type="submit">Tính toán</button><div id="simulation-result"></div><small>Giả định do người dùng nhập, không phải dự báo thực tế.</small></form>`);}
function objectivePlanForm(){
    if(!cid){toast('Mở hội thoại trước khi lập kế hoạch.');return;}
    show('AI phân rã mục tiêu',`<form id="objective-plan-create" class="stack">
        ${area('Mục tiêu lớn','goal','','Mô tả mục tiêu và đầu ra cần đạt')}
        <small>AI đề xuất tối đa 10 tác vụ có RACI-VS, tiêu chí và tiền đề. Bạn xem và duyệt trước khi tạo tác vụ thực thi.</small>
        <label class="checkline"><input type="checkbox" name="smart_assignment" checked> Tối ưu R và V của tác vụ quan trọng theo chức danh, kỹ năng, nhiệm vụ và số tác vụ đang mở trong dự án. Chỉ là đề xuất, không phải điểm năng lực.</label>${prj()?.data.workforce_policy?.enabled?'<label class="checkline"><input type="checkbox" name="share_policy" required> Đồng ý gửi danh sách vai trò RACI được phép của từng nhân sự (không gửi quan hệ quản lý/phối hợp).</label>':''}<label class="checkline"><input type="checkbox" name="share_planning" required> Tôi đồng ý gửi mục tiêu, ID, mã và chức danh đội dự án đến OpenRouter; phát sinh chi phí lập kế hoạch.</label>
        <button class="btn primary" type="submit">Yêu cầu AI lập kế hoạch</button></form>`);
}
function objectivePlanDetail(t){
    const d=t.data,steps=d.steps||[];
    show('Kế hoạch mục tiêu AI',`<div class="stack">
        ${detail('Mục tiêu',d.goal||t.title)}
        ${detail('Trạng thái',d.stage==='objective_plan_approved'?'Đã duyệt kế hoạch; các tác vụ con chưa chắc hoàn tất':stateLabel[t.state]||t.state)}
        ${d.error?`<p class="error">${esc(d.error)}</p>`:''}
        ${steps.map(step=>`<section class="card stack"><h3>${esc(step.key+' · '+step.title)}</h3>
            ${detail('Chỉ dẫn',step.instructions)}${detail('Tiền đề',step.depends_on.join(', ')||'Không có')}
            ${detail('Mức quan trọng',step.critical?'Critical · cần V độc lập':'Thông thường')}
            ${Object.entries(step.raci).map(([k,v])=>detail(k,v.map(i=>find('agent',i)?.data.code||i).join(', ')||'—')).join('')}
            ${d.assignment?.steps?.[step.key]?`<section class="card stack"><strong>Căn cứ phân công</strong><small>Đối chiếu từ khóa hồ sơ (không phải điểm năng lực). ${d.assignment.load_known?"Tải dự án tại thời điểm lập kế hoạch, gồm tác vụ đã phân trong kế hoạch.":"Không đủ dữ liệu tải; chỉ xét chuyên môn."}</small>${["R","V"].filter(k=>d.assignment.steps[step.key][k]).map(k=>{const a=d.assignment.steps[step.key][k];return detail(k+" · "+(find("agent",a.selected)?.data.code||a.selected),(a.matched.join(", ")||"Chưa có từ khóa phù hợp; giữ đề xuất AI")+(d.assignment.load_known?" · "+a.open+" tác vụ mở / đã phân":"")+(a.changed?" · Đã tối ưu":" · Giữ đề xuất"));}).join("")}</section>`:""}
            ${step.criteria.map(c=>detail(c.field,c.op+' '+JSON.stringify(c.value??''))).join('')}
            ${d.children?.[step.key]?btn('Mở tác vụ con','task-detail','file','outline',d.children[step.key]):''}</section>`).join('')}
        ${t.state==='needs_review'&&d.approval_digest?`<form id="objective-plan-approve" class="stack" data-id="${attr(t.id)}" data-digest="${attr(d.approval_digest)}">
            <label class="checkline"><input type="checkbox" name="receive_handoffs"> Cho phép các tác vụ con nhận nội dung bàn giao đã được chủ sở hữu công bố từ tiền đề trực tiếp, gửi tới OpenRouter. Không tự gửi bằng chứng.</label>
            <label class="checkline"><input type="checkbox" name="receive_artifacts"> Cho phép nhận file văn bản Drive đã được duyệt từ tiền đề trực tiếp và gửi nội dung tới OpenRouter (tối đa 2 file, 16 KB/file).</label>
            <label class="checkline"><input type="checkbox" name="share_execution" required> Tôi đã kiểm tra kế hoạch này và đồng ý tạo các tác vụ theo đúng nội dung trên, gửi chỉ dẫn, phân vai R, tiêu chí và tiêu đề tiền đề tới OpenRouter khi chúng đủ điều kiện. Có chi phí AI; mọi tác vụ vẫn cần nghiệm thu.</label>
            <button type="submit" class="btn primary">Duyệt và kích hoạt kế hoạch</button></form>`:''}
        ${['queued','running','needs_review','failed','interrupted'].includes(t.state)?btn('Hủy kế hoạch','cancel-task','','outline',t.id):''}
        </div>`);
}
async function objectiveForm(knowledge=null){
    if(!cid){toast('Mở hội thoại trước khi lập tác vụ.');return;}
    const project=pid,conversation=cid;
    const bundles=(await api('code-bundles?project='+pid)).filter(n=>n.data.version>0&&n.data.version<30);
    if(project!==pid||conversation!==cid)return;
    const eligible=agents().filter(a=>!(prj()?.data.team||[]).length||prj().data.team.includes(a.id));
    const policy=prj()?.data.workforce_policy;
    const permitted=(a,r)=>!policy?.enabled||(policy.members?.[a.id]?.roles||[]).includes(r);
    const options=r=>eligible.filter(a=>permitted(a,r)).map(a=>`<option value="${a.id}">${esc(a.data.code+' · '+a.title)}</option>`).join('');
    if(knowledge&&(knowledge.project!==project||knowledge.enterprise!==eid||!eligible.some(a=>a.id===knowledge.agent&&permitted(a,'R'))))throw Error('Phạm vi kiến thức đã đổi.');
    show('Lập tác vụ có tiêu chí kiểm định',`<form id="objective-form" class="stack" data-conversation="${conversation}" data-knowledge="${attr(JSON.stringify(knowledge?.pins||[]))}">
        ${knowledge?`<section class="card"><h3>Kiến thức riêng được chọn</h3>${knowledge.notes.map(n=>detail(n.title+' · v'+n.pin.version,n.data.content)).join('')}<p class="muted">Chỉ gửi đến model của R. Bản kết quả có thể chứa nội dung này. Không dùng công cụ, nhận bàn giao hay chạy song song. Chủ sở hữu phải duyệt nếu chia sẻ tiếp.</p><label class="checkline"><input type="checkbox" name="share_knowledge" required> Đồng ý gửi đúng các phiên bản trên tới OpenRouter.</label></section>`:''}
        ${field('Tiêu đề','title')}
        <label class="field">R · Thực hiện<select name="R" multiple required>${knowledge?eligible.filter(a=>a.id===knowledge.agent).map(a=>`<option value="${a.id}" selected>${esc(a.data.code+' · '+a.title)}</option>`).join(''):options('R')}</select></label>
        <label class="field">A · Chịu trách nhiệm<select name="A" required>${options('A')}</select></label>
        <label class="field">V · Kiểm định<select name="V"><option value="">Không áp dụng</option>${options('V')}</select></label>
        <label class="field">C · Tham vấn<select name="C" multiple>${options('C')}</select></label>
        <label class="field">I · Nhận thông tin<select name="I" multiple>${options('I')}</select></label>
        <label class="field">S · Đề nghị ký duyệt<select name="S" multiple>${options('S')}</select></label>
        <label class="checkline"><input type="checkbox" name="critical"> Tác vụ quan trọng (bắt buộc V và chủ sở hữu nghiệm thu)</label>
        <label class="checkline"><input type="checkbox" name="require_signoff"> Yêu cầu chủ sở hữu nghiệm thu</label>
        <label class="field">Tác vụ phụ thuộc<select name="depends_on" multiple>${tasks().filter(t=>t.data.project===pid).map(t=>`<option value="${t.id}">${esc(t.title)}</option>`).join('')}</select></label>
        <label class="checkline"><input type="checkbox" name="auto_execute" ${knowledge?'checked required':''}> AI tự tạo bản kết quả khi tiền đề đã hoàn tất (chỉ một nhân sự R)</label>
        ${area('Chỉ dẫn thực thi AI','instructions','','Mô tả đầu ra cụ thể cần tạo')}
        <label class="checkline"><input type="checkbox" name="receive_handoffs" ${knowledge?'disabled':''}> Cho phép nhận nội dung bàn giao đã công bố của các tiền đề trực tiếp và gửi tới OpenRouter. Không tự gửi bằng chứng.</label>
        <label class="field">Gói mã cần AI sửa (chỉ chọn nếu sửa mã)<select name="code_target" ${knowledge?'disabled':''}><option value="">Không chọn</option>${bundles.map(n=>`<option value="${n.id}:${n.data.version}:${n.data.lifecycle_revision||0}">${esc(n.title)} · v${n.data.version}</option>`).join('')}</select></label>
        <label class="checkline"><input type="checkbox" name="share_code" ${knowledge?'disabled':''}> Đồng ý gửi toàn bộ nội dung phiên bản mã đã chọn (tối đa 16 KB) tới OpenRouter. Không chứa khóa API/mật khẩu; chỉ sửa nội dung tệp hiện có, không chọn công cụ tạo mới khác.</label>
        <label class="checkline"><input type="checkbox" name="allow_code_tool" ${knowledge?'disabled':''}> Cho phép R đề xuất gói mã Developer Studio (không chạy mã, không push GitHub; cần duyệt riêng).</label>
        <label class="checkline"><input type="checkbox" name="allow_office_tool" ${knowledge?'disabled':''}> Cho phép R đề xuất tạo Google Docs/Sheets/Slides (cần quyền Workspace của nhân sự và duyệt thao tác riêng).</label>
        <label class="checkline"><input type="checkbox" name="allow_drive_tool" ${knowledge?'disabled':''}> Cho phép R đề xuất tạo file Drive (R phải được cấp quyền tại hồ sơ Công cụ và ma trận dự án nếu bật). Mỗi thao tác ghi cần duyệt riêng.</label>
        <label class="checkline"><input type="checkbox" name="receive_artifacts" ${knowledge?'disabled':''}> Cho phép nhận file văn bản Drive đã duyệt từ tiền đề trực tiếp và gửi tới OpenRouter (tối đa 2 file, 16 KB/file).</label>
        <label class="checkline"><input type="checkbox" name="share_execution"> Tôi đồng ý gửi tiêu đề, chỉ dẫn, chức danh R, tiêu chí và tiêu đề tiền đề đến OpenRouter; phát sinh chi phí AI. Không gửi bằng chứng tiền đề, không ghi lên dịch vụ ngoài. Luôn cần nghiệm thu.</label>
        <label class="field">Kỹ năng kiểm định đã thử nghiệm<select name="skill_ref"><option value="">Nhập tiêu chí riêng</option>${localRecords('skill').filter(s=>s.state==='active'&&s.data.runtime).map(s=>`<option value="${s.id}:${s.data.version}:${attr(s.data.runtime.sha256)}">${esc(s.title)} · v${s.data.version}${s.data.share_ai?'':' · chỉ kiểm định cục bộ'}</option>`).join('')}</select></label>
        <small>Nếu chọn kỹ năng, tác vụ khóa đúng phiên bản và chỉ dùng tiêu chí của kỹ năng; phiên bản thay đổi sẽ chặn kiểm định. Tự thực thi AI/tác vụ quan trọng yêu cầu quyền chia sẻ AI của kỹ năng.</small>
        ${area('Tiêu chí JSON','criteria','','[{"field":"failures","op":"equals","value":0}]')}
        <small>Phép kiểm định gồm exists, equals, min và max.</small>
        <button class="btn primary" type="submit">Lưu tác vụ</button></form>`);
}
function objectiveVerification(id){
    show('Nộp bằng chứng kiểm định',`<form id="objective-verify" class="stack" data-id="${attr(id)}">
        ${field('Nguồn bằng chứng','source')}
        ${area('Bằng chứng JSON','evidence','','{"failures":0}')}
        <button class="btn primary" type="submit">Chạy tiêu chí kiểm định</button></form>`);
}
function readJson(text,label){
    try{return JSON.parse(text);}catch{throw Error(label+' phải là JSON hợp lệ.');}
}
function artifactPreview(content){
    const doc=new DOMParser().parseFromString(content,'text/html');
    doc.querySelectorAll('script,meta,base,link,iframe,frame,object,embed,form,foreignObject,animate,set,animateTransform,animateMotion').forEach(node=>node.remove());
    doc.querySelectorAll('*').forEach(node=>{
        for(const attribute of [...node.attributes]){
            const name=attribute.name.toLowerCase();
            const value=attribute.value.trim();
            if(name.startsWith('on')||['action','formaction','ping','srcset'].includes(name)||
                (['href','xlink:href','src'].includes(name)&&!value.startsWith('#')&&!/^data:image\/(?:png|jpeg|gif|webp);base64,/i.test(value))){
                node.removeAttributeNode(attribute);
            }
        }
    });
    const csp="default-src 'none'; style-src 'unsafe-inline'; img-src data:; form-action 'none'; base-uri 'none'";
    return '<meta http-equiv="Content-Security-Policy" content="'+csp+'">'+doc.head.innerHTML+doc.body.innerHTML;
}
let setupCatalogSelection=null;
async function openSetupCatalog(id=''){
    if(!wizard||wizard.step!==2)throw Error('Mở bước Tổ chức trước.');
    const result=await api('setup-role-catalog'+(id?'?'+new URLSearchParams({industry:id}):''));
    if(!wizard||wizard.step!==2)return;
    if(!id){
        setupCatalogSelection=null;
        show('Mẫu chức danh theo ngành',`<div class="stack"><small>Mẫu gợi ý cục bộ v${esc(result.version)}. Không gọi AI, không xác nhận đây là cơ cấu tổ chức thực tế và không tự kích hoạt doanh nghiệp.</small>
        ${result.industries.map(t=>`<article class="card"><h3>${esc(t.label)}</h3><small>${t.roles} chức danh · ${t.projects} dự án đề xuất</small>${btn('Xem mẫu','setup-catalog-preview','file','outline',t.id)}</article>`).join('')}
        ${btn('Quay lại thiết lập','setup-catalog-back','','outline')}</div>`);
        return;
    }
    setupCatalogSelection=result;
    const t=result.template;
    show('Mẫu '+t.label,`<div class="stack"><small>Đây là giả định khởi điểm, chưa được nghiệm thu theo doanh nghiệp thực tế. Mọi chức danh và dự án đều có thể chỉnh sửa trước khi duyệt.</small>
    <h3>Giả định cần xác minh</h3>${t.assumptions.map(a=>`<p class="muted">${esc(a)}</p>`).join('')}
    <h3>Nhân sự AI đề xuất</h3>${t.roles.map(r=>`<article class="card"><strong>${esc(r.role)}</strong><small>${esc(r.group)} · ${esc(r.department)}${r.exercise_track?' · '+esc(r.exercise_cases)+' bài thử mô phỏng':''}</small><p>${esc(r.summary)}</p></article>`).join('')}
    <h3>Dự án đề xuất</h3>${t.projects.map(p=>`<article class="card"><strong>${esc(p.name)}</strong><p>${esc(p.description)}</p><small>${p.team_roles.map(esc).join(' · ')}</small></article>`).join('')}
    <div class="row wraprow">${btn('Chọn mẫu khác','setup-catalog-open','','outline')}${btn('Dùng mẫu này','setup-catalog-apply','check','primary',result.id)}</div></div>`);
}
function applySetupCatalog(id){
    const s=setupCatalogSelection;
    if(!s||s.id!==id||!wizard||wizard.step!==2)throw Error('Chọn lại mẫu.');
    if((wizard.roles.length||wizard.projects.length)&&!confirm('Thay đề xuất chức danh và dự án hiện tại bằng mẫu đã chọn?'))return;
    const t=s.template;
    wizard.roles=t.roles.map(r=>({...r}));wizard.projects=t.projects.map(p=>({...p,on:true}));
    wizard.template={id:s.id,version:s.version,label:t.label};
    if(!wizard.industry)wizard.industry=t.label;
    const assumptions=new Set(String(wizard.assumptions||'').split('\n').filter(Boolean));
    t.assumptions.forEach(a=>assumptions.add('Mẫu '+t.label+': '+a));
    wizard.assumptions=Array.from(assumptions).join('\n');
    setupCatalogSelection=null;
    setupRender();
}
async function openRecordHistory(id,before=0){
    const kinds=['decision','requirement','skill','memory','automation'];
    const node=kinds.map(k=>find(k,id)).find(Boolean);
    if(!node)throw Error('Không tìm thấy bản ghi.');
    const enterprise=node.kind==='memory'&&node.parent===eid?eid:0,project=enterprise?0:pid;
    if(node.parent!==(enterprise||project))throw Error('Phạm vi bản ghi đã thay đổi.');
    const result=await api('record-history/'+id+'?'+new URLSearchParams({project,enterprise,before}));
    if((enterprise&&eid!==enterprise)||(project&&pid!==project))return;
    const current=result.current;
    const details=v=>`<small>v${v.version} · ${v.state==='active'?'Đang hiệu lực':'Lưu trữ'} · ${v.shared?'Đã cho phép AI':'Không chia sẻ AI'}${v.locked?' · Đã khóa':''}</small><p class="record-snippet">${esc(v.content)}</p>${v.source?'<small>Nguồn: '+esc(v.source)+'</small>':''}`;
    show('Lịch sử phiên bản',`<div class="stack">
        <small>Khôi phục nội dung cũ thành phiên bản mới, giữ lịch sử và trạng thái hiện tại. Không tự bật chia sẻ AI, không phục hồi runtime chưa kiểm thử.</small>
        <article class="card"><h3>Hiện tại · ${esc(current.title)}</h3>${details(current)}${result.can_restore?btn('Bản sao Google Drive','knowledge-snapshots','history','outline',id):''}</article>
        ${result.versions.map(v=>`<article class="card"><h3>${esc(v.title)}</h3>${details(v)}
        ${result.can_restore?`<form class="stack" data-form="record-restore" data-id="${id}" data-project="${project}" data-enterprise="${enterprise}" data-base="${current.version}" data-head="${attr(current.digest)}" data-source="${v.id}" data-digest="${attr(v.digest)}">
        <label class="field">Lý do khôi phục<input name="reason" required maxlength="400"></label>
        ${current.locked||v.locked?'<label class="checkline"><input name="approve_locked" type="checkbox" required> Tôi phê duyệt thay đổi yêu cầu đã khóa</label>':''}
        <label class="checkline"><input name="confirm" type="checkbox" required> Xác nhận khôi phục nội dung</label>
        <button class="btn outline" type="submit">Khôi phục v${v.version}</button></form>`:''}</article>`).join('')||'<p>Chưa có phiên bản trước.</p>'}
        ${result.can_restore?'':'<small>Lịch tự động hóa chỉ được xem lịch sử; sửa lịch bằng chức năng riêng.</small>'}
        ${result.next?btn('Trang tiếp','record-history-next','history','outline',id+':'+result.next):''}
    </div>`);
}
let knowledgeSnapshotView=null;
async function openKnowledgeSnapshots(id,before=0){
    const node=['decision','requirement','skill','memory'].map(k=>find(k,id)).find(Boolean);
    if(!node)throw Error('Không tìm thấy hồ sơ.');
    const enterprise=node.kind==='memory'&&node.parent===eid?eid:0,project=enterprise?0:pid;
    if(node.parent!==(enterprise||project))throw Error('Phạm vi đã đổi.');
    const pending=modal,args={project,enterprise};
    const r=await api('knowledge-snapshots/'+id+'?'+new URLSearchParams({...args,before}));
    if(modal!==pending||(project&&pid!==project)||(enterprise&&eid!==enterprise))return;
    const v=knowledgeSnapshotView={id,args,r};
    show('Bản sao kiến thức trên Drive',`<div class="stack"><h3>${esc(r.current.title)} · v${r.current.version}</h3>
        <small>Lưu nội dung, nguồn và phiên bản dưới dạng JSON bất biến. Không xóa hồ sơ cục bộ, không lưu runtime hay quyền chia sẻ AI.</small>
        <article class="card"><h3>Đồng bộ tự động</h3><small>${r.auto_sync.enabled?(r.auto_sync.connection_valid?'Đã bật · Phiên bản kế tiếp: '+r.auto_sync.next_version+' · '+({waiting:'Đang chờ',retry:'Cần thử lại',verified:'Đã kiểm chứng'}[r.auto_sync.last_status]||''):'Đã dừng do kết nối Drive thay đổi'):'Chưa bật'}</small>
        <form id="knowledge-snapshot-policy" class="stack"><label class="checkline"><input name="enabled" type="checkbox" ${r.auto_sync.enabled&&r.auto_sync.connection_valid?'checked':''}> Tự động lưu phiên bản hiện tại và mọi phiên bản tiếp theo của hồ sơ này lên Drive khi đang hoạt động</label>
        <small>Tắt quyền sẽ ngừng gửi dữ liệu mới; không xóa bản sao đã có. Kết nối Drive thay đổi cần xác nhận lại. Không thay đổi quyền chia sẻ AI.</small>
        <label class="checkline"><input name="confirm" type="checkbox" required> Xác nhận thay đổi quyền tự động</label><button type="submit" class="btn outline">Lưu quyền đồng bộ</button></form></article>
        <form id="knowledge-snapshot-save" class="stack"><label class="checkline"><input name="confirm" type="checkbox" required> Đồng ý lưu nội dung hiện tại vào Google Drive đã kết nối</label><button type="submit" class="btn primary">Lưu và kiểm chứng bản sao</button></form>
        ${r.items.map(n=>`<article class="card"><strong>v${n.data.version} · ${n.state==='active'?'Đã kiểm chứng':'Chờ đối soát'}</strong><small style="overflow-wrap:anywhere">SHA-256: ${esc(n.data.sha256)}</small>${n.state==='active'?btn('Đọc bản sao và khôi phục','knowledge-snapshot-read','history','outline',n.id):'<small>Lưu lại cùng phiên bản để đối soát nếu lần trước bị gián đoạn.</small>'}</article>`).join('')||'<p>Chưa có bản sao.</p>'}
        ${r.next?btn('Trang tiếp','knowledge-snapshots','history','outline',id+':'+r.next):''}${btn('Về lịch sử','record-history','history','outline',id)}</div>`);
}
function knowledgeSnapshotCurrent(v){return v&&(!v.args.project||v.args.project===pid)&&(!v.args.enterprise||v.args.enterprise===eid);}
async function openKnowledgeSnapshot(id){
    const v=knowledgeSnapshotView;if(!knowledgeSnapshotCurrent(v))throw Error('Phạm vi đã đổi.');
    const n=v.r.items.find(n=>n.id===id&&n.state==='active');if(!n)throw Error('Bản sao không khả dụng.');
    const pending=modal;
    const r=await api('knowledge-snapshots/'+v.id,'POST',{...v.args,action:'read',snapshot:id,sha256:n.data.sha256});
    if(modal!==pending||!knowledgeSnapshotCurrent(v))return;
    v.selected=r;
    show('Bản sao Drive đã kiểm chứng',`<div class="stack"><h3>${esc(r.record.title)} · v${r.record.version}</h3><pre class="artifact-pre">${esc(r.record.content)}</pre>
        <small>SHA-256: ${esc(r.sha256)} · Khôi phục thành phiên bản mới, không tự bật quyền chia sẻ AI.</small>
        <form id="knowledge-snapshot-restore" class="stack"><label class="field">Lý do<input name="reason" maxlength="400" required></label>
        ${v.r.current.locked||r.record.locked?'<label class="checkline"><input name="approve_locked" type="checkbox" required> Phê duyệt thay đổi yêu cầu đã khóa</label>':''}
        <label class="checkline"><input name="confirm" type="checkbox" required> Xác nhận khôi phục nội dung</label><button class="btn primary" type="submit">Khôi phục phiên bản mới</button></form>
        ${btn('Về bản sao Drive','knowledge-snapshots','history','outline',v.id)}</div>`);
}
async function openTaskLifecycle(scope='project',state='active',before=0){
    const project=scope==='global'?0:pid;
    if(scope==='project'&&!project){scope='global';}
    const selected=pid;
    const result=await api('task-lifecycle?'+new URLSearchParams({project,state,before}));
    if(pid!==selected)return;
    show('Kho tác vụ',`<div class="stack">
        <p class="muted">Lưu trữ chỉ ẩn khỏi danh sách công việc. Không xóa hội thoại, kết quả, bằng chứng, lịch sử model hay quyền bàn giao đã cấp. Tác vụ chưa kết thúc hoặc cần đối soát không được lưu trữ.</p>
        <div class="row wraprow">${pid?btn('Dự án','task-lifecycle-open','',scope==='project'?'primary':'outline','project:'+state+':0'):''}${btn('Toàn hệ thống','task-lifecycle-open','',scope==='global'?'primary':'outline','global:'+state+':0')}</div>
        <div class="row wraprow">${['active','archived'].map(k=>btn(k==='active'?'Chưa lưu trữ':'Đã lưu trữ','task-lifecycle-open','',state===k?'primary':'outline',scope+':'+k+':0')).join('')}</div>
        ${result.items.map(t=>`<article class="card stack"><strong>${esc(t.title)}</strong><small>#${t.id} · ${esc(t.type)} · ${esc(stateLabel[t.state]||t.state)} · ${esc(t.updated)}</small>
            ${btn('Chi tiết','task-lifecycle-detail','file','outline',t.id)}
            ${t.archived||t.can_archive?`<form class="stack" data-form="task-lifecycle-transition" data-project="${project}" data-id="${t.id}" data-digest="${attr(t.digest)}" data-state="${state}" data-scope="${scope}" data-before="${before}">
            <label class="field">Lý do<input name="reason" required maxlength="400"></label>
            <label class="checkline"><input name="confirm" type="checkbox" required> Xác nhận ${t.archived?'khôi phục hiển thị':'lưu trữ tác vụ'}</label>
            <button class="btn outline" type="submit">${t.archived?'Khôi phục hiển thị':'Lưu trữ'}</button></form>`:'<small>Chưa đủ điều kiện lưu trữ.</small>'}
            ${t.can_close?`<form class="stack" data-form="meeting-history-close" data-project="${project}" data-id="${t.id}" data-digest="${attr(t.digest)}" data-state="${state}" data-scope="${scope}" data-before="${before}"><small>Ghi nhận gián đoạn, giữ nguyên bằng chứng và chi phí chưa xác nhận; không chạy lại AI.</small><label class="field">Lý do<input name="reason" required maxlength="400"></label><label class="checkline"><input name="confirm" type="checkbox" required> Xác nhận đóng tác vụ</label><button class="btn outline" type="submit">Xác nhận gián đoạn</button></form>`:''}</article>`).join('')||'<p>Không có tác vụ trong danh sách này.</p>'}
        <div class="row wraprow">${before?btn('Trang đầu','task-lifecycle-open','history','outline',scope+':'+state+':0'):''}${result.next?btn('Trang tiếp','task-lifecycle-open','chevron','outline',scope+':'+state+':'+result.next):''}</div>
    </div>`);
}
async function openResourceLifecycle(kind='artifact',state='active',before=0){
    const project=pid;
    if(!project)return;
    const labels={artifact:'Sản phẩm',file:'Tệp Drive',brand_asset:'Thương hiệu',code_bundle:'Gói mã nguồn',github_snapshot:'Snapshot GitHub',github_build:'Build GitHub',source_candidate:'Ứng viên mã',model_trial:'Thử nghiệm AI',model_route:'Chính sách model',performance_plan:'Kế hoạch tối ưu',customer_simulation:'Mô phỏng khách hàng'};
    if(!labels[kind]||!['active','archived'].includes(state))throw Error('Phạm vi không hợp lệ.');
    const result=await api('resource-lifecycle?'+new URLSearchParams({project,kind,state,before}));
    if(pid!==project)return;
    const target=state==='active'?'archived':'active';
    const history=['github_snapshot','github_build','source_candidate','model_trial','model_route','performance_plan','customer_simulation'].includes(kind);
    show('Quản lý lưu trữ',`<div class="stack">
        <small>${history?'Chỉ lưu trữ hiển thị: giữ nguyên trạng thái, lịch sử và quyền tham chiếu bằng chứng. Không xóa GitHub, không chạy lại workflow, thử nghiệm hoặc tác vụ. Build có lần chạy mới sẽ tự hiện. Chính sách model đang áp dụng không được lưu trữ; khôi phục chính sách đã ngừng không bật lại điều phối.':'Chỉ đổi trạng thái trong ProjifyLab, không xóa file hoặc phiên bản trên Drive. Khi lưu trữ, tài nguyên không được dùng cho tác vụ mới. Khôi phục có thể cho phép các tham chiếu đã được cấp quyền trước đó hoạt động lại; nội dung Drive vẫn cần xác minh khi sử dụng. Riêng gói mã nguồn yêu cầu mở lại và cấp quyền chỉnh sửa mới sau khôi phục.'}</small>
        <div class="row wraprow">${Object.entries(labels).map(([k,label])=>btn(label,'resource-open','',kind===k?'primary':'outline',k+':'+state+':0')).join('')}</div>
        <div class="row wraprow">${['active','archived'].map(k=>btn(k==='active'?'Đang hoạt động':'Đã lưu trữ','resource-open','',state===k?'primary':'outline',kind+':'+k+':0')).join('')}</div>
        ${result.items.map(item=>`<article class="card"><strong>${esc(item.title)}</strong><small>#${item.id} · ${esc(item.category)} ${item.version?' · v'+item.version:''} · ${esc(item.office_status||item.execution_state||'')}</small>
        ${kind==='model_route'?btn('Quan sát an toàn','observation-history','history','outline',item.id+':0'):''}${state==='active'&&item.can_archive===false?'<small>Chưa hoàn tất hoặc cần đối soát.</small>':`<form class="stack" data-form="resource-transition" data-project="${project}" data-id="${item.id}" data-kind="${kind}" data-state="${state}" data-before="${before}" data-digest="${attr(item.digest)}">
            <label class="field">Lý do<input name="reason" required maxlength="400"></label>
            <label class="checkline"><input name="confirm" type="checkbox" required> Tôi xác nhận ${target==='active'?'khôi phục':'lưu trữ'} mục này</label>
            <button class="btn outline" type="submit">${target==='active'?'Khôi phục':'Lưu trữ'}</button>
        </form>`}
        ${state==='active'&&item.can_close?`<form class="stack" data-form="history-close" data-project="${project}" data-id="${item.id}" data-kind="${kind}" data-state="${state}" data-before="${before}" data-digest="${attr(item.digest)}"><small>${item.execution_state==='awaiting_advocate'?'Đóng mô phỏng mà không gửi phản biện.':'Xác nhận gián đoạn; không xác nhận chi phí hoặc tự gửi lại AI.'}</small><label class="field">Lý do<input name="reason" required maxlength="400"></label><label class="checkline"><input name="confirm" type="checkbox" required> Tôi xác nhận đóng workflow</label><button class="btn outline" type="submit">Đóng workflow</button></form>`:''}</article>`).join('')||'<p>Không có mục trong trang này.</p>'}
        <div class="row wraprow">${before?btn('Trang đầu','resource-open','history','outline',kind+':'+state+':0'):''}${result.next?btn('Trang tiếp','resource-open','chevron','outline',kind+':'+state+':'+result.next):''}</div>
    </div>`);
}
async function openBrandCatalog(){
    const project=pid;
    if(!project)return;
    const result=await api('brand-catalog?'+new URLSearchParams({project}));
    if(pid!==project)return;
    const images=files().filter(x=>x.parent===project&&x.state==='active'&&x.data.category==='brand'&&x.data.sha256);
    const options='<option value="">Chọn ảnh gốc</option>'+images.map(x=>`<option value="${x.id}">${esc(x.title)}</option>`).join('');
    const form=(item=null)=>`<form data-form="brand-catalog-form" data-project="${project}" class="stack">
        <input type="hidden" name="id" value="${item?.id||0}"><input type="hidden" name="version" value="${item?.data.version||0}"><input type="hidden" name="base_lifecycle" value="${item?.data.lifecycle_revision||0}">
        ${item?'':field('Tên mục thương hiệu','title','')}
        <label class="field">Ảnh Drive đã tải lên<select name="file">${options}</select></label>
        ${item?`<label class="field">Hoặc khôi phục phiên bản<select name="restore"><option value="0">Không khôi phục</option>${item.data.versions.map(v=>`<option value="${v.version}">v${v.version} · ảnh #${v.file}</option>`).join('')}</select></label>`:''}
        ${field('Lý do','reason','')}
        <label><input type="checkbox" name="confirm" required> Xác nhận tạo phiên bản mới sau khi đối soát tệp gốc</label>
        <button type="submit" class="btn primary">${item?'Tạo phiên bản':'Tạo mục'}</button>
    </form>`;
    show('Thư viện thương hiệu',`<div class="stack"><small>Phiên bản chỉ giữ tham chiếu và checksum. Không thay đổi hoặc xóa ảnh gốc trên Drive. Danh sách tải lên hiển thị các ảnh gần đây; mỗi mục tối đa 20 phiên bản.</small>
        <article class="card"><h3>Mục mới</h3>${form()}</article>
        ${result.items.map(item=>`<article class="card"><h3>${esc(item.title)} · v${item.data.version}</h3>
        ${item.data.versions.slice().reverse().map(v=>`<div class="card"><strong>v${v.version} · ảnh #${v.file}</strong><small>${esc(v.reason)} · ${v.width} × ${v.height}</small><small style="overflow-wrap:anywhere">SHA-256: ${esc(v.sha256)}${v.restored_from?' · Khôi phục v'+v.restored_from:''}</small>${btn('Xem ảnh phiên bản','brand-version-read','image','outline',item.id+':'+v.version)}</div>`).join('')}
        ${form(item)}</article>`).join('')}</div>`);
}
async function openBrandVersion(id,version){
    const project=pid, opened=modal;
    if(!project||!Number.isSafeInteger(id)||id<1||!Number.isSafeInteger(version)||version<1)return;
    const image=await api('brand-catalog/'+id+'/version/'+version+'?'+new URLSearchParams({project}));
    if(pid!==project||modal!==opened)return;
    const ext=({'image/png':'png','image/jpeg':'jpg','image/webp':'webp'})[image.mime];
    if(!ext||image.catalog!==id||image.version!==version||typeof image.base64!=='string'||image.base64.length>1400000||
        !/^[A-Za-z0-9+/]+={0,2}$/.test(image.base64)||!/^([a-f0-9]{64})$/.test(image.sha256))throw Error('Dữ liệu ảnh phiên bản không hợp lệ.');
    const uri='data:'+image.mime+';base64,'+image.base64;
    show('Ảnh thương hiệu · v'+version,`<div class="stack">
        <p><strong>${esc(image.catalog_title)}</strong> · Ảnh #${image.file}</p>
        <small>Đã đối chiếu byte Drive với SHA-256 của phiên bản. Chỉ đọc, không thay đổi ảnh gốc.</small>
        <img src="${attr(uri)}" alt="${attr(image.catalog_title)}" style="display:block;max-width:100%;max-height:360px;width:auto;height:auto;object-fit:contain">
        ${detail('Kích thước',image.width+' × '+image.height)}
        <small style="overflow-wrap:anywhere">SHA-256: ${esc(image.sha256)}</small>
        <p>${esc(image.reason||'')}</p>
        <a class="btn outline" href="${attr(uri)}" download="brand-${id}-v${version}.${ext}">Tải ảnh gốc</a>
        ${btn('Về thư viện thương hiệu','brand-catalog','history','outline')}
    </div>`);
}
async function openKnowledgeConflicts(){
    const project=pid;
    if(!project)return;
    const result=await api('knowledge-conflicts?'+new URLSearchParams({project}));
    if(pid!==project)return;
    show('Rà soát mâu thuẫn',`<div class="stack"><small>Rà soát hồ sơ đang hoạt động theo tiêu đề và các dòng khai báo cùng trường (Tên trường: Giá trị hoặc Tên trường = Giá trị). Giá trị khác nhau là tín hiệu cần kiểm tra bối cảnh, không phải kết luận mâu thuẫn ngữ nghĩa. Không gửi AI hoặc tự sửa hồ sơ.</small>
        ${btn('Đối chiếu ngữ nghĩa bằng AI','knowledge-compare','search','outline')}<p>Đã rà soát ${result.scanned} bản ghi có nội dung. ${result.complete?'Trong giới hạn nguồn đã chọn.':'Có nguồn vượt giới hạn hoặc chưa đọc được.'}</p>
        ${result.groups.map(g=>`<article class="card"><h3>${esc(g.title)}</h3>${g.records.map(r=>`<div class="card"><strong>${esc(r.kind)} #${r.id} · v${r.version}</strong><small>${esc(r.scope)}${r.locked?' · Đã khóa':''}</small><p>${esc(r.excerpt)}</p></div>`).join('')}</article>`).join('')||'<p>Không phát hiện tín hiệu theo tiêu đề.</p>'}
        <h3>Đối chiếu trường dữ liệu</h3>
        ${(result.field_groups||[]).map(g=>`<article class="card"><h3>${esc(g.field)}</h3>${g.records.map(r=>`<div class="card"><strong>${esc(r.title)} · ${esc(r.kind)} #${r.id} · v${r.version}</strong><small>${esc(r.scope)} · Dòng ${r.line}${r.locked?' · Đã khóa':''}</small><p style="overflow-wrap:anywhere">${esc(r.excerpt)}</p></div>`).join('')}</article>`).join('')||'<p>Không phát hiện trường có giá trị khác nhau giữa các hồ sơ.</p>'}</div>`);
}
let knowledgeCompare=null;
function openKnowledgeCompare(){
    if(!pid)return;
    const sources=['decision','requirement','skill','memory','memory-enterprise'].flatMap(k=>localRecords(k))
        .filter(n=>n.state==='active'&&n.data.share_ai&&n.data.content?.trim());
    const options=sources.map(n=>`<option value="${n.id}">${esc(n.title)} · ${esc(recNames[n.kind])} · ${n.parent===eid?'Doanh nghiệp':'Dự án'} · v${n.data.version}</option>`).join('');
    knowledgeCompare={project:pid,enterprise:eid};
    show('Đối chiếu ngữ nghĩa',`<form id="knowledge-compare-preview" class="stack"><small>Chọn hai hồ sơ đã cho phép chia sẻ AI. Xem trước tối đa 2.400 ký tự từ mỗi nguồn, không tự sửa dữ liệu.</small>
        ${[1,2].map(i=>`<label class="field">Nguồn ${i}<select name="source_${i}" required><option value="">Chọn hồ sơ</option>${options}</select></label><label class="field">Vị trí bắt đầu (ký tự)<input name="offset_${i}" type="number" min="0" step="1" value="0" required></label>`).join('')}
        <button type="submit" class="btn primary">Xem trước đoạn trích</button></form>`);
}
function knowledgeComparePreview(v){
    show('Xác nhận nguồn đối chiếu',`<form id="knowledge-compare-run" class="stack">
        ${v.preview.sources.map((n,i)=>`<article class="card"><h3>Nguồn ${i+1} · ${esc(n.title)}</h3><small>${esc(n.scope)} · v${n.version} · từ ký tự ${n.offset+1} / ${n.characters}${n.locked?' · Đã khóa':''}</small><pre class="artifact-pre">${esc(n.content)}</pre></article>`).join('')}
        <label class="checkline"><input type="checkbox" name="confirm_share" required> Đồng ý gửi đúng hai đoạn trích trên tới OpenRouter.</label>
        <button type="submit" class="btn primary">Phân tích mâu thuẫn tiềm năng</button>${btn('Chọn lại nguồn','knowledge-compare','search','outline')}</form>`);
}
function brandImageControls(visible){
    const images=files().filter(file=>file.parent===pid&&file.state==='active'&&file.data.category==='brand');
    if(!images.length)return '';
    return `<div class="stack" id="svg-brand-control" ${visible?'':'hidden'}>
        <label class="field">Ảnh thương hiệu<select id="svg-brand-image">${images.map(file=>`<option value="${file.id}">${esc(file.title)}</option>`).join('')}</select></label>
        ${btn('Chèn ảnh thương hiệu','svg-brand-insert','image','outline')}
    </div>`;
}
function renderArtifactPreview(form){
    const container=form.querySelector('#artifact-preview');
    const {format,content}=form.elements;
    container.replaceChildren();
    if(['html','svg'].includes(format.value)){
        const frame=document.createElement('iframe');
        frame.className='artifact-frame';
        frame.setAttribute('sandbox','');
        frame.title='Bản xem trước sản phẩm';
        frame.srcdoc=artifactPreview(content.value);
        const size=form.querySelector('#artifact-preview-size')?.value||'auto';
        if(size!=='auto'){frame.style.width=size+'px';frame.style.minWidth=size+'px';}
        container.append(frame);
    }else{
        const preview=document.createElement('pre');
        preview.className='artifact-pre';
        preview.textContent=content.value;
        container.append(preview);
    }
}
// Bounded, form-local history of visual edits only. Never written to Drive or localStorage.
const svgDraftHistory=new WeakMap();
function svgHistory(form){
    if(!svgDraftHistory.has(form))svgDraftHistory.set(form,{undo:[],redo:[]});
    return svgDraftHistory.get(form);
}
function pushSvgSnapshot(stack,value){
    stack.push(value);
    while(stack.length>8||stack.reduce((sum,x)=>sum+x.length,0)>2*1024*1024)stack.shift();
}
function svgSetSource(form,value){
    const field=form.elements.content;
    if(field.value===value)return;
    const h=svgHistory(form);
    pushSvgSnapshot(h.undo,field.value);h.redo=[];field.value=value;
}
function svgHistoryStep(form,direction){
    const h=svgHistory(form),from=h[direction],to=h[direction==='undo'?'redo':'undo'];
    if(!from.length)return;
    pushSvgSnapshot(to,form.elements.content.value);
    form.elements.content.value=from.pop();
    renderSvgLayers(form);renderArtifactPreview(form);
}
function renderSvgLayers(form){
    const svg=window.PLA_SVG_LAYERS;
    const {layers}=svg.read(form.elements.content.value);
    const h=svgHistory(form);
    const panel=form.querySelector('#svg-layer-panel');
    panel.hidden=false;
    const controls=layers.map((layer,index)=>`<div class="card svg-layer" data-layer-row="${index}">
        <label class="field">Tên lớp <small>${esc(layer.localName)}</small><input maxlength="120" data-svg-name="${index}" value="${attr(svg.name(layer))}"></label>
        <div class="row wraprow">
            ${btn('Thuộc tính','svg-properties','','small',index)}${btn(svg.hidden(layer)?'Hiện lớp':'Ẩn lớp','svg-toggle','','small',index)}
            <button class="btn small" type="button" data-act="svg-front" data-id="${index}" ${index===layers.length-1?'disabled':''}>Đưa lên trên</button>
            <button class="btn small" type="button" data-act="svg-back" data-id="${index}" ${index===0?'disabled':''}>Đưa xuống dưới</button>
        </div></div>`).reverse().join('');
    panel.innerHTML='<h3>Lớp SVG</h3><div class="row wraprow">'+btn('Thêm chữ nhật','svg-add','','small','rect')+btn('Thêm hình tròn','svg-add','','small','circle')+btn('Thêm văn bản','svg-add','','small','text')+'</div><div class="row wraprow"><button class="btn small" type="button" data-act="svg-undo" '+(h.undo.length?'':'disabled')+'>Hoàn tác</button><button class="btn small" type="button" data-act="svg-redo" '+(h.redo.length?'':'disabled')+'>Làm lại</button></div><div id="svg-properties" hidden></div>'+(controls||'<p>SVG chưa có đối tượng đồ họa ở cấp ngoài cùng.</p>');
}
function showSvgProperties(form,index){
    const svg=window.PLA_SVG_LAYERS,{layers}=svg.read(form.elements.content.value);
    const layer=layers[index],panel=form.querySelector('#svg-properties');
    if(!layer||!panel)return;
    panel.hidden=false;panel.className='svg-properties stack';
    panel.innerHTML='<h3>'+esc(svg.name(layer))+'</h3><small>Chỉnh từng thuộc tính bằng đơn vị SVG. Không thay đổi dữ liệu ảnh gốc; các hiệu ứng và transform hiện có được giữ.</small><div class="svg-tools">'+svg.properties(layer).map(f=>`<label class="field">${esc(f.key)}<input type="text" ${f.type==='number'?'inputmode="decimal"':''} data-svg-property="${attr(f.key)}" value="${attr(f.value)}" autocomplete="off"></label>`).join('')+'</div>'+btn('Áp dụng thuộc tính','svg-apply-properties','check','primary',index);
}
function updateSvgLayer(form,index,action,value){
    const svg=window.PLA_SVG_LAYERS;
    if(form.elements.format.value!=='svg')return;
    const {document:source,layers}=svg.read(form.elements.content.value);
    const layer=layers[index];
    if(!layer)return;
    if(action==='svg-toggle')svg.toggle(layer);
    if(action==='svg-name')svg.rename(layer,value);
    if(action==='svg-front')svg.move(source,layer,layers[index+1]);
    if(action==='svg-back')svg.move(source,layer,layers[index-1]);
    svgSetSource(form,svg.serialize(source));
    // Keep an entered label and the button focus while changing one layer.
    if(action==='svg-name'){form.querySelector('[data-act="svg-undo"]').disabled=!svgHistory(form).undo.length;form.querySelector('[data-act="svg-redo"]').disabled=true;return;}
    renderSvgLayers(form);
    renderArtifactPreview(form);
    const target=action==='svg-front'?index+1:action==='svg-back'?index-1:index;
    const row=form.querySelector(`[data-layer-row="${target}"]`);
    const control=row?.querySelector(`[data-act="${action}"]:not(:disabled)`)||row?.querySelector('[data-svg-name]');
    control?.focus({preventScroll:true});
}
function refreshSvgControls(form){
    const panel=form.querySelector('#svg-layer-panel');
    panel.hidden=true;
    const hidden=form.elements.format.value!=='svg';
    form.querySelector('#svg-layer-control').hidden=hidden;
    const brand=form.querySelector('#svg-brand-control');
    if(brand)brand.hidden=hidden;
}
function downloadArtifact(content,format,title){
    const address=URL.createObjectURL(new Blob([content],{type:'application/octet-stream'}));
    const anchor=document.createElement('a');
    anchor.href=address;
    anchor.download=title.replace(/[^\p{L}\p{N}_ -]/gu,'_')+'.'+format;
    anchor.click();
    setTimeout(()=>URL.revokeObjectURL(address),5000);
}

let evolutionView=null,evolutionScan=null;

const healthNumber=n=>Number(n||0).toLocaleString('vi-VN');
const healthLatency=m=>m.avg_latency_ms===null?'Chưa có':healthNumber(m.avg_latency_ms)+' ms ('+m.latency_calls+' lượt)';
const healthSignals={policy_suspended:'Chính sách điều phối đã được bảo vệ tự động — kiểm tra lịch sử và đề xuất cải tiến',repeated_task_failure:'Nhiều tác vụ kết thúc thất bại/gián đoạn — kiểm tra nguyên nhân và quy trình',quality_checks_failed:'Nhiều Quality Gate chưa đạt — xem lại tiêu chí và bằng chứng',uncertain_execution:'Có tác vụ chưa xác nhận kết quả — cần đối soát trước khi tiếp tục',telemetry_incomplete:'Dữ liệu thống kê chưa đầy đủ — không suy diễn chi phí hoặc hiệu suất'};
async function openSystemHealth(days=30){
    const project=pid,enterprise=eid;
    if(!project||!enterprise){toast('Chọn dự án trước khi xem sức khỏe vận hành.');return;}
    const r=await api('system-health?'+new URLSearchParams({project,enterprise,days}));
    if(project!==pid||enterprise!==eid)return;
    const u=r.usage,q=r.quality,s=r.sample;
    show('Sức khỏe vận hành · '+(prj()?.title||'Dự án'),`<div class="stack">
    <form id="system-health-form" class="stack"><label class="field">Khoảng quan sát<select name="days">${[7,30,90].map(n=>`<option value="${n}" ${n===r.days?'selected':''}>${n} ngày</option>`).join('')}</select></label><button type="submit" class="btn primary">Cập nhật thống kê</button></form>
    <small>Quan sát lúc ${esc(new Date(r.as_of).toLocaleString('vi-VN'))}. Phạm vi: các tác vụ cập nhật trong kỳ và log có thời điểm thuộc kỳ. Chỉ metadata đã ghi nhận, không phải đánh giá năng lực.</small>
    <section class="card"><h3>Tác vụ · ${healthNumber(s.tasks)}</h3>${Object.entries(r.states).map(([k,n])=>detail(stateLabel[k]||k,healthNumber(n))).join('')||'<small>Chưa có tác vụ trong kỳ.</small>'}</section>
    <section class="card"><h3>Quality Gate</h3>${detail('Tác vụ mục tiêu',healthNumber(q.objective_tasks))}${detail('Tiêu chí đạt',healthNumber(q.checked_pass))}${detail('Tiêu chí chưa đạt',healthNumber(q.checked_fail))}${detail('Đã được chủ sở hữu nghiệm thu',healthNumber(q.owner_signed))}<small>Tiêu chí dựa trên bằng chứng được ghi nhận, không đồng nghĩa kiểm thử thực tế.</small></section>
    <section class="card"><h3>Model AI & token</h3>${detail('Lượt phản hồi đã ghi log',healthNumber(u.calls))}${detail('Token đã ghi nhận',healthNumber(u.tokens))}${detail('Lượt có số token',u.token_calls+' / '+u.calls)}${detail('Thời gian phản hồi trung bình',healthLatency(u))}${detail('Lượt yêu cầu lỗi đã ghi log',healthNumber(u.failed_attempt_logs))}${detail('Log chưa gán được nhân sự',healthNumber(r.unattributed_calls))}${detail('Tác vụ có usage tổng nhưng không có log',healthNumber(r.unlogged_usage_tasks))}<small>Không cộng lại usage tổng của tác vụ, không ước tính token thiếu hoặc chi phí.</small></section>
    <h3>Tín hiệu cần rà soát</h3>${r.signals.map(a=>`<section class="card"><strong>${esc(healthSignals[a.code]||a.code)}</strong><small>${a.code==='telemetry_incomplete'?'Xem độ đầy đủ dữ liệu':a.count+(a.denominator?' / '+a.denominator:'')} · ${a.severity==='review'?'Cần kiểm tra':'Thông tin'}</small></section>`).join('')||'<small>Chưa có tín hiệu theo ngưỡng hiện tại.</small>'}
    <section class="card"><h3>Trạng thái lỗi kết thúc</h3>${detail('Kết quả chưa xác nhận',healthNumber(r.errors.uncertain_tasks))}${Object.entries(r.errors.terminal_failure_types).map(([k,n])=>detail(({rate_limit:'Giới hạn tần suất',remote_4xx:'Lỗi HTTP 4xx',remote_5xx:'Lỗi HTTP 5xx',other_or_unknown:'Khác / chưa rõ'})[k]||k,healthNumber(n))).join('')}</section>
    <h3>Nhân sự AI</h3><small>Phân công R khác với lượt model thực thi; tác vụ nhiều R có thể được tính cho nhiều nhân sự. Không thay đổi điểm chuyên môn/performance.</small>
    ${r.agents.map(a=>`<section class="card"><strong>${esc(a.code)} · ${esc(a.role)}</strong>${!a.active?'<small>Nhân sự không còn hoạt động</small>':''}${detail('Tác vụ được phân công R',healthNumber(a.assigned))}${detail('Hoàn thành / lỗi / gián đoạn',a.done+' / '+a.failed+' / '+a.interrupted)}${detail('Lượt model đã ghi log',healthNumber(a.calls))}${detail('Token đã ghi nhận',healthNumber(a.tokens)+' ('+a.token_calls+'/'+a.calls+' lượt)')}${detail('Thời gian trung bình',healthLatency(a))}</section>`).join('')||'<small>Chưa có nhân sự được phân công hoặc có log trong kỳ.</small>'}
    <h3>Thống kê theo model</h3>${r.models.map(m=>`<section class="card"><strong>${esc(m.model)}</strong>${detail('Lượt phản hồi',healthNumber(m.calls))}${detail('Log yêu cầu lỗi',healthNumber(m.failed_attempt_logs))}${detail('Token đã ghi nhận',healthNumber(m.tokens)+' ('+m.token_calls+'/'+m.calls+' lượt)')}${detail('Thời gian trung bình',healthLatency(m))}</section>`).join('')||'<small>Chưa có model ghi nhận.</small>'}
    <section class="card"><h3>Độ đầy đủ dữ liệu</h3>${detail('Giới hạn mẫu',s.tasks+' / '+s.task_limit)}${detail('Mẫu tác vụ bị giới hạn',s.tasks_partial?'Có':'Không')}${detail('Log bị giới hạn',s.logs_partial?'Có':'Không')}${detail('Payload lớn bị bỏ qua',s.payload_skipped)}<small>Chỉ đọc tối đa 200 tác vụ gần nhất, 100 log/tác vụ và payload tối đa 64 KiB/tác vụ. Không gửi dữ liệu đến AI.</small></section>
    ${btn('AI phân tích & đề xuất tối ưu','performance-open','activity','primary',days)}
    ${btn('Rà soát nhu cầu cải tiến','evo-monitor','search','outline')}</div>`);
}
let performanceView=null;
const performanceLabels={workflow:'Quy trình',quality:'Quality Gate',reliability:'Độ ổn định',tokens:'Token',latency:'Độ trễ',model_trial:'Thử nghiệm model',telemetry:'Độ đầy đủ dữ liệu'};
const performanceState={pending:'Chờ quyết định',accepted:'Đã chấp nhận kế hoạch',rejected:'Đã từ chối',running:'Đã gửi / chưa xác nhận',interrupted:'Gián đoạn'};
const performanceEvidence=e=>`<details><summary>Xem đầy đủ số liệu gửi AI</summary><pre style="white-space:pre-wrap;overflow-wrap:anywhere;font-size:12px">${esc(JSON.stringify(e,null,2))}</pre></details>`;
async function openPerformance(days=30){
    const enterprise=eid,project=pid;
    if(!enterprise||!project){toast('Chọn dự án trước.');return;}
    const r=await api('performance-optimization?'+new URLSearchParams({enterprise,project,days}));
    if(enterprise!==eid||project!==pid)return;
    performanceView={...r,enterprise,project,days};
    const e=r.evidence;
    show('AI Performance Optimization',`<div class="stack">
    <small>Phân tích E3 · chỉ đề xuất kế hoạch thử nghiệm. Không tự đổi cấu hình, không giảm Quality Gate, không đánh giá năng lực từ metadata.</small>
    <section class="card stack"><h3>Dữ liệu phân tích · ${days} ngày</h3>${detail('Tác vụ trong mẫu',e.sample.tasks)}${detail('Lượt model',e.usage.calls)}${detail('Số model có thể dùng',e.configured_models.length)}${detail('Thời điểm quan sát',new Date(r.as_of).toLocaleString('vi-VN'))}
    ${performanceEvidence(e)}
    ${e.sample.tasks&&e.configured_models.length?`<form id="performance-create-form" class="stack"><small>Chỉ gửi số liệu tổng hợp, mã nhân sự AI và ID model đã lọc tới OpenRouter; không gửi tên dự án, nội dung tác vụ hoặc log lỗi. Một lượt phân tích có thể tính phí. Không tự gửi lại cùng mẫu.</small><label class="checkline"><input type="checkbox" name="share_aggregates" required> Tôi đồng ý gửi đúng số liệu trên để AI phân tích.</label><button type="submit" class="btn primary">Tạo đề xuất tối ưu</button></form>`:'<small>Cần có mẫu tác vụ và cấu hình model ChatGPT/Gemini cụ thể.</small>'}</section>
    <h3>Kế hoạch tối ưu gần đây</h3>${btn('Kho kế hoạch tối ưu','resource-open','history','outline','performance_plan:active:0')}
    ${r.reports.map(p=>`<section class="card stack"><strong>#${p.id} · ${esc(performanceState[p.state]||p.state)}</strong><small>${esc(p.data.observed_at)} · ${p.data.days} ngày · ${esc(p.data.model||p.data.requested_model||'')}</small>${p.data.analysis?`<div>${esc(p.data.analysis.summary)}</div>${btn('Xem đề xuất và bằng chứng','performance-detail','search','outline',p.id)}`:'<small>Chưa xác nhận kết quả; không tự gửi lại.</small>'}</section>`).join('')||'<small>Chưa có đề xuất.</small>'}
    ${btn('Thử nghiệm A/B & điều phối model','trial-open','activity','primary',days)}
    ${btn('Quay lại sức khỏe vận hành','performance-back','activity','outline',days)}</div>`);
}
function performanceDetail(id){
    const v=performanceView,p=v?.reports.find(x=>x.id===Number(id));
    if(!p||v.project!==pid||v.enterprise!==eid)return;
    const d=p.data;
    show('Kế hoạch tối ưu #'+p.id,`<div class="stack"><small>${esc(performanceState[p.state]||p.state)} · ${esc(d.model||d.requested_model)} · ${d.days} ngày</small><div class="card">${esc(d.analysis?.summary||'Chưa có phân tích.')}</div>
    ${(d.analysis?.findings||[]).map(f=>`<section class="card stack"><h3>${esc(performanceLabels[f.category]||f.category)}</h3>${detail('Tham chiếu',f.refs.join(', '))}${f.candidate_model?detail('Model thử nghiệm',f.candidate_model):''}<strong>Giả thuyết</strong><div>${esc(f.hypothesis)}</div><strong>Thử nghiệm</strong><div>${esc(f.action)}</div><strong>Tiêu chí kiểm chứng</strong><div>${esc(f.validation)}</div><strong>Giới hạn / rủi ro</strong><div>${esc(f.risk)}</div></section>`).join('')}
    ${performanceEvidence(d.evidence)}
    ${d.decision?detail('Lý do quyết định',d.decision.reason):''}
    ${p.state==='pending'?`<form id="performance-review-form" data-id="${p.id}" data-digest="${attr(p.digest)}" class="stack"><small>Chấp nhận chỉ lưu kế hoạch thử nghiệm; không thực thi, không thay đổi model/điểm nhân sự. Nếu số liệu đã đổi, phải phân tích lại.</small><label class="field">Quyết định<select name="action">${d.analysis?.findings?.length?'<option value="accept">Chấp nhận kế hoạch</option>':''}<option value="reject">Từ chối</option></select></label>${area('Lý do','reason','')}<label class="checkline"><input type="checkbox" required name="confirm"> Xác nhận quyết định trên đề xuất và bằng chứng này.</label><button type="submit" class="btn primary">Lưu quyết định</button></form>`:''}
    ${btn('Quay lại danh sách','performance-open','activity','outline',v.days)}</div>`);
}
let trialView=null;
const guardReasons={model_mismatch:'Model trả về không đúng chính sách',lost_checkpoint:'Mất xác nhận checkpoint',repeated_invalid_plan:'Kế hoạch không hợp lệ lặp lại',repeated_unavailable_response:'Phản hồi dịch vụ không khả dụng lặp lại',repeated_slow_response:'Độ trễ vượt ngưỡng lặp lại',policy_expired:'Hết hạn chính sách',scope_or_policy_changed:'Phạm vi, cấu hình hoặc bằng chứng thay đổi'};
const trialStates={queued:'Đang chờ lượt chạy',running:'Đang thực hiện',done:'Đã hoàn tất',interrupted:'Gián đoạn · không tự gọi lại',cancelled:'Đã dừng',active:'Đang áp dụng',rolled_back:'Đã khôi phục',suspended:'Đã tự ngừng chính sách'};
async function openModelTrials(days=30){
    const enterprise=eid,project=pid;if(!enterprise||!project)return;
    const [t,p]=await Promise.all([api('model-trials?'+new URLSearchParams({enterprise,project})),api('performance-optimization?'+new URLSearchParams({enterprise,project,days}))]);
    if(enterprise!==eid||project!==pid)return;
    const findings=p.reports.flatMap(r=>r.state==='accepted'?(r.data.analysis?.findings||[]).map((f,i)=>({plan:r.id,digest:r.digest,index:i,model:f.candidate_model,category:f.category})).filter(f=>f.category==='model_trial'&&t.models.includes(f.model)):[]);
    trialView={...t,findings,enterprise,project,days};
    const policy=t.policy;
    show('Thử nghiệm A/B & điều phối model',`<div class="stack"><small>Đối chứng 3 tình huống lập kế hoạch giả lập, 6 lượt AI. Không dùng nội dung doanh nghiệp. Chấm bằng kiểm tra cấu trúc; không chứng minh năng lực chuyên ngành.</small>
    <section class="card stack"><h3>Điều phối lập kế hoạch mục tiêu</h3>${detail('Model mặc định',t.default_model)}${policy?`${detail('Model chính sách',policy.data.model)}${detail('Hết hạn',new Date(policy.data.expires_at*1000).toLocaleString('vi-VN'))}<small>Chỉ có hiệu lực khi bằng chứng, model và cấu hình vẫn khớp. Không đổi kiểm định hoặc tác vụ đã chạy.</small>${btn('Khôi phục điều phối mặc định','trial-rollback','gear','outline',policy.id)}`:'<small>Chưa có chính sách A/B đang áp dụng.</small>'}</section>
    <section class="card stack"><h3>Thử nghiệm mới</h3><details><summary>Xem 3 nhiệm vụ giả lập</summary>${t.cases.map((c,i)=>`<p>${i+1}. ${esc(c)}</p>`).join('')}</details>
    ${findings.length&&t.models.length>=2?`<form id="trial-create-form" class="stack"><label class="field">Kế hoạch đã chấp nhận<select name="finding">${findings.map((f,i)=>`<option value="${i}">#${f.plan} · ${esc(f.model)}</option>`).join('')}</select></label><label class="field">Model đối chứng<select name="baseline">${t.models.map(m=>`<option value="${attr(m)}" ${m===t.default_model?'selected':''}>${esc(m)}</option>`).join('')}</select></label><small>Model đối chứng phải khác nhà cung cấp. Chỉ có thể áp dụng chính sách nếu đối chứng là model lập kế hoạch mặc định hiện tại; tối đa 6 lượt có thể tính phí, mỗi lượt một checkpoint.</small><label class="checkline"><input type="checkbox" name="confirm" required> Tôi đồng ý chạy thử nghiệm với dữ liệu giả lập.</label><button class="btn primary" type="submit">Xếp lịch thử nghiệm</button></form>`:'<small>Cần kế hoạch tối ưu có mục model_trial đã được chấp nhận và cấu hình hai model ChatGPT/Gemini.</small>'}</section>
    <h3>Bảo vệ điều phối tự động</h3>${btn('Kho chính sách model','resource-open','history','outline','model_route:active:0')}<small>5 lượt gần nhất: sai model hoặc mất checkpoint sau 120 giây sẽ ngừng chính sách; ≥2 kế hoạch sai cấu trúc, ≥3 lỗi/phản hồi không xác nhận, hoặc ≥3 phản hồi từ 20 giây trở lên cũng sẽ ngừng. Token chỉ theo dõi, không kết luận suy giảm từ các tác vụ khác nhau. Tự ngừng chỉ ảnh hưởng lượt sau và không tự bật lại.</small>
    ${(t.guardrails||[]).map(g=>{const m=g.guardrail?.metrics||g.status?.metrics;return `<section class="card stack"><strong>#${g.id} · ${esc(trialStates[g.state]||g.state)}</strong>${detail('Model',g.model)}${g.guardrail?detail('Lý do bảo vệ',guardReasons[g.guardrail.reason]||g.guardrail.reason):''}${m?detail('Lượt quan sát',m.samples)+detail('Kế hoạch đạt / sai cấu trúc',m.valid+' / '+m.invalid)+detail('Phản hồi lỗi / chưa xác nhận',m.provider_errors+' / '+m.unknown)+detail('Checkpoint chưa xác nhận / mất',m.pending+' / '+m.lost)+detail('Lượt từ 20 giây',m.slow+' / '+m.latency_samples)+detail('Token ghi nhận',m.tokens+' ('+m.token_samples+' lượt)'):'<small>Chưa đọc được nhật ký.</small>'}</section>`;}).join('')||'<small>Chưa có chính sách đã áp dụng.</small>'}
    <h3>Lịch sử thử nghiệm</h3>${btn('Kho thử nghiệm AI','resource-open','history','outline','model_trial:active:0')}${t.trials.map(r=>{const d=r.data,s=d.summary;return `<section class="card stack"><strong>#${r.id} · ${esc(trialStates[r.state]||r.state)}</strong>${detail('Đối chứng',d.baseline)}${detail('Ứng viên',d.candidate)}${detail('Tiến độ',d.results.length+' / '+d.max_calls)}${s?['baseline','candidate'].map(a=>`<div class="card"><strong>${a==='baseline'?'Đối chứng':'Ứng viên'}</strong>${detail('Ca đạt',s[a].passed+' / '+s[a].cases)}${detail('Token tổng',s[a].tokens??'Chưa đủ dữ liệu')}${detail('Độ trễ TB (ms)',s[a].mean_ms??'Chưa đủ dữ liệu')}${detail('Chi phí provider ghi nhận',s[a].reported_cost??'Chưa đủ dữ liệu')}</div>`).join('')+'<small>'+esc(s.recommend_candidate?'Đủ ngưỡng để xem xét áp dụng giới hạn.':'Chưa đủ bằng chứng ưu thế.')+'</small>':''}${d.results.length?`<details><summary>Kết quả từng lượt</summary>${d.results.map(x=>detail('Ca '+(x.case+1)+' · '+(x.arm==='baseline'?'A':'B'),(x.pass?'Đạt':'Không đạt')+' · '+(x.tokens??'–')+' token · '+(x.ms??'–')+' ms')).join('')}</details>`:''}${s?.recommend_candidate&&!policy&&d.baseline===t.default_model?btn('Xem xét áp dụng model','trial-activate','check','primary',r.id):''}${r.state==='queued'?btn('Dừng thử nghiệm','trial-cancel','close','outline',r.id):''}${r.state==='interrupted'?(d.interruption_ack?'<small>Đã ghi nhận gián đoạn. Không tự gửi lại; chi phí lượt chưa xác nhận có thể vẫn phát sinh.</small>':btn('Ghi nhận gián đoạn','trial-acknowledge','history','outline',r.id)):''}</section>`;}).join('')||'<small>Chưa có thử nghiệm.</small>'}
    ${btn('Cập nhật tiến độ','trial-open','refresh','outline',days)}${btn('Quay lại tối ưu','performance-open','activity','outline',days)}</div>`);
}
function trialDecision(action,id){
    const v=trialView;if(!v||v.project!==pid||v.enterprise!==eid)return;
    const r=action==='rollback'?v.policy:v.trials.find(t=>t.id===Number(id));if(!r||r.id!==Number(id))return;
    const message=action==='activate'?'Áp dụng model ứng viên chỉ cho AI lập kế hoạch tác vụ mục tiêu của dự án này, tối đa 30 ngày kể từ thử nghiệm. Không thay đổi Quality Gate. Cơ chế bảo vệ sẽ tự ngừng nếu sai model, mất checkpoint hoặc lỗi/độ trễ lặp lại.':action==='rollback'?'Trở lại điều phối mặc định cho các lượt lập kế hoạch sau.':action==='acknowledge'?'Ghi nhận gián đoạn, giữ kết quả và checkpoint. Không gửi lại lượt AI và không xác nhận chi phí của lượt chưa nhận kết quả.':'Dừng các lượt chưa chạy; không hoàn tác lượt đã gửi.';
    show('Xác nhận quyết định A/B',`<form id="trial-decision-form" data-id="${r.id}" data-digest="${attr(r.digest)}" data-action="${action}" class="stack"><small>${esc(message)}</small>${area('Lý do','reason','')}<label class="checkline"><input type="checkbox" name="confirm" required> Xác nhận đúng bằng chứng và phạm vi.</label><button type="submit" class="btn primary">Xác nhận</button></form>`);
}
let customerSimulationView=null;
const customerStates={closed:'Đã đóng · không phản biện',running:'Lượt mô phỏng đã gửi / chưa xác nhận',awaiting_advocate:'Chờ phản biện độc lập',review_running:'Lượt phản biện đã gửi / chưa xác nhận',reviewed:'Đã phản biện',interrupted:'Gián đoạn · không tự gửi lại'};
const customerVerdicts={needs_validation:'Cần thu thập bằng chứng',revise:'Cần chỉnh giả thuyết',test_candidate:'Có thể cân nhắc thử nghiệm thực tế'};
async function openCustomerSimulations(){
    const enterprise=eid,project=pid;if(!enterprise||!project){toast('Chọn dự án trước.');return;}
    const r=await api('customer-simulations?'+new URLSearchParams({enterprise,project}));
    if(enterprise!==eid||project!==pid)return;
    customerSimulationView={...r,enterprise,project};
    const first=r.models[0],other=r.models.find(m=>m.split('/')[0]!==first?.split('/')[0]);
    const options=(selected)=>r.models.map(m=>`<option value="${attr(m)}" ${m===selected?'selected':''}>${esc(m)}</option>`).join('');
    show('Mô phỏng khách hàng & phản biện',`<div class="stack"><small>Chỉ tạo giả thuyết khách hàng giả lập. Không phải khảo sát, dự báo đã được xác thực hay dữ liệu khách hàng thật. Không nhập thông tin nhận diện cá nhân, bí mật hoặc hồ sơ nhạy cảm.</small>
    ${other?`<form id="customer-simulation-form" class="card stack" data-key="${crypto.randomUUID()}">
    ${area('Tình huống cần mô phỏng','scenario','')}${area('Giả định về nhóm khách hàng (bắt buộc)','assumptions','')}
    <details><summary>Dữ kiện do chủ sở hữu khai báo (tùy chọn)</summary>${area('Dữ kiện chưa kiểm chứng','facts','')}${field('Nguồn dữ kiện','source')}${area('Dự báo chưa kiểm chứng','forecast','')}${field('Cơ sở dự báo','forecast_basis')}</details>
    <label class="field">Model mô phỏng<select name="author">${options(first)}</select></label><label class="field">Model phản biện khác nhà cung cấp<select name="advocate">${options(other)}</select></label>
    <label class="checkline"><input type="checkbox" name="confirm" required> Đồng ý gửi dữ liệu đã nhập tới OpenRouter cho một lượt mô phỏng có thể tính phí. Phản biện cần xác nhận riêng.</label>
    <button class="btn primary" type="submit">Tạo mô phỏng</button></form>`:'<small>Cần thiết lập hai model ChatGPT và Gemini cụ thể trước.</small>'}
    <h3>Lịch sử mô phỏng của dự án</h3>${btn('Kho mô phỏng','resource-open','history','outline','customer_simulation:active:0')}${r.sessions.map(p=>`<section class="card stack"><strong>#${p.id} · ${esc(customerStates[p.state]||p.state)}</strong><div>${esc(p.data.input.scenario)}</div>${p.data.simulation?btn('Xem giả thuyết & phản biện','customer-detail','search','outline',p.id):'<small>Chưa xác nhận phản hồi.</small>'}</section>`).join('')||'<small>Chưa có phiên mô phỏng.</small>'}</div>`);
}
function customerSimulationDetail(id){
    const v=customerSimulationView,p=v?.sessions.find(x=>x.id===Number(id));if(!p||v.project!==pid||v.enterprise!==eid)return;
    const d=p.data,sim=d.simulation,rev=d.review;
    show('Mô phỏng giả lập #'+p.id,`<div class="stack"><small>Không phải nghiên cứu khách hàng thực tế. ${esc(customerStates[p.state]||p.state)}</small>
    <section class="card stack"><h3>Đầu vào đã khai báo</h3><strong>Tình huống</strong><div>${esc(d.input.scenario)}</div><strong>Giả định</strong><div>${esc(d.input.assumptions.text)}</div>${d.input.owner_facts.text?`<strong>Dữ kiện chủ sở hữu khai báo — chưa xác minh</strong><div>${esc(d.input.owner_facts.text)}</div>${detail('Nguồn',d.input.owner_facts.source)}`:''}${d.input.owner_forecast.text?`<strong>Dự báo — chưa kiểm chứng</strong><div>${esc(d.input.owner_forecast.text)}</div>${detail('Cơ sở',d.input.owner_forecast.basis)}`:''}</section>
    ${sim?`<h3>Giả thuyết từ ${esc(d.author_model)}</h3><div>${esc(sim.summary)}</div>${sim.hypotheses.map(h=>`<section class="card stack"><strong>Nhóm giả định: ${esc(h.profile)}</strong>${[['Phản đối có thể gặp',h.objection],['Phản hồi giả lập',h.response],['Dữ kiện thiếu',h.unknown],['Cách kiểm chứng',h.validation]].map(([k,x])=>`<strong>${esc(k)}</strong><div>${esc(x)}</div>`).join('')}</section>`).join('')}<strong>Giới hạn</strong><ul>${sim.limitations.map(x=>`<li>${esc(x)}</li>`).join('')}</ul>`:''}
    ${rev?`<section class="card stack"><h3>Customer Advocate · ${esc(d.advocate_model)}</h3><strong>${esc(customerVerdicts[rev.verdict]||rev.verdict)}</strong><div>${esc(rev.summary)}</div><strong>Rủi ro và thiên kiến</strong><ul>${rev.concerns.map(x=>`<li>${esc(x)}</li>`).join('')}</ul><strong>Cách kiểm chứng thật</strong><ul>${rev.tests.map(x=>`<li>${esc(x)}</li>`).join('')}</ul><small>Phản biện AI độc lập không xác nhận tính đúng của giả thuyết.</small></section>`:''}
    ${p.state==='awaiting_advocate'?`<form id="customer-advocate-form" data-id="${p.id}" data-digest="${attr(p.digest)}" class="card stack"><small>Model phản biện: ${esc(d.advocate_requested)}. Chỉ gửi đúng đầu vào và giả thuyết ở trên, một lượt có thể tính phí.</small><label class="checkline"><input type="checkbox" name="confirm" required> Đồng ý chuyển dữ liệu đã xem cho model phản biện độc lập.</label><button class="btn primary" type="submit">Phản biện độc lập</button></form>`:''}
    ${btn('Quay lại danh sách','customer-simulations','search','outline')}</div>`);
}
let meetingView=null;
async function meetingNew(){
    if(!cid){toast('Chọn hội thoại trước.');return;}
    const scope=cid,v=await api('meetings?'+new URLSearchParams({conversation:scope}));
    if(cid!==scope)return;meetingView=v;
    const models=v.models,options=models.map(m=>`<option value="${attr(m)}">${esc(m)}</option>`).join('');
    const mod=models.find(m=>m.split('/')[0]!==models[0]?.split('/')[0]);
    const speakers=v.roster.filter(a=>v.eligible_speakers.includes(a.id)),moderators=v.roster.filter(a=>v.eligible_moderators.includes(a.id));
    const roster=speakers.map(a=>`<label class="checkline"><input type="checkbox" name="speakers" value="${a.id}"> ${esc(a.code)} · ${esc(a.role)}<small>${esc(a.skills.join(', '))}</small></label>`).join('');
    const can=!v.blocked&&moderators.some(a=>speakers.filter(b=>b.id!==a.id).length>=2)&&mod;
    show('Họp đa nhân sự AI',`<div class="stack"><p>2–3 nhân sự phát biểu độc lập, phản biện và một điều phối viên dùng model khác tổng hợp. Tối đa 5–7 lượt AI. Không tự thực thi kết luận.</p>
    <h3>Yêu cầu khóa gửi đến AI</h3>${v.requirements.map(r=>`<div class="card"><strong>${esc(r.ref)} · ${esc(r.title)}</strong><p>${esc(r.content)}</p></div>`).join('')||'<small>Không có yêu cầu khóa được chia sẻ.</small>'}
    ${can?`<form id="meeting-form" class="stack" data-key="${crypto.randomUUID()}">${area('Nội dung cuộc họp','agenda',draft)}<h3>Chọn 2–3 người phát biểu</h3>${roster}<label class="field">Điều phối viên<select name="moderator" required>${moderators.map(a=>`<option value="${a.id}">${esc(a.code)} · ${esc(a.role)}</option>`).join('')}</select></label><label class="field">Model phát biểu<select name="speaker_model">${options}</select></label><label class="field">Model điều phối<select name="moderator_model">${models.map(m=>`<option value="${attr(m)}" ${m===mod?'selected':''}>${esc(m)}</option>`).join('')}</select></label>${v.parallel_available?'<label class="checkline"><input type="checkbox" name="parallel_discussion"> Phát biểu và phản biện song song (tối đa 2 lượt cùng lúc, không tăng số lượt AI).</label>':'<small>Chế độ song song chưa được bật hoặc hosting không hỗ trợ.</small>'}<label class="checkline"><input type="checkbox" name="confirm" required> Đồng ý gửi agenda, vai trò, các yêu cầu khóa ở trên và lượt phát biểu cho các model đã chọn. Có thể phát sinh phí AI.</label><button type="submit" class="btn primary">Bắt đầu cuộc họp</button></form>`:`<p class="muted">${v.blocked?'Yêu cầu khóa chưa đủ quyền chia sẻ hoặc không đầy đủ.':'Cần ít nhất 2 nhân sự có quyền R, một điều phối viên độc lập có quyền A+V và hai model khác nhà cung cấp.'}</p>`}</div>`);
}
async function openMeetingDetail(id){
    const p=await api('meetings/'+Number(id)),t=p.task,d=t.data;
    if(d.project!==pid||d.enterprise!==eid)return;
    const phases={statement:'Phát biểu độc lập',rebuttal:'Phản biện',moderate:'Tổng hợp'};
    const fields={position:'Quan điểm',reasoning:'Lập luận',risks:'Rủi ro',questions:'Dữ kiện thiếu',summary:'Tổng kết',agreements:'Đồng thuận',disagreements:'Bất đồng',recommendations:'Đề xuất'};
    show('Biên bản họp AI #'+t.id,`<div class="stack">${detail('Agenda',d.prompt)}${detail('Trạng thái',stateLabel[t.state]||t.state)}${detail('Lượt đã ghi nhận',d.turns.length+' / '+d.max_calls)}
    ${detail('Chế độ',d.parallel_discussion?'Song song tối đa 2 lượt':'Tuần tự')}${d.parallel_discussion?detail('Nhóm lượt hoàn tất',(d.parallel_batches||[]).filter(b=>b.status==='complete').length+'') : ''}${detail('Quality Gate',d.gate)}<small>Kết luận mang tính tư vấn, không phải bằng chứng kiểm định.</small>
    ${d.turns.map((x,i)=>`<section class="card stack"><strong>${i+1}. ${esc(phases[x.phase])} · ${esc(x.code)}</strong><small>${esc(x.model)}</small>${Object.entries(fields).filter(([k])=>x.content[k]).map(([k,l])=>`<strong>${l}</strong><p>${esc(x.content[k])}</p>`).join('')}${detail('Tham chiếu',x.content.refs.join(', ')||'Không')}</section>`).join('')}
    ${d.error?`<p class="error">${esc(d.error)}</p>`:''}
    ${d.decision?detail('Quyết định chủ sở hữu', (d.decision.decision==='acknowledge'?'Đã ghi nhận: ':'Đã bác bỏ: ')+d.decision.reason):''}
    ${t.state==='needs_review'?`<form class="card stack" id="meeting-review-form" data-id="${t.id}" data-conversation="${t.parent}" data-digest="${attr(p.digest)}"><label class="field">Quyết định<select name="decision"><option value="acknowledge">Ghi nhận biên bản</option><option value="reject">Bác bỏ biên bản</option></select></label>${area('Lý do','reason','')}<label class="checkline"><input name="confirm" type="checkbox" required> Chỉ ghi nhận quyết định, không thực thi đề xuất.</label><button class="btn primary" type="submit">Xác nhận quyết định</button></form>`:''}
    <div class="row wraprow">${btn('Cập nhật','meeting-detail','activity','outline',t.id)}${['queued','running'].includes(t.state)?btn('Hủy cuộc họp','meeting-cancel','close','outline',t.id):''}</div></div>`);
}
let monitorView=null;
async function openEvolutionMonitor(after=0,scope={enterprise:eid,project:pid}){
    if(!scope.enterprise){toast('Chọn doanh nghiệp trước.');return;}
    const [cfg,result]=await Promise.all([api('evolution-monitor'),api('evolution-signals?'+new URLSearchParams({...scope,after}))]);
    monitorView={scope,signals:result.signals};
    show('Rà soát tự động',`<div class="stack"><small>Lịch áp dụng toàn tài khoản, quét tối đa 20 hồ sơ mỗi lượt Cron. Không gửi nội dung ra ngoài và không tự sửa hồ sơ.</small>
    <form id="evo-monitor-form" class="stack"><label class="checkline"><input type="checkbox" name="enabled" ${cfg.enabled?'checked':''}> Bật rà soát định kỳ</label>
    <label class="checkline"><input type="checkbox" name="scan_now"> Bắt đầu lượt rà soát mới</label><button class="btn primary" type="submit">Lưu lịch rà soát</button></form>
    ${detail('Đã kiểm tra trong lượt',cfg.checked)}${detail('Lỗi cần thử lại',cfg.errors)}${detail('Hoàn tất gần nhất',cfg.last_completed?new Date(cfg.last_completed*1000).toLocaleString('vi-VN'):'Chưa có')}
    <h3>Cấp độ cải tiến</h3><small>E1: ghi nhận tín hiệu · E2: tự đóng tín hiệu đã hết điều kiện · E3: chỉ đề xuất, chưa có quyền duyệt tự động · E4: chủ sở hữu duyệt nội dung · E5: thay đổi hệ thống được bảo vệ.</small>
    <h3>Tín hiệu trong phạm vi đang chọn</h3><small>Metadata ở lần quét gần nhất, không phải đánh giá chuyên môn. Bỏ qua một tín hiệu không thay đổi hồ sơ.</small>
    ${result.signals.map(s=>`<article class="card"><strong>${esc(s.title)}</strong><p>${esc(s.flags.map(f=>evolutionSignals[f.code]||f.code).join(' · '))}</p><small>${esc(s.observed_at)}</small><div class="row wraprow">${btn('AI đề xuất từ tín hiệu','evo-monitor-propose','spark','primary',s.id)}${btn('Xem cải tiến','evo-monitor-open','file','outline',s.id)}${btn('Bỏ qua','evo-monitor-dismiss','close','outline',s.id)}</div></article>`).join('')||'<p>Chưa có tín hiệu mở trong phạm vi này.</p>'}
    ${result.next_after?btn('Trang tiếp theo','evo-monitor-next','chevron','outline',result.next_after):''}</div>`);
}

let signalProposalView=null;
async function openSignalProposal(id){
    const v=monitorView,s=v?.signals.find(x=>x.id===Number(id));
    if(!s||v.scope.enterprise!==eid)return;
    const scope={enterprise:v.scope.enterprise,project:s.project};
    const r=await api('evolution/'+s.target+'?'+new URLSearchParams(scope));
    if(eid!==scope.enterprise||(scope.project&&pid!==scope.project))return;
    const fields=[...new Set(s.flags.map(f=>f.field))];
    signalProposalView={id:s.id,target:s.target,digest:s.digest,base:r.base_digest,scope};
    show('Đề xuất cải tiến từ tín hiệu',`<form id="evolution-signal-form" class="stack">
    <strong>${esc(s.title)}</strong><small>Metadata ghi nhận lúc ${esc(s.observed_at)}; không khẳng định nhân sự kém năng lực hay nội dung sai.</small>
    ${s.flags.map(f=>detail(evolutionLabels[f.field]||f.field,evolutionSignals[f.code]||f.code)).join('')}
    <details><summary>Nội dung hiện tại của các trường được phát hiện</summary>${fields.map(k=>`<h3>${esc(evolutionLabels[k]||k)}</h3><pre class="artifact-pre">${esc(evoText(r.snapshot.values[k]))}</pre>`).join('')}</details>
    <label class="field">Chọn một trường<select name="field">${fields.map(k=>`<option value="${attr(k)}">${esc(evolutionLabels[k]||k)}</option>`).join('')}</select></label>
    ${area('Dữ kiện đã kiểm tra','evidence','','Mô tả quy trình, nhiệm vụ hoặc tài liệu thực tế; không nhập bí mật.')}
    <label class="checkline"><input name="share_evidence" type="checkbox" required> Tôi đồng ý gửi đúng trường, tín hiệu và dữ kiện trên đến OpenRouter (có chi phí). AI chỉ đề xuất nội dung, không tự áp dụng.</label>
    <button class="btn primary" type="submit">Tạo đề xuất AI</button></form>`);
}
const evolutionSignals={missing_skills:'Chưa ghi kỹ năng',missing_duties:'Chưa ghi nhiệm vụ',missing_sop:'Chưa có SOP',missing_source:'Chưa có nguồn',empty_content:'Nội dung trống',review_age:'Bản ghi chưa cập nhật hơn 90 ngày'};
const evolutionWorkforceLabels={no_track:'Chưa có bộ đề phù hợp',no_current_evidence:'Chưa có bài thử đúng hồ sơ hiện tại',invalid_evidence:'Bằng chứng chưa hợp lệ',observed_gap:'Có điểm cần rà soát trong bài thử',synthetic_pass:'Đạt bài thử mô phỏng',proposed:'Chờ duyệt',declined:'Chủ sở hữu từ chối',not_approved:'Chưa được duyệt',recorded_readback:'Đã lưu xác nhận đọc lại',awaiting_readback:'Chờ xác nhận đọc lại',unconfirmed:'Chưa xác nhận kết quả',failed_without_readback:'Dừng lỗi, chưa xác nhận đọc lại',not_completed:'Chưa hoàn thành',current_permission_block:'Quyền hiện tại không phù hợp tác vụ đang chờ'};
async function openWorkforceEvolution(id){
    const person=find('agent',Number(id));if(!pid||!person||person.parent!==eid){toast('Chọn nhân sự trong dự án hiện tại.');return;}
    const scope={enterprise:eid,project:pid};show('Rà soát bằng chứng','<p>Đang đối chiếu dữ liệu…</p>');const pending=modal;
    try{
        const r=await api('evolution-workforce/'+person.id+'?'+new URLSearchParams(scope));
        if(modal!==pending||eid!==scope.enterprise||pid!==scope.project)return;
        const label=k=>esc(evolutionWorkforceLabels[k]||k);
        show('Rà soát bằng chứng · '+person.data.code,`<div class="stack">
            <p class="muted">Chỉ đọc, dành cho dự án hiện tại. Bài thử mô phỏng không chứng minh năng lực nghề nghiệp; lịch sử không phải điểm số. Không tự sửa hồ sơ hoặc cấp quyền.</p>
            <section class="card"><h3>Chuyên môn</h3><p>${label(r.benchmark.state)}</p>
            ${r.benchmark.models.map(m=>`<p>${esc(m.model)} · ${esc(m.passed)}/${esc(m.total)} tiêu chí · ${m.review_agrees===true?'Rà soát khớp':'Rà soát chưa khớp'}</p>`).join('')}
            ${btn('Bài thử chuyên môn','workforce-benchmark','tasks','outline',person.id)}</section>
            <section class="card"><h3>Thực thi</h3><p>${esc(r.workflow.sample_size)} tác vụ gần nhất${r.workflow.truncated?' (giới hạn mẫu)':''}. ${esc(r.workflow.counts.signed_off)} đã được chủ sở hữu nghiệm thu.</p>
            ${btn('Xem lịch sử chi tiết','workforce-evidence','history','outline',person.id)}</section>
            <section class="card"><h3>Quyền và công cụ</h3><p>RACI-VS hiện tại: ${esc(r.roles.join(', ')||'Không có vai trò')}</p>
            ${Object.entries(r.tools).map(([name,t])=>`<p><strong>${esc(name)}</strong> · ${t.granted?'Được cấp quyền':'Chưa cấp quyền'}<br>${Object.entries(t.counts).map(([k,v])=>label(k)+': '+esc(v)).join(' · ')||'Chưa ghi nhận tác vụ công cụ'}</p>`).join('')}
            ${r.issues.map(x=>`<p>#${esc(x.task)} · ${esc(x.tool)} · ${label(x.code)}</p>`).join('')}
            <small>Xác nhận đọc lại là checkpoint lịch sử, không xác minh lại tệp từ xa. Quyền bị chặn không đồng nghĩa cần mở quyền.</small></section>
            <section class="card"><h3>Kiến thức cần đối chiếu</h3><p>${esc(r.knowledge.scanned)} bản ghi được chia sẻ · ${esc(r.knowledge.groups.length)} nhóm cùng tiêu đề nhưng khác nội dung${r.knowledge.complete?'':' (giới hạn mẫu)'}.</p>
            ${r.knowledge.groups.map(g=>`<p>${g.records.map(n=>esc(n.scope+' / '+n.kind+' #'+n.id+' v'+n.version)+(n.locked?' (khóa)':'')).join(' ↔ ')}</p>`).join('')}
            <small>Chỉ so sánh văn bản cùng tiêu đề ở các tầng khác nhau. Không kết luận mâu thuẫn ngữ nghĩa; bỏ qua tài liệu Drive, nội dung riêng tư, hết hạn và dữ liệu hội thoại.</small>
            ${btn('So sánh hai nguồn bằng AI','evo-compare','search','outline',person.id)}</section>
            ${btn('Xem và đề xuất cải tiến hồ sơ','evo-open','spark','outline',person.id)}
        </div>`);
    }catch(e){if(modal===pending)show('Rà soát bằng chứng','<p class="error">'+esc(e.message)+'</p>');}
}
let evolutionCompare=null;
async function openEvolutionCompare(id){
    const agent=Number(id),scope={enterprise:eid,project:pid};
    if(!scope.project||find('agent',agent)?.parent!==scope.enterprise){toast('Chọn nhân sự trong dự án.');return;}
    show('So sánh kiến thức','<p>Đang tải danh mục nguồn…</p>');const pending=modal;
    const r=await api('evolution-compare/'+agent+'?'+new URLSearchParams(scope));
    if(modal!==pending||eid!==scope.enterprise||pid!==scope.project)return;
    evolutionCompare={agent,scope,catalog:r.sources,preview:null};
    const scopes={project:'Dự án',enterprise:'Doanh nghiệp',agent:'Nhân sự',conversation:'Hội thoại'};
    const options=r.sources.map((n,i)=>`<option value="${i}">${esc(scopes[n.scope]||n.scope)} · ${esc(n.title)}${n.drive?' (Drive)':''}</option>`).join('');
    show('So sánh kiến thức',`<form id="evo-compare-preview" class="stack">
        <p>Chọn hai nguồn khác nhau. Danh mục chỉ gồm dữ liệu trong phạm vi hiện tại; tin nhắn chỉ gửi khi bạn xác nhận ở bước sau.</p>
        ${r.partial?'<small>Danh mục bị giới hạn ở các bản ghi và hội thoại gần nhất.</small>':''}
        ${[1,2].map(i=>`<label>Nguồn ${i}<select name="source_${i}" required><option value="">Chọn nguồn</option>${options}</select></label><label>Vị trí bắt đầu đoạn trích ${i} (ký tự)<input type="number" name="offset_${i}" value="0" min="0" max="1000000" required></label>`).join('')}
        <label class="checkline"><input type="checkbox" name="confirm_read">Cho phép đọc đúng tài liệu Google Drive đã chọn (nếu có).</label>
        <small>Tối đa ${r.excerpt_chars} ký tự mỗi nguồn, chưa gửi AI.</small>
        <button type="submit" class="btn primary">Xem trước hai đoạn trích</button></form>`);
}
function evolutionComparePreview(v){
    show('Xác nhận so sánh bằng AI',`<form id="evo-compare-run" class="stack">
        ${v.preview.sources.map((n,i)=>`<section class="card"><strong>Nguồn ${i+1}: ${esc(n.title)}</strong><small>Ký tự ${n.start}–${n.end} / ${n.characters} · chỉ đoạn này được gửi</small><pre style="white-space:pre-wrap;overflow-wrap:anywhere">${esc(n.content)}</pre></section>`).join('')}
        <label class="checkline"><input type="checkbox" name="confirm_share" required>Tôi đồng ý gửi chính xác hai đoạn trích trên đến OpenRouter (có thể phát sinh chi phí).</label>
        <small>AI chỉ đưa nhận xét và trích dẫn; không thay đổi kiến thức, quyền hạn hoặc hồ sơ.</small>
        <button type="submit" class="btn primary">Phân tích hai nguồn</button>${btn('Chọn lại nguồn','evo-compare','search','outline',v.agent)}</form>`);
}
async function scanEvolution(after=0,scope={enterprise:eid,project:pid}){
    if(!scope.enterprise){toast('Chọn doanh nghiệp trước.');return;}
    const r=await api('evolution-scan?'+new URLSearchParams({...scope,after}));
    evolutionScan=r;
    show('Rà soát nhu cầu cải tiến',`<div class="stack"><small>Đã kiểm tra ${esc(r.checked)} hồ sơ/bản ghi trong trang này. Đây là tín hiệu metadata, không phải đánh giá chuyên môn hay khẳng định nội dung lỗi thời. Không tự sửa dữ liệu.</small>
        ${r.signals.map(x=>`<article class="card"><strong>${esc(x.title)}</strong><p>${esc(x.flags.map(f=>evolutionSignals[f.code]||f.code).join(' · '))}</p>${btn('Xem và đề xuất cải tiến','evo-scan-open','spark','outline',x.target)}</article>`).join('')||'<p>Không có tín hiệu cần rà soát trong trang này.</p>'}
        ${r.next_after?btn('Kiểm tra trang tiếp theo','evo-scan-next','chevron','outline',r.next_after):''}</div>`);
}
const evolutionLabels={summary:'Tổng quan chuyên môn',jd:'Mô tả công việc',sop:'Quy trình SOP',skills:'Kỹ năng',duties:'Nhiệm vụ',content:'Nội dung'};
const evoText=value=>Array.isArray(value)?value.join('\n'):String(value??'');
async function openEvolution(id,scope=null){
    if(!scope){
        const target=['agent','skill','memory'].map(k=>find(k,id)).find(Boolean);
        if(!target)return;
        scope={enterprise:eid,project:target.parent===eid?0:pid};
    }
    const r=await api('evolution/'+id+'?'+new URLSearchParams(scope));
    evolutionView={...r,scope};
    const entries=Object.entries(r.snapshot.values);
    show('Cải tiến · '+r.snapshot.title,`<div class="stack">
        <small>Phiên bản v${esc(r.snapshot.revision)} · Chỉ áp dụng sau khi chủ sở hữu phê duyệt. Nguồn do chủ sở hữu cung cấp chưa được kiểm chứng độc lập.</small>
        <details><summary>Nội dung hiện tại</summary>${entries.map(([key,value])=>`<h3>${esc(evolutionLabels[key]||key)}</h3><pre class="artifact-pre">${esc(evoText(value))}</pre>`).join('')}</details>
        <form id="evolution-form" class="stack" data-target="${attr(id)}" data-base="${attr(r.base_digest)}" data-enterprise="${scope.enterprise}" data-project="${scope.project}">
            <label class="field">Trường cải tiến<select name="field">${entries.map(([key])=>`<option value="${attr(key)}">${esc(evolutionLabels[key]||key)}</option>`).join('')}</select></label>
            <label class="field">Cách đề xuất<select name="mode"><option value="manual">Nhập cải tiến</option><option value="ai">AI phân tích bằng chứng</option></select></label>
            ${field('Nguồn bằng chứng','source')}${area('Bằng chứng / kết quả quan sát','evidence','')}
            ${area('Nội dung đề xuất (thủ công; mỗi kỹ năng một dòng)','value','')}${area('Lý do đề xuất (thủ công)','reason','')}
            <label class="checkline"><input type="checkbox" name="share_evidence"> Cho phép gửi trường đã chọn, nguồn và bằng chứng tới OpenRouter khi chọn AI (có thể tính phí).</label>
            <button class="btn primary" type="submit">Tạo đề xuất cải tiến</button>
        </form>
        <h3>Lịch sử cải tiến</h3><div class="row wraprow">${specialHistoryButton('Kho đề xuất cải tiến','evolution',id,scope)}${specialHistoryButton('Kho tín hiệu','evolution_signal',id,scope)}</div>
        ${r.proposals.map(p=>`<article class="card"><div class="row between wraprow"><strong>${esc(evolutionLabels[p.data.field]||p.data.field)}</strong><span class="tag">${esc(({pending:'Chờ duyệt',applied:'Đã áp dụng',rejected:'Từ chối',rolled_back:'Đã khôi phục'})[p.state]||p.state)}</span></div>
        <p>${esc(p.data.reason)}</p>${p.data.signal_link?detail('Tín hiệu nguồn','#'+p.data.signal_link.signal+' · '+p.data.signal_link.flags.map(f=>evolutionSignals[f.code]||f.code).join(' · ')):''}<small>Nguồn: ${esc(p.data.source)} · ${esc(p.data.model||'Chủ sở hữu')}</small><pre class="artifact-pre">${esc(p.data.evidence)}</pre>
        <div class="compare"><div><h3>Trước</h3><pre class="artifact-pre">${esc(evoText(p.data.before))}</pre></div><div><h3>Sau</h3><pre class="artifact-pre">${esc(evoText(p.data.after))}</pre></div></div>
        ${p.data.advice?`<h3>Phản biện E3 (tham khảo)</h3>${detail('Model',p.data.advice.model)}${detail('Khuyến nghị',p.data.advice.recommend?'Có cơ sở đề xuất':'Cần xem xét thêm')}<p>${esc(p.data.advice.summary)}</p><small>${esc((p.data.advice.risks||[]).join(' · '))}</small>`:''}${p.state==='pending'&&!p.data.advice?btn('Phản biện AI','evo-advice','shield-check','outline',p.id):''}${(p.data.decisions||[]).map(v=>detail(v.action,v.reason)).join('')}
        ${p.state==='pending'?btn('Áp dụng','evo-apply','check','primary',p.id)+btn('Từ chối','evo-reject','close','outline',p.id):p.state==='applied'?btn('Khôi phục','evo-rollback','history','outline',p.id):''}</article>`).join('')||'<small>Chưa có đề xuất cải tiến.</small>'}
    </div>`);
}
let releaseView=[];
async function openReleaseCandidates(){
    releaseView=await api('release-candidates');
    show('Ứng viên nâng cấp hệ thống',`<div class="stack">${specialHistoryButton('Kho ứng viên','release_candidate')}<small>Chỉ kiểm chứng metadata của CI đúng nhánh AI Workspace. Không phải phát hành chính thức, chưa xác minh API thật, không tự cài đặt hoặc thay đổi Production.</small>
    <form id="release-candidate-form" class="stack">${field('GitHub Actions run ID','run_id','','number')}${field('Commit SHA đầy đủ','sha')}<label class="checkline"><input type="checkbox" name="confirm" required> Kiểm tra gói CI trên GitHub.</label><button class="btn primary" type="submit">Kiểm tra ứng viên</button></form>
    ${releaseView.map(p=>`<article class="card"><div class="row between wraprow"><h3>${esc(p.data.sha.slice(0,12))}</h3><span class="tag">${esc(({pending:'Chờ duyệt',staging_approved:'Đã duyệt đánh giá staging',rejected:'Đã từ chối'})[p.state]||p.state)}</span></div>
    ${detail('Commit',p.data.sha)}${detail('Run ID',p.data.run_id)}${detail('SHA-256 gói CI',p.data.archive_digest)}${detail('Hạn lưu trữ',p.data.expires_at)}${detail('Production','Đã chặn')}
    <a class="btn outline" href="https://github.com/capt4780/projifylab/actions/runs/${encodeURIComponent(p.data.run_id)}" target="_blank" rel="noopener noreferrer">Xem CI</a>
    ${p.state==='pending'?btn('Duyệt đánh giá staging','release-approve','check','primary',p.id)+btn('Từ chối','release-reject','close','outline',p.id):''}</article>`).join('')||'<small>Chưa có ứng viên.</small>'}</div>`);
}

async function openRDDrafts(){
    const drafts=await api('rd-drafts');
    show('R&D giao diện',`<div class="stack">${specialHistoryButton('Kho R&D','rd_draft')}<small>Thử nghiệm giới hạn: AI chỉ chọn 3 thông số khoảng cách/kích thước. Mỗi tác vụ tạo nhánh GitHub riêng và CI, không hợp nhất hoặc triển khai. Repository hiện công khai; không nhập dữ liệu doanh nghiệp, bí mật hoặc thông tin cá nhân vào brief.</small>
    <form id="rd-draft-form" class="stack" data-key="${crypto.randomUUID()}">${area('Brief kỹ thuật giao diện','brief','')}<label class="checkline"><input type="checkbox" name="confirm" required> Cho phép một lượt đề xuất AI có phí và tạo commit thử nghiệm công khai chỉ chứa token CSS.</label><button class="btn primary" type="submit">Tạo tác vụ R&D</button></form>
    ${btn('Làm mới trạng thái','rd-drafts','refresh','outline')}
    ${drafts.map(p=>`<article class="card"><strong>${esc(p.data.branch)}</strong>${detail('Trạng thái',p.state)}${detail('Checkpoint',p.data.stage)}${p.data.error?'<p>'+esc(p.data.error)+'</p>':''}
    ${p.data.before&&p.data.after?`<div class="compare">${['before','after'].map(k=>`<div><h3>${k==='before'?'Trước':'Sau'}</h3><div style="border:1px solid var(--line);border-radius:16px;padding:${Math.max(16,Math.min(24,Number(p.data[k].card_padding)||18))}px"><div style="display:flex;flex-wrap:wrap;gap:${Math.max(8,Math.min(14,Number(p.data[k].row_gap)||10))}px"><span>Giao diện mẫu</span><button class="btn primary" style="min-height:${Math.max(42,Math.min(48,Number(p.data[k].button_height)||42))}px" type="button">Thao tác</button></div></div><small>${esc(JSON.stringify(p.data[k]))}</small></div>`).join('')}</div><small>Minh họa 3 token, không phải staging thật.</small><p>${esc(p.data.reason||'')}</p>`:''}
    ${p.state==='published'?`<a class="btn outline" href="https://github.com/capt4780/projifylab/commit/${encodeURIComponent(p.data.commit)}" target="_blank" rel="noopener noreferrer">Xem commit</a><a class="btn outline" href="https://github.com/capt4780/projifylab/actions?query=branch%3A${encodeURIComponent(p.data.branch)}" target="_blank" rel="noopener noreferrer">Xem CI</a>${btn('Kiểm tra ứng viên CI','rd-candidate','shield-check','outline',p.id)}`:''}
    ${p.state==='interrupted'&&p.data.stage==='ref'?btn('Đối soát nhánh','rd-reconcile','history','outline',p.id):''}</article>`).join('')}</div>`);
}

const preflightLabels={ok:'Đạt phép kiểm tra',warning:'Cần xem xét',blocked:'Không đạt',not_configured:'Chưa kết nối',not_checked:'Chưa kiểm tra',stale:'Kết quả đã cũ'};
const preflightRuntime={php:'PHP',extensions:'PHP extensions',memory:'Giới hạn bộ nhớ',database:'Transaction InnoDB',https:'HTTPS',cron:'Cron',parallel:'Kết nối song song',worker:'Worker'};
async function openPreflight(report=null){
    const result=report||await api('preflight');
    show('Kiểm tra sẵn sàng hệ thống',`<div class="stack"><small>Chỉ kiểm tra metadata kết nối và môi trường hiện tại. Không gọi model tạo sinh, không tạo file, không sửa repository. Kết quả hết hiệu lực sau 1 giờ hoặc khi đổi cấu hình. Không phải nghiệm thu live đầy đủ.</small>
    <h3>Hosting</h3>${Object.entries(result.runtime).map(([k,v])=>detail(preflightRuntime[k]||k,(preflightLabels[v.status]||v.status)+' · '+v.value)).join('')}
    <h3>Dịch vụ Cloud</h3>${[['openrouter','OpenRouter'],['google','Google Drive'],['github','GitHub App']].map(([k,name])=>{const v=result.services[k]||{};return `<article class="card"><strong>${name}</strong>${detail('Trạng thái',preflightLabels[v.status]||v.status)}${v.checked_at?detail('Kiểm tra lúc',new Date(v.checked_at*1000).toLocaleString('vi-VN')):''}${Object.entries(v.facts||{}).map(([key,value])=>detail(key,String(value??'Không giới hạn hoặc không có dữ liệu'))).join('')}${btn('Kiểm tra '+name,'preflight-probe','refresh','outline',k)}</article>`}).join('')}
    <p class="muted">Phát hành: chưa đủ điều kiện. Còn cần kiểm thử AI, ghi/đọc file, CI bằng GitHub App, staging và khôi phục thật.</p></div>`);
}

let codeDraft=null;

let sourceCandidateView=null;
async function openSourceCandidates(project=pid){
    if(!project||project!==pid)return;
    const candidates=await api('source-candidates?project='+project);if(pid!==project)return;
    sourceCandidateView={project,candidates};
    show('Ứng viên mã nguồn',`<div class="stack"><small>Chỉ repository riêng tư độc lập có tên kết thúc -pla-sandbox. Phiên bản đã lưu, chỉ sửa file HTML/CSS/MD/TXT có sẵn. Không thêm/xóa file hoặc sửa workflow. Tạo Git object trước, chờ duyệt chính xác SHA mới tạo nhánh; nhánh mới có thể kích hoạt workflow push hiện có. Không có lệnh merge/deploy.</small>${btn('Làm mới','source-candidates','refresh','outline')}${btn('Kho lịch sử ứng viên','resource-open','history','outline','source_candidate:active:0')}
    ${candidates.map(n=>{const d=n.data;return `<article class="card"><strong>${esc(d.repo)}</strong>${detail('Phiên bản Drive','v'+d.version)}${d.task_origin?detail('Tác vụ AI đã nghiệm thu','#'+d.task_origin.task):''}${detail('Trạng thái',n.state)}${detail('Checkpoint',d.stage)}${detail('Base SHA',d.base)}${d.commit?detail('Commit SHA',d.commit):''}${detail('Nhánh',d.branch)}${d.changed?detail('File sửa',d.changed.join(' · ')):''}${d.error?'<p>'+esc(d.error)+'</p>':''}
    ${n.state==='awaiting_approval'?`<div class="row wraprow"><a href="https://github.com/${attr(d.repo)}/commit/${attr(d.commit)}" target="_blank" rel="noopener noreferrer">Xem commit ứng viên</a>${btn('Duyệt tạo nhánh','source-publish','shield-check','primary',n.id)}${btn('Từ chối','source-reject','close','outline',n.id)}</div>`:''}
    ${n.state==='interrupted'&&d.stage==='ref'?btn('Đối soát nhánh','source-reconcile','history','outline',n.id):''}
    ${d.abandon_digest?`<form class="stack" data-form="source-abandon" data-project="${project}" data-id="${n.id}" data-digest="${attr(d.abandon_digest)}"><small>Chưa tới bước tạo nhánh. Có thể còn Git object chưa đối soát; đóng ứng viên không xóa hoặc gửi lại các object này.</small><label class="field">Lý do đóng<input name="reason" required maxlength="400"></label><label class="checkline"><input name="confirm" type="checkbox" required> Xác nhận không tiếp tục ứng viên này</label><button type="submit" class="btn outline">Đóng ứng viên gián đoạn</button></form>`:''}
    ${n.state==='published'?`<a href="https://github.com/${attr(d.repo)}/tree/${attr(d.branch)}" target="_blank" rel="noopener noreferrer">Mở nhánh thử nghiệm</a>${btn('Tìm run đúng nhánh & SHA','source-runs','shield-check','outline',n.id)}${btn('Kiểm tra build','github-builds','shield-check','outline',d.published_snapshot)}`:''}</article>`;}).join('')||'<p>Chưa có ứng viên.</p>'}</div>`);
}


let githubStudioView=null;
async function openGitHubSnapshots(project=pid){
    if(!project||project!==pid){toast('Chọn dự án trước.');return;}
    const snapshots=await api('github-snapshots?project='+project);
    if(pid!==project)return;
    githubStudioView={project,snapshots};
    show('Nguồn GitHub & Build',`<div class="stack"><small>Chỉ đọc GitHub App. Chọn chính xác commit SHA và 1–20 đường dẫn file. Không tự push, không chạy workflow, không gửi mã nguồn tới AI. Nguồn nhập không đồng nghĩa toàn repository.</small>
    <form id="github-snapshot-form" class="stack" data-project="${project}" data-key="${crypto.randomUUID()}">${field('Repository (owner/repo)','repo')}${field('Commit SHA đầy đủ','commit')}${area('Đường dẫn file, mỗi dòng một file','paths','index.html\nassets/style.css')}<label class="checkline"><input name="confirm" type="checkbox" required> Xác nhận đọc file từ repository và commit này.</label><button class="btn primary" type="submit">Xác minh nguồn GitHub</button></form>
    <h3>Nguồn đã xác minh</h3>${btn('Kho snapshot','resource-open','history','outline','github_snapshot:active:0')}${snapshots.map(n=>`<article class="card"><strong>${esc(n.data.repo)}</strong><small>${esc(n.data.commit)} · ${n.data.files.length} file</small><div class="row wraprow">${btn('Nhập vào bản nháp','github-import','file','primary',n.id)}${btn('Kiểm tra build','github-builds','shield-check','outline',n.id)}</div><a href="https://github.com/${attr(n.data.repo)}/commit/${attr(n.data.commit)}" target="_blank" rel="noopener noreferrer">Xem commit</a></article>`).join('')||'<p>Chưa có nguồn GitHub.</p>'}</div>`);
}
let candidateRunsView=null;
async function openCandidateRuns(id){
    const project=pid,r=await api('source-candidates/'+id+'/runs?project='+project);
    if(pid!==project)return;
    candidateRunsView={id,project,snapshot:r.snapshot,runs:r.runs};
    show('Build sandbox · GitHub Actions',`<div class="stack"><small>${esc(r.branch)} · Chỉ chạy push đúng SHA. ${r.listing==='partial'?'Tối đa 20 run gần nhất.':''} Không kích hoạt workflow, không chạy mã trên hosting.</small>
    ${btn('Làm mới','source-runs','refresh','outline',id)}
    ${r.runs.map(v=>`<article class="card"><strong>Run #${v.run_id} · attempt ${v.run_attempt}</strong>${detail('Workflow',v.workflow)}${detail('Trạng thái',v.status)}${detail('Kết luận',v.conclusion||'Chưa có')}${detail('Commit',v.commit)}${btn('Xác minh metadata & artifact','source-run-observe','shield-check','outline',v.run_id)}</article>`).join('')||'<p>Chưa tìm thấy run push đúng nhánh và commit. Có thể repository không cấu hình workflow cho nhánh này.</p>'}
    ${btn('Quay lại ứng viên','source-candidates','history','outline')}</div>`);
}
let repairView=null;
async function openBuildDiagnostics(id){
    const project=pid,r=await api('github-build/'+id+'/diagnostics?project='+project);
    if(pid!==project)return;
    const p=r.report;repairView={project,id,digest:r.digest,report:p};
    show('Self-Fix · Phân tích lỗi build',`<div class="stack">${detail('Actions','Run #'+p.run+' · attempt '+p.attempt)}${detail('Commit',p.commit)}${detail('Gói mã','#'+p.bundle+' · v'+p.version)}${detail('Lượt sửa',p.depth+' / 3')}
    <small>Chỉ metadata job/step thất bại; ${p.listing==='partial'?'danh sách chưa đầy đủ.':'không có nội dung log chi tiết.'} AI có thể cần thêm bằng chứng. Không tự khởi chạy lại build.</small>
    ${p.jobs.map(j=>`<section class="card"><strong>${esc(j.name)}</strong>${detail('Kết luận',j.conclusion)}${j.steps.map(t=>detail('Step '+t.number, t.name+' · '+t.conclusion)).join('')}</section>`).join('')||'<p>Không tìm thấy job lỗi trong trang metadata.</p>'}
    <form id="self-fix-form" class="stack">
    ${area('Đoạn log đã loại bỏ bí mật (không bắt buộc)','excerpt','','Tối đa 3.000 byte. Chỉ dán phần liên quan; xóa token, mật khẩu, URL riêng và dữ liệu cá nhân.')}
    <label class="checkline"><input type="checkbox" name="share_diagnostics" required> Tôi đã kiểm tra và đồng ý gửi metadata lỗi cùng đoạn log đã lọc đến OpenRouter (có chi phí AI).</label>
    <label class="checkline"><input type="checkbox" name="share_code" required> Tôi đồng ý gửi đúng phiên bản mã đã chọn và giữ RACI-VS của tác vụ gốc. AI chỉ đề xuất sửa; lưu phiên bản và tạo nhánh vẫn cần duyệt riêng.</label>
    <button type="submit" class="btn primary">Tạo tác vụ Self-Fix</button></form>
    ${btn('Quay lại build','github-builds','history','outline',p.snapshot)}</div>`);
}
async function openGitHubBuilds(snapshot,project=pid){
    if(project!==pid)return;
    const list=await api('github-snapshots/'+snapshot+'/builds?project='+project);
    if(pid!==project)return;
    githubStudioView={...githubStudioView,project};
    show('Bằng chứng GitHub Actions',`<div class="stack"><small>Chỉ kiểm tra metadata của run đúng commit nguồn. Không phải build bản nháp, không kiểm tra bytes artifact, không tự triển khai. Kết quả là lần quan sát gần nhất, có thể thay đổi khi rerun.</small>
    <form id="github-build-form" class="stack" data-project="${project}" data-snapshot="${snapshot}">${field('Actions run ID','run_id','','number')}${field('Đường dẫn workflow','workflow','.github/workflows/build.yml')}<label class="checkline"><input name="confirm" type="checkbox" required> Xác nhận kiểm tra run đã có.</label><button type="submit" class="btn primary">Kiểm tra / cập nhật build</button></form>
    ${btn('Kho bằng chứng build','resource-open','history','outline','github_build:active:0')}${list.map(n=>{const v=n.data;return `<article class="card"><strong>Run #${v.run_id} · attempt ${v.run_attempt}</strong>${detail('Trạng thái',v.status)}${detail('Kết luận GitHub',v.conclusion||'Chưa có')}${detail('Commit',v.commit)}${detail('Workflow',v.workflow)}${detail('Kiểm tra lúc',v.checked_at)}${v.status==='completed'&&v.conclusion==='failure'?btn('Phân tích lỗi ứng viên AI','build-diagnostics','code','outline',n.id):''}<a href="https://github.com/${attr(v.repo)}/actions/runs/${v.run_id}" target="_blank" rel="noopener noreferrer">Mở GitHub Actions</a><h3>Artifact metadata (${esc(v.artifact_listing)})</h3>${(v.artifacts||[]).map(a=>`<div class="card"><strong>${esc(a.name)}</strong><small>${a.bytes} bytes · ${a.expired?'Đã hết hạn':'Chưa báo hết hạn'}</small><small>${esc(a.digest||'Chưa có checksum')} · Chưa kiểm chứng bytes</small></div>`).join('')||'<small>Không có artifact xác nhận.</small>'}</article>`;}).join('')||'<p>Chưa kiểm tra run nào.</p>'}${btn('Quay lại nguồn GitHub','github-snapshots','history','outline')}</div>`);
}
async function importGitHubSnapshot(id){
    const view=githubStudioView,n=view?.snapshots?.find(x=>x.id===Number(id));
    if(!n||view.project!==pid)return;
    const project=view.project,files=[];
    // One request per file. The draft is replaced only after every selected blob verifies.
    for(const entry of n.data.files){
        const r=await api('github-snapshots/'+n.id+'/file?'+new URLSearchParams({project,path:entry.path}));
        if(pid!==project)throw Error('Dự án đã thay đổi.');
        if(r.snapshot!==n.id||r.commit!==n.data.commit||r.path!==entry.path||r.blob!==entry.blob)throw Error('Nguồn file không khớp.');
        files.push({path:r.path,content:r.content});
    }
    codeDraft={id:0,project,title:n.data.repo.split('/')[1]+' '+n.data.commit.slice(0,12),base:0,versions:[],files,selected:0,key:crypto.randomUUID(),origin:{snapshot:n.id,repo:n.data.repo,commit:n.data.commit}};
    codeEditor();
}

async function codeBundles(){
    if(!pid){toast('Chọn dự án trước.');return;}
    const list=await api('code-bundles?project='+pid);
    show('Developer Studio',`<div class="stack"><small>Gói mã nguồn UTF-8, tối đa 20 file và 512 KiB. Lưu trên Drive, không chạy mã trên hosting.</small><div class="row wraprow">${btn('Tạo gói mã','code-new','plus','primary')}${btn('Nguồn GitHub & Build','github-snapshots','github','outline')}${btn('Ứng viên mã nguồn','source-candidates','git-branch','outline')}${btn('Lưu trữ gói mã','resource-open','history','outline','code_bundle:active:0')}</div>${list.map(n=>`<article class="card"><strong>${esc(n.title)}</strong><small>v${n.data.version} · ${n.data.file_count||0} file</small>${n.data.version?btn('Mở gói mã','code-open','code','outline',n.id):'<p>Chưa xác minh phiên bản đầu tiên. Giữ bản nháp hoặc tạo gói mới.</p>'}${btn('Đối soát phiên bản','code-revisions','history','outline',n.id+':0')}</article>`).join('')||'<p>Chưa có gói mã.</p>'}</div>`);
}
async function codeRevisions(bundle,before=0){
    const project=pid,r=await api('code-bundles/'+bundle+'/revisions?'+new URLSearchParams({project,before}));if(pid!==project)return;
    const form=(item,action,label)=>`<form class="stack" data-form="code-revision-resolve" data-id="${item.id}" data-bundle="${bundle}" data-project="${project}" data-before="${before}" data-action="${action}" data-digest="${attr(item.digest)}"><label class="field">Lý do<input name="reason" required maxlength="400"></label><label class="checkline"><input type="checkbox" name="confirm" required> ${action==='abandon'?'Xác nhận bỏ yêu cầu chưa xác minh; không xóa tệp Drive, không xác nhận tệp không tồn tại.':'Xác nhận đọc và đối soát đúng SHA; không tải tệp mới.'}</label><button type="submit" class="btn outline">${label}</button></form>`;
    show('Đối soát phiên bản nguồn',`<div class="stack"><small>Chỉ đối soát bằng đọc Drive hoặc đóng yêu cầu chưa xác minh. Không tự gửi lại dữ liệu.</small>${r.items.map(item=>`<article class="card stack"><strong>#${item.id} · ${esc(item.title)} · ${esc(item.state)}</strong>${detail('SHA-256',item.intent?.sha256||'Chưa có')}${detail('Drive ID',item.drive_id||'Chưa cấp')}${item.resolution?detail('Kết quả đối soát',item.resolution.remote_status):''}${item.state==='pending'?(item.drive_id?form(item,'reconcile','Đối soát Drive'):'')+form(item,'abandon','Đóng yêu cầu'):''}</article>`).join('')||'<p>Chưa có phiên bản.</p>'}<div class="row wraprow">${before?btn('Trang đầu','code-revisions','history','outline',bundle+':0'):''}${r.next?btn('Trang tiếp','code-revisions','chevron','outline',bundle+':'+r.next):''}${btn('Quay lại','code-bundles','history','outline')}</div></div>`);
}
function codeCapture(){
    const f=document.getElementById('code-form');if(!f||!codeDraft)return;
    codeDraft.title=f.elements.title.value;
    codeDraft.files[codeDraft.selected].content=f.elements.content.value;
}
function codeEditor(){
    const d=codeDraft;if(!d||d.project!==pid)return;
    show('Developer Studio · Mã nguồn',`<form id="code-form" class="stack">${field('Tên gói mã','title',d.title)}
    ${d.origin?`<small>Nguồn tham chiếu: ${esc(d.origin.repo)} @ ${esc(d.origin.commit.slice(0,12))}. Nội dung chỉnh sửa có thể khác nguồn; khi lưu sẽ xác minh lại.</small>`:''}<small>Phiên bản gốc v${d.base}${d.viewed&&d.viewed!==d.base?' · đang mở nội dung v'+d.viewed:''}. Lưu sẽ tạo phiên bản mới trên phiên bản gốc hiện tại. Không nhập mật khẩu hoặc API key.</small>
    <div class="row wraprow code-file-list">${d.files.map((f,i)=>btn(f.path,'code-select','file',i===d.selected?'primary':'outline',i)).join('')}</div>
    <label class="field">Mã nguồn · ${esc(d.files[d.selected].path)}<textarea class="artifact-editor" spellcheck="false" name="content">${esc(d.files[d.selected].content)}</textarea></label>
    <label class="field">Đường dẫn file mới<input name="new_path" placeholder="assets/style.css"></label><div class="row wraprow">${btn('Thêm file','code-add','plus','outline')}${btn('Xóa file đang chọn','code-remove','trash','outline')}${btn('Xem HTML tĩnh','code-preview','file','outline')}</div>
    <div id="code-preview" class="artifact-preview-host"></div>
    <button type="submit" class="btn primary">Lưu phiên bản mã nguồn</button>
    ${d.id?`<label class="field">Phiên bản đã lưu<select id="code-version">${d.versions.slice().reverse().map(v=>`<option value="${v.version}">v${v.version}</option>`).join('')}</select></label><div class="row wraprow">${btn('Mở phiên bản cũ','code-version-open','history','outline')}${btn('Khôi phục phiên bản','code-restore','history','outline')}${btn('Xuất ZIP phiên bản đã lưu','code-zip','file','outline')}${btn('Chuẩn bị commit sandbox','source-prepare','git-branch','outline')}</div>`:''}
    </form>`);
}
async function codeOpen(id,version=0){
    const r=await api('code-bundles/'+id+'?project='+pid+'&version='+version);
    codeDraft={id:r.bundle.id,project:pid,title:r.bundle.title,base:r.bundle.data.version,life:r.bundle.data.lifecycle_revision||0,viewed:r.version,versions:r.bundle.data.versions,origin:r.bundle.data.versions.find(v=>v.version===r.version)?.github_origin||null,files:r.files,selected:0,key:crypto.randomUUID()};
    codeEditor();
}
function codePreview(){
    codeCapture();const d=codeDraft;
    const source=d.files.find(f=>f.path==='index.html')?.content;
    if(source===undefined)throw Error('Cần index.html ở thư mục gốc.');
    // Detached template is inert; never resolve URLs from untrusted HTML.
    const template=document.createElement('template');template.innerHTML=source;
    const styles=[];
    for(const link of template.content.querySelectorAll('link[rel="stylesheet"]')){
        const name=(link.getAttribute('href')||'').replace(/^\.\//,'');
        const css=d.files.find(f=>f.path===name&&f.path.endsWith('.css'));
        if(css)styles.push(css.content);
    }
    // Keep HTML inert while sanitizing it; unlike parsing a standalone HTML document,
    // template contents cannot initiate fetches. Remove navigation and active elements.
    const tree=template.content;
    tree.querySelectorAll('script,meta,base,link,iframe,frame,object,embed,form,foreignObject,animate,set,animateTransform,animateMotion,template,audio,video,source,track,portal').forEach(node=>node.remove());
    tree.querySelectorAll('*').forEach(node=>{
        for(const attribute of [...node.attributes]){
            const name=attribute.name.toLowerCase(),value=attribute.value.trim();
            if(name.startsWith('on')||['action','formaction','ping','srcset','poster','background','data','target','srcdoc','is'].includes(name)||
                (['href','xlink:href','src'].includes(name)&&!value.startsWith('#')&&!/^data:image\/(?:png|jpeg|gif|webp);base64,/i.test(value)))
                node.removeAttributeNode(attribute);
            // No external or data URL navigation through anchors, including SVG.
            if(['href','xlink:href'].includes(name)&&!value.startsWith('#'))node.removeAttribute(name);
        }
    });
    const safe='<meta http-equiv="Content-Security-Policy" content="default-src &apos;none&apos;; style-src &apos;unsafe-inline&apos;; img-src data:; form-action &apos;none&apos;; base-uri &apos;none&apos;">'+template.innerHTML;
    const frame=document.createElement('iframe');frame.className='artifact-frame';frame.title='Xem trước HTML/CSS tĩnh';frame.setAttribute('sandbox','');
    frame.srcdoc=safe+styles.map(css=>'<style>'+css.replace(/<\/style/gi,'<\\/style')+'</style>').join('');
    document.getElementById('code-preview').replaceChildren(frame);
}
let memoryArchiveView=null;
let memorySearchView=null;
function memorySearchForm(result=null){
    const v=memorySearchView;if(!v)return;
    let output='';
    if(result){
        const more=result.next_before?btn('Tìm trong đoạn cũ hơn','memory-search-next','history','outline',result.next_before):'<small>Đã đến cuối các đoạn lưu trữ đang hoạt động.</small>';
        output=result.status==='empty'?'<p>Không có đoạn lưu trữ trong dự án.</p>':`<article class="card"><h3>${esc(result.conversation_title)}</h3>
        <small>Đoạn #${esc(result.segment)} · ${result.status==='unreadable'?'Không đọc được hoặc checksum không hợp lệ':result.match_count+' tin nhắn khớp'}</small>
        ${result.matches.map(m=>`<p><strong>${m.role==='user'?'Bạn':'ProjifyLab'}</strong> · ${esc(m.created)}</p><pre class="artifact-pre">${esc(m.excerpt)}</pre>`).join('')}
        ${result.match_count>result.matches.length?'<small>Mở đoạn để đọc những kết quả còn lại.</small>':''}
        ${result.status==='verified'?btn('Mở đoạn đã xác minh','memory-search-read','file','outline',result.segment):'<p class="error">Đoạn này chưa được tìm kiếm. Thử lại hoặc tiếp tục đoạn cũ hơn.</p>'}</article>${more}`;
    }
    show('Tìm lịch sử đã lưu trong dự án',`<form id="memory-search-form" class="stack"><small>Tìm cụm từ không phân biệt hoa thường, mỗi lần kiểm tra một đoạn Drive đã xác minh. Không gửi nội dung tới AI và không tải lại vào MySQL. Kết quả chỉ thuộc dự án đang chọn.</small>
        <label class="field">Từ khóa<input name="query" required minlength="2" maxlength="120" value="${attr(v.query||'')}" placeholder="Nhập cụm từ"></label>
        <button class="btn primary" type="submit">Tìm từ đoạn mới nhất</button></form><div class="stack" aria-live="polite">${output}</div>`);
    document.querySelector('#memory-search-form input')?.focus({preventScroll:true});
}
async function searchMemoryPage(query,before=0){
    const v=memorySearchView,pending=modal;
    if(!v||v.target!==cid||v.project!==pid)throw Error('Phạm vi đã đổi.');
    const result=await api('memory-search/'+v.target,'POST',{query,before});
    if(modal!==pending||memorySearchView!==v||v.target!==cid||v.project!==pid)return;
    memorySearchView={...v,query,result};
    memorySearchForm(result);
}
function showArchiveSegment(conversation,result,target=conversation){
    memoryArchiveView={conversation,segments:[],selected:{conversation:target,source:conversation,segment:result.segment,sha256:result.sha256}};
    show('Nội dung đã xác minh trên Drive',`<div class="stack"><small>SHA-256: ${esc(result.sha256)}</small>${target===cid?btn('Dùng cho yêu cầu chat tiếp theo','archive-attach','link','outline',result.segment)+'<small>AI nhận tối đa 6 tin nhắn phù hợp trong đoạn này, mỗi tin tối đa 2.000 ký tự. Chỉ gửi khi bạn xác nhận và gửi yêu cầu.</small>'+(conversation!==target?'<small>Nguồn: hội thoại khác cùng dự án #'+esc(conversation)+'.</small>':''):'<small>Chỉ đọc.</small>'}
    ${result.messages.map(m=>`<article class="card"><strong>${m.role==='user'?'Bạn':m.role==='assistant'?'ProjifyLab':'Hệ thống'}</strong><small>${esc(m.created)} · ${esc(m.model||'')}</small><pre class="artifact-pre">${esc(m.content)}</pre></article>`).join('')}</div>`);
}
function openMediaStudio(saved=null){
    if(!pid){toast('Chọn dự án trước.');return;}
    const project=pid;
    if(saved&&saved.parent!==project)throw Error('Timeline không thuộc dự án.');
    show('Professional Media Studio · Video ảnh','<div id="media-studio-host"></div>');
    const host=document.getElementById('media-studio-host');
    const guard=()=>{if(pid!==project||!host.isConnected)throw Error('Đã đổi phạm vi hoặc đóng Studio.');};
    const brands=files().filter(f=>f.parent===project&&f.data.category==='brand'&&/^[a-f0-9]{64}$/.test(f.data.sha256||'')&&f.data.width*f.data.height<=4000000).map(f=>({file:f.id,title:f.title,sha256:f.data.sha256}));
    disposeMediaStudio=window.PLA_MEDIA_STUDIO.mount(host,{
        saved,brands,
        readBrand:async id=>{guard();const result=await api('brand-image/'+id+'?'+new URLSearchParams({project}));guard();return result;},
        load:async(id,version)=>{guard();const result=await api('artifact/'+id+'?'+new URLSearchParams({version}));guard();if(result.artifact.parent!==project)throw Error('Timeline không thuộc dự án.');return result;},
        save:async data=>{guard();const result=await api('artifact','POST',{...data,project,format:'media'});if(pid===project){db.artifact=[result,...db.artifact.filter(a=>a.id!==result.id)];}guard();return result;}
    });
}
function workforceEvidenceUI(report,scope){
    const labels={signed_off:'Đã nghiệm thu',checks_passed:'Đạt tiêu chí, chưa nghiệm thu',checks_failed:'Bằng chứng chưa đạt',draft_only:'Có bản nháp, chưa kiểm định',no_draft:'Chưa có bản nháp AI xác nhận',stopped:'Dừng / lỗi / gián đoạn',unverified:'Không đủ dữ liệu đối soát'};
    return `<div class="stack"><p class="muted">${esc(scope)} · ${report.sample_size} tác vụ mới nhất (tối đa ${report.limit})${report.truncated?' · Còn lịch sử ngoài mẫu':''}. Chỉ tính tác vụ có đúng một R trong hội thoại và dự án đang hoạt động.</p>
    ${report.project?btn('Xem toàn doanh nghiệp','workforce-evidence-enterprise','building','outline',report.agent):pid?btn('Xem dự án hiện tại','workforce-evidence','folder','outline',report.agent):''}
    <div class="card">${Object.entries(labels).map(([key,label])=>detail(label,report.counts[key])).join('')}</div>
    <p class="muted">Đạt tiêu chí nghĩa là máy chủ đánh giá dữ liệu do chủ sở hữu cung cấp; nghiệm thu là xác nhận của chủ sở hữu. Không phải điểm năng lực, bài thi chuyên ngành hay bằng chứng AI tự kiểm thử. Lỗi/dừng không mặc định là lỗi chuyên môn.</p>
    <h3>Model tạo bản nháp được ghi nhận</h3>${report.models.map(m=>detail(m.model,m.tasks+' tác vụ')).join('')||'<p class="muted">Chưa có bản nháp AI được xác nhận trong mẫu.</p>'}
    <h3>Nhật ký đối soát</h3>${report.records.map(r=>`<div class="listline"><div class="grow"><strong>Tác vụ #${esc(r.task)} · Dự án #${esc(r.project)}</strong><br><small>${esc(labels[r.outcome])} · ${esc(stateLabel[r.state]||r.state)}${r.model?' · '+esc(r.model):''}${r.independent_review?' · V độc lập đã thông qua bằng chứng':''}</small></div></div>`).join('')||'<p class="muted">Chưa có dữ liệu phù hợp.</p>'}</div>`;
}
let workforcePolicyView=null;
async function openWorkforcePolicy(id){
    const project=Number(id),enterprise=eid;
    if(!project||!find('project',project))throw Error('Chọn dự án đang hoạt động.');
    show('Ma trận quyền và quan hệ','<p class="status">Đang tải cơ cấu dự án…</p>');const pending=modal;
    const v=await api('workforce-policy/'+project+'?'+new URLSearchParams({enterprise}));
    if(modal!==pending||eid!==enterprise)return;
    workforcePolicyView=v;
    const names={R:'R – Thực hiện',A:'A – Chịu trách nhiệm',C:'C – Tham vấn',I:'I – Nhận thông tin',V:'V – Kiểm định',S:'S – Ký duyệt'};
    const toolNames={'drive.create_text_artifact':'Tạo tệp Drive','workspace.create_native':'Tạo Docs/Sheets/Slides','developer.create_code_bundle':'Tạo gói mã','developer.revise_code_bundle':'Sửa gói mã đã ghim'};
    const options=(m,selected)=>v.roster.filter(a=>a.id!==m.id).map(a=>`<option value="${a.id}" ${selected.includes(a.id)?'selected':''}>${esc(a.code+' · '+a.title)}</option>`).join('');
    show('Ma trận quyền · '+(find('project',project)?.title||project),`<form id="workforce-policy-form" class="stack">
       <p class="muted">Phân vai RACI-VS trên Objective, kế hoạch, hội thoại và cuộc họp AI. Giới hạn công cụ riêng cho từng dự án: chỉ R có quyền tại hồ sơ Công cụ và tại ma trận dự án mới được sử dụng. Quan hệ quản lý và phối hợp không kế thừa quyền; chủ sở hữu vẫn duyệt từng thao tác.</p>
       ${detail('Phiên bản',v.revision)}${detail('Nhân sự',v.roster.length)}
       <label class="checkline"><input type="checkbox" name="enabled" ${v.enabled?'checked':''}> Áp dụng ma trận bắt buộc (nhân sự mới chưa cấu hình sẽ không có quyền RACI).</label>
       <p class="muted">Bỏ áp dụng sẽ trở về phân vai theo đội dự án và quyền công cụ cấp hồ sơ. Ma trận bật nhưng chưa chọn công cụ sẽ chặn thao tác công cụ; thay đổi phiên bản làm mất hiệu lực tác vụ cũ. Các gợi ý dựa trên nhóm mã chức danh, không phải đánh giá năng lực; cần chủ sở hữu kiểm tra trước khi lưu.</p>
       ${v.roster.length>v.limit?'<p class="error">Đội dự án vượt giới hạn cấu hình 100 nhân sự.</p>':v.roster.map(m=>`<details class="card" data-policy-member="${m.id}"><summary>${esc(m.code+' · '+m.title)} · ${esc(m.department||'Chưa có phòng ban')}</summary>
       <div class="stack"><p class="muted">Quyền hiệu lực hiện tại: ${esc(m.roles.join(', ')||'Không có')}</p>
       ${Object.entries(names).map(([r,label])=>`<label class="checkline"><input type="checkbox" name="role" value="${r}" ${(m.configured_roles||m.suggested_roles).includes(r)?'checked':''}> ${esc(label)}</label>`).join('')}
       ${btn('Dùng gợi ý chức danh','workforce-policy-suggest','spark','outline',m.id)}
       <h4>Công cụ được phép trong dự án</h4><small>Hiệu lực: ${esc((m.effective_tools||[]).map(t=>toolNames[t]||t).join(', ')||'Không có')}</small>
       ${Object.entries(toolNames).map(([t,label])=>`<label class="checkline"><input type="checkbox" name="project_tool" value="${attr(t)}" ${(m.configured_tools||[]).includes(t)?'checked':''}> ${esc(label)} · ${(m.global_tools||[]).includes(t)?'hồ sơ đã cấp':'hồ sơ chưa cấp'}</label>`).join('')}
       <label class="field">Báo cáo trực tiếp<select name="manager"><option value="0">Không có</option>${options(m,[m.manager])}</select></label>
       <label class="field">Phối hợp trực tiếp (tối đa 20)<select name="collaborators" multiple>${options(m,m.collaborators)}</select></label>
       </div></details>`).join('')}
       <label class="checkline"><input type="checkbox" name="confirm" required> Tôi đã kiểm tra toàn bộ ma trận; đồng ý áp dụng thay đổi quyền và quan hệ, kể cả tác vụ đang chờ.</label>
       <button type="submit" class="btn primary" ${v.roster.length>v.limit?'disabled':''}>Lưu ma trận</button></form>`);
}
let knowledgeView=null,knowledgeDrivePreview=null;
const knowledgeAvailability={available:'Cho phép chọn',private:'Riêng tư',archived:'Đã lưu trữ',expired:'Hết hiệu lực',stale:'Metadata tệp đã đổi'};
function knowledgeClassification(c={}){
    return `${field('Nhãn chuyên môn (tối đa 8, cách nhau bằng dấu phẩy)','tags',(c.tags||[]).join(', '))}
        <label>Hiệu lực đến (theo múi giờ website; để trống nếu không giới hạn)<input type="date" name="valid_until" value="${attr(c.valid_until||'')}"></label>`;
}
function knowledgeClassificationInput(d){
    return {tags:(d.tags||'').split(',').map(t=>t.trim()).filter(Boolean),valid_until:d.valid_until||''};
}
async function openAgentKnowledge(id){
    const agent=Number(id),enterprise=eid,project=pid;
    if(!project)throw Error('Chọn dự án trước khi quản lý kiến thức riêng.');
    show('Kiến thức riêng','<p class="status">Đang tải ghi chú…</p>');const pending=modal;
    const v=await api('agent-knowledge/'+agent+'?'+new URLSearchParams({enterprise,project}));
    if(modal!==pending||eid!==enterprise||pid!==project)return;
    knowledgeView=v;
    const edit=n=>`<form class="stack card" id="agent-knowledge-save-${n?.pin.id||0}" data-form="agent-knowledge-save" data-id="${n?.pin.id||0}">
        ${field('Tiêu đề','title',n?.title||'')}${area('Nguồn tham chiếu','source',n?.data.source||'')}${n?.data.drive?detail('Tài liệu Drive · SHA-256',n.data.drive.sha256):area('Nội dung (tối đa 4.000 ký tự)','content',n?.data.content||'')}
        ${knowledgeClassification(n?.data.classification)}
        <label class="checkline"><input type="checkbox" name="share_ai" ${n?.data.share_ai?'checked':''}> Cho phép chọn nội dung này cho tác vụ AI (vẫn cần xác nhận riêng mỗi lần).</label>
        ${n?`<label class="checkline"><input type="checkbox" name="archive" ${n.state==='archived'?'checked':''}> Lưu trữ và thu hồi quyền chia sẻ ngay khi lưu</label>`:''}
        <button class="btn primary" type="submit">${n?'Lưu phiên bản mới':'Thêm ghi chú'}</button></form>`;
    show('Kiến thức riêng · '+(find('agent',agent)?.data.code||agent),`<div class="stack"><p class="muted">Phạm vi: ${esc(prj()?.title||project)}. Ghi chú và tài liệu Drive chỉ chủ sở hữu quản lý. Nội dung Drive không sao chép vào kho ghi chú. Không nhập mật khẩu, khóa API hay dữ liệu nhạy cảm. Không tự truy xuất trong chat, họp hoặc lập kế hoạch.</p>
        <details class="card"><summary>Thêm ghi chú chuyên môn</summary>${edit(null)}</details>
        <form id="agent-knowledge-drive-preview" class="stack card"><h3>Thêm tài liệu Drive</h3><p class="muted">TXT/CSV và DOCX/XLSX/PPTX đã tải vào kho kiến thức dự án. Nếu tệp đổi, lưu trữ tham chiếu cũ và thêm phiên bản mới.</p>
        <label>Tài liệu<select name="file" required><option value="">Chọn tài liệu</option>${(v.files||[]).map(x=>`<option value="${x.id}">${esc(x.title)} · ${esc(x.format)}</option>`).join('')}</select></label>
        <button class="btn" type="submit">Xem trước phiên bản</button></form>
        <form id="agent-knowledge-recommend" class="stack card"><h3>Đề xuất kiến thức theo nhiệm vụ</h3><p class="muted">Tìm theo tiêu đề, nhãn chuyên môn, nguồn và ghi chú. Không đọc hàng loạt Drive hay gọi AI; chỉ gợi ý nguồn được cấp quyền và còn hiệu lực.</p>
        <label>Mô tả nhiệm vụ<textarea name="query" maxlength="600" required placeholder="Ví dụ: quy trình chăm sóc khách hàng"></textarea></label>
        <button type="submit" class="btn">Tìm nguồn phù hợp</button>
        <div id="knowledge-recommendations" aria-live="polite" tabindex="-1"></div></form>
        <form id="agent-knowledge-search-drive" class="stack card"><h3>Tìm sâu trong tài liệu Drive</h3><p class="muted">Đọc tối đa 3 phiên bản đã ghim, chỉ trả trích đoạn khớp từ khóa. Không gửi AI, không lưu nội dung, không tự chọn tài liệu cho tác vụ.</p>
        <label class="field">Từ khóa<input name="query" required maxlength="600"></label>
        ${v.notes.filter(n=>n.data.drive&&n.availability==='available').map(n=>`<label class="checkline"><input type="checkbox" name="search_pin" value="${n.pin.id}"> ${esc(n.title)} · v${n.pin.version}</label>`).join('')||'<p class="muted">Chưa có tài liệu Drive được cấp quyền.</p>'}
        <label class="checkline"><input type="checkbox" name="confirm_read" required> Xác nhận đọc các phiên bản đã chọn từ Drive.</label><button class="btn" type="submit">Tìm trong nội dung</button><div id="knowledge-drive-results" aria-live="polite" tabindex="-1"></div></form>
        <form id="agent-knowledge-task" class="stack card"><h3>Giao tác vụ với kiến thức</h3><p class="muted">Chọn từ 1 đến 3 nguồn đang có quyền. Đầu ra có thể chứa nội dung đã chọn.</p>
        ${v.notes.filter(n=>n.availability==='available').map(n=>`<label class="checkline"><input type="checkbox" name="knowledge" value="${n.pin.id}"> ${esc(n.title)} · v${n.pin.version}</label>`).join('')||'<p>Chưa có nguồn được cấp quyền.</p>'}
        <button class="btn primary" type="submit">Lập tác vụ</button></form>
        <h3>Kho ghi chú · ${v.notes.length}</h3>${v.notes.map(n=>`<details class="card"><summary>${esc(n.title)} · v${n.pin.version} · ${esc(knowledgeAvailability[n.availability]||'Không khả dụng')}</summary>${edit(n)}
        ${(n.data.history||[]).map(h=>`<details><summary>Phiên bản ${h.pin.version} · ${esc(h.title)}</summary>${detail('Nguồn',h.source)}${h.drive?detail('SHA-256',h.drive.sha256):detail('Nội dung',h.content)}</details>`).join('')}</details>`).join('')||'<p class="muted">Chưa có ghi chú.</p>'}</div>`);
}
let workforceBenchmarkView=null;
async function openWorkforceBenchmark(id){
    const person=find('agent',Number(id));if(!person||person.parent!==eid)throw Error('Nhân sự không thuộc doanh nghiệp hiện tại.');
    const enterprise=eid;show('Bài thử chuyên môn','<p class="status">Đang tải bộ đề…</p>');const pending=modal;
    let v;try{v=await api('workforce-benchmark/'+person.id+'?'+new URLSearchParams({enterprise}));}catch(e){if(modal===pending)show('Bài thử chuyên môn','<p class="error">'+esc(e.message)+'</p>');return;}
    if(modal!==pending||eid!==enterprise)return;
    workforceBenchmarkView=v;
    const gpt=v.models.filter(m=>m.startsWith('openai/')),gemini=v.models.filter(m=>m.startsWith('google/'));
    const options=arr=>arr.map(m=>`<option value="${attr(m)}">${esc(m)}</option>`).join('');
    const titles=Object.fromEntries(v.suites.map(x=>[x.track,x.title]));
    const busyRun=v.runs.some(r=>['queued','running'].includes(r.state));
    const assessment=v.assessment||{},assessmentLabels={no_track:'Chưa có bộ đề đúng mã chức danh',no_current_evidence:'Chưa có kết quả đúng phiên bản hồ sơ trong 10 lượt gần nhất',invalid_evidence:'Bằng chứng không nhất quán',observed_gap:'Phát hiện điểm cần rà soát',synthetic_pass:'Đạt trên bộ đề giả lập'};
    const gapLabels={exercise_errors:'Có câu sai hoặc thiếu',review_unconfirmed:'Phản biện chưa khớp hoặc không hợp lệ',none_observed:'Không thấy lỗi trong bộ đề'};

    show('Bài thử chuyên môn · '+person.data.code,`<div class="stack"><p class="muted">Bài tập giả lập theo nhóm chức danh, gắn với hồ sơ do chủ sở hữu chọn. Không gửi hồ sơ, dữ liệu doanh nghiệp hoặc công việc thật. Chỉ đo đúng/sai trên 2 bài cố định; không chứng minh năng lực toàn diện, không thay đổi điểm hoặc điều phối.</p>
    <p class="muted">${v.suites.length} nhóm chức danh · ${v.recommended_track?'Bộ đề gợi ý: '+esc(titles[v.recommended_track]):'Mã chức danh chưa có bộ đề tương ứng; chọn thủ công, không xem là xác minh chức danh.'}</p><section class="card stack"><h3>Đối soát bằng chứng chuyên môn</h3><strong>${esc(assessmentLabels[assessment.state]||'Chưa có dữ liệu')}</strong>
    ${assessment.run?detail('Lượt đối soát','#'+assessment.run):''}
    ${(assessment.models||[]).map(m=>detail(m.model,m.passed+'/'+m.total+' trường đúng · '+gapLabels[m.gap])).join('')}
    <p class="muted">Chỉ nhận kết quả đã hoàn tất, đúng mã chức danh và snapshot hồ sơ; không tự đổi model, quyền hoặc điểm chuyên môn. Chưa đủ bằng chứng không có nghĩa là chuyên môn yếu.</p></section>
    <h3>Bộ đề phiên bản ${esc(v.suite)}</h3>${v.suites.map(s=>`<details class="card"><summary>${esc(s.title)} · 2 bài</summary><ol>${s.prompts.map(p=>`<li>${esc(p)}</li>`).join('')}</ol></details>`).join('')}
    ${gpt.length&&gemini.length&&!busyRun?`<form id="workforce-benchmark-form" class="stack card" data-agent="${v.agent}" data-enterprise="${v.enterprise}" data-key="${crypto.randomUUID()}">
    <label class="field">Nhóm bài thử<select name="track">${v.suites.map(s=>`<option value="${attr(s.track)}" ${v.recommended_track===s.track?'selected':''}>${esc(s.title)}</option>`).join('')}</select></label>
    <label class="field">ChatGPT<select name="model_a">${options(gpt)}</select></label><label class="field">Gemini<select name="model_b">${options(gemini)}</select></label>
    <label class="checkline"><input type="checkbox" name="confirm" required> Đồng ý tối đa ${v.calls} lượt gọi có thể phát sinh phí: 4 lượt giải bài và 2 lượt phản biện chéo.</label><button class="btn primary" type="submit">Xếp hàng bài thử</button></form>`:`<p class="muted">${busyRun?'Đang có bài thử chờ hoặc chạy.':'Cần cấu hình cả ChatGPT và Gemini.'}</p>`}
    <div class="row"><h3>Lịch sử 10 lượt mới nhất</h3>${btn('Tải lại','workforce-benchmark','history','outline',v.agent)}${btn('Kho bài thử','benchmark-history','history','outline',v.agent+':active:0')}</div>
    ${v.runs.map(r=>{const d=r.data;return `<section class="card stack"><strong>#${r.id} · ${esc(titles[d.track]||d.track)} · ${esc(stateLabel[r.state]||r.state)}</strong>
    <small>${d.results.length+d.reviews.length}/${d.max_calls} lượt phản hồi · ${d.profile===v.profile?'Cùng snapshot hồ sơ':'Hồ sơ đã đổi từ lúc thử'}</small>
    ${detail('Model A',d.model_a)}${detail('Model B',d.model_b)}
    ${d.summary?detail('Tiêu chí A',d.summary.a.passed+'/'+d.summary.a.total)+detail('Tiêu chí B',d.summary.b.passed+'/'+d.summary.b.total):''}
    ${d.results.map(x=>`<div class="listline"><div class="grow"><strong>${esc(x.arm.toUpperCase())} · Bài ${x.case+1}</strong><br><small>${Object.entries(x.checks).map(([f,c])=>esc(f)+': '+esc(JSON.stringify(c.actual))+' '+(c.pass?'✓':'✗')).join(' · ')}</small></div></div>`).join('')}
    ${d.reviews.map(x=>`<div class="listline"><div class="grow"><strong>${esc(x.arm.toUpperCase())} phản biện ${esc(x.subject.toUpperCase())}</strong><br><small>${x.agrees===null?'Phản biện không hợp lệ':x.agrees?'Khớp với chấm máy chủ':'Không khớp với chấm máy chủ'} · ${esc(JSON.stringify(x.issues))}</small></div></div>`).join('')}
    ${d.failure?detail('Dừng an toàn',d.failure):''}${r.state==='queued'?btn('Dừng bài thử','workforce-benchmark-cancel','close','outline',r.id):''}</section>`;}).join('')||'<p class="muted">Chưa có bài thử chuyên môn.</p>'}</div>`);
}
async function openBenchmarkHistory(agent,state='active',before=0){
    const enterprise=eid,person=find('agent',Number(agent));
    if(!person||person.parent!==enterprise||!['active','archived'].includes(state))throw Error('Phạm vi không hợp lệ.');
    const r=await api('role-benchmark-history?'+new URLSearchParams({agent,enterprise,state,before}));
    if(eid!==enterprise)return;
    const form=(item,target,label)=>`<form class="stack" data-form="benchmark-history-transition" data-agent="${agent}" data-enterprise="${enterprise}" data-id="${item.id}" data-target="${target}" data-state="${state}" data-before="${before}" data-digest="${attr(item.digest)}"><label class="field">Lý do<input name="reason" required maxlength="400"></label><label class="checkline"><input type="checkbox" name="confirm" required> Xác nhận ${label.toLowerCase()}</label><button class="btn outline" type="submit">${label}</button></form>`;
    show('Kho bài thử · '+person.data.code,`<div class="stack"><small>Chỉ thay đổi hiển thị; giữ kết quả, trạng thái và bằng chứng. Đóng gián đoạn không xác nhận chi phí và không gọi lại model.</small>
    <div class="row wraprow">${['active','archived'].map(k=>btn(k==='active'?'Chưa lưu trữ':'Đã lưu trữ','benchmark-history','',state===k?'primary':'outline',agent+':'+k+':0')).join('')}</div>
    ${r.items.map(item=>`<article class="card stack"><strong>#${item.id} · ${esc(item.execution_state)}</strong>${item.can_close&&state==='active'?form(item,'close','Xác nhận gián đoạn'):''}${state==='archived'||item.can_archive?form(item,state==='archived'?'active':'archived',state==='archived'?'Khôi phục':'Lưu trữ'):'<small>Chưa đủ điều kiện lưu trữ.</small>'}</article>`).join('')||'<p>Không có bài thử.</p>'}
    <div class="row wraprow">${before?btn('Trang đầu','benchmark-history','history','outline',agent+':'+state+':0'):''}${r.next?btn('Trang tiếp','benchmark-history','chevron','outline',agent+':'+state+':'+r.next):''}${btn('Quay lại','workforce-benchmark','history','outline',agent)}</div></div>`);
}
const specialLabels={proposal:'Đề xuất hệ thống',release_candidate:'Ứng viên nâng cấp',rd_draft:'R&D',evolution:'Đề xuất cải tiến',evolution_signal:'Tín hiệu cải tiến',evolution_intent:'Lượt đề xuất AI'};
function specialHistoryButton(label,kind,parent=0,scope={enterprise:0,project:0},state='active',before=0,style='outline'){
    return btn(label,'special-history','history',style,[kind,parent,scope.enterprise||0,scope.project||0,state,before].join(':'));
}
async function openSpecialHistory(kind,parent,scope,state='active',before=0){
    if(!specialLabels[kind]||!['active','archived'].includes(state)||scope.enterprise&&(scope.enterprise!==eid||scope.project&&scope.project!==pid))throw Error('Phạm vi đã đổi.');
    const r=await api('special-history?'+new URLSearchParams({kind,parent,...scope,state,before}));
    if(scope.enterprise&&(scope.enterprise!==eid||scope.project&&scope.project!==pid))return;
    const form=(item,target,label)=>`<form class="stack" data-form="special-history-transition" data-kind="${attr(kind)}" data-parent="${parent}" data-enterprise="${scope.enterprise}" data-project="${scope.project}" data-id="${item.id}" data-target="${target}" data-state="${state}" data-before="${before}" data-digest="${attr(item.digest)}"><label class="field">Lý do<input name="reason" required maxlength="400"></label><label class="checkline"><input type="checkbox" name="confirm" required> Xác nhận ${label.toLowerCase()}</label><button class="btn outline" type="submit">${label}</button></form>`;
    show('Kho · '+specialLabels[kind],`<div class="stack"><small>Lưu trữ chỉ thay đổi hiển thị; giữ bằng chứng, quyết định và trạng thái. Xác nhận gián đoạn không xác nhận chi phí hay chạy lại AI/GitHub.</small>
    <div class="row wraprow">${['active','archived'].map(k=>specialHistoryButton(k==='active'?'Chưa lưu trữ':'Đã lưu trữ',kind,parent,scope,k,0,k===state?'primary':'outline')).join('')}</div>
    ${r.items.map(item=>`<article class="card stack"><strong>#${item.id} · ${esc(item.title)}</strong><small>${esc(item.execution_state)}</small>${kind==='evolution_signal'?specialHistoryButton('Lượt đề xuất AI','evolution_intent',item.id,scope):''}${item.can_close&&state==='active'?form(item,'close',item.execution_state==='queued'?'Hủy tác vụ chờ':'Xác nhận gián đoạn'):''}${state==='archived'||item.can_archive?form(item,state==='archived'?'active':'archived',state==='archived'?'Khôi phục':'Lưu trữ'):'<small>Chưa đủ điều kiện lưu trữ.</small>'}</article>`).join('')||'<p>Chưa có bản ghi.</p>'}
    <div class="row wraprow">${before?specialHistoryButton('Trang đầu',kind,parent,scope,state):''}${r.next?specialHistoryButton('Trang tiếp',kind,parent,scope,state,r.next):''}</div></div>`);
}
async function openSetupDraftHistory(before=0){
    const r=await api('setup-draft-history?before='+before);
    show('Kho bản nháp thiết lập',`<div class="stack"><small>Bản nháp đã bỏ vẫn có thể khôi phục thành bản mới; quyền AI phải xác nhận lại. Bản đã khởi tạo không thể chạy lại từ kho.</small>${btn('Lưu trữ bản nháp đã lưu','setup-draft-discard','archive','outline')}${r.items.map(item=>`<article class="card stack"><strong>${esc(item.name||'Bản nháp')}</strong><small>${esc(item.state==='consumed'?'Đã sử dụng':'Đã lưu trữ')} · ${esc(item.updated)}</small>${item.state==='archived'?`<form data-form="setup-draft-restore" data-id="${item.id}" data-digest="${attr(item.digest)}" class="stack"><label class="checkline"><input type="checkbox" name="confirm" required> Khôi phục bản mới, không cấp lại quyền AI</label><button class="btn outline" type="submit">Khôi phục</button></form>`:''}</article>`).join('')||'<p>Chưa có bản nháp lưu trữ.</p>'}${r.next?btn('Trang tiếp','setup-draft-history','chevron','outline',r.next):''}${btn('Quay lại thiết lập','setup-draft-return','history','outline')}</div>`);
}
async function openObservationHistory(policy,before=0){
    const project=pid,r=await api('model-observation-history?'+new URLSearchParams({project,policy,before}));if(pid!==project)return;
    show('Bằng chứng quan sát model',`<div class="stack"><small>Bằng chứng an toàn chỉ đọc. Lưu trữ chính sách không loại bỏ số liệu khỏi đánh giá an toàn hoặc tự kích hoạt lại chính sách.</small>${r.items.map(item=>`<article class="card stack"><strong>#${item.id} · ${esc(item.state)}</strong>${detail('Kết quả',item.outcome||'Chưa xác nhận')}${detail('Task',item.task??'—')}${detail('Token',item.tokens??'Chưa xác nhận')}${detail('Độ trễ (ms)',item.ms??'Chưa xác nhận')}</article>`).join('')||'<p>Chưa có quan sát.</p>'}${r.next?btn('Trang tiếp','observation-history','chevron','outline',policy+':'+r.next):''}${btn('Quay lại','resource-open','history','outline','model_route:active:0')}</div>`);
}
async function advancedAction(a,id){switch(a){
case 'workforce-policy':await openWorkforcePolicy(id);return true;
case 'workforce-policy-suggest':{
    const m=workforcePolicyView?.roster.find(x=>x.id===Number(id)),el=root.querySelector('[data-policy-member="'+Number(id)+'"]');
    if(m&&el)el.querySelectorAll('input[name="role"]').forEach(c=>c.checked=m.suggested_roles.includes(c.value));
    return true;
}
case 'agent-knowledge':await openAgentKnowledge(id);return true;
case 'observation-history':{const [policy,before]=String(id).split(':');await openObservationHistory(Number(policy),Number(before));return true;}
case 'setup-draft-history':await openSetupDraftHistory(Number(id||0));return true;
case 'setup-draft-discard':if(confirm('Lưu trữ bản nháp hiện tại?')){await api('setup-draft','DELETE');await openSetupDraftHistory();}return true;
case 'setup-draft-return':await setupStart();return true;
case 'special-history':{const [kind,parent,enterprise,project,state,before]=String(id).split(':');await openSpecialHistory(kind,Number(parent),{enterprise:Number(enterprise),project:Number(project)},state,Number(before));return true;}
case 'benchmark-history':{const [agent,state,before]=String(id).split(':');await openBenchmarkHistory(Number(agent),state,Number(before));return true;}
case 'workforce-benchmark':await openWorkforceBenchmark(id);return true;
case 'workforce-benchmark-cancel':{
    const v=workforceBenchmarkView,r=v?.runs.find(x=>x.id===Number(id));if(!r||v.enterprise!==eid)throw Error('Phạm vi đã đổi.');
    if(confirm('Dừng các lượt AI chưa thực thi?')){await api('workforce-benchmark/'+r.id+'/cancel','POST',{agent:v.agent,enterprise:v.enterprise,digest:r.digest,confirm:true});await openWorkforceBenchmark(v.agent);}return true;
}
case 'workforce-evidence':case 'workforce-evidence-enterprise':{
    const person=find('agent',Number(id));if(!person||person.parent!==eid)throw Error('Nhân sự không thuộc doanh nghiệp hiện tại.');
    const selectedProject=pid||0,project=a==='workforce-evidence-enterprise'?0:selectedProject;
    const scope=project?(find('project',project)?.title||'Dự án hiện tại'):(ent()?.title||'Doanh nghiệp hiện tại');
    const requestScope={enterprise:eid,project};show('Bằng chứng thực thi','<p class="status">Đang đối soát lịch sử tác vụ…</p>');const pending=modal;
    try{const report=await api('workforce-evidence/'+person.id+'?'+new URLSearchParams(requestScope));
        if(modal===pending&&eid===requestScope.enterprise&&(pid||0)===selectedProject)show('Bằng chứng thực thi · '+person.data.code,workforceEvidenceUI(report,scope));
    }catch(e){if(modal===pending)show('Bằng chứng thực thi','<p class="error">'+esc(e.message)+'</p>');}
    return true;
}
case 'carry-list':carryList();return true;
case 'carry-preview':await previewCarry(Number(id));return true;
case 'carry-remove':carrySelection=null;render();return true;
case 'attachment-list':attachmentList();return true;
case 'attachment-preview':await previewAttachment(id);return true;
case 'attachment-remove':attachmentSelection=attachmentSelection.filter(x=>!(x.conversation===cid&&x.reference.id===Number(id)));render();return true;
case 'chat-review':chatReview(id);return true;
case 'meeting-new':await meetingNew();return true;
case 'meeting-detail':await openMeetingDetail(id);return true;
case 'meeting-cancel':if(confirm('Hủy cuộc họp?')){await api('task/'+id,'PATCH',{action:'cancel'});await refresh();render();await openMeetingDetail(id);}return true;
case 'media-studio':openMediaStudio();return true;
case 'source-candidates':await openSourceCandidates();return true;
case 'source-from-task':{
    const task=find('task',id);
    if(!task||task.data.project!==pid||!task.data.signoff?.digest)return true;
    if(!confirm('Tạo Git object từ đúng kết quả AI đã nghiệm thu trên repository sandbox? Chưa tạo nhánh; cần duyệt SHA riêng.'))return true;
    await api('task-plan/'+id+'/source-candidate','POST',{project:pid,signoff:task.data.signoff.digest,confirm:true});
    await openSourceCandidates();return true;
}
case 'source-runs':await openCandidateRuns(Number(id));return true;
case 'build-diagnostics':await openBuildDiagnostics(Number(id));return true;
case 'source-run-observe':{
    const view=candidateRunsView,v=view?.runs.find(x=>x.run_id===Number(id));
    if(!v||view.project!==pid)return true;
    if(!confirm('Xác minh metadata của đúng run và artifact hiện có? Chỉ đọc GitHub.'))return true;
    await api('github-snapshots/'+view.snapshot+'/builds','POST',{project:view.project,run_id:v.run_id,workflow:v.workflow,confirm:true});
    await openGitHubBuilds(view.snapshot,view.project);return true;
}
case 'source-prepare':{
    const d=codeDraft,v=Number(document.getElementById('code-version').value);
    if(!d||d.project!==pid)return true;
    const origin=d.versions.find(x=>x.version===v)?.github_origin;
    if(!origin||origin.exact_selected_files||!/-pla-sandbox$/i.test(origin.repo))throw Error('Cần bản lưu đã sửa từ repo -pla-sandbox; không dùng bản nháp chưa lưu.');
    if(!confirm('Cho phép tạo Git tree/commit từ bản lưu v'+v+' trong '+origin.repo+'? Chỉ file tĩnh đã chọn; chưa tạo nhánh. Không có bí mật trong mã nguồn.'))return true;
    await api('source-candidates','POST',{project:d.project,bundle:d.id,version:v,base_lifecycle:d.life||0,request_key:crypto.randomUUID(),confirm:true});await openSourceCandidates(d.project);return true;
}
case 'source-publish':case 'source-reject':{
    const view=sourceCandidateView,n=view?.candidates.find(x=>x.id===Number(id));
    if(!n||view.project!==pid)return true;
    const publish=a==='source-publish';
    if(!confirm(publish?'Xác nhận đúng SHA '+n.data.commit+'. Repo này là sandbox riêng biệt, không dữ liệu/secret/luồng Production. Cho phép tạo nhánh mới và workflow push hiện có chạy (có thể phát sinh chi phí).':'Từ chối ứng viên này?'))return true;
    await api('source-candidates/'+n.id+'/review','POST',{project:view.project,digest:n.data.approval_digest,action:publish?'publish':'reject',confirm:true,sandbox_confirmed:publish});await openSourceCandidates(view.project);return true;
}
case 'source-reconcile':{
    const view=sourceCandidateView;if(!view||view.project!==pid)return true;
    await api('source-candidates/'+id+'/reconcile','POST',{project:view.project});await openSourceCandidates(view.project);return true;
}
case 'github-snapshots':await openGitHubSnapshots();return true;
case 'github-import':await importGitHubSnapshot(id);return true;
case 'github-builds':await openGitHubBuilds(Number(id));return true;
case 'code-revisions':{const [bundle,before]=String(id).split(':');await codeRevisions(Number(bundle),Number(before));return true;}
case 'code-bundles':await codeBundles();return true;
case 'code-new':codeDraft={id:0,project:pid,title:'',base:0,versions:[],selected:0,key:crypto.randomUUID(),files:[{path:'index.html',content:'<!doctype html><html><head><link rel="stylesheet" href="style.css"></head><body><h1>ProjifyLab</h1></body></html>'},{path:'style.css',content:'body { font-family: system-ui; }'}]};codeEditor();return true;
case 'code-open':await codeOpen(Number(id));return true;
case 'code-select':codeCapture();codeDraft.selected=Number(id);codeEditor();return true;
case 'code-add':{
    const path=document.getElementById('code-form').elements.new_path.value.trim();codeCapture();
    if(!/^[A-Za-z0-9_][A-Za-z0-9_.-]*(?:\/[A-Za-z0-9_][A-Za-z0-9_.-]*){0,7}$/.test(path)||codeDraft.files.length>=20||codeDraft.files.some(f=>f.path.toLowerCase()===path.toLowerCase()))throw Error('Tên file không hợp lệ, bị trùng hoặc vượt 20 file.');
    codeDraft.files.push({path,content:''});codeDraft.selected=codeDraft.files.length-1;codeEditor();return true;
}
case 'code-remove':codeCapture();if(codeDraft.files.length===1)throw Error('Cần ít nhất một file.');if(confirm('Xóa file khỏi bản nháp?')){codeDraft.files.splice(codeDraft.selected,1);codeDraft.selected=0;codeEditor();}return true;
case 'code-preview':codePreview();return true;
case 'code-version-open':{
    if(!confirm('Mở nội dung phiên bản đã lưu và bỏ bản nháp hiện tại?'))return true;
    await codeOpen(codeDraft.id,Number(document.getElementById('code-version').value));return true;
}
case 'code-restore':{
    const d=codeDraft,v=Number(document.getElementById('code-version').value);
    if(v>=d.base||!confirm('Khôi phục phiên bản cũ thành phiên bản mới, bỏ bản nháp hiện tại?'))return true;
    await api('code-bundles/'+d.id,'POST',{project:d.project,title:d.title,base_version:d.base,base_lifecycle:d.life||0,restore_version:v,confirm:true,request_key:crypto.randomUUID()});
    await codeOpen(d.id);return true;
}
case 'code-zip':{
    const d=codeDraft,v=Number(document.getElementById('code-version').value);
    const r=await api('code-bundles/'+d.id+'/zip?project='+d.project+'&version='+v);
    const bytes=Uint8Array.from(atob(r.base64),ch=>ch.charCodeAt(0));
    const url=URL.createObjectURL(new Blob([bytes],{type:'application/zip'})),link=document.createElement('a');link.href=url;link.download=r.filename;link.click();setTimeout(()=>URL.revokeObjectURL(url),1000);return true;
}
case 'preflight':await openPreflight();return true;
case 'preflight-probe':{
    if(!confirm('Kiểm tra kết nối chỉ đọc với dịch vụ đã chọn? Không gửi dữ liệu doanh nghiệp.'))return true;
    const r=await api('preflight','POST',{service:id,confirm:true});await openPreflight(r);return true;
}
case 'rd-drafts':await openRDDrafts();return true;
case 'rd-reconcile':await api('rd-drafts/'+id+'/reconcile','POST',{});await openRDDrafts();return true;
case 'rd-candidate':{
    const drafts=await api('rd-drafts'),draft=drafts.find(x=>x.id===Number(id));if(!draft||draft.state!=='published')return true;
    show('Ứng viên R&D',`<form id="release-candidate-form" class="stack" data-rd="${draft.id}">${field('GitHub Actions run ID','run_id','','number')}<input type="hidden" name="sha" value="${attr(draft.data.commit)}"><small>SHA: ${esc(draft.data.commit)}. Chỉ đánh giá staging.</small><label class="checkline"><input type="checkbox" name="confirm" required> Kiểm chứng CI của đúng commit.</label><button class="btn primary" type="submit">Kiểm tra ứng viên</button></form>`);return true;
}
case 'release-candidates':await openReleaseCandidates();return true;
case 'release-approve':case 'release-reject':{
    const p=releaseView.find(x=>x.id===Number(id));if(!p)return true;
    show('Xác nhận ứng viên nâng cấp',`<form id="release-review-form" class="stack" data-id="${p.id}" data-digest="${attr(p.digest)}" data-decision="${a==='release-approve'?'approve_staging':'reject'}"><small>SHA: ${esc(p.data.sha)}. Phê duyệt chỉ cho phép đánh giá staging, không triển khai.</small>${area('Lý do','reason','')}<label class="checkline"><input type="checkbox" name="confirm" required> Xác nhận đúng ứng viên và phạm vi.</label><button class="btn primary" type="submit">Xác nhận</button></form>`);return true;
}
case 'evo-open':await openEvolution(id);return true;
case 'system-health':await openSystemHealth();return true;
case 'performance-open':await openPerformance(Number(id)||30);return true;
case 'performance-back':await openSystemHealth(Number(id)||30);return true;
case 'performance-detail':performanceDetail(id);return true;
case 'trial-open':await openModelTrials(Number(id)||30);return true;
case 'trial-activate':trialDecision('activate',id);return true;
case 'trial-rollback':trialDecision('rollback',id);return true;
case 'trial-cancel':trialDecision('cancel',id);return true;
case 'trial-acknowledge':trialDecision('acknowledge',id);return true;
case 'evo-monitor':await openEvolutionMonitor();return true;
case 'evo-monitor-next':if(monitorView)await openEvolutionMonitor(Number(id),monitorView.scope);return true;
case 'evo-monitor-propose':await openSignalProposal(id);return true;
case 'evo-monitor-open':{
    const v=monitorView,s=v?.signals.find(x=>x.id===Number(id));if(s)await openEvolution(s.target,{enterprise:v.scope.enterprise,project:s.project});return true;
}
case 'evo-monitor-dismiss':{
    const v=monitorView,s=v?.signals.find(x=>x.id===Number(id));if(!s||!confirm('Bỏ qua tín hiệu này cho đến khi điều kiện thay đổi?'))return true;
    await api('evolution-signals/'+s.id+'/dismiss','POST',{enterprise:v.scope.enterprise,project:s.project,digest:s.digest,confirm:true});await openEvolutionMonitor(0,v.scope);return true;
}
case 'evo-compare':await openEvolutionCompare(id);return true;
case 'evo-workforce':await openWorkforceEvolution(id);return true;
case 'evo-scan':await scanEvolution();return true;
case 'evo-scan-next':if(evolutionScan)await scanEvolution(Number(id),{enterprise:evolutionScan.enterprise,project:evolutionScan.project});return true;
case 'evo-scan-open':{
    const x=evolutionScan?.signals.find(s=>s.target===Number(id));
    if(x)await openEvolution(x.target,{enterprise:evolutionScan.enterprise,project:x.project});return true;
}
case 'evo-advice':{
    const view=evolutionView,p=view?.proposals.find(x=>x.id===Number(id));
    if(!p||!confirm('Gửi nội dung trước/sau, nguồn và bằng chứng đến model phản biện? Có thể phát sinh chi phí. Phản biện không phê duyệt thay bạn.'))return true;
    await api('evolution-advice/'+p.id,'POST',{...view.scope,digest:p.digest,share_evidence:true});await openEvolution(view.target,view.scope);return true;
}
case 'evo-apply':case 'evo-reject':case 'evo-rollback':{
    const view=evolutionView,p=view?.proposals.find(x=>x.id===Number(id));
    if(!p)return true;
    const action=a.slice(4);
    show(({apply:'Phê duyệt cải tiến',reject:'Từ chối cải tiến',rollback:'Khôi phục phiên bản'})[action],`<form id="evolution-review" class="stack" data-id="${p.id}" data-target="${view.target}" data-action="${attr(action)}" data-digest="${attr(p.digest)}" data-enterprise="${view.scope.enterprise}" data-project="${view.scope.project}"><small>Chỉ xác nhận đúng nội dung đã xem. Không cấp thêm quyền hoặc thay đổi danh tính nhân sự.</small>${area('Lý do quyết định','reason','')}<label class="checkline"><input type="checkbox" name="confirmed" required> Tôi xác nhận quyết định cho phiên bản này.</label><button class="btn primary" type="submit">Xác nhận</button></form>`);return true;
}
case 'benchmark':{
    const runs=await api('benchmark');
    show('Benchmark model',`<form id="benchmark-form" class="stack">
        ${field('Model ID cụ thể','model',settings.model==='openrouter/auto'?'':settings.model)}
        <label class="checkline"><input type="checkbox" name="approved" required> Chấp nhận chi phí của một lần gọi benchmark</label>
        <button class="btn primary" type="submit">Đưa vào hàng đợi</button>
    </form>`+runs.map(run=>`<div class="card"><h3>${esc(run.data.exact_model||run.data.model)}</h3>
        ${detail('Trạng thái',stateLabel[run.state]||run.state)}
        ${run.state==='done'?detail('Số kiểm tra đạt',run.data.passed+'/'+run.data.total)+detail('Độ trễ',run.data.latency_ms+' ms')+Object.entries(run.data.case_results).map(([key,result])=>detail(key,result.passed?'Đạt':'Sai')).join(''):''}
        ${run.data.error?`<p class="error">${esc(run.data.error)}</p>`:''}</div>`).join(''));
    return true;
}
case 'memory-segments':case 'memory-archive-next':{
    const conversation=a==='memory-segments'?cid:memoryArchiveView?.conversation;
    if(!conversation)return true;
    const before=a==='memory-archive-next'?Number(id):0;
    const data=await api('memory-archive/'+conversation+'?before='+before);
    memoryArchiveView={conversation,segments:data.segments};
    show('Lịch sử trên Google Drive',`<div class="stack"><small>Đọc trực tiếp từng đoạn đã xác minh. Có thể giữ 100 tin nhắn mới nhất trên MySQL và giải phóng bản sao cũ sau khi xác nhận. Nếu Drive mất kết nối, đoạn đã giải phóng không đọc được cho đến khi kết nối lại.</small>
    ${btn('Tìm lịch sử trong dự án','memory-search','search','outline')}
    ${data.segments.map(s=>`<article class="card"><strong>${esc(s.title)}</strong><small>${esc(s.data.verified_at||'')} · ${s.data.compacted_at?'Chỉ lưu trên Drive':'Có thể còn bản sao MySQL'}</small><div class="row wraprow">${btn('Đọc đoạn','memory-archive-read','file','outline',s.id)}${btn('Khôi phục MySQL','memory-restore','history','outline',s.id)}${!s.data.compacted_at?btn('Giải phóng bản sao','memory-compact','cloud','outline',s.id):''}</div></article>`).join('')||'<p>Chưa có đoạn đã xác minh.</p>'}
    ${data.next_before?btn('Trang cũ hơn','memory-archive-next','history','outline',data.next_before):''}</div>`);
    return true;
}
case 'setup-catalog-open':await openSetupCatalog();return true;
case 'setup-catalog-preview':await openSetupCatalog(String(id));return true;
case 'setup-catalog-apply':applySetupCatalog(String(id));return true;
case 'setup-catalog-back':setupCatalogSelection=null;setupRender();return true;
case 'record-history':await openRecordHistory(Number(id));return true;
case 'knowledge-snapshots':{const [record,before=0]=String(id).split(':').map(Number);await openKnowledgeSnapshots(record,before);return true;}
case 'knowledge-snapshot-read':await openKnowledgeSnapshot(Number(id));return true;
case 'record-history-next':{const [record,before]=String(id).split(':').map(Number);await openRecordHistory(record,before);return true;}
case 'brand-catalog':await openBrandCatalog();return true;
case 'brand-version-read':{const [catalog,version]=String(id).split(':').map(Number);await openBrandVersion(catalog,version);return true;}
case 'task-lifecycle-open':{const [scope,state,before]=String(id).split(':');await openTaskLifecycle(scope,state,Number(before||0));return true;}
case 'task-lifecycle-detail':{const scope=pid,t=await api('task/'+Number(id));if(pid!==scope)return true;db.task=db.task.filter(x=>x.id!==t.id);db.task.unshift(t);taskDetail(t.id);return true;}
case 'resource-open':{const [kind,state,before]=String(id).split(':');await openResourceLifecycle(kind,state,Number(before||0));return true;}
case 'knowledge-conflicts':await openKnowledgeConflicts();return true;
case 'knowledge-compare':openKnowledgeCompare();return true;
case 'skill-runtime':case 'skill-runtime-configure':skillRuntime(Number(id),a==='skill-runtime-configure');return true;
case 'memory-search':{
    if(!cid||!pid)return true;
    memorySearchView={target:cid,project:pid,query:''};memorySearchForm();return true;
}
case 'memory-search-next':{
    const v=memorySearchView;
    if(v?.result?.next_before===Number(id))await searchMemoryPage(v.query,Number(id));
    return true;
}
case 'memory-search-read':{
    const v=memorySearchView,pending=modal,r=v?.result;
    if(!v||v.target!==cid||v.project!==pid||r?.segment!==Number(id)||r.status!=='verified')return true;
    const result=await api('memory-archive/'+r.conversation+'?segment='+r.segment);
    if(modal!==pending||v!==memorySearchView||v.target!==cid||v.project!==pid)return true;
    if(result.sha256!==r.sha256)throw Error('Phiên bản đoạn lưu trữ đã đổi. Tìm lại trước khi mở.');
    showArchiveSegment(r.conversation,result,v.target);return true;
}
case 'memory-archive-read':{
    const conversation=memoryArchiveView?.conversation,pending=modal;if(!conversation)return true;
    const result=await api('memory-archive/'+conversation+'?segment='+Number(id));
    if(modal!==pending||conversation!==memoryArchiveView?.conversation)return true;
    showArchiveSegment(conversation,result);return true;
}
case 'archive-attach':{
    const v=memoryArchiveView?.selected;if(!v||v.conversation!==cid||v.segment!==Number(id))return true;
    if(!ent()?.data.ai_allowed){toast('Cần bật quyền AI cho doanh nghiệp.');return true;}
    if(!confirm('Cho phép gửi các trích đoạn lịch sử đã chọn'+(v.source!==v.conversation?' từ hội thoại nguồn #'+v.source:'')+' tới OpenRouter cho yêu cầu chat tiếp theo?'))return true;
    archiveSelection={...v};navigate('chat');return true;
}
case 'archive-auto':if(!cid)return true;show('Tự tìm lịch sử Drive',`<p>Quét các đoạn hội thoại Drive hiện có trong dự án, mỗi lần một đoạn. Chỉ gửi tối đa 6 trích đoạn có từ khóa liên quan tới OpenRouter cho yêu cầu tiếp theo. Kho lớn có thể mất nhiều lượt xử lý.</p>${btn('Chỉ hội thoại','archive-auto-confirm','check','outline')}<p>Hoặc tìm thêm bản sao kiến thức đang hiệu lực, đã cho phép chia sẻ AI trong dự án và bộ nhớ doanh nghiệp. Tối đa 6 trích đoạn tổng cộng.</p>${btn('Đồng ý tìm cả kiến thức','archive-all-confirm','check','outline')}<p>Thêm tối đa 3 nguồn chuyên môn đã chia sẻ của nhân sự R (tối đa 1 tệp Drive), chỉ trong bước nhân sự đó thực thi.</p>${btn('Đồng ý thêm kiến thức của R','archive-agent-confirm','check','outline')}<p>Tìm ngữ nghĩa: gửi từng nhóm tối đa 8 trích đoạn đã xác minh của hội thoại và kiến thức chung tới model embedding cấu hình, có thể phát sinh chi phí. Mỗi tin nhắn/hồ sơ dùng một cửa sổ tối đa 2.000 ký tự; không bao gồm nguồn riêng của R.</p>${btn('Đồng ý tìm ngữ nghĩa','archive-semantic-confirm','check','primary')}`);return true;
case 'archive-semantic-confirm':if(cid){archiveSelection={conversation:cid,mode:'auto_semantic'};close();}return true;
case 'archive-agent-confirm':if(cid){archiveSelection={conversation:cid,mode:'auto_agent'};close();}return true;
case 'archive-all-confirm':if(cid){archiveSelection={conversation:cid,mode:'auto_all'};close();}return true;
case 'archive-auto-confirm':if(cid){archiveSelection={conversation:cid,mode:'auto'};close();}return true;
case 'archive-detach':archiveSelection=null;render();return true;
case 'memory-compact':{
    const view=memoryArchiveView,s=view?.segments.find(x=>x.id===Number(id));if(!s)return true;
    if(!confirm('Chỉ xóa bản sao MySQL của đoạn đã kiểm chứng này, giữ ít nhất 100 tin nhắn mới hơn. Nếu Drive mất kết nối hoặc bị xóa, lịch sử cũ có thể không đọc được. Xác nhận?'))return true;
    const result=await api('memory-compact/'+view.conversation,'POST',{segment:s.id,sha256:s.data.sha256,confirm:true});
    if(cid===view.conversation)await history();await refresh();close();toast('Đã giải phóng '+result.removed+' tin nhắn cục bộ.');return true;
}
case 'memory-restore':{
    const conversation=memoryArchiveView?.conversation;if(!conversation)return true;
    if(!confirm('Khôi phục các tin nhắn bị thiếu của đoạn này vào MySQL?'))return true;
    const result=await api('memory-segments/'+conversation,'POST',{segment:Number(id)});
    if(cid===conversation)await history();close();toast('Đã khôi phục '+result.restored+' tin nhắn.');
    return true;
}
case 'agent-new':
    show('Thêm nhân sự AI',`<form id="create-agent" class="stack">
        ${field('Chức danh','role')}${field('Mã nhóm chuyên môn','group','EXP')}
        ${field('Phòng ban','department')}${area('Mô tả công việc','jd')}${area('SOP','sop')}
        ${area('Kỹ năng (mỗi dòng một mục)','skills')}${area('Nhiệm vụ (mỗi dòng một mục)','duties')}
        <button class="btn primary" type="submit">Tạo hồ sơ AI</button>
    </form>`);
    return true;
case 'objective-plan-new':objectivePlanForm();return true;
case 'objective-new':await objectiveForm();return true;
case 'objective-verify':objectiveVerification(id);return true;
case 'objective-review':{
    const task=find('task',id);if(!task)return true;
    if(!confirm('Gửi bằng chứng đã nộp đến OpenRouter để kiểm định AI? Có thể phát sinh chi phí. Nếu lần trước bị gián đoạn, hãy đối soát trước khi gửi lại.'))return true;
    await api('task-plan/'+id+'/review','POST',{digest:task.data.evidence_digest,share_evidence:true,acknowledge_uncertain:task.state==='interrupted'});await refresh();taskDetail(id);return true;
}
case 'agent-code-edit':case 'agent-code-tool':case 'agent-office-tool':case 'agent-drive-tool':{
    const agent=find('agent',id);if(!agent)return true;
    const office=a==='agent-office-tool',code=a==='agent-code-tool',edit=a==='agent-code-edit',enabled=!(edit?agent.data.code_edit_tool:code?agent.data.code_create_tool:office?agent.data.office_create_tool:agent.data.drive_create_tool);
    if(!confirm(enabled?'Cấp quyền đề xuất tạo sản phẩm cho nhân sự? Mỗi lần ghi vẫn cần duyệt.':'Thu hồi quyền công cụ?'))return true;
    await api('agent/'+id+'/tool-permission','POST',{enabled,tool:edit?'developer.revise_code_bundle':code?'developer.create_code_bundle':office?'workspace.create_native':'drive.create_text_artifact'});await refresh();render(true);return true;
}
case 'objective-code-compare':{
    const task=find('task',id),p=task?.data.tool_proposal;
    if(!p?.target||task.data.project!==pid)return true;
    const base=await api('code-bundles/'+p.target.bundle+'?project='+pid+'&version='+p.target.version);
    if(base.sha256!==p.target.sha256)throw Error('Checksum phiên bản gốc không khớp.');
    const after=JSON.parse(task.data.draft);
    show('So sánh mã nguồn · v'+p.target.version+' → v'+(p.target.version+1),`<div class="stack">${p.changes.map(c=>`<section class="card"><strong>${esc(c.path)}</strong><small>${c.bytes_before} → ${c.bytes_after} byte</small><label class="field">Trước<textarea class="artifact-editor" readonly spellcheck="false">${esc(base.files.find(f=>f.path===c.path)?.content||'')}</textarea></label><label class="field">Sau<textarea class="artifact-editor" readonly spellcheck="false">${esc(after.find(f=>f.path===c.path)?.content||'')}</textarea></label></section>`).join('')}${btn('Quay lại tác vụ','task-detail','file','outline',id)}</div>`);
    return true;
}
case 'objective-tool-approve':case 'objective-tool-reject':{
    const task=find('task',id);if(!task)return true;
    const approve=a==='objective-tool-approve';
    if(approve&&!confirm(task.data.tool_proposal?.target?'Bạn đồng ý tạo phiên bản mới trên đúng gói mã và nội dung đã xem?':'Bạn đồng ý tạo đúng sản phẩm và nội dung bản nháp đã hiển thị trên Google Drive/Workspace?'))return true;
    await api('task-plan/'+id+'/tool-decision','POST',{digest:task.data.tool_digest,decision:approve?'approve':'reject',confirm_write:approve});
    await refresh();taskDetail(id);return true;
}
case 'objective-tool-reconcile':{
    if(!confirm('Đối soát file theo ID đã lưu, không tạo lại file?'))return true;
    await api('task-plan/'+id+'/tool-reconcile','POST',{confirm_read_only:true});await refresh();taskDetail(id);return true;
}
case 'objective-revoke-artifact':{
    if(!confirm('Thu hồi quyền đọc file cho tác vụ kế tiếp? Không thể thu hồi dữ liệu đã gửi tới AI.'))return true;
    await api('task-plan/'+id+'/revoke-artifact-handoff','POST',{confirm:true});await refresh();taskDetail(id);return true;
}
case 'objective-revoke-handoff':{
    if(!confirm('Thu hồi cho các lượt thực thi sau? Không thể thu hồi dữ liệu đã gửi tới AI.'))return true;
    await api('task-plan/'+id+'/revoke-handoff','POST',{confirm:true});await refresh();taskDetail(id);return true;
}
case 'objective-signoff':{
    const task=find('task',id);if(!task)return true;
    show('Nghiệm thu tác vụ',`<form id="objective-signoff" class="stack" data-id="${attr(id)}" data-digest="${attr(task.data.signoff_digest)}"><small>Kiểm định AI và kiểm tra số liệu không thay thế bằng chứng thực tế. Chỉ xác nhận sau khi bạn đã đối chiếu.</small>${area('Lý do nghiệm thu','reason','')}<label class="checkline"><input type="checkbox" name="verified_evidence" required> Tôi đã kiểm tra bằng chứng và chấp nhận kết quả.</label><label class="checkline"><input type="checkbox" name="share_handoff"> Công bố nội dung bên dưới cho tác vụ phụ thuộc trực tiếp cùng dự án đã cấp quyền nhận (gửi tới OpenRouter). Không tự chia sẻ bằng chứng.</label>${area('Nội dung bàn giao (tối đa 8.000 ký tự)','handoff_content',Array.from(task.data.draft||'').length<=8000?(task.data.draft||''):'')}<small>Kiểm tra và sửa nội dung cần bàn giao. Bỏ chọn nếu không muốn chia sẻ.</small>${artifactHandoffField(task.data.project)}<button class="btn primary" type="submit">Xác nhận nghiệm thu</button></form>`);return true;
}
case 'artifact-download':{
    const version=document.getElementById('artifact-version')?.value;
    const result=await api('artifact/'+id+(version?'?version='+encodeURIComponent(version):''));
    downloadArtifact(result.content,result.format,result.artifact.title);
    return true;
}
case 'artifact-restore':{
    const form=document.getElementById('advanced-artifact');
    const version=Number(form?.querySelector('#artifact-version')?.value||0),base=Number(form?.elements.base_version.value||0);
    if(!version||version>=base){toast('Chọn phiên bản cũ trước.');return true;}
    if(!confirm('Khôi phục v'+version+' thành phiên bản mới? Nội dung đang chỉnh sửa chưa lưu sẽ bị bỏ. Lịch sử được giữ nguyên.'))return true;
    const restored=await api('artifact/'+id+'/restore','POST',{project:pid,version,base_version:base,base_lifecycle:Number(form?.elements.base_lifecycle.value||0),confirm:true});
    await refresh();const r=await api('artifact/'+restored.id);artifactForm(r.artifact,r.content);toast('Đã khôi phục và xác minh phiên bản mới.');return true;
}
case 'office-recheck':{
    const file=find('file',id);if(!file)return true;
    const r=await api('office/'+id+'/recheck','POST',{project:file.parent});await refresh();render();toast(r.status==='verified'?'Nội dung khớp bản gốc.':'Nội dung chưa khớp bản gốc.');return true;
}
case 'artifact-compare':{
    const version=document.getElementById('artifact-version')?.value;
    const [current,selected]=await Promise.all([api('artifact/'+id),api('artifact/'+id+'?version='+encodeURIComponent(version))]);
    show('So sánh phiên bản',`<div class="compare">
        <div><h3>Đã chọn · v${esc(version)}</h3><pre class="artifact-pre">${esc(selected.content)}</pre></div>
        <div><h3>Mới nhất · v${esc(current.artifact.data.version)}</h3><pre class="artifact-pre">${esc(current.content)}</pre></div>
    </div>${btn('Quay lại sản phẩm','artifact-edit','history','outline',id)}`);
    return true;
}
case 'cloud-new':if(!cid){toast('Chọn hội thoại trước.');return true;}show('Giao tác vụ Cloud',`<form id="cloud-form" class="stack" data-key="${crypto.randomUUID()}" data-conversation="${cid}"><label class="field">Công cụ<select name="tool"><option value="search">Nghiên cứu web</option><option value="shell">Shell Sandbox (beta)</option></select></label>${area('Yêu cầu','prompt','')}<label class="checkline"><input type="checkbox" name="confirm" required> Tôi đồng ý gửi nội dung này tới OpenRouter và phát sinh chi phí công cụ.</label><small>Không truyền tự động file, khóa API hay toàn bộ bộ nhớ. Tác vụ chạy qua hàng đợi Cron, kết quả cần kiểm định.</small><button class="btn primary" type="submit">Thực thi</button></form>`);return true;case 'office-new':if(!pid){toast('Chọn dự án trước.');return true;}show('Tạo tài liệu Google',`<form id="office-form" class="stack" data-project="${pid}" data-key="${crypto.randomUUID()}">${field('Tên tài liệu','title')}<label class="field">Loại tài liệu<select name="kind"><option value="docs">Google Docs (văn bản)</option><option value="sheets">Google Sheets (JSON mảng dòng)</option><option value="slides">Google Slides (JSON title/body)</option></select></label>${area('Nội dung','content',messages.filter(m=>m.role==='assistant').at(-1)?.content||'')}<small>Sheets: [["Cột A","Cột B"],[1,2]]. Slides: [{"title":"Tiêu đề","body":"Nội dung"}]. Tối đa 100 dòng × 30 cột hoặc 30 slide. Bật API Google tương ứng. Kết quả được đọc lại để xác minh nội dung.</small><button class="btn primary" type="submit">Tạo file trên Drive</button></form>`);return true;case 'cloud-artifact':artifactForm(null,find('task',id)?.data.result||'');return true;case 'record-new':recordForm(id);return true;case 'record-edit':{let x=Object.keys(recNames).map(k=>find(k,id)).find(Boolean);if(x)recordForm(x.kind==='memory'&&x.parent===eid?'memory-enterprise':x.kind,x);return true;}case 'artifact-new':artifactForm(null,messages.filter(m=>m.role==='assistant').at(-1)?.content||'');return true;case 'artifact-edit':{const node=find('artifact',id);if(node?.data.format==='media'){openMediaStudio(node);return true;}let r=await api('artifact/'+id);artifactForm(r.artifact,r.content);return true;}case 'artifact-preview':renderArtifactPreview(document.getElementById('advanced-artifact'));return true;
case 'svg-layers':{
    const form=document.getElementById('advanced-artifact');
    if(!form.elements.content.value.trim())form.elements.content.value='<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1080 1080"/>';
    renderSvgLayers(form);return true;
}
case 'svg-add':{
    const form=document.getElementById('advanced-artifact'),svg=window.PLA_SVG_LAYERS;
    if(form.elements.format.value!=='svg')return true;
    svgSetSource(form,svg.addShape(form.elements.content.value,id));
    renderSvgLayers(form);renderArtifactPreview(form);
    showSvgProperties(form,svg.read(form.elements.content.value).layers.length-1);return true;
}
case 'svg-undo':case 'svg-redo':svgHistoryStep(document.getElementById('advanced-artifact'),a==='svg-undo'?'undo':'redo');return true;
case 'svg-properties':showSvgProperties(document.getElementById('advanced-artifact'),Number(id));return true;
case 'svg-apply-properties':{
    const form=document.getElementById('advanced-artifact'),svg=window.PLA_SVG_LAYERS;
    if(form.elements.format.value!=='svg')return true;
    const {document:xml,layers}=svg.read(form.elements.content.value),layer=layers[Number(id)];
    if(!layer)return true;
    const originals=new Map(svg.properties(layer).map(f=>[f.key,f.value]));
    for(const field of form.querySelectorAll('#svg-properties [data-svg-property]')){
        if(field.value!==originals.get(field.dataset.svgProperty))svg.setProperty(layer,field.dataset.svgProperty,field.value);
    }
    svgSetSource(form,svg.serialize(xml));renderSvgLayers(form);renderArtifactPreview(form);showSvgProperties(form,Number(id));return true;
}
case 'svg-brand-insert':{
    const form=document.getElementById('advanced-artifact');
    const selected=form.querySelector('#svg-brand-image')?.value;
    if(!selected||form.elements.format.value!=='svg')return true;
    const project=pid;
    const image=await api('brand-image/'+Number(selected)+'?'+new URLSearchParams({project}));
    if(!form.isConnected||pid!==project||form.elements.format.value!=='svg')return true;
    svgSetSource(form,window.PLA_SVG_LAYERS.insertImage(form.elements.content.value,image));
    renderSvgLayers(form);renderArtifactPreview(form);
    return true;
}
case 'svg-toggle':case 'svg-front':case 'svg-back':
    updateSvgLayer(document.getElementById('advanced-artifact'),Number(id),a);return true;
case 'research':if(!confirm('Chạy một yêu cầu AI phân tích lỗi và đề xuất cải tiến?'))return true;await api('research','POST',{});await refresh();render();toast('Đã lưu đề xuất từ AI.');return true;case 'approve-proposal':case 'reject-proposal':await api('proposal-review/'+id,'POST',{decision:a==='approve-proposal'?'approved':'rejected',digest:find('proposal',id)?.approval_digest});await refresh();render();return true;case 'task-detail':taskDetail(id);return true;case 'cancel-task':await api('task/'+id,'PATCH',{action:'cancel'});await refresh();taskDetail(id);return true;case 'retry-task':if(!confirm('Bạn đã kiểm tra lịch sử OpenRouter và chấp nhận khả năng phát sinh thêm chi phí khi thử lại?'))return true;await api('retry/'+id,'POST',{acknowledge_uncertain:true});await refresh();close();return true;case 'workflow-status':await api('workflow-status/'+id,'POST',{});await refresh();taskDetail(id);return true;case 'simulation':simulationForm();return true;case 'customer-simulations':await openCustomerSimulations();return true;case 'customer-detail':customerSimulationDetail(id);return true;}return false;}
async function advancedSubmit(f,d,submitter){switch(f.dataset.form||f.id){
case 'knowledge-snapshot-policy':{
    const v=knowledgeSnapshotView;if(!knowledgeSnapshotCurrent(v))throw Error('Phạm vi đã đổi.');
    const pending=modal;
    await api('knowledge-snapshots/'+v.id,'POST',{...v.args,action:'policy',head_digest:v.r.current.digest,revision:v.r.auto_sync.revision,enabled:!!d.enabled,confirm:!!d.confirm});
    if(modal===pending&&knowledgeSnapshotCurrent(v))await openKnowledgeSnapshots(v.id);
    toast('Đã lưu quyền đồng bộ.');return true;
}
case 'knowledge-snapshot-save':
case 'knowledge-snapshot-restore':{
    const v=knowledgeSnapshotView;if(!knowledgeSnapshotCurrent(v))throw Error('Phạm vi đã đổi.');
    const restore=f.id==='knowledge-snapshot-restore';
    if(restore&&!v.selected)throw Error('Đọc bản sao trước khi khôi phục.');
    const args={...v.args,action:restore?'restore':'save',head_digest:v.r.current.digest,confirm:!!d.confirm};
    if(restore)Object.assign(args,{snapshot:v.selected.snapshot,sha256:v.selected.sha256,reason:d.reason,approve_locked:!!d.approve_locked});
    const pending=modal;
    await api('knowledge-snapshots/'+v.id,'POST',args);
    if(restore)await refresh();
    if(modal===pending&&knowledgeSnapshotCurrent(v))await openKnowledgeSnapshots(v.id);
    toast(restore?'Đã khôi phục thành phiên bản mới.':'Đã kiểm chứng bản sao Drive.');return true;
}
case 'record-restore':{
    const project=Number(f.dataset.project),enterprise=Number(f.dataset.enterprise),id=Number(f.dataset.id);
    if((project&&pid!==project)||(enterprise&&eid!==enterprise))throw Error('Phạm vi đã đổi.');
    await api('record-history/'+id,'POST',{project,enterprise,base_version:Number(f.dataset.base),head_digest:f.dataset.head,source:Number(f.dataset.source),digest:f.dataset.digest,reason:d.reason,confirm:!!d.confirm,approve_locked:!!d.approve_locked});
    await refresh();
    if((!project||pid===project)&&(!enterprise||eid===enterprise))await openRecordHistory(id);
    toast('Đã khôi phục nội dung thành phiên bản mới.');
    return true;
}
case 'meeting-history-close':{
    const project=Number(f.dataset.project);if(project&&pid!==project)throw Error('Phạm vi đã đổi.');
    await api('task-lifecycle/'+Number(f.dataset.id)+'/close','POST',{project,reason:d.reason,confirm:!!d.confirm,digest:f.dataset.digest});
    await refresh();if(!project||pid===project)await openTaskLifecycle(f.dataset.scope,f.dataset.state,Number(f.dataset.before));return true;
}
case 'task-lifecycle-transition':{
    const project=Number(f.dataset.project);
    if(project&&pid!==project)throw Error('Phạm vi đã đổi.');
    await api('task-lifecycle/'+Number(f.dataset.id),'POST',{project,archived:f.dataset.state==='active',reason:d.reason,confirm:!!d.confirm,digest:f.dataset.digest});
    await refresh();await openTaskLifecycle(f.dataset.scope,f.dataset.state,Number(f.dataset.before));toast('Đã cập nhật kho tác vụ.');return true;
}
case 'source-abandon':{
    const project=Number(f.dataset.project);
    if(pid!==project)throw Error('Phạm vi đã đổi.');
    await api('source-candidates/'+Number(f.dataset.id)+'/abandon','POST',{project,digest:f.dataset.digest,reason:d.reason,confirm:!!d.confirm});
    if(pid===project)await openSourceCandidates(project);
    toast('Đã đóng ứng viên; không gửi lại yêu cầu GitHub.');return true;
}
case 'history-close':{
    const project=Number(f.dataset.project);if(pid!==project)throw Error('Phạm vi đã đổi.');
    await api('resource-lifecycle/'+Number(f.dataset.id)+'/close','POST',{project,reason:d.reason,confirm:!!d.confirm,digest:f.dataset.digest});
    if(pid===project)await openResourceLifecycle(f.dataset.kind,f.dataset.state,Number(f.dataset.before));
    toast('Đã đóng workflow; không gửi lại AI.');return true;
}
case 'resource-transition':{
    const project=Number(f.dataset.project);
    if(pid!==project)throw Error('Phạm vi đã đổi.');
    await api('resource-lifecycle/'+Number(f.dataset.id),'POST',{project,state:f.dataset.state==='active'?'archived':'active',reason:d.reason,confirm:!!d.confirm,digest:f.dataset.digest});
    await refresh();
    if(pid===project)await openResourceLifecycle(f.dataset.kind,f.dataset.state,Number(f.dataset.before));
    toast('Đã cập nhật trạng thái.');
    return true;
}
case 'brand-catalog-form':{
    const project=Number(f.dataset.project);
    if(pid!==project)throw Error('Phạm vi đã đổi.');
    const id=Number(d.id||0),version=Number(d.version||0),restore=Number(d.restore||0);
    await api('brand-catalog','POST',{project,id,version,base_lifecycle:Number(d.base_lifecycle||0),title:d.title||'',reason:d.reason||'',file:restore?0:Number(d.file||0),...(restore?{restore}:{}),confirm:!!d.confirm});
    if(pid===project)await openBrandCatalog();
    return true;
}
case 'memory-search-form':await searchMemoryPage((d.query||'').trim());return true;
case 'skill-runtime-configure':{
    const project=Number(f.dataset.project),id=Number(f.dataset.id);
    if(pid!==project)throw Error('Phạm vi đã đổi.');
    const checks=JSON.parse(d.checks),tests=JSON.parse(d.tests);
    await api('skill-runtime/'+id,'POST',{action:'configure',project,version:Number(f.dataset.version),checks,tests,confirm:!!d.confirm});
    await refresh();if(pid===project)skillRuntime(id);return true;
}
case 'skill-runtime-run':{
    const project=Number(f.dataset.project),id=Number(f.dataset.id),pending=modal;
    if(pid!==project)throw Error('Phạm vi đã đổi.');
    const result=await api('skill-runtime/'+id,'POST',{action:'run',project,version:Number(f.dataset.version),sha256:f.dataset.sha256,input:JSON.parse(d.input)});
    if(modal!==pending||pid!==project)return true;
    const target=document.getElementById('skill-runtime-result');
    if(target){
        target.innerHTML=`<div class="card"><strong>${result.pass?'Đạt toàn bộ tiêu chí':'Chưa đạt toàn bộ tiêu chí'}</strong><small>${result.test_count} ca kiểm thử đã đối chiếu lại</small>${result.results.map(x=>detail(x.check.field+' · '+x.check.op,x.pass?'Đạt':'Chưa đạt')).join('')}</div>`;
        target.focus({preventScroll:true});
    }
    return true;
}
case 'workforce-policy-form':{
    const v=workforcePolicyView;if(!v||v.enterprise!==eid)throw Error('Phạm vi đã đổi.');
    const members=Array.from(f.querySelectorAll('[data-policy-member]'),el=>({id:Number(el.dataset.policyMember),
        roles:Array.from(el.querySelectorAll('input[name="role"]:checked'),x=>x.value),tools:Array.from(el.querySelectorAll('input[name="project_tool"]:checked'),x=>x.value),manager:Number(el.querySelector('select[name="manager"]').value),
        collaborators:Array.from(el.querySelector('select[name="collaborators"]').selectedOptions,x=>Number(x.value))}));
    await api('workforce-policy/'+v.project,'POST',{enterprise:v.enterprise,digest:v.digest,enabled:!!d.enabled,members,confirm:!!d.confirm});
    await refresh();await openWorkforcePolicy(v.project);return true;
}
case 'agent-knowledge-save':{
    const v=knowledgeView;if(!v||v.project!==pid||v.enterprise!==eid)throw Error('Phạm vi đã đổi.');
    const id=Number(f.dataset.id),note=v.notes.find(n=>n.pin.id===id);
    if(id&&!note)throw Error('Tải lại phiên bản ghi chú.');
    await api('agent-knowledge/'+v.agent,'POST',{enterprise:v.enterprise,project:v.project,id,expected:note?.pin,title:d.title,content:d.content,source:d.source,classification:knowledgeClassificationInput(d),share_ai:!!d.share_ai,archive:!!d.archive});
    await openAgentKnowledge(v.agent);return true;
}
case 'agent-knowledge-drive-preview':{
    const v=knowledgeView;if(!v||v.project!==pid||v.enterprise!==eid)throw Error('Phạm vi đã đổi.');
    const pending=modal,x=await api('agent-knowledge/'+v.agent+'/drive-preview?'+new URLSearchParams({enterprise:v.enterprise,project:v.project,file:d.file}));
    if(modal!==pending||v.project!==pid||v.enterprise!==eid)return true;
    knowledgeDrivePreview={...x,agent:v.agent,enterprise:v.enterprise,project:v.project};
    show('Xác nhận tài liệu Drive',`<form id="agent-knowledge-drive-save" class="stack card">${field('Tiêu đề','title',x.title)}${area('Nguồn tham chiếu','source',x.title)}
        ${knowledgeClassification()}
        ${detail('SHA-256',x.reference.sha256)}<pre class="artifact-pre">${esc(x.content)}</pre>
        <label class="checkline"><input type="checkbox" name="confirm" required> Lưu đúng phiên bản đã xem.</label>
        <label class="checkline"><input type="checkbox" name="share_ai"> Cho phép chọn cho tác vụ AI; vẫn phải xác nhận từng tác vụ.</label>
        <button class="btn primary" type="submit">Lưu tham chiếu</button></form>`);return true;
}
case 'agent-knowledge-drive-save':{
    const x=knowledgeDrivePreview;if(!x||!d.confirm||x.project!==pid||x.enterprise!==eid)throw Error('Phạm vi đã đổi.');
    await api('agent-knowledge/'+x.agent,'POST',{enterprise:x.enterprise,project:x.project,title:d.title,source:d.source,drive:x.reference,confirm_drive:true,classification:knowledgeClassificationInput(d),share_ai:!!d.share_ai});
    knowledgeDrivePreview=null;await openAgentKnowledge(x.agent);return true;
}
case 'agent-knowledge-recommend':{
    const v=knowledgeView;if(!v||v.project!==pid||v.enterprise!==eid)throw Error('Phạm vi đã đổi.');
    const pending=modal,x=await api('agent-knowledge/'+v.agent+'/recommend','POST',{enterprise:v.enterprise,project:v.project,query:d.query});
    if(modal!==pending||v.project!==pid||v.enterprise!==eid||knowledgeView!==v)return true;
    const target=f.querySelector('#knowledge-recommendations');
    const taskForm=document.getElementById('agent-knowledge-task');
    const available=x.recommendations.filter(r=>v.notes.some(n=>n.pin.id===r.pin.id&&n.pin.digest===r.pin.digest));
    target.innerHTML=`<p class="muted">Gợi ý theo mức khớp từ khóa, không phải đánh giá độ tin cậy. Chọn thủ công bên dưới; không tự gửi AI.</p>
        ${available.map(r=>`<div class="card"><strong>${esc(r.title)}</strong> · v${r.pin.version} · ${r.score} điểm<br><small>${esc(r.matched.join(', '))}</small>
        ${r.duplicate_count?`<p class="muted">Có ${r.duplicate_count} nguồn trùng nội dung.</p>`:''}
        ${r.title_conflict?'<p class="muted">Cùng tiêu đề nhưng khác nội dung: cần đối chiếu, không khẳng định mâu thuẫn.</p>':''}</div>`).join('')||'<p>Không tìm thấy nguồn phù hợp hoặc danh sách đã thay đổi.</p>'}
        <p class="muted">Loại trừ: ${x.excluded.expired} hết hạn, ${x.excluded.stale} metadata thay đổi, ${x.excluded.private} riêng tư, ${x.excluded.archived} lưu trữ.</p>`;
    target.focus({preventScroll:true});
    // Move existing checkboxes to recommendation order, never change consent/selection.
    for(const r of [...available].reverse()){
        const label=Array.from(taskForm.querySelectorAll('input[name="knowledge"]')).find(el=>Number(el.value)===r.pin.id)?.closest('label');
        const first=taskForm.querySelector('label.checkline');if(label&&first&&label!==first)taskForm.insertBefore(label,first);
    }
    return true;
}
case 'agent-knowledge-search-drive':{
    const v=knowledgeView;if(!v||v.project!==pid||v.enterprise!==eid)throw Error('Phạm vi đã đổi.');
    const ids=Array.from(f.querySelectorAll('input[name="search_pin"]:checked')).map(el=>Number(el.value));
    if(!ids.length||ids.length>3||!d.confirm_read)throw Error('Chọn 1–3 tài liệu và xác nhận đọc.');
    const pins=ids.map(id=>v.notes.find(n=>n.pin.id===id&&n.data.drive&&n.availability==='available')?.pin);
    if(pins.some(p=>!p))throw Error('Tài liệu không còn khả dụng.');
    const target=f.querySelector('#knowledge-drive-results');target.textContent='Đang đối soát phiên bản và tìm nội dung…';
    const pending=modal;
    try{
        const x=await api('agent-knowledge/'+v.agent+'/search-drive','POST',{enterprise:v.enterprise,project:v.project,query:d.query,pins,confirm_read:true});
        if(modal!==pending||knowledgeView!==v||v.project!==pid||v.enterprise!==eid||!target.isConnected)return true;
        target.innerHTML=`<p class="muted">Trích đoạn khớp từ khóa, chưa kiểm chứng. Vị trí tính theo ký tự văn bản trích xuất, không phải số trang.</p>${x.results.map(r=>`<section class="card stack"><strong>${esc(r.title)} · v${r.pin.version}</strong><small>SHA-256 văn bản: ${esc(r.view_sha256)}</small>${r.passages.map(p=>`<div><small>Ký tự ${p.start+1}–${p.end} · ${esc(p.matched.join(', '))}</small><pre style="white-space:pre-wrap;overflow-wrap:anywhere">${esc(p.excerpt)}</pre></div>`).join('')||'<p class="muted">Không thấy từ khóa trong nội dung.</p>'}</section>`).join('')}`;
        target.focus({preventScroll:true});
    }catch(err){if(modal===pending&&target.isConnected)target.textContent=err.message;}
    return true;
}
case 'agent-knowledge-task':{
    const v=knowledgeView;if(!v||v.project!==pid||v.enterprise!==eid||!cid)throw Error('Mở hội thoại đúng dự án.');
    const ids=new FormData(f).getAll('knowledge').map(Number),notes=v.notes.filter(n=>ids.includes(n.pin.id)&&n.availability==='available');
    if(!notes.length||notes.length>3||notes.length!==ids.length)throw Error('Chọn 1–3 nguồn được cấp quyền.');
    const pending=modal,conversation=cid,previewed=[];
    for(const n of notes){
        if(!n.data.drive){previewed.push(n);continue;}
        const x=await api('agent-knowledge/'+v.agent+'/drive-preview?'+new URLSearchParams({enterprise:v.enterprise,project:v.project,file:n.data.drive.id}));
        if(modal!==pending||v.project!==pid||v.enterprise!==eid||conversation!==cid)return true;
        if(Object.keys(x.reference).length!==Object.keys(n.data.drive).length||!Object.keys(n.data.drive).every(k=>x.reference[k]===n.data.drive[k]))throw Error('Tài liệu Drive đã đổi; thêm lại phiên bản mới.');
        previewed.push({...n,data:{...n.data,content:x.content}});
    }
    await objectiveForm({agent:v.agent,project:v.project,enterprise:v.enterprise,pins:notes.map(n=>n.pin),notes:previewed});return true;
}

case 'setup-draft-restore':await api('setup-draft-history','POST',{id:Number(f.dataset.id),digest:f.dataset.digest,confirm:!!d.confirm});await setupStart();return true;
case 'code-revision-resolve':{
    const project=Number(f.dataset.project);if(pid!==project)throw Error('Phạm vi đã đổi.');
    await api('code-revisions/'+Number(f.dataset.id)+'/resolve','POST',{project,action:f.dataset.action,digest:f.dataset.digest,reason:d.reason,confirm:!!d.confirm});
    await codeRevisions(Number(f.dataset.bundle),Number(f.dataset.before));return true;
}
case 'special-history-transition':{
    const scope={enterprise:Number(f.dataset.enterprise),project:Number(f.dataset.project)};
    if(scope.enterprise&&(scope.enterprise!==eid||scope.project&&scope.project!==pid))throw Error('Phạm vi đã đổi.');
    await api('special-history/'+Number(f.dataset.id),'POST',{...scope,state:f.dataset.target,reason:d.reason,confirm:!!d.confirm,digest:f.dataset.digest});
    await refresh();await openSpecialHistory(f.dataset.kind,Number(f.dataset.parent),scope,f.dataset.state,Number(f.dataset.before));return true;
}
case 'benchmark-history-transition':{
    const agent=Number(f.dataset.agent),enterprise=Number(f.dataset.enterprise);if(eid!==enterprise||find('agent',agent)?.parent!==enterprise)throw Error('Phạm vi đã đổi.');
    await api('role-benchmark-history/'+Number(f.dataset.id),'POST',{agent,enterprise,state:f.dataset.target,reason:d.reason,confirm:!!d.confirm,digest:f.dataset.digest});
    if(eid===enterprise)await openBenchmarkHistory(agent,f.dataset.state,Number(f.dataset.before));return true;
}
case 'workforce-benchmark-form':{
    const v=workforceBenchmarkView,s=v?.suites.find(x=>x.track===d.track);
    if(!s||v.enterprise!==eid||v.agent!==Number(f.dataset.agent)||v.enterprise!==Number(f.dataset.enterprise))throw Error('Phạm vi đã đổi.');
    await api('workforce-benchmark/'+v.agent,'POST',{enterprise:v.enterprise,track:s.track,suite_digest:s.digest,profile:v.profile,model_a:d.model_a,model_b:d.model_b,request_key:f.dataset.key,confirm:!!d.confirm});
    await openWorkforceBenchmark(v.agent);return true;
}
case 'carry-confirm':{
    const x=carryPreview;if(!x||x.target!==cid||x.project!==pid||!d.confirm)throw Error('Phạm vi đã đổi.');
    const ids=new FormData(f).getAll('carry').map(Number),chosen=x.messages.filter(m=>ids.includes(m.reference.message));
    if(!chosen.length||chosen.length>3||chosen.length!==ids.length||chosen.reduce((n,m)=>n+new TextEncoder().encode(m.content).length,0)>9000)throw Error('Chọn 1–3 tin nhắn, tổng không quá 9 KB.');
    carrySelection={target:cid,project:pid,refs:chosen.map(m=>({...m.reference,confirm:true}))};carryPreview=null;close();return true;
}
case 'attachment-confirm':{
    const x=attachmentPreview;if(!x||!d.confirm||x.conversation!==cid||x.project!==pid)throw Error('Phạm vi đã đổi.');
    if(attachedFiles().length>=2&&!attachedFiles().some(a=>a.reference.id===x.reference.id))throw Error('Chỉ đính kèm tối đa hai tệp.');
    attachmentSelection=attachmentSelection.filter(a=>a.conversation===cid&&a.project===pid&&a.reference.id!==x.reference.id);
    attachmentSelection.push({conversation:cid,project:pid,reference:{...x.reference,...(x.mode==='native'?{native_confirm:true}:{})},title:x.title});attachmentPreview=null;close();render();return true;
}
case 'chat-review-form':{
    if(Number(f.dataset.conversation)!==cid)throw Error('Hội thoại đã đổi.');
    await api('chat-review/'+Number(f.dataset.id),'POST',{conversation:cid,digest:f.dataset.digest,decision:d.decision,reason:d.reason,confirm:!!d.confirm});
    await refresh();await history();close();render();return true;
}
case 'meeting-form':{
    const v=meetingView;if(!v||v.conversation!==cid||v.project!==pid||v.enterprise!==eid)throw Error('Phạm vi đã đổi.');
    const r=await api('meetings','POST',{conversation:cid,digest:v.digest,agenda:d.agenda,speakers:new FormData(f).getAll('speakers').map(Number),moderator:Number(d.moderator),speaker_model:d.speaker_model,moderator_model:d.moderator_model,parallel_discussion:!!d.parallel_discussion,request_key:f.dataset.key,confirm:!!d.confirm});
    await refresh();render();await openMeetingDetail(r.task);return true;
}
case 'meeting-review-form':{
    await api('meetings/'+Number(f.dataset.id)+'/review','POST',{conversation:Number(f.dataset.conversation),digest:f.dataset.digest,decision:d.decision,reason:d.reason,confirm:!!d.confirm});
    await refresh();render();await openMeetingDetail(f.dataset.id);return true;
}
case 'github-snapshot-form':{
    const project=Number(f.dataset.project);
    if(project!==pid)throw Error('Dự án đã đổi.');
    await api('github-snapshots','POST',{project,repo:d.repo.trim(),commit:d.commit.trim().toLowerCase(),paths:d.paths.split(/\r?\n/).map(x=>x.trim()).filter(Boolean),request_key:f.dataset.key,confirm:!!d.confirm});
    await openGitHubSnapshots(project);return true;
}
case 'self-fix-form':{
    const view=repairView;
    if(!view||view.project!==pid)return true;
    const task=await api('github-build/'+view.id+'/repair','POST',{project:view.project,digest:view.digest,excerpt:d.excerpt||'',share_diagnostics:!!d.share_diagnostics,share_code:!!d.share_code});
    await refresh();taskDetail(task.id);return true;
}
case 'github-build-form':{
    const project=Number(f.dataset.project),snapshot=Number(f.dataset.snapshot);
    if(project!==pid)throw Error('Dự án đã đổi.');
    await api('github-snapshots/'+snapshot+'/builds','POST',{project,run_id:Number(d.run_id),workflow:d.workflow.trim(),confirm:!!d.confirm});
    await openGitHubBuilds(snapshot,project);return true;
}
case 'code-form':{
    codeCapture();const v=codeDraft;if(v.project!==pid)throw Error('Sai phạm vi dự án.');
    const node=await api(v.id?'code-bundles/'+v.id:'code-bundles','POST',{project:v.project,title:v.title,base_version:v.base,base_lifecycle:v.life||0,files:v.files,request_key:v.key,source_snapshot:v.origin?.snapshot||0});
    await codeOpen(node.id);toast('Đã xác minh phiên bản mã nguồn trên Drive.');return true;
}
case 'system-health-form':await openSystemHealth(Number(d.days));return true;
case 'customer-simulation-form':{
    const v=customerSimulationView;if(!v||v.project!==pid||v.enterprise!==eid)throw Error('Phạm vi đã đổi.');
    const p=await api('customer-simulations','POST',{...d,enterprise:v.enterprise,project:v.project,request_key:f.dataset.key,confirm:!!d.confirm});
    if(v.enterprise===eid&&v.project===pid){await openCustomerSimulations();customerSimulationDetail(p.id);}return true;
}
case 'customer-advocate-form':{
    const v=customerSimulationView;if(!v||v.project!==pid||v.enterprise!==eid)throw Error('Phạm vi đã đổi.');
    const p=await api('customer-simulations/'+Number(f.dataset.id)+'/advocate','POST',{enterprise:v.enterprise,project:v.project,digest:f.dataset.digest,confirm:!!d.confirm});
    if(v.enterprise===eid&&v.project===pid){await openCustomerSimulations();customerSimulationDetail(p.id);}return true;
}
case 'trial-create-form':{
    const v=trialView,selected=v?.findings[Number(d.finding)];if(!selected||v.project!==pid||v.enterprise!==eid)throw Error('Phạm vi đã đổi.');
    await api('model-trials','POST',{enterprise:v.enterprise,project:v.project,plan:selected.plan,plan_digest:selected.digest,finding:selected.index,baseline:d.baseline,confirm:!!d.confirm});
    if(v.enterprise===eid&&v.project===pid)await openModelTrials(v.days);return true;
}
case 'trial-decision-form':{
    const v=trialView;if(!v||v.project!==pid||v.enterprise!==eid)throw Error('Phạm vi đã đổi.');
    await api('model-trials/'+Number(f.dataset.id)+'/decision','POST',{enterprise:v.enterprise,project:v.project,digest:f.dataset.digest,action:f.dataset.action,reason:d.reason,confirm:!!d.confirm});
    if(v.enterprise===eid&&v.project===pid)await openModelTrials(v.days);return true;
}
case 'performance-create-form':{
    const v=performanceView;if(!v||v.project!==pid||v.enterprise!==eid)throw Error('Phạm vi đã đổi.');
    const p=await api('performance-optimization','POST',{enterprise:v.enterprise,project:v.project,days:v.days,digest:v.digest,share_aggregates:!!d.share_aggregates});
    if(v.project!==pid||v.enterprise!==eid)return true;
    await openPerformance(v.days);performanceDetail(p.id);return true;
}
case 'performance-review-form':{
    const v=performanceView;if(!v||v.project!==pid||v.enterprise!==eid)throw Error('Phạm vi đã đổi.');
    await api('performance-optimization/'+Number(f.dataset.id)+'/review','POST',{enterprise:v.enterprise,project:v.project,digest:f.dataset.digest,action:d.action,reason:d.reason,confirm:!!d.confirm});
    if(v.project===pid&&v.enterprise===eid)await openPerformance(v.days);return true;
}
case 'evo-monitor-form':await api('evolution-monitor','POST',{enabled:!!d.enabled,scan_now:!!d.scan_now,confirm:true});await openEvolutionMonitor(0,monitorView?.scope);return true;
case 'rd-draft-form':await api('rd-drafts','POST',{brief:d.brief,request_key:f.dataset.key,confirm:!!d.confirm});await openRDDrafts();return true;
case 'release-candidate-form':await api('release-candidates','POST',{run_id:Number(d.run_id),sha:d.sha.trim(),confirm:!!d.confirm,rd_draft:Number(f.dataset.rd||0)});await openReleaseCandidates();return true;
case 'release-review-form':await api('release-candidates/'+f.dataset.id+'/review','POST',{digest:f.dataset.digest,decision:f.dataset.decision,reason:d.reason,confirm:!!d.confirm});await openReleaseCandidates();return true;
case 'evolution-signal-form':{
    const v=signalProposalView;
    if(!v||v.scope.enterprise!==eid||(v.scope.project&&v.scope.project!==pid))return true;
    await api('evolution-signals/'+v.id+'/propose','POST',{...v.scope,digest:v.digest,base_digest:v.base,field:d.field,evidence:d.evidence,share_evidence:!!d.share_evidence});
    await refresh();await openEvolution(v.target,v.scope);return true;
}
case 'knowledge-compare-preview':{
    const v=knowledgeCompare;if(!v||v.project!==pid||v.enterprise!==eid)throw Error('Phạm vi đã đổi.');
    const sources=[1,2].map(i=>({id:Number(d['source_'+i]),offset:Number(d['offset_'+i])}));
    const args={project:v.project,sources};const pending=modal;
    const preview=await api('knowledge-compare','POST',{...args,action:'preview'});
    if(modal===pending&&pid===v.project&&eid===v.enterprise){knowledgeCompare={...v,args,preview};knowledgeComparePreview(knowledgeCompare);}return true;
}
case 'knowledge-compare-run':{
    const v=knowledgeCompare;if(!v?.preview||v.project!==pid||v.enterprise!==eid)throw Error('Phạm vi đã đổi.');
    const pending=modal;
    const r=await api('knowledge-compare','POST',{...v.args,action:'compare',digest:v.preview.digest,confirm_share:!!d.confirm_share});
    if(modal===pending&&pid===v.project&&eid===v.enterprise){
        const labels={potential_conflict:'Có khả năng mâu thuẫn',consistent:'Không thấy mâu thuẫn trong đoạn trích',unclear:'Chưa đủ dữ kiện'};
        show('Kết quả đối chiếu',`<div class="stack"><h3>${esc(labels[r.result.status])}</h3><small>Model: ${esc(r.model)} · chỉ là nhận xét AI trên đoạn trích.</small><p>${esc(r.result.summary)}</p>
        ${r.result.quotes.map(q=>`<article class="card"><strong>Nguồn ${q.source} · ${esc(v.preview.sources[q.source-1].title)} · v${v.preview.sources[q.source-1].version}</strong><p>${esc(q.text)}</p></article>`).join('')}
        <small>Không có thay đổi nào được áp dụng.</small>${btn('Chọn cặp nguồn khác','knowledge-compare','search','outline')}${btn('Quay lại rà soát','knowledge-conflicts','history','outline')}</div>`);
    }return true;
}
case 'evo-compare-preview':{
    const v=evolutionCompare;if(!v||eid!==v.scope.enterprise||pid!==v.scope.project)throw Error('Phạm vi đã thay đổi.');
    const sources=[1,2].map(i=>{const n=v.catalog[Number(d['source_'+i])];if(d['source_'+i]===''||!n)throw Error('Chọn đúng hai nguồn.');return {...n.source,offset:Number(d['offset_'+i])};});
    const args={...v.scope,sources,confirm_read:!!d.confirm_read};const pending=modal;
    const preview=await api('evolution-compare/'+v.agent,'POST',{...args,action:'preview'});
    if(modal===pending&&eid===v.scope.enterprise&&pid===v.scope.project){evolutionCompare={...v,args,preview};evolutionComparePreview(evolutionCompare);}return true;
}
case 'evo-compare-run':{
    const v=evolutionCompare;if(!v?.preview||eid!==v.scope.enterprise||pid!==v.scope.project)throw Error('Phạm vi đã thay đổi.');
    const pending=modal;
    const r=await api('evolution-compare/'+v.agent,'POST',{...v.args,action:'compare',digest:v.preview.digest,confirm_share:!!d.confirm_share});
    if(modal===pending&&eid===v.scope.enterprise&&pid===v.scope.project){
        const labels={potential_conflict:'Có khả năng mâu thuẫn',consistent:'Không thấy mâu thuẫn trong đoạn trích',unclear:'Chưa đủ dữ kiện'};
        show('Kết quả đối chiếu',`<div class="stack"><section class="card"><h3>${esc(labels[r.result.status])}</h3><small>Model: ${esc(r.model)} · nhận xét AI trên hai đoạn trích, chưa được xác minh độc lập.</small><p>${esc(r.result.summary)}</p>${r.result.quotes.map(q=>`<p><strong>Nguồn ${q.source}</strong> · ${esc(v.preview.sources[q.source-1].title)}<br>${esc(q.text)}</p>`).join('')}</section><small>Không áp dụng bất kỳ thay đổi nào.</small>${btn('Chọn cặp nguồn khác','evo-compare','search','outline',v.agent)}${btn('Quay lại rà soát','evo-workforce','history','outline',v.agent)}</div>`);
    }return true;
}
case 'evolution-form':{
    const scope={enterprise:Number(f.dataset.enterprise),project:Number(f.dataset.project)};
    await api('evolution/'+f.dataset.target,'POST',{...scope,base_digest:f.dataset.base,field:d.field,mode:d.mode,source:d.source,evidence:d.evidence,value:d.value,reason:d.reason,share_evidence:!!d.share_evidence});
    await refresh();await openEvolution(f.dataset.target,scope);return true;
}
case 'evolution-review':{
    const scope={enterprise:Number(f.dataset.enterprise),project:Number(f.dataset.project)};
    await api('evolution-review/'+f.dataset.id,'POST',{...scope,action:f.dataset.action,digest:f.dataset.digest,reason:d.reason,confirmed:!!d.confirmed});
    await refresh();await openEvolution(f.dataset.target,scope);return true;
}
case 'create-agent':{
    const newAgent=await api('agent','POST',{...d,enterprise:eid});
    await refresh();close();agentId=newAgent.id;panel='profile';tab=0;render(true);
    return true;
}
case 'benchmark-form':
    await api('benchmark','POST',{model:d.model,approved:!!d.approved});
    await refresh();await advancedAction('benchmark');return true;
case 'objective-plan-create':{
    const task=await api('objective-plan','POST',{conversation:cid,goal:d.goal,share_planning:!!d.share_planning,share_policy:!!d.share_policy,smart_assignment:!!d.smart_assignment});
    await refresh();taskDetail(task.id);return true;
}
case 'objective-plan-approve':{
    await api('objective-plan/'+f.dataset.id+'/approve','POST',{digest:f.dataset.digest,share_execution:!!d.share_execution,receive_handoffs:!!d.receive_handoffs,receive_artifacts:!!d.receive_artifacts});
    await refresh();taskDetail(f.dataset.id);return true;
}
case 'objective-form':{
    if(Number(f.dataset.conversation)!==cid)throw Error('Hội thoại đã thay đổi.');
    const form=new FormData(f);
    const payload={conversation:cid,title:d.title,critical:!!d.critical,require_signoff:!!d.require_signoff,auto_execute:!!d.auto_execute,share_execution:!!d.share_execution,receive_handoffs:!!d.receive_handoffs,receive_artifacts:!!d.receive_artifacts,allow_drive_tool:!!d.allow_drive_tool,allow_office_tool:!!d.allow_office_tool,allow_code_tool:!!d.allow_code_tool,instructions:d.instructions,criteria:d.skill_ref?undefined:readJson(d.criteria,'Tiêu chí'),depends_on:form.getAll('depends_on').map(Number),
        raci:{R:form.getAll('R').map(Number),A:[Number(d.A)],V:d.V?[Number(d.V)]:[],C:form.getAll('C').map(Number),I:form.getAll('I').map(Number),S:form.getAll('S').map(Number)}};
    if(d.skill_ref){const [id,version,sha256]=d.skill_ref.split(':');payload.skill_ref={id:Number(id),version:Number(version),sha256};}
    const selectedKnowledge=JSON.parse(f.dataset.knowledge||'[]');if(selectedKnowledge.length){payload.knowledge_refs=selectedKnowledge;payload.share_knowledge=!!d.share_knowledge;}
    if(d.code_target){const [bundle,version,base_lifecycle=0]=d.code_target.split(':').map(Number);payload.code_target={bundle,version,base_lifecycle};payload.share_code=!!d.share_code;}
    const task=await api('task-plan','POST',payload);
    await refresh();taskDetail(task.id);return true;
}
case 'objective-signoff':{
    await api('task-plan/'+f.dataset.id+'/signoff','POST',{digest:f.dataset.digest,reason:d.reason,verified_evidence:!!d.verified_evidence,share_handoff:!!d.share_handoff,handoff_content:d.handoff_content,share_artifact:!!d.share_artifact,artifact_handoff:d.share_artifact?readJson(d.artifact_handoff,'Phiên bản file'):null});await refresh();taskDetail(f.dataset.id);return true;
}
case 'objective-verify':{
    await api('task-plan/'+f.dataset.id+'/verify','POST',{source:d.source,evidence:readJson(d.evidence,'Bằng chứng')});
    await refresh();taskDetail(f.dataset.id);return true;
}
case 'cloud-form':{let r=await api('cloud','POST',{...d,conversation:Number(f.dataset.conversation),request_key:f.dataset.key,confirm:!!d.confirm});await refresh();taskDetail(r.task);toast('Đã đưa tác vụ Cloud vào hàng đợi.');return true;}case 'office-form':{const r=await api('office','POST',{...d,project:Number(f.dataset.project),request_key:f.dataset.key});await refresh();close();toast(r.status==='verified'?'Đã tạo và xác minh tài liệu Google.':'Tài liệu chưa xác minh. Kiểm tra trạng thái trong Sản phẩm.');return true;}case 'advanced-record':await api('records','POST',{...d,kind:f.dataset.kind==='memory-enterprise'?'memory':f.dataset.kind,id:Number(f.dataset.id||0),project:f.dataset.kind==='memory-enterprise'?0:Number(f.dataset.scope),enterprise:f.dataset.kind==='memory-enterprise'?Number(f.dataset.scope):0,locked:!!d.locked,share_ai:!!d.share_ai,approve_replacement:!!d.approve_replacement});await refresh();close();toast('Đã lưu.');return true;case 'advanced-artifact':await api('artifact','POST',{...d,project:pid,id:Number(f.dataset.id||0),action:submitter?.value||'save',source_version:Number(f.querySelector('#artifact-version')?.value||0)});await refresh();close();toast('Đã ghi và xác minh phiên bản trên Drive.');return true;case 'advanced-settings-form':adv=await api('advanced-settings','POST',{...d,auto_research:!!d.auto_research,paused:!!d.paused,cross_review:!!d.cross_review,parallel_review:!!d.parallel_review,parallel_objectives:!!d.parallel_objectives});render();toast('Đã lưu.');return true;case 'advanced-simulation':{let r=await api('simulation','POST',d);document.getElementById('simulation-result').innerHTML=detail('Thu vào quỹ',Number(r.income).toLocaleString('vi-VN')+' đ')+detail('Số dư',Number(r.balance).toLocaleString('vi-VN')+' đ')+detail('Doanh thu hòa vốn',r.break_even===null?'Không xác định':Math.round(r.break_even).toLocaleString('vi-VN')+' đ');return true;}}return false;}
root.addEventListener('change',async e=>{
    if(e.target.matches('#advanced-artifact select[name=format]')){svgDraftHistory.delete(e.target.form);refreshSvgControls(e.target.form);}
    if(e.target.id==='artifact-preview-size'){renderArtifactPreview(e.target.form);return;}
    if(e.target.matches('[data-svg-name]')){
        try{updateSvgLayer(e.target.form,Number(e.target.dataset.svgName),'svg-name',e.target.value);}
        catch(err){toast(err.message);}
        return;
    }
    if(e.target.id==='setup-document'){
        const file=e.target.files?.[0],current=wizard;
        if(!file||!current)return;
        const office=/\.(docx|xlsx|pptx|odt|ods|odp)$/i.test(file.name),native=/\.(pdf|png|jpe?g|webp)$/i.test(file.name);
        if((!native&&!office&&!/\.(txt|csv|tsv|md|json|html|htm)$/i.test(file.name))||file.size>((office||native)?1048576:128000)){toast('Định dạng hoặc kích thước không hỗ trợ (văn bản 128 KB, Office/PDF/ảnh 1 MB).');return;}
        const offset=Number(document.getElementById('setup-document-offset')?.value||0);
        if(!Number.isInteger(offset)||offset<0||offset>128000||(native&&offset!==0)){toast('Vị trí đoạn trích không hợp lệ. PDF/ảnh cần vị trí 0.');return;}
        const model=settings.model;
        if(native&&!/^(openai|google)\/[a-zA-Z0-9._:/-]+$/.test(model||'')){toast('Chọn model ChatGPT/Gemini cụ thể trong Cài đặt để đọc PDF/ảnh.');e.target.value='';return;}
        if(current.sources.length>=10){toast('Tối đa 10 nguồn trong một bản nháp.');return;}
        if(!confirm(native?'Bạn có quyền đọc và đồng ý gửi nguyên tệp tới OpenRouter / '+model+' để phiên âm? Một lượt AI có thể tính phí; kết quả chưa kiểm chứng.':'Bạn xác nhận có quyền đọc tài liệu này? WordPress chỉ trích xuất văn bản; chưa gửi AI.')){e.target.value='';return;}
        captureWizard();
        try{
            const bytes=new Uint8Array(await file.arrayBuffer());let binary='';
            for(let i=0;i<bytes.length;i+=32768)binary+=String.fromCharCode(...bytes.subarray(i,i+32768));
            if(wizard!==current||current.step!==0||!document.getElementById('setup-form'))return;
            const source=await api('setup-document','POST',{name:file.name,base64:btoa(binary),authorized:true,offset,...(native?{native_confirm:true,model}:{})});
            if(wizard!==current||!document.getElementById('setup-form')||current.step!==0)return;
            captureWizard();
            if(current.sources.length>=10)throw Error('Tối đa 10 nguồn trong một bản nháp.');
            current.sources.push(source);setupRender();toast(native?'Đã nhận phiên âm AI chưa kiểm chứng.':'Đã đọc trích đoạn, chưa gửi AI.');
        }catch(err){toast(err.message);}
        return;
    }
    if(e.target.id==='artifact-version'){try{const r=await api('artifact/'+e.target.dataset.artifact+'?version='+e.target.value);const ta=document.querySelector('#advanced-artifact textarea[name=content]');if(ta){svgDraftHistory.delete(ta.form);ta.value=r.content;ta.form.elements.format.value=r.format;refreshSvgControls(ta.form);}}catch(err){toast(err.message);}}});

systemTheme.addEventListener('change',()=>{if(theme==='system'&&!modal)render(true);});
root.addEventListener('keydown',event=>{
    if(!modal)return;
    if(event.key==='Escape'){event.preventDefault();close();return;}
    if(event.key!=='Tab')return;
    const elements=[...root.querySelectorAll('.modal button:not(:disabled),.modal [href],.modal input:not([type="hidden"]),.modal select,.modal textarea')].filter(el=>el.getClientRects().length);
    const first=elements[0],last=elements.at(-1);
    if(!first)return;
    if(event.shiftKey&&document.activeElement===first){event.preventDefault();last.focus();}
    else if(!event.shiftKey&&document.activeElement===last){event.preventDefault();first.focus();}
});
(async()=>{try{if(!C.ready)throw Error('Cần kích hoạt plugin ProjifyLab Core.');try{[eid,pid,cid]=JSON.parse(localStorage.getItem('pla_context')||'[0,0,0]');}catch{}await refresh();settings=await api('settings');adv=await api('advanced-settings');await history();}catch(e){bootError=e.message;}render();poll();if(!bootError)pwaReady();})();
})();
