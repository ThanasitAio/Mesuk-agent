@props(['sections', 'badges' => []])
{{-- แถบไปที่หัวข้อ ตรึงใต้แถบบน (หน้าทรัพย์ / การจอง) · sections = [id ของการ์ด => ชื่อ] เรียงตามลำดับการ์ดในหน้า
     badges = [id => ['n' => จำนวน, 'tone' => 'red'|'amber'|'indigo' (รอแอดมิน), 'title' => คำอ่าน]] · ลิงก์ data-jump ที่ไหนก็ได้ในหน้า = เลื่อนไปหา + ไฮไลต์จุดนั้น --}}
<div data-section-nav class="sticky z-[19] -mx-4 lg:-mx-6 px-4 lg:px-6 py-2 mb-2 bg-gray-50 print:hidden" style="top: var(--ag-topbar-h)">
    <x-scroll-tabs aria-label="ไปที่หัวข้อ">
        @foreach($sections as $id => $label)
            <a href="#{{ $id }}" data-jump
               class="section-tab flex-shrink-0 lg:flex-1 inline-flex items-center justify-center gap-1.5 px-3 py-2.5 lg:py-2 text-xs font-semibold rounded-lg text-gray-700 hover:text-brand-700 whitespace-nowrap transition-colors">
                {{ $label }}
                @isset($badges[$id])
                    <span class="text-[10px] font-bold num-badge rounded-full min-w-[18px] h-[18px] px-1 flex items-center justify-center leading-none flex-shrink-0 {{ ['red' => 'bg-red-600 text-white', 'indigo' => 'bg-indigo-100 text-indigo-800'][$badges[$id]['tone']] ?? 'bg-amber-200 text-amber-900' }}" title="{{ $badges[$id]['title'] }}">{{ $badges[$id]['n'] }}<span class="sr-only"> {{ $badges[$id]['title'] }}</span></span>
                @endisset
            </a>
        @endforeach
    </x-scroll-tabs>
</div>
@once
    @push('scripts')
    <script>
        (function () {
            var wrap = document.querySelector('[data-section-nav]');
            if (! wrap) return;
            var nav = wrap.querySelector('[data-scroll-tabs]');
            var tabs = [].slice.call(nav.querySelectorAll('a')).map(function (a) {
                return { a: a, el: document.getElementById(a.hash.slice(1)) };
            }).filter(function (t) { return t.el; });
            var still = window.matchMedia('(prefers-reduced-motion: reduce)');
            var shown = null, picked = null, queued = false;

            // เน้นหัวข้อเดียว = การ์ดที่หัวเพิ่งเลื่อนผ่านใต้แถบนี้ล่าสุด (2 คอลัมน์เริ่มพร้อมกัน = คอลัมน์ซ้าย)
            // เพิ่งกดหัวข้อไหน = เน้นหัวข้อนั้นจนกว่าจะเลื่อนเอง (การ์ดคอลัมน์ขวา / การ์ดท้ายหน้าที่เลื่อนขึ้นมาไม่ถึงแถบ)
            function update() {
                queued = false;
                var line = wrap.getBoundingClientRect().bottom + 24, on;
                if (picked) {
                    on = picked;
                } else if (window.scrollY > 0 && window.scrollY + window.innerHeight >= document.documentElement.scrollHeight - 4) {
                    on = tabs[tabs.length - 1];
                } else {
                    on = tabs[0];
                    tabs.forEach(function (t) {
                        var top = t.el.getBoundingClientRect().top;
                        if (top <= line && top > on.el.getBoundingClientRect().top + 1) on = t;
                    });
                }
                if (on === shown) return;
                shown = on;
                tabs.forEach(function (t) {
                    if (t !== on) t.a.removeAttribute('aria-current'); else t.a.setAttribute('aria-current', 'true');
                });
                window.scrollTabIntoView(nav, on.a);
            }
            function queue() { if (! queued) { queued = true; requestAnimationFrame(update); } }
            function release() { if (picked) { picked = null; queue(); } }
            window.addEventListener('scroll', queue, { passive: true });
            window.addEventListener('resize', queue);
            window.addEventListener('wheel', release, { passive: true });
            window.addEventListener('touchmove', release, { passive: true });
            window.addEventListener('keydown', function (e) { if (/^(Arrow|Page|Home|End| )/.test(e.key)) release(); });

            document.addEventListener('click', function (e) {
                var a = e.target.closest('a[data-jump]');
                if (! a || e.ctrlKey || e.metaKey || e.shiftKey) return;
                var el = document.getElementById(a.hash.slice(1));
                if (! el) return;
                e.preventDefault();
                // ไม่เพิ่มประวัติ: ปุ่ม "กลับ" ต้องกลับไปหน้ารายการ ไม่ใช่หัวข้อก่อนหน้า
                history.replaceState(history.state, '', a.hash);
                var card = el.closest('.info-card');
                picked = tabs.filter(function (t) { return t.el === card; })[0] || null;
                // ไม่ใช้ scrollIntoView: Chrome ยกเลิกกลางทางเมื่อแถบหัวข้อเลื่อนตามไปพร้อมกัน (มือถือ) · การ์ด = ชิดใต้แถบ, แถวข้อมูล = กลางพื้นที่ที่มองเห็น
                var r = el.getBoundingClientRect(), under = parseFloat(getComputedStyle(wrap).top) + wrap.offsetHeight;
                var at = el === card ? under + 8 : Math.max(under + 8, under + (window.innerHeight - 64 - under - r.height) / 2);
                window.scrollTo({ top: window.scrollY + r.top - at, behavior: still.matches ? 'auto' : 'smooth' });
                document.querySelectorAll('.info-flash').forEach(function (x) { x.classList.remove('info-flash'); });
                void el.offsetWidth;
                el.classList.add('info-flash');
                clearTimeout(window._infoFlash);
                window._infoFlash = setTimeout(function () { el.classList.remove('info-flash'); }, 2600);
                queue();
            });
            // รอสคริปต์ของ x-scroll-tabs (scrollTabIntoView) ซึ่งอยู่ถัดไปในหน้า
            document.addEventListener('DOMContentLoaded', update);
        })();
    </script>
    @endpush
@endonce
