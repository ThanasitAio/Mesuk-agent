@extends('layouts.app')

@section('title', 'ข้อมูลทรัพย์ '.$property->property_code)
@section('breadcrumb', 'ข้อมูลทรัพย์ ดูอย่างเดียว')

@section('content')
{{-- ข้อมูลทั้งหมดของทรัพย์ 1 หลัง ดูอย่างเดียว (PropertyInfoController::show) - ชื่อหัวข้อและคำตามหน้าทรัพย์ของแอดมิน
     แสดงเฉพาะช่องที่หน้าทรัพย์ของแอดมินมี (ผู้ใช้ 2026-12-16: "ตรวจสอบจากฝั่งแอดมินได้ ไม่ใช่อยากแสดงอะไรก็แสดง"):
     ไม่มีประเภทที่ดิน (ค่าภายในของแท็บค่าบริหาร) เช่าขั้นต่ำ/สูงสุด และขนาดพื้นที่ด้านข้าง (แอดมินไม่มีช่องกรอก)
     ช่องที่ยังไม่ได้กรอก = ป้ายส้ม "ยังไม่ระบุ" (x-info-row) + รวมรายชื่อไว้ในกล่องบนสุด ($missing = ManagedAssets::missingFields())
     ให้ผู้บริหารโครงการเห็นว่าต้องแจ้งแอดมินเติมอะไร · สีส้มใช้เรื่องนี้เรื่องเดียว ข้อความราคา "ไม่รวม" ใช้สีปกติ --}}
