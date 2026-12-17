{{-- ปุ่ม data-copy="ข้อความ" (+ [data-copy-label] ข้างใน) คัดลอกลงคลิปบอร์ด - ใช้ร่วมกัน: readonly-note, attention (include ซ้ำได้ สคริปต์ออกครั้งเดียว) --}}
@once
    @push('scripts')
    <script>
        document.addEventListener('click', function (e) {
            var btn = e.target.closest('[data-copy]');
            if (! btn) return;
            var label = btn.querySelector('[data-copy-label]');
            var say = function (text) {
                var old = btn.dataset.copyOld || (btn.dataset.copyOld = label.textContent);
                label.textContent = text;
                clearTimeout(btn._t);
                btn._t = setTimeout(function () { label.textContent = old; }, 2000);
            };
            var fallback = function () {
                var ta = document.createElement('textarea');
                ta.value = btn.dataset.copy;
                ta.style.cssText = 'position:fixed;opacity:0';
                document.body.appendChild(ta);
                ta.select();
                var ok = false;
                try { ok = document.execCommand('copy'); } catch (err) {}
                ta.remove();
                say(ok ? 'คัดลอกแล้ว' : 'คัดลอกไม่สำเร็จ');
            };
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(btn.dataset.copy).then(function () { say('คัดลอกแล้ว'); }, fallback);
            } else {
                fallback();
            }
        });
    </script>
    @endpush
@endonce
