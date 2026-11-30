{{-- สคริปต์ของหน้า "วิเคราะห์พอร์ตทรัพย์" (index.blade.php ส่วน scripts) - ฝังในหน้าแบบสคริปต์ของหน้าอื่นในแอปนี้
     (.htaccess ของแอปเปิดไฟล์ใน public/ เฉพาะ css/ build/ images/) · เนื้อหา = happyest public/assets/js/owner-portfolio.js
     ต่างแค่แถบหัวของ layouts/app และ window.opfBooted (ดูหัวสคริปต์) · ครอบด้วยคำสั่ง verbatim ของ Blade จึงไม่แปลงอะไรในสคริปต์
     ห้ามเขียนชื่อคำสั่ง Blade ที่มีเครื่องหมาย at นำหน้าในคอมเมนต์นี้: Blade แยกบล็อก verbatim ก่อนลบคอมเมนต์ --}}
<script>
@verbatim
/* วิเคราะห์พอร์ตทรัพย์ (/portfolio) - ผู้บริหารโครงการ · สคริปต์เดียวกับ happyest /host/portfolio (public/assets/js/owner-portfolio.js)
   ภาพเคลื่อนไหวครั้งเดียว เลือกเดือน แท็บทำเล ตัวกรองรายการ เส้นขอบฟ้า กราฟแนวโน้ม โหมดนำเสนอ
   ต่างจากต้นทางแค่: แถบหัวของ layouts/app ([data-layout="topbar"]) แทนแถบเมนูของ happyest · บอกหน้าว่าสคริปต์ทำงานแล้ว (window.opfBooted)
   ไม่มี dependency · ไวยากรณ์ตามเพดานเบราว์เซอร์ของเว็บ (ไม่มี ||= / .at() / Object.hasOwn) */