@php
    use App\Helpers\ExpiringContracts;
    use App\Helpers\ManagedAssets;
    use App\Helpers\PriceTerms;
    use App\Helpers\ThaiDate;

    $p = $property;
    $money = fn ($v) => '฿'.PriceTerms::money($v);
    $listing = ManagedAssets::LISTING_STATUSES[$p->status] ?? null;
    $left = $current ? ManagedAssets::countdown($current) : null;
    $address = trim(implode(' ', array_filter([$p->address, $p->subdistrict, $p->district, $p->province, $p->postal_code])));
    $hasPoint = ManagedAssets::hasPoint($p);
    $rooms = ManagedAssets::rooms($p);
    $publicUrl = $p->status === 'published' && $p->show_on_website !== 0 && $p->slug ? ManagedAssets::happyestUrl('property/'.rawurlencode($p->slug)) : null;
    $path = fn (array $nodes) => implode(' → ', $nodes);
    $threeWay = fn (?string $v) => ($v ?: 'customer_company_investor') === 'customer_company_investor'
        ? $path(['ผู้เช่า', 'มีสุข', 'เจ้าของทรัพย์']) : $path(['ผู้เช่า', 'เจ้าของทรัพย์', 'มีสุข']);
    $utilityRoute = ($p->utility_payment_route ?: 'customer_company') === 'customer_company' ? $path(['ผู้เช่า', 'มีสุข']) : $path(['ผู้เช่า', 'เจ้าของทรัพย์']);
    $receiver = fn ($toInvestor) => $toInvestor ? 'เข้าบัญชีเจ้าของทรัพย์' : 'เข้าบัญชีมีสุข';
    $reference = ManagedAssets::propertyName($p);
    $icons = [
        'building' => 'M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4',
        'pin' => 'M17.657 16.657L13.414 20.9a2 2 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0zM15 11a3 3 0 11-6 0 3 3 0 016 0z',
        'image' => 'M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z',
        'price' => 'M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A2 2 0 013 12V7a4 4 0 014-4z',
        'route' => 'M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4',
        'bolt' => 'M13 10V3L4 14h7v7l9-11h-7z',
        'users' => 'M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z',
        'calendar' => 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z',
    ];
    // ลำดับเดียวกับการ์ดในหน้า (คอลัมน์ซ้าย → ขวา → การ์ดเต็มความกว้าง) มือถือจึงไล่ตรงกัน
    $sections = ['info' => 'ข้อมูลทรัพย์', 'place' => 'ที่ตั้ง', 'people' => 'ผู้เกี่ยวข้อง', 'price' => 'ราคาและภาษี', 'route' => 'การรับเงิน', 'utility' => 'น้ำ/ไฟ', 'listing' => 'รูปและประกาศ', 'bookings' => 'การจอง'];
    $lineTone = ['extra' => 'text-gray-800', 'included' => 'text-emerald-700', 'pending' => 'text-gray-800', 'none' => 'font-medium text-gray-500'];
    $yes = fn ($v) => $v ? 'เปิด' : 'ปิด';

    $badges = array_map(fn ($n) => ['n' => $n, 'tone' => 'amber', 'title' => 'ช่องยังไม่ระบุ'], array_count_values(array_column($missing, 'section')));
    // ตาใคร + ทำอะไรต่อ (NextSteps): ผู้เช่าปัจจุบัน → การจองอื่นที่ยังมีเรื่องค้าง → ทรัพย์ว่าง → ช่องที่ยังไม่ระบุ
    $attention = $todo ? \App\Helpers\NextSteps::attention($current, $todo['items'], $todo['step'], false) : [];
    foreach ($others as $otherId => $t) {
        $ob = $bookings->firstWhere('id', $otherId);
        if (! $ob) {
            continue;
        }
        $attention[] = [
            'tone' => in_array($t['top'], ['chase', 'rejected', 'ended'], true) ? 'red' : 'blue',
            'who' => \App\Helpers\NextSteps::NEEDS[$t['top']]['who'],
            'title' => 'การจอง '.$ob->booking_code.' · '.ManagedAssets::tenantName($ob),
            'text' => ThaiDate::format($ob->check_in, 'j M y').' - '.ThaiDate::format($ob->check_out, 'j M y').' · '.$ob->getStatusLabel(),
            // บิล: "ผู้เช่าค้างชำระ: ค่าเช่า พ.ย. 69, ค่าเช่า ธ.ค. 69" · ขั้นตอน: ชื่อเรื่องจริง (เช่น ยังไม่ออกใบงวดสุดท้าย)
            'lines' => collect($t['items'])->groupBy('label')
                ->map(fn ($g, $label) => $label.': '.$g->pluck('bill')->implode(', ').($g->first()['need'] === 'chase' ? ' · '.$money($t['chase']) : ''))
                ->values()
                ->when($t['step'] && $t['step']['need'], fn ($c) => $c->push($t['step']['title']))
                ->all(),
            'actions' => [['href' => route('bookings.show', $ob->id), 'label' => 'ดูการจอง']],
            'copy' => ($t['step']['copy'] ?? null) ?: null,
        ];
    }
    if ($vacancy) {
        $reason = \App\Helpers\NextSteps::unlisted($p);
        $since = $vacancy['since'];
        $seen = $vacancy['stats'];
        $vacantText = implode(' · ', array_filter([
            $since ? 'ว่างมาตั้งแต่ '.ThaiDate::format($since, 'j M y').' ('.ExpiringContracts::monthsDaysBetween($since->copy()->startOfDay(), today()).')' : null,
            $seen ? '30 วันล่าสุด มีคนเห็นประกาศ '.number_format($seen['views']).' ครั้ง ติดต่อ '.number_format($seen['contacts']).' ครั้ง' : null,
        ]));
        $attention[] = $reason ? [
            'tone' => 'blue', 'who' => 'admin',
            'title' => 'ทรัพย์ว่าง แต่ไม่ได้ประกาศบนเว็บ ('.$reason.')',
            'text' => 'ผู้เช่าใหม่จึงหาทรัพย์นี้ไม่เจอ'.($vacantText !== '' ? ' · '.$vacantText : ''),
            'copy' => 'ทรัพย์ '.$reference."\nทรัพย์ว่างอยู่ แต่ไม่ได้ประกาศบนเว็บ (".$reason.') รบกวนตรวจสอบประกาศ',
        ] : [
            'tone' => 'blue',
            'title' => 'ทรัพย์ว่าง ไม่มีผู้เช่าหรือผู้จอง',
            'text' => $vacantText !== '' ? $vacantText : 'ประกาศแสดงบนเว็บตามปกติ',
            'actions' => $publicUrl ? [['href' => $publicUrl, 'label' => 'ดูหน้าประกาศ']] : [],
        ];
    }
    if ($missing) {
        $attention[] = [
            'tone' => 'amber',
            'who' => 'admin',
            'title' => 'ข้อมูลยังไม่ระบุ '.count($missing).' ช่อง',
            'links' => array_map(fn ($key, $m) => ['#f-'.$key, $m['label']], array_keys($missing), $missing),
            'copy' => 'ทรัพย์ '.$reference."\nข้อมูลที่ยังไม่ระบุในระบบ:\n".implode("\n", array_map(fn ($m) => '- '.$m['label'].': ', $missing)),
        ];
    }
    if (! $attention) {
        // เก็บถาวร/โครงการในอนาคตไม่ตรวจข้อมูลครบ/ไม่ครบ จึงไม่พูดว่า "ข้อมูลหลักครบ"
        $attention[] = ['tone' => 'green', 'title' => 'ไม่มีเรื่องค้างของทรัพย์นี้', 'text' => $hideMissing ? null : ($current ? 'ผู้เช่าปัจจุบันไม่มียอดค้าง ไม่มีสัญญาที่ต้องต่อในช่วงนี้ ข้อมูลหลักครบ' : 'ข้อมูลหลักครบ')];
    }
