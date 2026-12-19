{{-- ป๊อปอัปแจ้งเตือนสลิป ทุกหน้า เฉพาะผู้บริหารโครงการ (ผู้ใช้ 2026-12-19) - กติกาข้อมูลอยู่ที่ App\Helpers\SlipAlerts
     - 2 เรื่อง: มีคนอื่นแนบสลิป (ผู้เช่าทางเว็บ/ไลน์, ตัวแทน, แอดมิน, ระบบจับคู่สลิป · ไม่รวมสลิปที่ผู้บริหารแนบเอง)
       และบิลได้รับการอนุมัติ (ใครแนบก็ตาม รวมสลิปของผู้บริหารเอง) - บิลเดียวกันที่ยังไม่รับทราบรวมเป็นแถวเดียว
     - หัวข้อตามผู้แนบจริง ("ผู้เช่าแนบสลิปแล้ว" / "แอดมินแนบสลิปให้แล้ว" / ... / "อนุมัติสลิปแล้ว") ไม่เขียนว่าแอดมินเมื่อผู้เช่าแนบ
     - ข้อมูลจาก slip-alerts.index ถามทุก 15 วินาที ขณะแท็บเปิดอยู่และผู้ใช้ยังใช้งาน
       (ไม่ขยับเกิน 30 นาที = หยุดถาม ขยับเมื่อไหร่ถามทันที: ไม่ทำให้ระบบเห็นว่ากำลังใช้งานอยู่ทั้งคืน)
     - ปิดได้ด้วยปุ่ม "รับทราบ" เท่านั้น: คลิกพื้นหลัง/กด Esc ไม่ปิด
     - รับทราบแล้วเก็บใน localStorage ของเบราว์เซอร์นี้ (agSlipAck:<รหัส>) = คอม/มือถือ/เบราว์เซอร์อื่นแจ้งแยกกัน
     - มีคนแนบใหม่ในบิลเดิม หรืออนุมัติภายหลัง (หลังรับทราบไปแล้ว) = แจ้งอีกครั้ง · แสดงรายการที่รับทราบไปแล้วล่าสุด (สีจาง) ไว้ด้านล่าง
     - แสดงไม่เกิน 30 แถว ที่เหลือบอกจำนวน (รับทราบพร้อมกันทั้งหมด)
     - โหมดนำเสนอ (/portfolio เต็มจอ) ไม่เด้งทับ: รอออกจากเต็มจอก่อน --}}
<div id="agSlipAlert" class="hidden fixed inset-0 z-[70] flex items-end sm:items-center justify-center p-3 sm:p-4"
     role="alertdialog" aria-modal="true" aria-labelledby="agSlipAlertTitle" aria-describedby="agSlipAlertSub">
    <div id="agSlipAlertBackdrop" class="absolute inset-0 bg-gray-900/50 opacity-0 transition-opacity duration-200" aria-hidden="true"></div>

    <div id="agSlipAlertPanel" tabindex="-1"
         class="relative w-full max-w-lg bg-white rounded-2xl shadow-2xl flex flex-col overflow-hidden max-h-[calc(100dvh-1.5rem)] sm:max-h-[85vh]
                opacity-0 translate-y-3 transition duration-200 ease-out focus:outline-none">

        <div class="flex items-start gap-3 px-4 sm:px-5 py-4 bg-gradient-to-br from-brand-50 to-white border-b border-brand-100">
            <div class="w-11 h-11 flex-shrink-0 rounded-xl bg-brand-600 bg-gradient-to-br from-brand-500 to-brand-700 flex items-center justify-center shadow-md shadow-brand-200">
                <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4M7 3h10a2 2 0 012 2v16l-3.5-2-3.5 2-3.5-2L5 21V5a2 2 0 012-2z"/>
                </svg>
            </div>
            <div class="min-w-0 flex-1">
                <p class="text-xs font-bold text-brand-700">แจ้งเตือนสลิป</p>
                <h2 id="agSlipAlertTitle" class="text-base sm:text-lg font-black text-gray-900 leading-snug">
                    <span id="agSlipAlertHead">แนบสลิปเข้ามาใหม่</span> <span id="agSlipAlertCount" class="text-brand-700"></span>
                </h2>
                <p id="agSlipAlertSub" class="text-xs text-gray-500 mt-0.5"></p>
            </div>
        </div>

        <div id="agSlipAlertBody" tabindex="0" class="flex-1 min-h-0 overflow-y-auto overscroll-contain px-4 sm:px-5 focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-brand-400"
             aria-label="รายการแจ้งเตือนสลิป">
            <ul id="agSlipAlertNew" class="divide-y divide-gray-100"></ul>

            <div id="agSlipAlertOldWrap" class="hidden border-t border-dashed border-gray-200 pt-3 pb-4">
                <p class="text-xs font-bold text-gray-500">แจ้งไปแล้วก่อนหน้า (รับทราบแล้ว)</p>
                <ul id="agSlipAlertOld" class="mt-1.5 space-y-2"></ul>
            </div>
        </div>

        <div class="flex-shrink-0 border-t border-gray-100 px-4 sm:px-5 pt-3 pb-4 bg-white" style="padding-bottom: max(1rem, env(safe-area-inset-bottom, 0px))">
            <button type="button" id="agSlipAlertAck"
                    class="w-full h-12 rounded-xl bg-brand-600 text-white text-base font-bold shadow-sm transition-colors hover:bg-brand-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:ring-brand-500">
                รับทราบ
            </button>
            <p id="agSlipAlertFoot" class="text-xs text-gray-500 text-center mt-2"><span class="whitespace-nowrap">รับทราบเฉพาะเครื่องนี้</span> · <span class="whitespace-nowrap">ดูย้อนหลังได้ที่<span class="font-semibold text-gray-700">ปุ่มกระดิ่ง</span>ด้านบน</span></p>
        </div>
    </div>
