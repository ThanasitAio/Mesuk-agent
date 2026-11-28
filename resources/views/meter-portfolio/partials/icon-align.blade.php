{{-- happyest public/assets/js/icon-label-align.js (โหลดทุกหน้าของ layouts.property) เฉพาะใน .cm-page ของสองหน้านี้
     ใส่ .hi-label-icon ให้ไอคอน Bootstrap ที่อยู่ข้างข้อความ (ปุ่ม ชิป ลิงก์ ป้าย) แล้ว meter-portfolio.css เลื่อนลง .065em ให้ตรงกับตัวอักษร
     ไม่ใส่: ไอคอนเดี่ยว ไอคอนเหนือข้อความ (flex แนวตั้ง) ไอคอนลอย/ป้ายตัวเลข และวงกลมที่มีตัวอักษร + ไอคอน --}}
<script>
(function () {
    'use strict';

    var root = document.querySelector('.cm-page');
    if (!root) return;
    var ICON = 'i.bi, i[class*="bi-"], svg.bi';
    var LABEL_TAGS = { SPAN: 1, B: 1, STRONG: 1, SMALL: 1, EM: 1, LABEL: 1 };

    function hasLabel(icon) {
        var host = icon.parentNode;
        if (!host || host.nodeType !== 1) return false;
        var n;
        for (n = host.firstChild; n; n = n.nextSibling) {
            if (n === icon) continue;
            if (n.nodeType === 3 && /\S/.test(n.nodeValue)) return true;
            if (n.nodeType === 1 && LABEL_TAGS[n.tagName] && !n.querySelector(ICON) &&
                !/(^|\s)(visually-hidden|sr-only)(\s|$)/.test(n.className || '') && /\S/.test(n.textContent)) {
                if (!n.getClientRects().length) continue; // ซ่อนอยู่ที่ความกว้างนี้: ไอคอนอยู่เดี่ยว
                var pos = window.getComputedStyle(n).position;
                if (pos !== 'absolute' && pos !== 'fixed') return true; // ป้ายตัวเลขที่ลอยบนไอคอนไม่ใช่ข้อความ
            }
        }
        return false;
    }

    function shouldMark(icon) {
        if (icon.hasAttribute('data-no-icon-align')) return false;
        if (!hasLabel(icon)) return false;
        var cs = window.getComputedStyle(icon);
        if (cs.position === 'absolute' || cs.position === 'fixed') return false;
        var host = icon.parentNode;
        var hs = window.getComputedStyle(host);
        if (hs.display.indexOf('flex') !== -1 && hs.flexDirection.indexOf('column') === 0) return false;
        var r = host.getBoundingClientRect();
        if (r.width > 0 && Math.abs(r.width - r.height) < 2 && parseFloat(hs.borderTopLeftRadius) >= r.width * 0.4) return false;
        return true;
    }

    function scan(node) {
        if (!node || node.nodeType !== 1) return;
        var list = [];
        if (node.matches && node.matches(ICON)) list.push(node);
        var found = node.querySelectorAll(ICON), i;
        for (i = 0; i < found.length; i++) list.push(found[i]);
        for (i = 0; i < list.length; i++) {
            var on = shouldMark(list[i]);
            if (on !== list[i].classList.contains('hi-label-icon')) list[i].classList.toggle('hi-label-icon', on);
        }
    }

    var pending = [], queued = false;
    function flush() {
        queued = false;
        var batch = pending; pending = [];
        for (var i = 0; i < batch.length; i++) if (batch[i].isConnected !== false) scan(batch[i]);
    }
    function queue(node) {
        pending.push(node);
        if (!queued) { queued = true; (window.requestAnimationFrame || window.setTimeout)(flush); }
    }

    scan(root);
    if (window.MutationObserver) {
        new MutationObserver(function (muts) {
            for (var i = 0; i < muts.length; i++) {
                var m = muts[i];
                if (m.type === 'childList') {
                    for (var j = 0; j < m.addedNodes.length; j++) {
                        var a = m.addedNodes[j];
                        if (a.nodeType === 1) queue(a);
                        else if (a.nodeType === 3 && m.target.nodeType === 1) queue(m.target);
                    }
                }
            }
        }).observe(root, { childList: true, subtree: true });
    }
    // ฟอนต์ไอคอน/ฟอนต์หน้าโหลดเสร็จแล้วขนาดกล่องเปลี่ยน (เช็กวงกลม) - สแกนอีกรอบตอนโหลดครบ และเมื่อเปลี่ยนความกว้าง
    window.addEventListener('load', function () { scan(root); });
    var rt;
    window.addEventListener('resize', function () { clearTimeout(rt); rt = setTimeout(function () { scan(root); }, 200); });
})();
</script>