@endphp

<a href="{{ route('property-info.index') }}" data-back class="tap-target-y inline-flex items-center gap-1.5 text-sm font-semibold text-gray-600 hover:text-brand-700 mb-3">
    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
    กลับไปรายการทรัพย์
</a>

<x-ag-hero :title="$p->title" :sub="implode(' · ', array_filter([$p->propertyType?->name_th, $area, $p->propertyGroup?->property_group_name]))">
    <x-slot:eyebrow>รหัสทรัพย์ <span class="font-bold">{{ $p->property_code ?: 'ยังไม่มีรหัส' }}</span></x-slot:eyebrow>
    <div class="flex flex-wrap items-center gap-2 mt-2.5">
        <span class="inline-flex rounded-full bg-white">@include('property-info.partials.area-status', ['ps' => $p->propertyStatus])</span>
        @if($listing)
            <span class="inline-flex items-center text-xs font-semibold px-2.5 py-1 rounded-full border whitespace-nowrap {{ $listing['cls'] }}">ประกาศ: {{ $listing['label'] }}</span>
        @endif
        @if($p->show_on_website === 0)
            <span class="inline-flex items-center text-xs font-semibold px-2.5 py-1 rounded-full border whitespace-nowrap text-gray-700 bg-gray-50 border-gray-200">ไม่แสดงบนเว็บ</span>
        @endif
        @if(! $missing && ! $hideMissing)
            <span class="inline-flex items-center gap-1 text-xs font-semibold px-2.5 py-1 rounded-full border whitespace-nowrap text-emerald-700 bg-emerald-50 border-emerald-200">
                <svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>ข้อมูลหลักครบ
            </span>
        @endif
    </div>
    @if($publicUrl)
        <x-slot:actions>
            <a href="{{ $publicUrl }}" target="_blank" rel="noopener"
               class="tap-target inline-flex items-center justify-center gap-2 rounded-xl border px-4 py-2.5 text-sm font-bold text-brand-950 hover:text-brand-700 transition-colors"
               style="background:var(--ag-hero-glass); border-color:var(--ag-hero-glass-border);">
                <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5h5v5M19 5l-8 8M10 7H6a1 1 0 00-1 1v10a1 1 0 001 1h10a1 1 0 001-1v-4"/></svg>
                ดูหน้าประกาศ
            </a>
        </x-slot:actions>
    @endif
    <x-slot:stats class="grid-cols-3">
        <div class="text-center min-w-0 px-1">
            {{-- สัญญาผู้เช่าเหลือไม่ถึง 2 เดือนและยังไม่มีใครจองรอบถัดไป = ราคา +3% เหมือนการ์ดทรัพย์บนหน้าเว็บ (RentIncrease::webPrices) --}}
            <p class="text-base sm:text-2xl font-black text-brand-950 tabular-nums leading-tight">{{ PriceTerms::money($webPrice['new'] ?? $p->price_per_month) }}</p>
            <p class="text-[12px] font-medium mt-0.5" style="color: var(--ag-hero-muted)">ค่าเช่า ฿/เดือน@if($webPrice) <a href="#f-web-price" data-jump class="font-bold text-sky-700 whitespace-nowrap">(+{{ $webPrice['pct_text'] }})</a>@endif</p>
            @if($webPrice)<p class="text-[12px] font-semibold tabular-nums" style="color: var(--ag-hero-muted)">เดิม <span class="line-through">{{ PriceTerms::money($webPrice['old']) }}</span></p>@endif
        </div>
        <div class="text-center min-w-0 px-1" style="border-left:1px solid var(--ag-hero-line)">
            <p class="text-base sm:text-2xl font-black text-brand-950 tabular-nums leading-tight">{{ PriceTerms::money($webPrice['new_deposit'] ?? PriceTerms::deposit($p)) }}</p>
            <p class="text-[12px] font-medium mt-0.5" style="color: var(--ag-hero-muted)">เงินมัดจำ ฿</p>
            @if($webPrice)<p class="text-[12px] font-semibold tabular-nums" style="color: var(--ag-hero-muted)">เดิม <span class="line-through">{{ PriceTerms::money($webPrice['old_deposit']) }}</span></p>@endif
        </div>
        <div class="text-center min-w-0 px-1" style="border-left:1px solid var(--ag-hero-line)">
            <p class="text-base sm:text-2xl font-black text-brand-950 leading-tight sm:whitespace-nowrap">{{ $current ? ThaiDate::format($current->check_out, 'j M y') : '-' }}</p>
            <p class="text-[12px] font-medium mt-0.5" style="color: var(--ag-hero-muted)">{{ $current || $hideTenant ? 'สิ้นสุดสัญญา' : 'ไม่มีผู้เช่า' }}</p>
        </div>
    </x-slot:stats>
