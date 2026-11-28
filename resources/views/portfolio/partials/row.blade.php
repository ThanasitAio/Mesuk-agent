{{-- ทรัพย์หนึ่งหลังในรายการ "ทรัพย์ในความดูแลทีละหลัง" - $r = แถวจาก PortfolioOverview::build() · $link = หน้าประกาศบนเว็บ (null = ไม่แสดงบนเว็บ)
     การ์ด: รูป (ป้ายสถานะ/ขนาดลอยบนรูปตั้งแต่ 768px) → รหัส/ชื่อ/ทำเล/ขนาด → แถบสถานะสัญญาสีตามโทน
     แถบสถานะ = ไอคอน + 2 บรรทัดเสมอ (หัวเรื่อง + รายละเอียด) + ตัวนับถอยหลังด้านขวา - ทุกการ์ดหน้าตาเดียวกัน (happyest owner-portfolio/partials/row) --}}
@php
    $po = \App\Helpers\PortfolioOverview::class;
    $st = $r['area_status'] ?? $po::STATUS_NONE;
    $soon = $po::isSoon($r, $today);
    $tags = array_filter([
        $r['state'] === 'vacant' ? 'vacant' : null,
        $soon ? 'soon' : null,
        $r['taken'] ? 'taken' : null,
        $r['state'] === 'project' ? 'project' : null,
    ]);
    $place = collect([$r['district'], $r['province']])->filter()->implode(' · ');
    $from = $r['available_from'];
    $end = $r['current_end'];
    $tag = $link ? 'a' : 'div';
    // ชื่อประกาศส่วนใหญ่ขึ้นต้นด้วยรหัส ("R10G โกดังเช่า...") ซึ่งอยู่บรรทัดบนแล้ว
    $title = $r['code'] !== '' && str_starts_with($r['title'], $r['code']) ? ltrim(substr($r['title'], strlen($r['code'])), " \t-:·") : $r['title'];
    $code = $r['code'] !== '' ? $r['code'] : '#'.$r['id'];
    $sqmText = $r['sqm'] ? number_format($r['sqm']).' ตร.ม.' : null;
    // สีแถบท้ายการ์ด = โทนเดียวกับตึกบนเส้นขอบฟ้าด้านบน (index.blade.php $toneOf)
    $tone = $toneOf($r);

    // ตัวนับถอยหลังด้านขวาของแถบ: ไม่เกิน 90 วัน = วัน · เกินนั้น = เดือน (ปัดจากวัน/30.4375)
    $countdown = function (?\Carbon\Carbon $to, string $cap) use ($today): ?array {
        if (! $to) {
            return null;
        }
        $days = (int) $today->diffInDays($to, false);
        if ($days <= 0) {
            return null;
        }

        return $days <= 90
            ? ['cap' => $cap, 'num' => $days, 'unit' => 'วัน']
            : ['cap' => $cap, 'num' => max(1, (int) round($days / 30.4375)), 'unit' => 'เดือน'];
    };

    // แถบสถานะสัญญา: ไอคอน · หัวเรื่อง (คำนำหน้า + วันที่ไม่ตัดกลางวัน) · รายละเอียด · ตัวนับ (2 บรรทัดเสมอ)
    if ($r['state'] === 'vacant') {
        $foot = ['icon' => 'bi-check-circle-fill', 'pre' => 'พร้อมให้เช่าวันนี้', 'date' => null, 'sub' => 'ผู้เช่าเข้าอยู่ได้ทันที',
            'count' => $r['vacant_days'] ? ['cap' => 'ว่างมา', 'num' => (int) $r['vacant_days'], 'unit' => 'วัน'] : null];
    } elseif ($r['taken'] && $end) {
        $foot = ['icon' => $soon ? 'bi-hourglass-split' : 'bi-shield-check', 'pre' => 'สัญญาถึง', 'date' => $po::thaiDateShort($end), 'sub' => 'เริ่มเช่าได้', 'subDate' => $po::thaiDateShort($from),
            'count' => $countdown($from, 'อีก')];
    } elseif ($r['state'] === 'project') {
        $foot = ['icon' => 'bi-building-up', 'pre' => $from ? 'เปิดให้เช่า' : 'ยังไม่กำหนดวันเปิดให้เช่า', 'date' => $from ? $po::thaiDateShort($from) : null, 'sub' => 'โครงการในอนาคต',
            'count' => $countdown($from, 'อีก')];
    } elseif ($from && $from->gt($today)) {
        $foot = ['icon' => 'bi-calendar-event', 'pre' => 'เริ่มเช่าได้', 'date' => $po::thaiDateShort($from), 'sub' => 'ยังไม่ถึงวันเริ่มเช่า',
            'count' => $countdown($from, 'อีก')];
    } else {
        $foot = ['icon' => 'bi-arrow-clockwise', 'pre' => 'กำลังอัปเดตข้อมูลสัญญา', 'date' => null, 'sub' => 'ทีมงานกำลังตรวจสอบ', 'count' => null];
    }
    $nextBooked = $r['taken'] && $end && in_array('next_booked', $r['flags'], true);
    $apart = $r['pool'] === 'deposit';
    $hasStats = $showReach && ($r['views'] || $r['contacts']);