(function () {
    'use strict';

    var page = document.querySelector('.opf-page');
    if (!page) {
        return;
    }
    window.opfBooted = true;
    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    // ── เล่นครั้งเดียวเมื่อเลื่อนมาเห็น: การ์ด วงแหวน แถบสัดส่วน แท่งรายเดือน เส้นแนวโน้ม แถบทำเล และตัวเลขที่นับขึ้น ──
    var animated = page.querySelectorAll(
        '[data-opf-reveal], [data-opf-ring], [data-opf-sky], [data-opf-bars], [data-opf-trend], .opf-zones, [data-opf-count]'
    );

    // นับขึ้นจากตัวเลขที่เขียนอยู่ในหน้า (เช่น "8,029" "92.9") แล้วจบที่ข้อความเดิมเป๊ะ ไม่มีตัวเลขเพี้ยนเมื่อเล่นจบ
    function countUp(el) {
        if (reduce || el.getAttribute('data-opf-played')) {
            return;
        }
        el.setAttribute('data-opf-played', '1');
        var text = el.firstChild;
        if (!text || text.nodeType !== 3) {
            return;
        }
        var original = text.nodeValue;
        var target = parseFloat(original.replace(/,/g, ''));
        if (isNaN(target) || target === 0) {
            return;
        }
        var dec = (original.split('.')[1] || '').length;
        var start = null;
        var dur = 1100;
        function frame(t) {
            if (start === null) {
                start = t;
            }
            var p = Math.min(1, (t - start) / dur);
            var v = target * (1 - Math.pow(1 - p, 3));
            if (p < 1) {
                text.nodeValue = v.toFixed(dec).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
                window.requestAnimationFrame(frame);
            } else {
                text.nodeValue = original;
            }
        }
        text.nodeValue = (0).toFixed(dec);
        window.requestAnimationFrame(frame);
    }
    function reveal(el) {
        el.classList.add('is-in');
        if (el.hasAttribute('data-opf-count')) {
            countUp(el);
        }
    }
    if (!('IntersectionObserver' in window) || reduce) {
        Array.prototype.forEach.call(animated, reveal);
    } else {
        var io = new IntersectionObserver(function (entries) {
            entries.forEach(function (e) {
                if (e.isIntersecting) {
                    reveal(e.target);
                    io.unobserve(e.target);
                }
            });
        // threshold 0 + ขอบล่างร่น 60px: ดูที่ขอบบนของการ์ดโผล่พ้นจอ ไม่ใช่สัดส่วนของการ์ด (การ์ดรายการที่ยืดยาวมากจะไม่มีวันเห็นครบ 15% ในจอเดียว แล้วค้างโปร่งใส)
        }, { threshold: 0, rootMargin: '0px 0px -60px 0px' });
        Array.prototype.forEach.call(animated, function (el) { io.observe(el); });
    }

    // ── เลือกเดือน: กดแท่ง/ลูกศรซ้ายขวา → แสดงรายชื่อทรัพย์ของเดือนนั้น ──
    var bars = Array.prototype.slice.call(page.querySelectorAll('[data-opf-month]'));
    var panes = page.querySelectorAll('[data-opf-pane]');
    function selectMonth(ym, focus) {
        bars.forEach(function (b) {
            var on = b.getAttribute('data-opf-month') === ym;
            b.setAttribute('aria-pressed', on ? 'true' : 'false');
            if (on && focus) {
                b.focus();
            }
        });
        Array.prototype.forEach.call(panes, function (p) {
            p.hidden = p.getAttribute('data-opf-pane') !== ym;
        });
    }
    bars.forEach(function (b, i) {
        b.addEventListener('click', function () {
            selectMonth(b.getAttribute('data-opf-month'), false);
        });
        b.addEventListener('keydown', function (e) {
            var next = e.key === 'ArrowRight' ? i + 1 : (e.key === 'ArrowLeft' ? i - 1 : null);
            if (next === null || !bars[next]) {
                return;
            }
            e.preventDefault();
            selectMonth(bars[next].getAttribute('data-opf-month'), true);
        });
    });

    // ── แท็บ ทำเล/จังหวัด/ประเภท ──
    var tabs = page.querySelectorAll('[data-opf-tab]');
    Array.prototype.forEach.call(tabs, function (tab) {
        tab.addEventListener('click', function () {
            var key = tab.getAttribute('data-opf-tab');
            Array.prototype.forEach.call(tabs, function (t) {
                t.setAttribute('aria-selected', t === tab ? 'true' : 'false');
            });
            Array.prototype.forEach.call(page.querySelectorAll('[data-opf-tabpane]'), function (p) {
                var on = p.getAttribute('data-opf-tabpane') === key;
                p.hidden = !on;
                if (on) {
                    // บังคับให้เบราว์เซอร์คำนวณสไตล์ตอนยังซ่อนแถบอยู่ก่อน แถบจึงเลื่อนออกมาให้เห็น (ถ้าใส่ is-in ทันทีจะไม่มีการเปลี่ยนสถานะ)
                    void p.offsetWidth;
                    p.classList.add('is-in');
                }
            });
        });
    });

    // ── ตัวกรองรายการทีละหลัง ──
    var chips = page.querySelectorAll('[data-opf-filter]');
    var list = page.querySelector('[data-opf-props]');
    var props = page.querySelectorAll('[data-opf-props] > .opf-prop');
    var more = page.querySelector('[data-opf-more]');
    var expanded = false;
    // การ์ดเล่นแอนิเมชันเข้าเมื่อกรอง/กดดูทั้งหมด (ครั้งแรกที่โหลดหน้าไม่เล่น)
    function live() {
        if (list) {
            list.classList.add('is-live');
        }
    }
    // พับรายการไว้ 6 หลังแรกเฉพาะตอนดู "ทั้งหมด" · เลือกตัวกรองแล้วเห็นทุกหลังที่ตรง
    function setFold(tag) {
        if (!list || !more) {
            return;
        }
        var fold = tag === '' && !expanded;
        list.classList.toggle('is-folded', fold);
        more.hidden = !fold;
    }
    if (more) {
        more.addEventListener('click', function () {
            expanded = true;
            more.setAttribute('aria-expanded', 'true');
            live();
            setFold('');
        });
    }
    function filterList(tag) {
        var chipFound = false;
        Array.prototype.forEach.call(chips, function (c) {
            var on = c.getAttribute('data-opf-filter') === tag;
            chipFound = chipFound || on;
            c.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
        if (!chipFound) {
            return filterList('');
        }
        live();
        var shown = 0;
        Array.prototype.forEach.call(props, function (li) {
            var tags = ' ' + (li.getAttribute('data-opf-tags') || '') + ' ';
            li.hidden = tag !== '' && tags.indexOf(' ' + tag + ' ') === -1;
            if (!li.hidden) {
                // หน่วงเป็นขั้นแค่ 8 ใบแรก (ใบที่เหลือเข้าพร้อมกันภายใน 0.24 วิ): ไม่จำกัด = ใบที่ 126 ของพอร์ตผู้บริหารโผล่ช้า 3.75 วิ
                // กดตึกแล้วเลื่อนไปเจอการ์ดว่าง กรอบทองกะพริบจบก่อนการ์ดขึ้น
                li.style.setProperty('--i', String(Math.min(shown, 8)));
                shown++;
            }
        });
        setFold(tag);
    }
    Array.prototype.forEach.call(chips, function (c) {
        c.addEventListener('click', function () {
            filterList(c.getAttribute('data-opf-filter'));
        });
    });
    // ── กดตึกบนเส้นขอบฟ้า → ไปที่การ์ดของทรัพย์หลังนั้น (เปิดรายการให้เห็นทั้งหมด แล้วกะพริบกรอบทองให้รู้ว่าหลังไหน) ──
    var flashTimer = null;
    var scrollRaf = 0;
    var savedBehavior = null; // scroll-behavior เดิมของ html (จำครั้งเดียวตอนเริ่มเลื่อน กดตึกซ้ำระหว่างเลื่อนก็ไม่ทับ)
    // เลื่อนด้วยเวลาคงที่ (0.5-0.75 วิ ไม่ว่าไกลแค่ไหน) - เดิมใช้ smooth ของเบราว์เซอร์ที่ใช้เวลาตามระยะทาง การ์ดอยู่ลึกหลายพันพิกเซลก็ช้ามาก
    // คำนวณจุดหมายใหม่ทุกเฟรม: รูปการ์ดข้างบนโหลดแล้วดันหน้าลง จุดหมายยังตรงกลางจอเสมอ · เสร็จแล้วเรียก done
    function scrollToCentre(el, done) {
        window.cancelAnimationFrame(scrollRaf);
        function targetY() {
            var nav = document.querySelector('[data-layout="topbar"]');
            var top = nav && nav.offsetHeight && !document.documentElement.classList.contains('opf-present') ? nav.offsetHeight : 0;
            var r = el.getBoundingClientRect();
            var y = window.pageYOffset + r.top - top - Math.max(12, (window.innerHeight - top - r.height) / 2);
            return Math.max(0, Math.min(y, document.documentElement.scrollHeight - window.innerHeight));
        }
        var from = window.pageYOffset;
        var dist = Math.abs(targetY() - from);
        // หน้านี้ตั้ง html { scroll-behavior: smooth } (portfolio.css แบบ Bootstrap) ทุก scrollTo จึงถูกหน่วงซ้อนกันทุกเฟรม - ปิดตอนเลื่อนเอง แล้วคืนค่าเดิม
        var root = document.documentElement;
        if (savedBehavior === null) {
            savedBehavior = root.style.scrollBehavior;
        }
        root.style.scrollBehavior = 'auto';
        function finish() {
            root.style.scrollBehavior = savedBehavior === null ? '' : savedBehavior;
            savedBehavior = null;
            done();
        }
        if (reduce || dist < 2) {
            window.scrollTo(0, targetY());
            finish();
            return;
        }
        var dur = Math.max(500, Math.min(750, 350 + dist * 0.06));
        var t0 = null;
        function frame(t) {
            if (t0 === null) {
                t0 = t;
            }
            var p = Math.min(1, (t - t0) / dur);
            var e = p < 0.5 ? 4 * p * p * p : 1 - Math.pow(-2 * p + 2, 3) / 2;
            window.scrollTo(0, from + (targetY() - from) * e);
            if (p < 1) {
                scrollRaf = window.requestAnimationFrame(frame);
            } else {
                window.scrollTo(0, targetY());
                finish();
            }
        }
        scrollRaf = window.requestAnimationFrame(frame);
    }
    function goToProperty(id) {
        var li = document.getElementById('opfp-' + id);
        if (!li) {
            return;
        }
        // เปิดรายการเพิ่มเฉพาะเมื่อการ์ดนั้นยังซ่อนอยู่ (พับไว้หรือถูกตัวกรองซ่อน) ไม่งั้นหน้าจะยืดโดยไม่จำเป็น
        if (li.offsetParent === null) {
            expanded = true;
            if (more) {
                more.setAttribute('aria-expanded', 'true');
            }
            filterList('');
        }
        Array.prototype.forEach.call(props, function (p) { p.classList.remove('is-flash'); });
        window.clearTimeout(flashTimer);
        // รูปของการ์ดนี้โหลดทันที (ไม่ต้องรอ lazy) · เลื่อนถึงแล้วค่อยโฟกัสการ์ดและกะพริบกรอบทอง
        Array.prototype.forEach.call(li.querySelectorAll('img[loading=lazy]'), function (im) { im.loading = 'eager'; });
        scrollToCentre(li, function () {
            var card = li.querySelector('.opf-prop-in');
            if (card) {
                if (!card.hasAttribute('href')) {
                    card.setAttribute('tabindex', '-1');
                }
                try {
                    card.focus({ preventScroll: true });
                } catch (e) {
                    card.focus();
                }
            }
            li.classList.add('is-flash');
            flashTimer = window.setTimeout(function () { li.classList.remove('is-flash'); }, 2200);
        });
    }
    // ── รหัสทรัพย์บนยอดตึก: อ่านแนวนอนทุกหลัง · ยกขึ้นทีละระดับเฉพาะเมื่อป้ายชนกัน
    //    พอร์ตใหญ่มีปุ่มก่อนหน้า/ถัดไป ช่วงที่กำลังเห็น และยังปัดกราฟบนมือถือได้ ──
    var sky = page.querySelector('[data-opf-sky]');
    var skyControls = page.querySelector('[data-opf-sky-controls]');
    var skyPrev = page.querySelector('[data-opf-sky-prev]');
    var skyNext = page.querySelector('[data-opf-sky-next]');
    var skyRange = page.querySelector('[data-opf-sky-range]');
    var skyAnnouncement = page.querySelector('[data-opf-sky-announcement]');
    var skyProgress = page.querySelector('[data-opf-sky-progress]');
    var skyScrollFrame = null;
    var skyScrollStopTimer = null;
    var skyAnnounceTimer = null;
    var skyRovingIndex = 0;

    // scrollWidth รวม tooltip/ป้ายรหัสที่ล้นกรอบ จึงหาขอบเลื่อนจากตึกหลังสุดเหมือนตอนตัดสินใจเปิดโหมดเลื่อน
    function skyMaxScroll() {
        if (!sky) {
            return 0;
        }
        var buildings = sky.querySelectorAll('.opf-bldg');
        if (!buildings.length) {
            return 0;
        }
        var skyRect = sky.getBoundingClientRect();
        var lastRect = buildings[buildings.length - 1].getBoundingClientRect();
        return Math.max(0, Math.ceil(sky.scrollLeft + lastRect.right - skyRect.right + 4));
    }

    function updateSkyControls() {
        if (!sky || !skyControls || skyControls.hidden || !sky.classList.contains('is-scroll')) {
            return;
        }
        var buildings = sky.querySelectorAll('.opf-bldg');
        var skyRect = sky.getBoundingClientRect();
        var first = -1;
        var last = -1;
        Array.prototype.forEach.call(buildings, function (building, index) {
            var rect = building.getBoundingClientRect();
            var centre = rect.left + rect.width / 2;
            if (centre >= skyRect.left + 1 && centre <= skyRect.right - 1) {
                if (first < 0) {
                    first = index;
                }
                last = index;
            }
        });
        // กรอบแคบผิดปกติยังต้องบอกตำแหน่งได้ เลือกตึกที่อยู่ใกล้กึ่งกลางกรอบที่สุด
        if (first < 0 && buildings.length) {
            var viewCentre = skyRect.left + skyRect.width / 2;
            var nearest = 0;
            var nearestDistance = Infinity;
            Array.prototype.forEach.call(buildings, function (building, index) {
                var rect = building.getBoundingClientRect();
                var distance = Math.abs(rect.left + rect.width / 2 - viewCentre);
                if (distance < nearestDistance) {
                    nearest = index;
                    nearestDistance = distance;
                }
            });
            first = nearest;
            last = nearest;
        }
        var total = buildings.length;
        var rangeText = total ? ((first === last ? first + 1 : (first + 1) + '–' + (last + 1)) + ' จาก ' + total + ' หลัง') : 'ยังไม่มีทรัพย์';
        if (skyRange && skyRange.textContent !== rangeText) {
            skyRange.textContent = rangeText;
        }
        skyControls.setAttribute('aria-label', 'เลื่อนดูทรัพย์ในกราฟ กำลังดู ' + rangeText);
        // ตัวเลขบนจออัปเดตทันที แต่ screen reader ประกาศหลังหยุดเลื่อน เพื่อไม่อ่านทุกหลังระหว่างการปัด
        window.clearTimeout(skyAnnounceTimer);
        skyAnnounceTimer = window.setTimeout(function () {
            if (skyAnnouncement) {
                skyAnnouncement.textContent = 'กำลังดู ' + rangeText;
            }
        }, 180);

        // เมื่อเลื่อนด้วยปุ่ม/นิ้ว จุด Tab ถัดไปคือตึกแรกที่เห็น ไม่ย้อนกลับไปตึกหลังแรกของพอร์ต
        var activeBuilding = document.activeElement && document.activeElement.closest ? document.activeElement.closest('.opf-bldg') : null;
        if (!activeBuilding && first >= 0 && (skyRovingIndex < first || skyRovingIndex > last)) {
            setSkyRovingIndex(first, false);
        }

        var maxScroll = skyMaxScroll();
        var left = Math.max(0, Math.min(maxScroll, sky.scrollLeft));
        if (skyPrev) {
            skyPrev.disabled = left <= 1;
        }
        if (skyNext) {
            skyNext.disabled = left >= maxScroll - 1;
        }
        if (skyProgress) {
            var trackWidth = skyProgress.clientWidth;
            var contentWidth = maxScroll + sky.clientWidth;
            var thumbWidth = Math.max(18, Math.round(trackWidth * sky.clientWidth / contentWidth));
            thumbWidth = Math.min(trackWidth, thumbWidth);
            var thumbLeft = maxScroll > 0 ? Math.round((trackWidth - thumbWidth) * left / maxScroll) : 0;
            var thumb = skyProgress.querySelector('i');
            if (thumb) {
                thumb.style.width = thumbWidth + 'px';
                thumb.style.left = thumbLeft + 'px';
            }
        }
    }

    function moveSky(direction) {
        if (!sky) {
            return;
        }
        var maxScroll = skyMaxScroll();
        var distance = Math.max(120, Math.round(sky.clientWidth * .82));
        var target = Math.max(0, Math.min(maxScroll, sky.scrollLeft + direction * distance));
        sky.scrollTo({ left: target, behavior: reduce ? 'auto' : 'smooth' });
    }

    function setSkyRovingIndex(index, focus) {
        if (!sky) {
            return;
        }
        var buildings = sky.querySelectorAll('.opf-bldg');
        if (!buildings.length) {
            return;
        }
        skyRovingIndex = Math.max(0, Math.min(buildings.length - 1, index));
        Array.prototype.forEach.call(buildings, function (building, buildingIndex) {
            building.tabIndex = buildingIndex === skyRovingIndex ? 0 : -1;
        });
        if (!focus) {
            return;
        }
        var target = buildings[skyRovingIndex];
        try {
            target.focus({ preventScroll: true });
        } catch (error) {
            target.focus();
        }
        var targetRect = target.getBoundingClientRect();
        var skyRect = sky.getBoundingClientRect();
        if (targetRect.left < skyRect.left + 2 || targetRect.right > skyRect.right - 2) {
            var targetLeft = sky.scrollLeft + targetRect.left + targetRect.width / 2 - skyRect.left - sky.clientWidth / 2;
            targetLeft = Math.max(0, Math.min(skyMaxScroll(), targetLeft));
            sky.scrollTo({ left: targetLeft, behavior: reduce ? 'auto' : 'smooth' });
        }
    }

    function fitCodes() {
        if (!sky) {
            return;
        }
        sky.style.setProperty('--opf-code-extra', '0px');
        var previousScroll = sky.scrollLeft;
        // วัดจากจุดเริ่มทุกครั้ง ไม่เช่นนั้น resize ตอนอยู่กลางกราฟอาจเข้าใจผิดว่าตึกหลังสุดไม่ล้น
        sky.classList.remove('is-scroll');
        sky.scrollLeft = 0;
        // เทียบขอบขวาของตึกหลังสุดกับขอบกรอบ (ไม่ใช้ scrollWidth: ป้ายชี้ตึกที่ซ่อนอยู่ล้นขอบกรอบก็ทำให้ค่านั้นโตทั้งที่ตึกไม่ล้น)
        var allB = sky.querySelectorAll('.opf-bldg');
        var skyRect = sky.getBoundingClientRect();
        var scrolls = allB.length > 0 && allB[allB.length - 1].getBoundingClientRect().right > skyRect.right - 3;
        sky.classList.toggle('is-scroll', scrolls);
        if (skyControls) {
            skyControls.hidden = !scrolls;
        }
        var items = Array.prototype.map.call(sky.querySelectorAll('.opf-bldg'), function (b) {
            var label = b.querySelector('.opf-bcode');
            if (label) {
                label.className = 'opf-bcode';
                label.style.removeProperty('--opf-code-lift');
                label.style.removeProperty('--opf-code-shift');
            }
            return { b: b, label: label };
        });
        var placed = [];
        var levelStep = 14;
        var gapX = 4;
        var gapY = 2;
        var extraTop = 0;
        var firstBuilding = items.length ? items[0].b.getBoundingClientRect() : null;
        var lastBuilding = items.length ? items[items.length - 1].b.getBoundingClientRect() : null;
        function collides(a, b) {
            return a.left < b.right + gapX && a.right + gapX > b.left
                && a.top < b.bottom + gapY && a.bottom + gapY > b.top;
        }
        items.forEach(function (it, i) {
            if (!it.label) {
                return;
            }
            var building = it.b.getBoundingClientRect();
            var width = it.label.offsetWidth;
            var height = it.label.offsetHeight;
            var centre = building.left + building.width / 2;
            var shift = 0;
            var left = centre - width / 2;
            var right = centre + width / 2;
            if (i === 0 && firstBuilding) {
                shift = Math.max(0, skyRect.left + 3 - left);
            } else if (i === items.length - 1 && lastBuilding) {
                var rightEdge = scrolls ? lastBuilding.right : skyRect.right - 3;
                shift = Math.min(0, rightEdge - right);
            }
            var base = it.b.classList.contains('is-ready') ? 18 : 4;
            var level = 0;
            var box;
            do {
                var lift = level * levelStep;
                var bottom = building.top - base - lift;
                box = {
                    left: left + shift,
                    right: right + shift,
                    top: bottom - height,
                    bottom: bottom
                };
                level++;
            } while (placed.some(function (other) { return collides(box, other); }));
            var usedLift = (level - 1) * levelStep;
            it.label.style.setProperty('--opf-code-lift', usedLift + 'px');
            it.label.style.setProperty('--opf-code-shift', shift + 'px');
            if (usedLift > 0 || Math.abs(shift) > .5) {
                it.label.classList.add('has-leader');
            }
            placed.push(box);
            extraTop = Math.max(extraTop, skyRect.top + 3 - box.top);
        });
        // เพิ่มความสูงเฉพาะเคสที่รหัสยาว/ตัวอักษรใหญ่ต้องใช้ระดับเกินช่อง 62px เดิม โดยความสูงของตัวตึกไม่เปลี่ยน
        sky.style.setProperty('--opf-code-extra', Math.max(0, Math.ceil(extraTop)) + 'px');
        sky.scrollLeft = scrolls ? Math.min(previousScroll, skyMaxScroll()) : 0;
        setSkyRovingIndex(Math.min(skyRovingIndex, Math.max(0, allB.length - 1)), false);
        updateSkyControls();
    }
    if (sky) {
        var fitTimer = null;
        var refit = function () {
            window.cancelAnimationFrame(fitTimer);
            fitTimer = window.requestAnimationFrame(fitCodes);
        };
        fitCodes();
        sky.addEventListener('scroll', function () {
            window.cancelAnimationFrame(skyScrollFrame);
            skyScrollFrame = window.requestAnimationFrame(updateSkyControls);
            window.clearTimeout(skyScrollStopTimer);
            skyScrollStopTimer = window.setTimeout(function () {
                // ป้ายรหัส/tooltip อาจทำให้ native scrollWidth ยาวกว่าตึกจริง: ไม่ปล่อยให้ปัดไปเจอพื้นที่ว่างหลังตึกสุดท้าย
                var maxScroll = skyMaxScroll();
                if (sky.scrollLeft > maxScroll + 1) {
                    sky.scrollLeft = maxScroll;
                }
                updateSkyControls();
            }, 180);
        }, { passive: true });
        // ป้ายรหัส+ขนาดอยู่กลางตึก: ตึกริมซ้าย/ขวาของกรอบเลื่อน (overflow ซ่อน) ทำให้ป้ายถูกตัดครึ่ง = ดันเข้ามาในกรอบก่อนแสดง
        function clampTip(event) {
            var b = event.target.closest ? event.target.closest('.opf-bldg') : null;
            var tip = b && b.querySelector('.opf-tip');
            if (!tip) {
                return;
            }
            tip.style.setProperty('--opf-tip-shift', '0px');
            var s = sky.getBoundingClientRect();
            var t = tip.getBoundingClientRect();
            var shift = 0;
            if (t.left < s.left + 2) {
                shift = s.left + 2 - t.left;
            } else if (t.right > s.right - 2) {
                shift = s.right - 2 - t.right;
            }
            tip.style.setProperty('--opf-tip-shift', Math.round(shift) + 'px');
        }
        sky.addEventListener('mouseover', clampTip);
        sky.addEventListener('focusin', clampTip);
        sky.addEventListener('focusin', function (event) {
            var buildings = Array.prototype.slice.call(sky.querySelectorAll('.opf-bldg'));
            var index = buildings.indexOf(event.target);
            if (index >= 0) {
                setSkyRovingIndex(index, false);
            }
        });
        sky.addEventListener('keydown', function (event) {
            var building = event.target.closest ? event.target.closest('.opf-bldg') : null;
            if (!building || !sky.contains(building)) {
                return;
            }
            var buildings = Array.prototype.slice.call(sky.querySelectorAll('.opf-bldg'));
            var index = buildings.indexOf(building);
            var nextIndex = index;
            if (event.key === 'ArrowLeft') {
                nextIndex = index - 1;
            } else if (event.key === 'ArrowRight') {
                nextIndex = index + 1;
            } else if (event.key === 'Home') {
                nextIndex = 0;
            } else if (event.key === 'End') {
                nextIndex = buildings.length - 1;
            } else {
                return;
            }
            event.preventDefault();
            setSkyRovingIndex(nextIndex, true);
        });
        if (skyPrev) {
            skyPrev.addEventListener('click', function () { moveSky(-1); });
        }
        if (skyNext) {
            skyNext.addEventListener('click', function () { moveSky(1); });
        }
        window.addEventListener('resize', refit);
        window.addEventListener('load', refit);
        if (document.fonts && document.fonts.ready) {
            document.fonts.ready.then(refit);
        }
    }

    // ── กราฟแนวโน้ม: ชี้เมาส์ / แตะ / ลากนิ้ว / ลูกศรซ้ายขวา = เส้นนำสายตา + จุด + กล่องข้อมูลของเดือนนั้น (ข้อมูลอยู่ใน data-* ของ .opf-tp ที่เซิร์ฟเวอร์พิมพ์ไว้) ──
    (function () {
        var root = page.querySelector('[data-opf-trend]');
        var plot = root && root.querySelector('[data-opf-trend-plot]');
        var tip = root && root.querySelector('[data-opf-tip]');
        if (!plot || !tip) {
            return;
        }
        var pts = Array.prototype.slice.call(plot.querySelectorAll('.opf-tp'));
        if (pts.length < 2) {
            return;
        }
        var slot = {};
        ['when', 'val', 'sqm', 'delta'].forEach(function (k) {
            slot[k] = tip.querySelector('[data-k="' + k + '"]');
        });
        var nowIdx = 0;
        pts.forEach(function (p, i) {
            if (p.classList.contains('is-now')) {
                nowIdx = i;
            }
        });
        var active = -1;
        var dragging = false;

        function hide() {
            if (active !== -1) {
                pts[active].classList.remove('is-active');
            }
            active = -1;
            root.classList.remove('is-scrub');
            tip.hidden = true;
        }

        function show(i) {
            i = Math.max(0, Math.min(pts.length - 1, i));
            if (i === active) {
                return;
            }
            if (active !== -1) {
                pts[active].classList.remove('is-active');
            }
            active = i;
            var el = pts[i];
            el.classList.add('is-active');
            root.classList.add('is-scrub');
            plot.style.setProperty('--sx', el.style.left);

            var kind = el.getAttribute('data-kind') || '';
            slot.when.textContent = (el.getAttribute('data-when') || '') + (kind && kind !== 'ตัวเลขของวันนี้' ? ' · ' + kind : '');
            slot.val.textContent = el.getAttribute('data-val') || '';
            var sqm = el.getAttribute('data-sqm');
            slot.sqm.textContent = sqm ? 'ประมาณ ' + sqm + ' ตร.ม.' : '';
            slot.sqm.hidden = !sqm;
            slot.delta.textContent = el.getAttribute('data-delta') || '';
            tip.classList.toggle('is-future', el.getAttribute('data-future') === '1');
            tip.classList.remove('is-up', 'is-down');
            var dk = el.getAttribute('data-delta-kind');
            if (dk === 'up' || dk === 'down') {
                tip.classList.add('is-' + dk);
            }

            // วางกล่องเหนือจุดถ้าที่พอ (รวมที่ว่างเหนือกราฟ 36px) ไม่งั้นวางใต้จุด · ไม่ล้นซ้าย/ขวาของกราฟ
            tip.hidden = false;
            var pw = plot.clientWidth;
            var ph = plot.clientHeight;
            var tw = tip.offsetWidth;
            var th = tip.offsetHeight;
            var x = el.offsetLeft;
            var y = el.offsetTop;
            var roomAbove = y + 36;
            var above = roomAbove >= th + 18 || roomAbove > ph - y;
            tip.style.left = Math.max(0, Math.min(pw - tw, x - tw / 2)) + 'px';
            tip.style.top = (above ? y - th - 16 : y + 16) + 'px';
        }

        function indexAt(e) {
            var r = plot.getBoundingClientRect();
            return Math.round(((e.clientX - r.left) / Math.max(1, r.width)) * (pts.length - 1));
        }

        plot.addEventListener('pointerdown', function (e) {
            if (e.pointerType === 'touch') {
                dragging = true;
            }
            show(indexAt(e));
        });
        plot.addEventListener('pointermove', function (e) {
            if (e.pointerType === 'touch' && !dragging) {
                return;
            }
            show(indexAt(e));
        });
        plot.addEventListener('pointerup', function () { dragging = false; });
        plot.addEventListener('pointercancel', function () { dragging = false; });
        plot.addEventListener('pointerleave', function (e) {
            if (e.pointerType === 'mouse') {
                hide();
            }
        });
        // แตะที่อื่นหรือกด Esc = ปิดกล่อง (บนมือถือกล่องค้างไว้ให้อ่านหลังยกนิ้ว)
        document.addEventListener('pointerdown', function (e) {
            if (!plot.contains(e.target)) {
                hide();
            }
        });
        plot.addEventListener('keydown', function (e) {
            var step = e.key === 'ArrowRight' ? 1 : (e.key === 'ArrowLeft' ? -1 : 0);
            if (step) {
                e.preventDefault();
                show(active === -1 ? nowIdx : active + step);
            } else if (e.key === 'Home' || e.key === 'End') {
                e.preventDefault();
                show(e.key === 'Home' ? 0 : pts.length - 1);
            } else if (e.key === 'Escape') {
                hide();
            }
        });
        plot.addEventListener('blur', hide);
    })();

    // ── จำนวนหลังในหัวแถวทำเล/ประเภท = ปุ่มเปิด/ปิดรายชื่อทรัพย์ของกลุ่มนั้น ──
    Array.prototype.forEach.call(page.querySelectorAll('[data-opf-zone-tog]'), function (btn) {
        btn.addEventListener('click', function () {
            var box = document.getElementById(btn.getAttribute('aria-controls'));
            if (!box) {
                return;
            }
            var open = btn.getAttribute('aria-expanded') !== 'true';
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
            box.hidden = !open;
        });
    });
    Array.prototype.forEach.call(page.querySelectorAll('[data-opf-go]'), function (a) {
        a.addEventListener('click', function () {
            goToProperty(a.getAttribute('data-opf-go'));
        });
    });
    Array.prototype.forEach.call(page.querySelectorAll('[data-opf-filter-link]'), function (a) {
        a.addEventListener('click', function () {
            filterList(a.getAttribute('data-opf-filter-link'));
        });
    });

    // ── โหมดนำเสนอ: ซ่อนส่วนของเว็บ (CSS html.opf-present) เต็มจอถ้าเบราว์เซอร์ให้ แล้วเดินทีละหัวข้อแบบสไลด์ ──
    //    ปุ่ม/ลูกศรขวา-ลง-PageDown-เว้นวรรค = ถัดไป · ซ้าย-ขึ้น-PageUp = ก่อนหน้า · Home/End · Esc หรือปุ่ม "ออก" = กลับหน้าปกติ
    //    ลูกศรตอนโฟกัสอยู่ที่กราฟ/ตึก เป็นของกราฟเหมือนเดิม · เปิดตรงด้วย ?present=1 (ไม่เต็มจอ เพราะเบราว์เซอร์ต้องให้ผู้ใช้กดเอง)
    (function () {
        var btn = page.querySelector('[data-opf-present]');
        var deck = page.querySelector('[data-opf-deck]');
        if (!btn || !deck) {
            return;
        }
        var root = document.documentElement;
        var slides = [];
        ['.opf-hero', '#opfMonths', '#opfTrend', '#opfZones', '#opfList', '#opfOthers'].forEach(function (sel) {
            var el = page.querySelector(sel);
            if (el) {
                slides.push(el);
            }
        });
        var titleEl = deck.querySelector('[data-opf-deck-title]');
        var posEl = deck.querySelector('[data-opf-deck-pos]');
        var prevBtn = deck.querySelector('[data-opf-deck-prev]');
        var nextBtn = deck.querySelector('[data-opf-deck-next]');
        var current = 0;
        var usedFullscreen = false;
        var ticking = false;

        function presenting() {
            return root.classList.contains('opf-present');
        }
        function fsElement() {
            return document.fullscreenElement || document.webkitFullscreenElement || null;
        }
        function titleOf(i) {
            if (i === 0) {
                return 'ภาพรวมพอร์ต';
            }
            var h = slides[i].querySelector('h2');
            return h ? h.textContent.replace(/\s+/g, ' ').trim() : '';
        }
        function update(i) {
            current = i;
            titleEl.textContent = titleOf(i);
            posEl.textContent = (i + 1) + ' / ' + slides.length;
            prevBtn.disabled = i === 0;
            nextBtn.disabled = i === slides.length - 1;
        }
        function go(i) {
            i = Math.max(0, Math.min(slides.length - 1, i));
            update(i);
            var top = i === 0 ? 0 : slides[i].getBoundingClientRect().top + window.pageYOffset - 24;
            window.scrollTo({ top: Math.max(0, top), behavior: reduce ? 'auto' : 'smooth' });
        }
        // หัวข้อที่กำลังดู = หัวข้อสุดท้ายที่ขอบบนเลยเส้น 35% ของจอขึ้นไปแล้ว (เลื่อนด้วยล้อ/นิ้วก็ตามทัน)
        function syncFromScroll() {
            ticking = false;
            if (!presenting()) {
                return;
            }
            var line = window.innerHeight * 0.35;
            var best = 0;
            slides.forEach(function (el, i) {
                if (el.getBoundingClientRect().top <= line) {
                    best = i;
                }
            });
            if (best !== current) {
                update(best);
            }
        }
        function relayout() {
            // เมนูเว็บหาย/หน้ากว้างขึ้น: ให้เส้นขอบฟ้าจัดป้ายรหัสใหม่
            var ev;
            try {
                ev = new Event('resize');
            } catch (e) {
                ev = document.createEvent('Event');
                ev.initEvent('resize', true, true);
            }
            window.dispatchEvent(ev);
        }
        function enter(withFullscreen) {
            root.classList.add('opf-present');
            deck.hidden = false;
            btn.setAttribute('aria-pressed', 'true');
            if (withFullscreen) {
                var req = root.requestFullscreen || root.webkitRequestFullscreen;
                if (req) {
                    try {
                        usedFullscreen = true;
                        var p = req.call(root);
                        if (p && typeof p.catch === 'function') {
                            p.catch(function () { usedFullscreen = false; });
                        }
                    } catch (e) {
                        usedFullscreen = false;
                    }
                }
            }
            relayout();
            update(0);
            window.scrollTo(0, 0);
            nextBtn.focus();
        }
        function exit() {
            if (!presenting()) {
                return;
            }
            root.classList.remove('opf-present');
            deck.hidden = true;
            deck.classList.remove('is-idle');
            btn.setAttribute('aria-pressed', 'false');
            if (fsElement()) {
                var ex = document.exitFullscreen || document.webkitExitFullscreen;
                if (ex) {
                    try {
                        var p = ex.call(document);
                        if (p && typeof p.catch === 'function') {
                            p.catch(function () {});
                        }
                    } catch (e) { /* ออกจากเต็มจอไปแล้ว */ }
                }
            }
            usedFullscreen = false;
            relayout();
        }
        function onFullscreenChange() {
            // Esc ของเบราว์เซอร์ออกจากเต็มจอก่อน (หน้าไม่ได้รับปุ่ม) = ออกจากโหมดนำเสนอด้วย
            if (!fsElement() && usedFullscreen) {
                exit();
            }
        }

        btn.addEventListener('click', function () {
            enter(true);
        });
        prevBtn.addEventListener('click', function () {
            go(current - 1);
        });
        nextBtn.addEventListener('click', function () {
            go(current + 1);
        });
        deck.querySelector('[data-opf-deck-exit]').addEventListener('click', exit);
        document.addEventListener('fullscreenchange', onFullscreenChange);
        document.addEventListener('webkitfullscreenchange', onFullscreenChange);
        document.addEventListener('keydown', function (e) {
            if (!presenting() || e.altKey || e.ctrlKey || e.metaKey) {
                return;
            }
            var t = e.target && e.target.closest ? e.target : null;
            if (t && t.closest('input, textarea, select, [data-opf-trend-plot], [data-opf-sky], [data-opf-bars]')) {
                return;
            }
            var k = e.key;
            var onControl = t && t.closest('button, a, summary');
            if (k === 'ArrowRight' || k === 'ArrowDown' || k === 'PageDown' || (k === ' ' && !onControl)) {
                e.preventDefault();
                go(current + 1);
            } else if (k === 'ArrowLeft' || k === 'ArrowUp' || k === 'PageUp') {
                e.preventDefault();
                go(current - 1);
            } else if (k === 'Home') {
                e.preventDefault();
                go(0);
            } else if (k === 'End') {
                e.preventDefault();
                go(slides.length - 1);
            } else if (k === 'Escape' || k === 'Esc') {
                exit();
            }
        });
        window.addEventListener('scroll', function () {
            if (!ticking) {
                ticking = true;
                window.requestAnimationFrame(syncFromScroll);
            }
        }, { passive: true });
        // แถบควบคุมจางหายเมื่อไม่มีการใช้งาน 2.5 วินาที (แบบเครื่องเล่นวิดีโอ) - กลับมาเมื่อขยับเมาส์ แตะ หรือกดปุ่ม
        var idleTimer = null;
        function wake() {
            if (!presenting()) {
                return;
            }
            deck.classList.remove('is-idle');
            window.clearTimeout(idleTimer);
            idleTimer = window.setTimeout(function () {
                if (!deck.matches(':hover')) {
                    deck.classList.add('is-idle');
                }
            }, 2500);
        }
        ['mousemove', 'touchstart', 'keydown', 'wheel'].forEach(function (type) {
            document.addEventListener(type, wake, { passive: true });
        });
        btn.addEventListener('click', wake);
        if (/[?&]present=1(&|$)/.test(window.location.search)) {
            enter(false);
        }
    })();
})();
@endverbatim
</script>