</x-ag-hero>

<x-attention :items="$attention" />

@if($current)
    <a href="{{ route('bookings.show', $current->id) }}" class="mb-4 flex flex-col sm:flex-row sm:items-center gap-2 sm:gap-4 bg-white rounded-2xl shadow-sm border border-gray-100 p-4 hover:border-brand-300 transition-colors">
        <div class="min-w-0 flex-1">
            <p class="text-xs text-gray-500">ผู้เช่าปัจจุบัน · <span class="font-mono">{{ $current->booking_code }}</span></p>
            <p class="text-base font-bold text-gray-900">{{ ManagedAssets::tenantName($current) }}</p>
            <p class="text-[13px] text-gray-600">{{ ThaiDate::format($current->check_in, 'j M Y') }} - {{ ThaiDate::format($current->check_out, 'j M Y') }} ({{ ManagedAssets::termLabel($current) }})</p>
            @if($left)<p class="text-[13px] font-semibold {{ $left['ended'] ? 'text-red-700' : 'text-gray-900' }}">{{ $left['label'] }}</p>@endif
            @if($current->area_released_at)
                <p class="text-[13px] text-gray-600">พื้นที่ขึ้นว่า "{{ $p->propertyStatus?->name ?: '-' }}" เพราะแอดมินเปิดหาผู้เช่าใหม่แล้ว</p>
            @endif
        </div>
        <div class="flex flex-wrap items-center gap-2 sm:gap-3 flex-shrink-0">
            {{-- แยก "ค้างชำระ" (ออกใบแล้ว ผู้เช่ายังไม่จ่าย) ออกจาก "เลยกำหนด · รอแอดมิน" (ยังไม่ออกใบ/ใบรออนุมัติ) เหมือนหน้าการจอง --}}
            @php
                $late = collect($todo['items'] ?? [])->where('overdue', true);
                $heldLate = $late->where('who', 'admin')->count();
                $owedLate = $late->count() - $heldLate;
            @endphp
            @if($owedLate > 0)
                <span class="inline-flex text-xs font-bold px-2.5 py-1 rounded-full border whitespace-nowrap {{ ManagedAssets::PAYMENT_TONES['failed'] }}">ค้างชำระ {{ $owedLate }} รายการ</span>
            @endif
            @if($heldLate > 0)
                <span class="inline-flex text-xs font-bold px-2.5 py-1 rounded-full border whitespace-nowrap text-indigo-700 bg-indigo-50 border-indigo-200">เลยกำหนด {{ $heldLate }} · รอแอดมิน</span>
            @endif
            @include('bookings.partials.status', ['b' => $current])
            <span class="inline-flex items-center rounded-lg border border-brand-600 px-3 py-1.5 text-xs font-semibold text-brand-700 whitespace-nowrap">ดูการจอง</span>
        </div>
    </a>
@endif

<x-readonly-note :copy="'ทรัพย์ '.$reference" />

<x-section-nav :sections="$sections" :badges="$badges" />

