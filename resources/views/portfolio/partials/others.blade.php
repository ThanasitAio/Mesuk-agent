{{-- ทรัพย์อื่นในพอร์ต: ที่ดิน/ทรัพย์คิดแยก และโครงการในอนาคต - ไม่นับในอัตราการเช่า/กราฟ (PortfolioOverview pool deposit / project)
     แสดงแยกท้ายหน้า (happyest owner-portfolio/partials/others) · สองกล่องซ้ายขวาสูงเท่ากันและแถวตรงกัน (grid + subgrid) · แต่ละหลังเป็นลิงก์ไปหน้าประกาศ
     แถวทุกแถวหน้าตาเดียวกัน: ไทล์ไอคอนประเภท · รหัส/ชื่อ (บรรทัดเดียว) · ขนาด + ป้ายสถานะระบบ (ว่าง/ไม่ว่าง/จอง/โครงการ) --}}
@php
    $groups = [
        'deposit' => [
            'icon' => 'bi-signpost-split', 'title' => 'ที่ดินและทรัพย์คิดแยก',
            'text' => 'ทรัพย์นอกโครงการและที่ดิน ไม่เอามานับในอัตราการเช่าด้านบน เพื่อให้ตัวเลขเทียบกันได้ตรงที่สุด แต่ยังเป็นทรัพย์ในความดูแลของคุณที่ต้องติดตามต่อเนื่อง',
        ],
        'project' => [
            'icon' => 'bi-building-up', 'title' => 'โครงการในอนาคต',
            'text' => 'ยังไม่เปิดให้เช่า จึงยังไม่นับในตัวเลขด้านบน เก็บไว้ให้เห็นภาพว่าพอร์ตที่คุณดูแลกำลังจะโตอีกเท่าไร',
        ],
    ];
    $olFold = 5;
    $olRows = function (array $r) use ($today, $propertyUrl) {
        $from = $r['available_from'];
        $st = $r['area_status'] ?? null;
        $isProject = $r['state'] === 'project';
        // ป้ายสถานะ: สีและชื่อตามสถานะพื้นที่ของระบบเหมือนป้ายบนการ์ดทรัพย์ · โครงการแสดงวันเปิด เพราะชื่อกลุ่มบอกอยู่แล้วว่าเป็นโครงการ
        if ($isProject) {
            $chip = ['text' => $from ? 'เปิดให้เช่า '.\App\Helpers\PortfolioOverview::thaiDateShort($from) : 'ยังไม่กำหนดวันเปิด', 'icon' => 'bi-calendar-event', 'color' => $st['color'] ?? '#0F766E'];
        } else {
            $chip = ['text' => $st['name'] ?? ($r['state'] === 'vacant' ? 'ว่าง' : 'รอข้อมูล'), 'icon' => $st['icon'] ?? 'bi-circle-fill', 'color' => $st['color'] ?? '#6c757d'];
        }
        $code = $r['code'] !== '' ? $r['code'] : '#'.$r['id'];
        $title = ($r['code'] !== '' && str_starts_with($r['title'], $r['code'])) ? (ltrim(substr($r['title'], strlen($r['code'])), " \t-:·") ?: $r['title']) : $r['title'];

        return ['chip' => $chip, 'code' => $code, 'title' => $title, 'link' => $propertyUrl($r), 'sqm' => $r['sqm'], 'type_icon' => $r['type_icon'] ?? 'bi-house'];
    };
@endphp
@if(count($others['deposit']) + count($others['project']) > 0)
<section class="opf-card" id="opfOthers" aria-labelledby="opfOthersTitle" data-opf-reveal>
    <div class="opf-card-hd">
        <h2 class="opf-card-title" id="opfOthersTitle"><span class="opf-ico"><i class="bi bi-collection" aria-hidden="true"></i></span><span>ทรัพย์อื่นในพอร์ตที่คุณดูแล</span></h2>
        <p class="opf-card-sub">ทรัพย์ที่ประกาศอยู่แต่คิดแยกจากตัวเลขด้านบน กดที่หลังไหนก็เปิดหน้าประกาศได้เลย</p>
    </div>
    <div class="opf-others">
        @foreach($groups as $key => $g)
            @php $rows = array_map($olRows, $others[$key]); @endphp
            @if($rows)
                <div class="opf-other is-{{ $key }}">
                    <div class="opf-other-hd">
                        <span class="opf-ico"><i class="bi {{ $g['icon'] }}" aria-hidden="true"></i></span>
                        <b class="opf-other-name">{{ $g['title'] }}</b>
                        <span class="opf-other-n"><span class="opf-zt"><b class="opf-num">{{ number_format(count($rows)) }}</b> หลัง</span></span>
                    </div>
                    <p class="opf-other-text">{{ $g['text'] }}</p>
                    <ul class="opf-ol">
                        @foreach(array_slice($rows, 0, $olFold) as $o)
                            @include('portfolio.partials.other-row', ['o' => $o])
                        @endforeach
                    </ul>
                    @if(count($rows) > $olFold)
                        <details class="opf-zl-rest opf-ol-rest">
                            <summary><span>แสดงอีก {{ count($rows) - $olFold }} หลัง</span><i class="bi bi-chevron-down" aria-hidden="true"></i></summary>
                            <ul class="opf-ol">
                                @foreach(array_slice($rows, $olFold) as $o)
                                    @include('portfolio.partials.other-row', ['o' => $o])
                                @endforeach
                            </ul>
                        </details>
                    @endif
                </div>
            @endif
        @endforeach
    </div>
</section>
@endif