@endphp
{{-- --i = ลำดับการ์ดตอนเล่นแอนิเมชันเข้า (กด "ดูทั้งหมด"): หน่วงเป็นขั้นแค่ 8 ใบแรก แบบเดียวกับสคริปต์ (พอร์ตร้อยกว่าหลังไม่ต้องรอหลายวินาที) --}}
<li class="opf-prop{{ ($more ?? false) ? ' is-more' : '' }}" id="opfp-{{ $r['id'] }}" data-opf-tags="{{ implode(' ', $tags) }}" style="--i: {{ min($idx ?? 0, 8) }}">
    <{{ $tag }} class="opf-prop-in"@if($link) href="{{ $link }}" target="_blank" rel="noopener"@endif>
        {{-- รูป = ภาพถ่ายอาคารรูปแรกของประกาศ (PortfolioCoverPhoto ข้ามผังโครงการ/แปลน) · ไม่มีรูปเลย = วาดตึกโทนเดียวกับเส้นขอบฟ้าแทน --}}
        @php $photo = $photos[$r['id']] ?? ['url' => null, 'plan_only' => true]; @endphp
        <span class="opf-prop-img{{ $photo['url'] ? '' : ' is-art' }}">
            @if($photo['url'])
                <img src="{{ $photo['url'] }}" alt="" width="96" height="96" loading="lazy">
            @else
                <span class="opf-art is-{{ $tone }}" aria-hidden="true"><i class="opf-art-side is-l"></i><i class="opf-art-side is-r"></i><i class="opf-art-b is-roof{{ $r['id'] % 3 }}"></i></span>
            @endif
            <span class="opf-pill opf-pill--img" style="background-color: {{ $st['color'] }}" aria-hidden="true"><i class="bi {{ $st['icon'] }}"></i><span>{{ $st['name'] }}</span></span>
            @if($sqmText)
                <span class="opf-img-area opf-num" aria-hidden="true">{{ $sqmText }}</span>
            @endif
        </span>
        <span class="opf-prop-body">
            <span class="opf-prop-top">
                <span class="opf-prop-code opf-num">{{ $code }}</span>
                <span class="opf-pill opf-pill--body" style="background-color: {{ $st['color'] }}"><i class="bi {{ $st['icon'] }}" aria-hidden="true"></i><span>{{ $st['name'] }}</span></span>
            </span>
            <span class="opf-prop-title">{{ \Illuminate\Support\Str::limit($title !== '' ? $title : $r['title'], 60) }}</span>
            <span class="opf-prop-meta">
                @if($place)<span class="opf-m"><i class="bi bi-geo-alt" aria-hidden="true"></i><span>{{ $place }}</span></span>@endif
                @if($r['type'])<span class="opf-m"><i class="bi {{ $r['type_icon'] }}" aria-hidden="true"></i><span>{{ $r['type'] }}</span></span>@endif
                @if($sqmText)<span class="opf-m opf-m--area"><i class="bi bi-bounding-box" aria-hidden="true"></i><span class="opf-num">{{ $sqmText }}</span></span>@endif
            </span>
        </span>
        <span class="opf-prop-foot is-{{ $tone }}">
            <span class="opf-foot-main">
                <span class="opf-foot-ico"><i class="bi {{ $foot['icon'] }}" aria-hidden="true"></i></span>
                <span class="opf-foot-txt">
                    <b>{{ $foot['pre'] }}@if($foot['date']) <span class="opf-nw opf-num">{{ $foot['date'] }}</span>@endif</b>
                    <small>{{ $foot['sub'] }}@if(! empty($foot['subDate'])) <span class="opf-nw opf-num">{{ $foot['subDate'] }}</span>@endif</small>
                </span>
                @if($foot['count'])
                    <span class="opf-foot-count"><small>{{ $foot['count']['cap'] }}</small><span><b class="opf-num">{{ number_format($foot['count']['num']) }}</b> {{ $foot['count']['unit'] }}</span></span>
                @endif
            </span>
            @if($nextBooked || $apart || $hasStats)
                <span class="opf-foot-extra">
                    @if($nextBooked)
                        <span class="opf-flag is-good"><i class="bi bi-arrow-repeat" aria-hidden="true"></i><span>ต่อสัญญา/จองรอบถัดไปแล้ว</span></span>
                    @endif
                    @if($apart)
                        <span class="opf-flag"><span>{{ ($r['type_slug'] ?? null) === $po::LAND_TYPE_SLUG ? 'ที่ดิน' : 'ทรัพย์คิดแยก' }} · ไม่รวมในอัตราการเช่า</span></span>
                    @endif
                    @if($hasStats)
                        <span class="opf-prop-stats">
                            <span><i class="bi bi-eye" aria-hidden="true"></i><span><span class="opf-num">{{ number_format($r['views']) }}</span> ครั้งที่เห็นประกาศ</span></span>
                            @if($r['contacts'])
                                <span><i class="bi bi-chat-dots" aria-hidden="true"></i><span><span class="opf-num">{{ number_format($r['contacts']) }}</span> ครั้งที่ติดต่อ</span></span>
                            @endif
                            <em>30 วันล่าสุด</em>
                        </span>
                    @endif
                </span>
            @endif
        </span>
    </{{ $tag }}>
</li>