<x-info-columns>
    <x-slot:left>
        <x-info-card id="info" title="ข้อมูลทรัพย์" :icon="$icons['building']">
            <dl>
                <x-info-row label="รหัสทรัพย์" :value="$p->property_code" none="ไม่ได้ระบุ" />
                <x-info-row field="title" label="ชื่อทรัพย์" :value="$p->title" />
                <x-info-row label="กลุ่มทรัพย์" :value="$p->propertyGroup?->property_group_name" none="ไม่อยู่ในกลุ่ม" />
                <x-info-row field="type" label="ประเภททรัพย์" :value="$p->propertyType?->name_th" />
                @if($p->propertyType?->show_zoning_color)
                    <x-info-row label="พื้นที่สี (ผังเมือง)" none="ไม่ได้ระบุ">
                        @if($zoning)
                            <span class="inline-flex items-center gap-2"><span class="w-3.5 h-3.5 rounded border border-gray-300 flex-shrink-0" style="background: {{ preg_match('/^#[0-9A-Fa-f]{3,8}$/', (string) $zoning->color_hex) ? $zoning->color_hex : '#fff' }}"></span>{{ $zoning->name }}</span>
                            @if($zoning->meaning)<span class="block text-xs leading-5 font-medium text-gray-500">{{ $zoning->meaning }}</span>@endif
                        @endif
                    </x-info-row>
                @endif
                <x-info-row field="area" label="ขนาดพื้นที่" :value="$area" />
                @if($rooms)
                    <x-info-row :label="$rooms['label']" :value="$rooms['value']" none="ไม่ได้ระบุ" />
                @endif
                {{-- = แอดมิน "รองรับ X คน": ประเภทที่ปิดช่องนี้ไม่แสดง (PropertyType::hiddenRoomFields()) --}}
                @if($p->max_guests && (int) ($p->propertyType?->show_max_guests ?? 1) !== 0)
                    <x-info-row label="ผู้เข้าอาศัยสูงสุด" :value="$p->max_guests.' คน'" />
                @endif
                <x-info-row label="สิ่งอำนวยความสะดวก" none="ไม่ได้เลือก">
                    @if($amenities->isNotEmpty())
                        <span class="flex flex-wrap gap-1.5 pt-0.5">
                            @foreach($amenities as $name)
                                <span class="px-2 py-0.5 rounded-lg bg-gray-100 text-xs leading-5 font-medium text-gray-700">{{ $name }}</span>
                            @endforeach
                        </span>
                    @endif
                </x-info-row>
                <x-info-row label="สร้างเมื่อ" :value="$p->created_at ? ThaiDate::format($p->created_at, 'j M Y') : null" />
            </dl>
        </x-info-card>

        <x-info-card id="place" title="ที่ตั้ง" :icon="$icons['pin']">
            <dl>
                <x-info-row field="address" label="ที่อยู่" :value="$address" />
                <x-info-row label="โฉนดเลขที่" :value="$p->title_deed_number" none="ไม่ได้ระบุ" />
                <x-info-row label="เลขที่ดิน" :value="$p->land_number" none="ไม่ได้ระบุ" />
                <x-info-row field="point" label="พิกัด">
                    @if($hasPoint)
                        <span class="tabular-nums">{{ (float) $p->latitude }}, {{ (float) $p->longitude }}</span>
                        <a href="https://www.google.com/maps/search/?api=1&query={{ (float) $p->latitude }},{{ (float) $p->longitude }}" target="_blank" rel="noopener" class="tap-target-y block w-fit text-xs leading-5 font-bold text-brand-700 hover:text-brand-800">เปิดใน Google Maps</a>
                    @endif
                </x-info-row>
            </dl>
        </x-info-card>

        <x-info-card id="people" title="ผู้เกี่ยวข้อง" :icon="$icons['users']">
            <dl>
                @foreach([[null, 'เจ้าของทรัพย์', $p->subleaseOwner, 'ไม่ได้ระบุ'], ['bill_owner', 'หัวบิลผู้บริหาร', $p->owner, null], [null, 'เจ้าของที่ดิน', $p->landOwner, 'ไม่ได้ระบุ']] as [$field, $label, $person, $none])
                    <x-info-row :field="$field" :label="$label" :none="$none">
                        @if($person)
                            {{ ManagedAssets::personName($person) }}
                            @if(trim((string) $person->company_name) !== '' && trim($person->company_name) !== ManagedAssets::personName($person))
                                <span class="block text-xs leading-5 font-medium text-gray-600">{{ $person->company_name }}</span>
                            @endif
                            <span class="block text-xs leading-5 font-medium text-gray-500">@include('property-info.partials.contact', ['phone' => $person->mobile, 'email' => ManagedAssets::email($person)])</span>
                        @endif
                    </x-info-row>
                @endforeach
                @foreach([['ผู้บริหารโครงการ', $p->manager], ['ตัวแทนผู้เพิ่มรายการ', $p->creatorAgent]] as [$label, $agent])
                    <x-info-row :label="$label" :none="$loop->last ? 'ไม่มี' : null">
                        @if($agent)
                            {{ trim($agent->prefix.$agent->name) }}
                            <span class="block text-xs leading-5 font-medium text-gray-500"><span class="inline-block">รหัส {{ $agent->agent_code }}</span>@if(trim((string) $agent->phone) !== '') · @include('property-info.partials.contact', ['phone' => $agent->phone, 'email' => ''])@endif</span>
                        @endif
                    </x-info-row>
                @endforeach
            </dl>
        </x-info-card>
    </x-slot:left>

    <x-slot:right>
        <x-info-card id="price" title="ราคาและภาษี" :icon="$icons['price']">
            <dl>
                <x-info-row field="rent" label="ค่าเช่าต่อเดือน" :value="(float) $p->price_per_month > 0 ? $money($p->price_per_month) : null" />
                @if($webPrice)
                    {{-- หน้าเว็บแสดงราคาจองล่วงหน้า (ค่าเช่าเดิม +3%) แทนราคาปกติ = happyest property-card ($isPreLeaseRebookCard) --}}
                    <x-info-row id="f-web-price" label="ราคาที่แสดงบนเว็บ" :hint="$webPrice['text']">
                        <span class="font-semibold text-gray-500 line-through">{{ $money($webPrice['old']) }}</span> <span class="text-gray-400" aria-hidden="true">→</span> {{ $money($webPrice['new']) }}/เดือน
                        <span class="block">มัดจำ <span class="font-semibold text-gray-500 line-through">{{ $money($webPrice['old_deposit']) }}</span> <span class="text-gray-400" aria-hidden="true">→</span> {{ $money($webPrice['new_deposit']) }}</span>
                        <span class="flex items-center gap-0.5 text-[12px] font-bold text-sky-700"><svg class="w-3 h-3 flex-shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 17l6-6 4 4 8-8M21 7v6M21 7h-6"/></svg>+{{ $webPrice['pct_text'] }} ยังไม่ต่อสัญญา</span>
                    </x-info-row>
                @elseif($terms['listed_rent'] != (float) $p->price_per_month)
                    <x-info-row label="ราคาที่แสดงบนเว็บ" :value="$money($terms['listed_rent'])" :hint="'บวกเพิ่ม '.PriceTerms::percent((float) $p->markup_percent)" />
                @endif
                <x-info-row label="เงินมัดจำ" :value="$money(PriceTerms::deposit($p))" :hint="'ค่าเช่า x '.PriceTerms::DEPOSIT_MONTHS.' เดือน'" />
                @if((float) $p->side_area_rent_per_month > 0)
                    <x-info-row label="ค่าเช่าพื้นที่ด้านข้าง" :value="$money($p->side_area_rent_per_month).'/เดือน'" />
                @endif
                @foreach($terms['lines'] as $key => $line)
                    <x-info-row :field="$key" :label="$line['label']">
                        @if($line['state'] === 'pending')ไม่รวม@if(! $hideMissing) · <x-missing label="ยังไม่กรอกยอด" />@endif @else<span class="{{ $lineTone[$line['state']] }}">{{ $line['value'] }}</span>@endif
                    </x-info-row>
                @endforeach
                <x-info-row label="ไฟล์ใบแจ้งหนี้" :value="$p->separate_invoice_file ? 'แยกไฟล์ต่อรายการ' : 'รวมเป็นไฟล์เดียว'" />
                <x-info-row field="management_fee" label="ค่าบริหาร" :value="ManagedAssets::managementFeeLabel($p)" />
            </dl>
            <div class="mt-3 pt-3 border-t border-gray-100">
                <p class="text-[13px] text-gray-500 mb-2">ยอดที่ผู้เช่าโอนต่อเดือน (ไม่รวมค่าน้ำ/ไฟ)</p>
                <div class="grid sm:grid-cols-2 gap-2.5">
                    @foreach(['individual' => 'บุคคลธรรมดา', 'juristic' => 'นิติบุคคล'] as $type => $label)
                        <div class="rounded-xl border border-gray-100 bg-gray-50 px-3 py-2.5">
                            <p class="text-xs text-gray-600">{{ $label }}</p>
                            <p class="text-lg font-black text-gray-900 tabular-nums leading-snug">{{ $money($terms['examples'][$type]['transfer']) }}</p>
                            @if($terms['examples'][$type]['detail'] !== '')
                                <p class="text-xs leading-5 text-gray-500">{{ $terms['examples'][$type]['detail'] }}</p>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        </x-info-card>

        <x-info-card id="route" title="การรับเงิน" :icon="$icons['route']">
            <dl>
                <x-info-row label="ค่าเช่า" :value="$threeWay($p->payment_condition)" />
                <x-info-row label="เงินมัดจำ" :value="$threeWay($p->deposit_payment_route)" :hint="'แบ่งมีสุข '.PriceTerms::percent((float) ($p->deposit_company_percent ?? 10)).' · เจ้าของทรัพย์ '.PriceTerms::percent((float) ($p->deposit_investor_percent ?? 90))" />
                <x-info-row label="ค่าน้ำ/ไฟ" :value="$utilityRoute" />
                @if($p->land_tax_enabled)
                    <x-info-row label="ภาษีที่ดิน" :value="$receiver($p->land_tax_to_investor)" />
                @endif
                @if($p->stamp_duty_enabled)
                    <x-info-row label="อากรแสตมป์" :value="$receiver($p->stamp_duty_to_investor)" />
                @endif
            </dl>
        </x-info-card>

        <x-info-card id="utility" title="น้ำ/ไฟ" :icon="$icons['bolt']">
            <dl>
                <x-info-row label="จดมิเตอร์น้ำ/ไฟ"><span class="{{ $p->is_utility_metering_enabled ? 'text-emerald-700' : 'text-gray-600' }}">{{ $yes($p->is_utility_metering_enabled) }}</span></x-info-row>
                @foreach($p->meters as $meter)
                    <x-info-row :field="'meter_'.$meter->id" :label="$meter->meter_type === 'water' ? 'ค่าน้ำต่อหน่วย' : 'ค่าไฟต่อหน่วย'" :none="ManagedAssets::meterPriceNeeded($p, $meter) ? null : 'ไม่ได้ระบุ'" :value="(float) $meter->price_per_unit > 0 ? '฿'.rtrim(rtrim(number_format((float) $meter->price_per_unit, 4), '0'), '.') : null" :hint="$meter->is_active ? null : 'มิเตอร์นี้ปิดใช้งาน'" />
                @endforeach
                @if(ManagedAssets::noActiveMeter($p))
                    <x-info-row field="meter_price" label="มิเตอร์น้ำ/ไฟ"><x-missing label="ยังไม่มีมิเตอร์ที่เปิดใช้งาน" /></x-info-row>
                @endif
                <x-info-row label="ค่าส่วนกลาง/เดือน" :value="(float) $p->common_fee_per_month > 0 ? $money($p->common_fee_per_month) : null" none="ไม่มี" :hint="$p->common_fee_withholding_tax_enabled ? 'หัก ณ ที่จ่าย 3%' : null" />
                <x-info-row label="VAT ค่าน้ำ/ไฟ" :value="$p->utility_has_vat ? 'บวก VAT 7%' : 'ไม่มี VAT'" />
                <x-info-row label="ใบแจ้งหนี้ค่าน้ำ/ไฟ" :value="$p->separate_utility_invoice ? 'แยกใบค่าน้ำและค่าไฟ' : 'รวมใบเดียว'" />
                <x-info-row label="รูปมิเตอร์ในใบแจ้งหนี้" :value="$p->show_meter_image_on_invoice ? 'แสดง' : 'ไม่แสดง'" />
                <x-info-row field="shipping_address" label="ที่อยู่จัดส่งเอกสาร" :none="ManagedAssets::shippingAddressNeeded($p) ? null : 'ไม่ได้ระบุ'" :hint="$p->show_shipping_address_on_invoice ? 'แสดงในใบแจ้งหนี้' : 'ไม่แสดงในใบแจ้งหนี้'">
                    @if(trim((string) $p->shipping_address) !== '')
                        <span class="whitespace-pre-line">{{ trim($p->shipping_address) }}</span>
                    @endif
                </x-info-row>
            </dl>
        </x-info-card>
    </x-slot:right>
