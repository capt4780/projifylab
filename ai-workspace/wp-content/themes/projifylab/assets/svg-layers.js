'use strict';

window.PLA_SVG_LAYERS = (() => {
    const svgNamespace = 'http://www.w3.org/2000/svg';
    const inkscapeNamespace = 'http://www.inkscape.org/namespaces/inkscape';
    const graphic = new Set(['g', 'svg', 'path', 'rect', 'circle', 'ellipse', 'line', 'polyline',
        'polygon', 'image', 'text', 'use', 'switch']);
    const layerName = 'data-pla-layer-name';
    const displayValue = 'data-pla-layer-display';
    const displayPriority = 'data-pla-layer-display-priority';

    function read(source) {
        if (!source.trim() || source.length > 2 * 1024 * 1024 || /<!DOCTYPE|<!ENTITY/i.test(source)) {
            throw new Error('Cần nội dung SVG hợp lệ, tối đa 2 MB, không có khai báo DOCTYPE hoặc ENTITY.');
        }
        const document = new DOMParser().parseFromString(source, 'image/svg+xml');
        const root = document.documentElement;
        if (root.localName !== 'svg' || root.namespaceURI !== svgNamespace || document.querySelector('parsererror')) {
            throw new Error('Sửa cú pháp SVG trước khi chỉnh lớp.');
        }
        const layers = Array.from(root.children).filter(element =>
            element.namespaceURI === svgNamespace && graphic.has(element.localName));
        return { document, layers };
    }

    function name(layer) {
        return layer.getAttribute(layerName) || layer.getAttributeNS(inkscapeNamespace, 'label') ||
            layer.getAttribute('id') || layer.localName;
    }

    function rename(layer, value) {
        const label = value.trim().slice(0, 120);
        if (label) layer.setAttribute(layerName, label);
        else layer.removeAttribute(layerName);
    }

    function hidden(layer) {
        const display = layer.style.getPropertyValue('display') || layer.getAttribute('display');
        return display === 'none';
    }

    function toggle(layer) {
        if (layer.hasAttribute(displayValue)) {
            const restored = layer.getAttribute(displayValue);
            if (restored) layer.style.setProperty('display', restored, layer.getAttribute(displayPriority) || '');
            else layer.style.removeProperty('display');
            if (!layer.getAttribute('style')?.trim()) layer.removeAttribute('style');
            layer.removeAttribute(displayValue);
            layer.removeAttribute(displayPriority);
        } else if (hidden(layer)) {
            layer.style.setProperty('display', 'inline', 'important');
        } else {
            layer.setAttribute(displayValue, layer.style.getPropertyValue('display'));
            layer.setAttribute(displayPriority, layer.style.getPropertyPriority('display'));
            layer.style.setProperty('display', 'none', 'important');
        }
    }

    function move(document, layer, other) {
        if (!other) return;
        const original = document.createComment('');
        const destination = document.createComment('');
        layer.replaceWith(original);
        other.replaceWith(destination);
        original.replaceWith(other);
        destination.replaceWith(layer);
    }

    function insertImage(source, image) {
        if (!['image/png','image/jpeg','image/webp'].includes(image.mime) ||
            !Number.isInteger(image.width) || image.width < 1 || !Number.isInteger(image.height) || image.height < 1 ||
            typeof image.base64 !== 'string' || !/^[A-Za-z0-9+/]+={0,2}$/.test(image.base64)) {
            throw new Error('Không đọc được ảnh thương hiệu.');
        }
        const xml = source.trim() ? read(source).document : document.implementation.createDocument(svgNamespace, 'svg');
        const root = xml.documentElement;
        if (!source.trim()) root.setAttribute('viewBox', `0 0 ${image.width} ${image.height}`);
        const box = root.getAttribute('viewBox')?.trim().split(/[ ,]+/).map(Number) || [];
        const layer = xml.createElementNS(svgNamespace,'image');
        const ratio = box.length === 4 && box.every(Number.isFinite) && box[2] > 0 && box[3] > 0
            ? Math.min(1, box[2] / image.width, box[3] / image.height) : 1;
        if (box.length === 4 && box.every(Number.isFinite)) {
            layer.setAttribute('x', String(box[0]));
            layer.setAttribute('y', String(box[1]));
        }
        layer.setAttribute('width', String(image.width * ratio));
        layer.setAttribute('height', String(image.height * ratio));
        layer.setAttribute('href', `data:${image.mime};base64,${image.base64}`);
        rename(layer, image.title || 'Ảnh thương hiệu');
        root.append(layer);
        const output = new XMLSerializer().serializeToString(xml);
        if (new TextEncoder().encode(output).length > 2 * 1024 * 1024) throw new Error('SVG vượt giới hạn 2 MB sau khi chèn ảnh.');
        return output;
    }

    function serialize(xml) {
        const output=new XMLSerializer().serializeToString(xml);
        if(new TextEncoder().encode(output).length>2*1024*1024)throw new Error('SVG vượt giới hạn 2 MB.');
        return output;
    }
    function addShape(source,kind) {
        if(!['rect','circle','text'].includes(kind))throw new Error('Loại hình không hỗ trợ.');
        const xml=source.trim()?read(source).document:document.implementation.createDocument(svgNamespace,'svg');
        const root=xml.documentElement;
        if(!source.trim())root.setAttribute('viewBox','0 0 1080 1080');
        const box=root.getAttribute('viewBox')?.trim().split(/[ ,]+/).map(Number)||[];
        const [x,y,w,h]=box.length===4&&box.every(Number.isFinite)&&box[2]>0&&box[3]>0?box:[0,0,100,100];
        const el=xml.createElementNS(svgNamespace,kind);
        const size=Math.min(w,h)*.25;
        const attrs=kind==='rect'?{x:x+w*.375,y:y+h*.375,width:size,height:size,rx:size*.08,fill:'#007AFF'}:
            kind==='circle'?{cx:x+w*.5,cy:y+h*.5,r:size*.5,fill:'#007AFF'}:
            {x:x+w*.1,y:y+h*.5,'font-size':Math.min(w,h)*.07,fill:'#111111'};
        Object.entries(attrs).forEach(([k,v])=>el.setAttribute(k,String(v)));
        if(kind==='text')el.textContent='Văn bản mới';
        rename(el,({rect:'Hình chữ nhật',circle:'Hình tròn',text:'Văn bản'})[kind]);
        root.append(el);
        return serialize(xml);
    }
    function properties(layer) {
        const kind=layer.localName;
        const numeric=({rect:['x','y','width','height','rx'],circle:['cx','cy','r'],ellipse:['cx','cy','rx','ry'],image:['x','y','width','height'],text:['x','y','font-size'],line:['x1','y1','x2','y2']})[kind]||[];
        const fields=numeric.map(key=>({key,value:layer.getAttribute(key)??'',type:'number'}));
        fields.push({key:'opacity',value:layer.style.getPropertyValue('opacity')||layer.getAttribute('opacity')||'1',type:'number'});
        if(['rect','circle','ellipse','path','polygon','polyline','text','line'].includes(kind)){
            fields.push({key:'fill',value:layer.style.getPropertyValue('fill')||layer.getAttribute('fill')||'',type:'text'});
            fields.push({key:'stroke',value:layer.style.getPropertyValue('stroke')||layer.getAttribute('stroke')||'',type:'text'});
        }
        if(kind==='text'&&!layer.children.length)fields.push({key:'text',value:layer.textContent,type:'text'});
        return fields;
    }
    function setProperty(layer,key,value) {
        const field=properties(layer).find(f=>f.key===key);
        if(!field)throw new Error('Thuộc tính không được hỗ trợ.');
        const raw=String(value).trim();
        if(key==='text'){if(raw.length>2000)throw new Error('Văn bản tối đa 2000 ký tự.');layer.textContent=raw;return;}
        if(key==='fill'||key==='stroke'){
            if(!/^(?:#[0-9a-f]{3,4}|#[0-9a-f]{6}|#[0-9a-f]{8}|none|currentColor)$/i.test(raw))throw new Error('Nhập màu HEX, none hoặc currentColor.');
            layer.style.setProperty(key,raw,'important');return;
        }
        if(!raw||!/^[-+]?(?:\d+(?:\.\d*)?|\.\d+)$/.test(raw))throw new Error('Nhập số theo đơn vị SVG, không kèm đơn vị.');
        const n=Number(raw);
        if(!Number.isFinite(n)||Math.abs(n)>1e7||(['width','height','r','rx','ry','font-size'].includes(key)&&n<0)||(key==='opacity'&&(n<0||n>1)))throw new Error('Giá trị nằm ngoài giới hạn.');
        if(key==='opacity')layer.style.setProperty(key,String(n),'important');else layer.setAttribute(key,String(n));
    }
    return { read, name, rename, hidden, toggle, move, insertImage, serialize, addShape, properties, setProperty };
})();
