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

    return { read, name, rename, hidden, toggle, move, insertImage };
})();
