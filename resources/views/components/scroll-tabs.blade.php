{{-- แถบเม็ดยาสีเทาที่เลื่อนซ้าย-ขวาได้บนจอแคบ: ขอบจางข้างที่ยังมีต่อ ให้รู้ว่าเลื่อนได้ + เม็ดที่เลือกอยู่เลื่อนเข้ามาให้เห็น
     relative จำเป็น: sr-only (absolute) ในเม็ดที่อยู่นอกจอจะดันทั้งหน้าให้กว้างเกินจอมือถือถ้าไม่มี --}}
<nav data-scroll-tabs {{ $attributes->merge(['class' => 'scroll-tabs relative flex gap-1.5 bg-gray-100 rounded-xl p-1.5 overflow-x-auto max-w-full']) }}>{{ $slot }}</nav>
@once
    @push('scripts')
    <script>
        (function () {
            function edges(nav) {
                nav.classList.toggle('has-left', nav.scrollLeft > 4);
                nav.classList.toggle('has-right', nav.scrollLeft + nav.clientWidth < nav.scrollWidth - 4);
            }
            window.scrollTabIntoView = function (nav, el) {
                if (! el || nav.scrollWidth <= nav.clientWidth + 4) return;
                var n = nav.getBoundingClientRect(), r = el.getBoundingClientRect();
                nav.scrollLeft += r.left - n.left - (n.width - r.width) / 2;
            };
            document.querySelectorAll('[data-scroll-tabs]').forEach(function (nav) {
                window.scrollTabIntoView(nav, nav.querySelector('[aria-current]'));
                edges(nav);
                nav.addEventListener('scroll', function () { edges(nav); }, { passive: true });
                window.addEventListener('resize', function () { edges(nav); });
            });
        })();
    </script>
    @endpush
@endonce