</x-info-columns>

{{-- สิ่งที่ผู้เช่าเห็นบนประกาศ: รูปซ้าย รายละเอียดขวา --}}
<x-info-card id="listing" title="รูปและประกาศ" :icon="$icons['image']" :count="$images->count().' รูป'" class="mt-4">
    <div class="grid lg:grid-cols-2 gap-x-8 gap-y-4 mt-1">
        <div id="f-photos" class="relative min-w-0">
        @if($images->isEmpty())
            <x-missing label="ยังไม่มีรูป" />
        @else
            <div class="grid grid-cols-3 sm:grid-cols-4 gap-2" data-photos>
                @foreach($images as $i => $image)
                    <a href="{{ ManagedAssets::mediaUrl($image->file_path) }}" target="_blank" rel="noopener" @if($i >= 8) hidden data-more @endif
                       class="relative aspect-square rounded-xl overflow-hidden bg-gray-100 border border-gray-100 hover:border-brand-400 transition-colors" aria-label="เปิดรูปที่ {{ $i + 1 }}{{ $image->is_cover ? ' (รูปปก)' : '' }}">
                        <img src="{{ ManagedAssets::mediaUrl($image->file_path) }}" alt="" loading="lazy" decoding="async" class="w-full h-full object-cover" onerror="this.remove()">
                        @if($image->is_cover)
                            <span class="absolute left-1 bottom-1 px-1.5 rounded-md bg-white/95 text-[12px] leading-5 font-bold text-gray-800">รูปปก</span>
                        @endif
                    </a>
                @endforeach
            </div>
            @if($images->count() > 8)
                <button type="button" data-show-photos class="tap-target mt-3 text-xs font-bold text-brand-700 hover:text-brand-800">ดูรูปทั้งหมด {{ $images->count() }} รูป</button>
            @endif
        @endif
        @foreach($videos as $video)
            @php $videoUrl = preg_match('#^https?://#i', (string) $video->embed_url) ? $video->embed_url : ManagedAssets::mediaUrl($video->file_path); @endphp
            @continue(! $videoUrl)
            <a href="{{ $videoUrl }}" target="_blank" rel="noopener" class="tap-target-y mt-3 flex items-center gap-2 text-sm font-semibold text-brand-700 hover:text-brand-800">
                <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664zM21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                เปิดวิดีโอ{{ $videos->count() > 1 ? ' '.$loop->iteration : '' }}
            </a>
        @endforeach
        </div>
        <div id="f-description" class="relative min-w-0 pt-4 border-t border-gray-100 lg:pt-0 lg:border-t-0">
            <p class="text-[13px] leading-6 text-gray-500">คำอธิบาย</p>
            @if(trim((string) $p->description) !== '')
                @if(mb_strlen($p->description) > 320)
                    <details class="group">
                        <summary class="list-none cursor-pointer text-sm leading-6 text-gray-800">
                            <span class="group-open:hidden"><span class="whitespace-pre-line line-clamp-5">{{ $p->description }}</span><span class="mt-1 inline-block text-xs font-bold text-brand-700">อ่านทั้งหมด</span></span>
                            <span class="hidden group-open:inline text-xs font-bold text-brand-700">ย่อ</span>
                        </summary>
                        <p class="text-sm leading-6 text-gray-800 whitespace-pre-line break-words">{{ $p->description }}</p>
                    </details>
                @else
                    <p class="text-sm leading-6 text-gray-800 whitespace-pre-line break-words">{{ $p->description }}</p>
                @endif
            @else
                <x-missing />
            @endif
        </div>
    </div>