</div>

<script>
(function () {
    const URL_ALERTS = @json(route('slip-alerts.index'));
    const KEY = 'agSlipAck:' + @json((string) session('agent_code'));
    const POLL_MS = 15000;            // ถามทุก 15 วินาที
    const IDLE_MS = 30 * 60 * 1000;   // ไม่ขยับเกิน 30 นาที = หยุดถาม (= ACTIVE_GAP_MINUTES ของ AgentAuthMiddleware)
    const KEEP_MS = 30 * 86400000;    // ลืมรายการที่รับทราบเกิน 30 วัน (server ส่งแค่ 7 วันล่าสุด)
    const OLD_SHOW = 5;               // รายการที่รับทราบแล้วที่แสดงใต้รายการใหม่
    const MAX_ROWS = 30;              // แถวที่แสดง (เบราว์เซอร์ใหม่ช่วงแอดมินอนุมัติทีละมาก ๆ) ที่เหลือบอกจำนวน

    const root = document.getElementById('agSlipAlert');
    if (!root) return;
    const backdrop = document.getElementById('agSlipAlertBackdrop');
    const panel = document.getElementById('agSlipAlertPanel');
    const body = document.getElementById('agSlipAlertBody');
    const listNew = document.getElementById('agSlipAlertNew');
    const listOld = document.getElementById('agSlipAlertOld');
    const oldWrap = document.getElementById('agSlipAlertOldWrap');
    const countEl = document.getElementById('agSlipAlertCount');
    const headEl = document.getElementById('agSlipAlertHead');
    const subEl = document.getElementById('agSlipAlertSub');
    const ackBtn = document.getElementById('agSlipAlertAck');

    // ผู้แนบ (uploaded_by_type) → คำในหัวข้อ / คำบรรยาย
    const WHO_HEAD = { customer: 'ผู้เช่าแนบสลิปแล้ว', admin: 'แอดมินแนบสลิปให้แล้ว', agent: 'ตัวแทนแนบสลิปให้แล้ว', system: 'ระบบจับคู่สลิปให้แล้ว' };
    const WHO_SUB = { customer: 'ผู้เช่าแนบเองแล้ว', admin: 'แอดมินแนบให้แล้ว', agent: 'ตัวแทนแนบให้แล้ว', system: 'ระบบจับคู่สลิปที่ผู้เช่าแนบให้แล้ว' };
    const TONE = {
        approved: 'bg-brand-50 text-brand-700 border-brand-200',
        partial: 'bg-orange-50 text-orange-700 border-orange-200',
        pending: 'bg-blue-50 text-blue-700 border-blue-200',
        rejected: 'bg-red-50 text-red-700 border-red-200',
    };

    let all = [];          // รายการล่าสุดจาก server
    let shown = [];        // เหตุการณ์ที่ยังไม่รับทราบทั้งหมด (กดรับทราบ = รับทราบชุดนี้ รวมที่เกิน MAX_ROWS)
    let shownKey = '';
    let memAck = {};       // เบราว์เซอร์ที่ใช้ localStorage ไม่ได้: จำไว้แค่หน้านี้
    let timer = null, stopped = false, lastActive = Date.now(), prevOverflow = '', returnFocus = null;

    function readAck() {
        try {
            const v = JSON.parse(localStorage.getItem(KEY) || '{}');
            return v && typeof v === 'object' ? Object.assign({}, v, memAck) : Object.assign({}, memAck);
        } catch (e) { return Object.assign({}, memAck); }
    }
    function writeAck(map) {
        const cut = Date.now() - KEEP_MS;
        Object.keys(map).forEach(id => { if (!map[id] || (map[id].t || 0) < cut) delete map[id]; });
        memAck = map;
        try { localStorage.setItem(KEY, JSON.stringify(map)); } catch (e) {}
    }

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    }
    // ข้อความย่อยคั่นด้วย · แต่ละท่อนไม่ตัดกลางคำ (มือถือขึ้นบรรทัดใหม่ระหว่างท่อน ไม่ใช่ "วันที่ / โอน")
    function parts(list) {
        return list.filter(Boolean).map(t => '<span class="whitespace-nowrap">' + esc(t) + '</span>').join(' · ');
    }
    function chip(a, small) {
        return '<span class="inline-flex items-center rounded-full border ' + (small ? 'px-2 py-0 ' : 'px-2.5 py-0.5 ') + 'text-xs font-bold whitespace-nowrap '
            + (TONE[a.state] || TONE.pending) + '">' + esc(a.state_label) + '</span>';
    }
    // 1 แถว = 1 บิล: เหตุการณ์ที่ยังไม่รับทราบของบิลนั้น (สลิปที่แนบ แต่ละรอบ + การอนุมัติ)
    function rowNew(g, again) {
        const ups = g.filter(e => e.kind === 'upload');
        const ok = g.find(e => e.kind === 'approved');
        const head = ok || ups[0];
        // ป้ายรหัสสูง 20px รวมขอบ = เท่าบรรทัดแรกของชื่อทรัพย์ (leading-5): กึ่งกลางตรงกัน (ขอบ 1px บน-ล่างเคยทำให้ป้ายสูง 22px ห้อยต่ำกว่าชื่อ 1-2px)
        // inline-block ไม่ใช่ inline-flex items-center: ข้อความไทยกับรหัส font-mono คนละฟอนต์ ถ้าจัดกลางทีละชิ้น รหัสห้อยต่ำกว่าคำไทย ~1px
        let html = '<li class="py-3">'
            + '<div class="flex items-start gap-2">'
            + (head.code ? '<span class="flex-shrink-0 inline-block whitespace-nowrap rounded-md bg-brand-50 border border-brand-100 px-2 pt-0.5 text-xs leading-4 text-brand-800">รหัสทรัพย์ <span class="font-mono font-bold leading-none">' + esc(head.code) + '</span></span>' : '')
            + '<p class="min-w-0 text-sm leading-5 font-bold text-gray-900 break-words">' + esc(head.property) + '</p></div>'
            + '<div class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1">' + chip(head, false)
            + '<span class="text-sm text-gray-800"><span class="font-semibold">' + esc(head.bill) + '</span> · <span class="tabular-nums">฿' + esc(head.amount) + '</span></span></div>'
            + (head.tenant ? '<p class="text-xs text-gray-600 mt-1 break-words">ผู้เช่า ' + esc(head.tenant) + '</p>' : '');
        ups.forEach(u => {
            html += '<p class="text-xs text-gray-500 mt-0.5">' + parts(['แนบโดย' + u.by, u.at, u.transfer ? 'วันที่โอน ' + u.transfer : '', u.declared ? 'ผู้เช่าแจ้งยอด ฿' + u.declared : '', u.files ? u.files + ' ไฟล์' : '']) + '</p>';
        });
        if (ok) {
            html += '<p class="text-xs font-semibold text-brand-700 mt-0.5">' + parts(['อนุมัติโดย' + ok.by, ok.at]) + '</p>';
            if (!ups.length && ok.slip_by) html += '<p class="text-xs text-gray-500 mt-0.5">' + parts(['สลิปแนบโดย' + ok.slip_by, ok.slip_at]) + '</p>';
        }
        if (again) html += '<p class="mt-1.5 inline-flex rounded-lg border border-sky-200 bg-sky-50 px-2 py-0.5 text-xs font-semibold text-sky-800">แนบใหม่ในบิลที่เคยแจ้งไปแล้ว</p>';
        return html + '</li>';
    }
    function rowOld(a) {
        return '<li class="text-xs text-gray-500 leading-relaxed">'
            + (a.code ? '<span class="font-mono font-bold text-gray-700">' + esc(a.code) + '</span> ' : '')
            + '<span class="font-semibold text-gray-600">' + esc(a.property) + '</span> · ' + esc(a.bill)
            + ' · <span class="whitespace-nowrap">' + (a.kind === 'approved' ? 'อนุมัติ ' : 'แนบ ') + esc(a.at) + '</span> <span class="align-middle">' + chip(a, true) + '</span></li>';
    }
    function groupByRecord(list) {
        const map = new Map();
        list.forEach(a => { if (!map.has(a.record)) map.set(a.record, []); map.get(a.record).push(a); });
        return Array.from(map.values());
    }
    // หัวข้อ + คำบรรยายตามสิ่งที่เกิดขึ้นจริง: ใครแนบ / อนุมัติแล้ว
    function heading(groups) {
        const upRows = groups.filter(g => g.some(e => e.kind === 'upload')).length;
        const okRows = groups.length - upRows;
        const types = Array.from(new Set(shown.filter(e => e.kind === 'upload').map(e => e.type)));
        const one = types.length === 1 ? types[0] : null;
        let head, count;
        if (!okRows) { head = (one && WHO_HEAD[one]) || 'แนบสลิปเข้ามาใหม่'; count = upRows + ' รายการ'; }
        else if (!upRows) { head = 'อนุมัติสลิปแล้ว'; count = okRows + ' รายการ'; }
        else { head = 'แนบสลิปใหม่ ' + upRows + ' · อนุมัติแล้ว'; count = okRows + ' รายการ'; }
        const sub = [];
        if (upRows) sub.push(((one && WHO_SUB[one]) || 'ผู้เช่าหรือทีมงานแนบให้แล้ว') + ' ไม่ต้องแนบซ้ำ');
        if (shown.some(e => e.kind === 'approved')) sub.push('ทีมงานตรวจและอนุมัติแล้ว');
        sub.push('อ่านแล้วกด "รับทราบ" เพื่อปิด');
        headEl.textContent = head;
        countEl.textContent = count;
        subEl.textContent = sub.join(' · ');
    }

    function sync(list) {
        all = Array.isArray(list) ? list : [];
        const ack = readAck();
        shown = all.filter(a => !ack[a.id]);
        if (!shown.length) { close(); shownKey = ''; return; }

        const key = shown.map(a => a.id + ':' + a.state).join('|') + '#' + all.length;
        if (key !== shownKey) {
            shownKey = key;
            const ackedRecords = new Set(Object.keys(ack).map(id => ack[id] && ack[id].r));
            const groups = groupByRecord(shown);
            let html = groups.slice(0, MAX_ROWS).map(g => rowNew(g, g.some(e => e.kind === 'upload') && ackedRecords.has(g[0].record))).join('');
            if (groups.length > MAX_ROWS) {
                html += '<li class="py-3 text-center text-xs font-semibold text-gray-500">และอีก ' + (groups.length - MAX_ROWS) + ' รายการ · กด "รับทราบ" ครั้งเดียวรับทราบทั้งหมด</li>';
            }
            listNew.innerHTML = html;
            const old = groupByRecord(all.filter(a => ack[a.id])).map(g => g[0]).slice(0, OLD_SHOW);
            listOld.innerHTML = old.map(rowOld).join('');
            oldWrap.classList.toggle('hidden', !old.length);
            heading(groups);
        }
        open();
    }

    function isFullscreen() { return !!(document.fullscreenElement || document.webkitFullscreenElement); }

    function open() {
        if (isFullscreen() || !root.classList.contains('hidden')) return;
        returnFocus = document.activeElement;
        root.classList.remove('hidden');
        body.scrollTop = 0;
        prevOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        requestAnimationFrame(() => {
            backdrop.classList.replace('opacity-0', 'opacity-100');
            panel.classList.remove('opacity-0', 'translate-y-3');
            // โฟกัสที่ตัวแผ่น ไม่ใช่ปุ่ม: กด Enter ค้างจากหน้าเดิมจะไม่ไปกดรับทราบโดยไม่ได้อ่าน
            panel.focus({ preventScroll: true });
        });
    }
    function close() {
        if (root.classList.contains('hidden')) return;
        backdrop.classList.replace('opacity-100', 'opacity-0');
        panel.classList.add('opacity-0', 'translate-y-3');
        root.classList.add('hidden');
        document.body.style.overflow = prevOverflow || '';
        const back = returnFocus;
        returnFocus = null;
        if (back && back !== document.body && document.contains(back) && typeof back.focus === 'function') back.focus({ preventScroll: true });
    }

    ackBtn.addEventListener('click', () => {
        const ack = readAck();
        const now = Date.now();
        shown.forEach(a => { ack[a.id] = { r: a.record, t: now }; });
        writeAck(ack);
        shown = [];
        shownKey = '';
        close();
    });

    // ปิดได้ด้วยปุ่มรับทราบเท่านั้น: Esc ไม่ปิด (และไม่ไปปิด popup อื่นที่อยู่ข้างใต้) · Tab วนอยู่ในกล่องนี้
    window.addEventListener('keydown', e => {
        if (root.classList.contains('hidden')) return;
        if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); return; }
        if (e.key !== 'Tab') return;
        e.preventDefault();
        e.stopPropagation();
        const order = body.scrollHeight > body.clientHeight + 1 ? [body, ackBtn] : [ackBtn];
        const i = order.indexOf(document.activeElement);
        const next = i === -1 ? (e.shiftKey ? order[order.length - 1] : order[0]) : order[(i + (e.shiftKey ? -1 : 1) + order.length) % order.length];
        next.focus();
    }, true);

    // รับทราบจากอีกแท็บของเบราว์เซอร์เดียวกัน = ปิดที่แท็บนี้ด้วย
    window.addEventListener('storage', e => { if (e.key === KEY) { shownKey = ''; sync(all); } });
    ['fullscreenchange', 'webkitfullscreenchange'].forEach(ev => document.addEventListener(ev, () => { if (!isFullscreen()) sync(all); }));

    async function poll() {
        if (stopped) return;
        try {
            const res = await fetch(URL_ALERTS, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                cache: 'no-store',
            });
            // หลุดจากระบบ = หยุดถาม (หน้าถัดไปจะพาไปหน้าเข้าสู่ระบบเอง)
            if (res.status === 401 || res.status === 419 || res.redirected) { stopped = true; return; }
            if (!res.ok || !(res.headers.get('content-type') || '').includes('json')) return;
            const data = await res.json();
            sync(data.alerts);
        } catch (e) { /* เน็ตหลุดชั่วคราว: รอบหน้าถามใหม่ */ }
    }
    function schedule() {
        clearTimeout(timer);
        if (!stopped) timer = setTimeout(tick, POLL_MS);
    }
    async function tick() {
        if (!document.hidden && Date.now() - lastActive < IDLE_MS) await poll();
        schedule();
    }
    function wake() {
        const wasIdle = Date.now() - lastActive >= IDLE_MS;
        lastActive = Date.now();
        if (wasIdle && !document.hidden) { poll(); schedule(); }
    }
    ['pointerdown', 'keydown', 'touchstart', 'wheel'].forEach(ev => window.addEventListener(ev, wake, { passive: true, capture: true }));
    let moveAt = 0;
    window.addEventListener('mousemove', () => { const n = Date.now(); if (n - moveAt > 5000) { moveAt = n; wake(); } }, { passive: true });
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) return;
        lastActive = Date.now();
        poll();
        schedule();
    });

    poll();
    schedule();
})();
</script>
