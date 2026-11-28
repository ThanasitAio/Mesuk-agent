{{-- ทรัพย์หนึ่งหลังในรายชื่อของกลุ่มทำเล/ประเภท (partials/zones) - $r = แถวจาก PortfolioOverview, กดแล้วเลื่อนไปการ์ดของหลังนั้นในรายการด้านล่าง --}}
@php
    // สีจุด = ส่วนของแถบด้านบนที่ทรัพย์หลังนี้อยู่ (barPart เดียวกับตัวเลขของแถบ): ว่าง เขียว · จะว่างใน 90 วัน ส้ม · ไม่ว่าง/จอง แดงสีระบบ · อื่นๆ เทา
    // ไม่ใช้โทนของเส้นขอบฟ้า เพราะโทน "มีผู้เช่า" เป็นเขียวเข้ม ทำให้หลังที่ไม่ว่างดูเหมือนว่าง (user, 2026-11-25)
    $part = \App\Helpers\PortfolioOverview::barPart($r, $today);
    $end = $r['current_end'];
    $from = $r['available_from'];
    $status = match (true) {
        $r['state'] === 'vacant' => ['ว่างเช่าได้ตอนนี้', $r['vacant_days'] ? 'ว่างมา '.number_format($r['vacant_days']).' วัน' : null],
        $r['taken'] && $end => ['สัญญาถึง '.\App\Helpers\PortfolioOverview::thaiDateShort($end), $from ? 'เริ่มเช่าได้ '.\App\Helpers\PortfolioOverview::thaiDateShort($from) : null],
        $r['state'] === 'project' => ['โครงการในอนาคต', $from ? 'เปิดให้เช่า '.\App\Helpers\PortfolioOverview::thaiDateShort($from) : null],
        $from && $from->gt($today) => ['เริ่มเช่าได้ '.\App\Helpers\PortfolioOverview::thaiDateShort($from), null],
        default => ['รอข้อมูลสัญญา', null],
    };
    $zcode = $r['code'] !== '' ? $r['code'] : '#'.$r['id'];
    $ztitle = ($r['code'] !== '' && str_starts_with($r['title'], $r['code'])) ? (ltrim(substr($r['title'], strlen($r['code'])), " \t-:·") ?: $r['title']) : $r['title'];
@endphp
<li>
    <button type="button" class="opf-zl-item is-part-{{ $part }}" data-opf-go="{{ $r['id'] }}" aria-label="{{ $zcode }} {{ $status[0] }} กดเพื่อดูการ์ดของทรัพย์">
        <i class="opf-zl-dot" aria-hidden="true"@if($part === 'vacant') style="background-color: {{ $green }}"@elseif($part === 'later') style="background-color: {{ $red }}"@endif></i>
        <span class="opf-zl-main">
            <b class="opf-num">{{ $zcode }}</b>
            <span class="opf-zl-title">{{ \Illuminate\Support\Str::limit($ztitle, 48) }}</span>
        </span>
        <span class="opf-zl-side">
            @if($r['sqm'])<span class="opf-zl-sqm"><span class="opf-num">{{ number_format($r['sqm']) }}</span> ตร.ม.</span>@endif
            <span class="opf-zl-st">{{ $status[0] }}</span>
            @if($status[1])<small>{{ $status[1] }}</small>@endif
        </span>
    </button>
</li>