</x-info-card>

{{-- การจองทุกสถานะของทรัพย์นี้ --}}
<x-info-card id="bookings" title="การจองของทรัพย์นี้" :icon="$icons['calendar']" :count="$bookings->count().' รายการ'" class="mt-4">
    @forelse($bookings as $b)
        <a href="{{ route('bookings.show', $b->id) }}" class="block rounded-xl px-2 -mx-2 py-3 hover:bg-brand-50/50 transition-colors {{ $loop->first ? '' : 'border-t border-gray-100' }}">
            <div class="grid gap-x-4 gap-y-2 grid-cols-2 lg:grid-cols-[minmax(0,1.4fr)_minmax(0,1.2fr)_minmax(0,0.9fr)_minmax(0,0.9fr)_11.5rem] lg:items-center">
                <div class="min-w-0 col-span-2 lg:col-span-1">
                    <p class="text-sm font-bold text-gray-900">{{ ManagedAssets::tenantName($b) }}</p>
                    <p class="text-xs font-mono text-gray-500">{{ $b->booking_code }}</p>
                </div>
                <div class="min-w-0 col-span-2 lg:col-span-1">@include('bookings.partials.term', ['b' => $b])</div>
                <div class="min-w-0">
                    <p class="text-sm font-bold text-gray-900 tabular-nums">{{ $money($b->monthly_rent) }}<span class="text-xs font-medium text-gray-500">/เดือน</span></p>
                    @isset($rentUp[$b->id])<p class="text-xs font-semibold text-sky-800">{{ $rentUp[$b->id]['chip'] }}</p>@endisset
                </div>
                <div class="min-w-0">@include('bookings.partials.pay', ['b' => $b, 'p' => $pay->get($b->id), 't' => $todoRows[$b->id] ?? null])</div>
                <div class="col-span-2 lg:col-span-1 lg:text-right">
                    {{-- สถานะการจองอย่างเดียว เรื่องเงินอยู่ในช่องการชำระด้านซ้าย (ผู้ใช้ 2026-12-17: ป้ายซ้ำกัน "ดูสถานะแล้วงง") --}}
                    @include('bookings.partials.status', ['b' => $b])
                </div>
            </div>
        </a>
    @empty
        <p class="text-sm text-gray-500">ยังไม่เคยมีการจอง</p>
    @endforelse
</x-info-card>
@endsection

@push('scripts')
<script>
    document.querySelector('[data-show-photos]')?.addEventListener('click', function () {
        document.querySelectorAll('[data-photos] [data-more]').forEach(function (el) { el.hidden = false; });
        this.remove();
    });
    // กลับไปรายการเดิมพร้อมตัวกรอง/หน้าที่เลือกไว้ ถ้ามาจากหน้ารายการ
    document.querySelector('[data-back]')?.addEventListener('click', function (e) {
        if (e.ctrlKey || e.metaKey || e.shiftKey) return;
        try {
            var from = new URL(document.referrer);
            if (from.origin === location.origin && from.pathname === new URL(this.href).pathname) { e.preventDefault(); history.back(); }
        } catch (err) {}
    });
</script>
@endpush
