@extends('layouts.app')

@section('title', 'ข้อมูลการจอง '.$booking->booking_code)
@section('breadcrumb', 'ตรวจข้อมูลการจองและแนบสลิป')

@section('content')
{{-- ข้อมูลการจอง 1 รายการ (BookingInfoController::show) - คำและหัวข้อตามหน้าการจองของแอดมิน
     ดูอย่างเดียว ยกเว้นแนบสลิปของบิลที่ออกใบแจ้งหนี้แล้ว (ผู้ใช้ 2026-12-16) --}}
@php
    use App\Helpers\ManagedAssets;
    use App\Helpers\PriceTerms;
    use App\Helpers\ThaiDate;

    $b = $booking;
    $c = $b->customer;
    $money = fn ($v) => '฿'.PriceTerms::money($v);
    $date = fn ($v) => $v ? ThaiDate::format($v, 'j M Y') : null;
    $left = ManagedAssets::countdown($b);
    $juristic = $b->renter_type === 'juristic';
    $tenant = ManagedAssets::tenantName($b);
    $person = ManagedAssets::personName($c);
    $company = trim((string) $c?->company_name);
    $cancelled = in_array($b->status, ['cancelled', 'rejected'], true);
    $whtRate = (float) $b->withholding_tax_rate;
    $now = $payments->where('future', false)->values();
    $later = $payments->where('future', true)->values();
    $owner = $property->subleaseOwner ?? $property->owner;
    $reference = 'การจอง '.$b->booking_code.' ทรัพย์ '.ManagedAssets::propertyName($property).' ผู้เช่า '.$tenant;
    $icons = [
        'contract' => 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z',
        'user' => 'M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z',
        'money' => 'M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z',
        'list' => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4',
        'building' => 'M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4',
    ];

    // ลำดับเดียวกับการ์ดในหน้า (คอลัมน์ซ้าย → ขวา → การชำระเงิน)
    $sections = ['tenant' => 'ผู้เช่า', 'rent' => 'ค่าเช่าและมัดจำ', 'contract' => 'สัญญา', 'property' => 'ทรัพย์', 'payments' => 'การชำระเงิน'];
    // การจองที่จบ/ยกเลิกแล้วไม่ต้องตามข้อมูลที่ขาด (ในตารางยังเห็นว่าช่องไหนว่าง)
    $missing = in_array($b->status, ManagedAssets::HOLDING_STATUSES, true) ? ManagedAssets::missingBookingFields($b) : [];
    $badges = array_map(fn ($n) => ['n' => $n, 'tone' => 'amber', 'title' => 'ช่องยังไม่ระบุ'], array_count_values(array_column($missing, 'section')));

    $overdue = $payments->where('overdue', true)->reject(fn ($r) => $r['waitDeposit'] && $r['record']->payment_status !== 'partially_paid')->values();
    $billName = fn ($r) => $r['record']->payment_type === 'deposit' ? $r['record']->getTypeLabel() : $r['record']->getBillLabel();
    $attachable = $payments->where('attach', true)->values();
    // เลยกำหนดแต่ตาแอดมิน (ยังไม่ออกใบ / ใบรออนุมัติ) ไม่ใช่ผู้เช่าค้าง: แยกสี ไม่ให้โทรทวงผิดคน
    $heldLate = $overdue->filter(fn ($r) => ($r['need']['who'] ?? null) === 'admin')->count();
    $owedLate = $overdue->count() - $heldLate;
    if ($owedLate > 0) {
        $badges['payments'] = ['n' => $owedLate, 'tone' => 'red', 'title' => 'รายการค้างชำระ'];
    } elseif ($heldLate > 0) {
        $badges['payments'] = ['n' => $heldLate, 'tone' => 'indigo', 'title' => 'รายการเลยกำหนดที่รอแอดมิน'];
    }

    // ตาใคร + ทำอะไรต่อ (NextSteps): ขั้นตอนของการจอง + บิลที่ต้องดู แล้วต่อด้วยช่องที่ยังไม่ระบุ
    $attention = \App\Helpers\NextSteps::attention($b, $todo['items'], $todo['step']);
    if ($missing) {
        $attention[] = [
            'tone' => 'amber',
            'who' => 'admin',
            'title' => 'ข้อมูลยังไม่ระบุ '.count($missing).' ช่อง',
            'links' => array_map(fn ($key, $m) => ['#f-'.$key, $m['label']], array_keys($missing), $missing),
            'copy' => $reference."\nข้อมูลที่ยังไม่ระบุในระบบ:\n".implode("\n", array_map(fn ($m) => '- '.$m['label'].': ', $missing)),
        ];
    }
    // ไม่มีเรื่องค้าง: บอกให้ชัดว่าตรวจแล้ว + บิลถัดไป (เลขาบอกว่าเรื่องต่อไปคืออะไร)
    if (! $attention && ! $cancelled) {
        $upcoming = $tracks ? $payments->first(fn ($r) => in_array($r['record']->payment_status, ['pending', 'partially_paid'], true)) : null;
        $attention[] = [
            'tone' => 'green',
            'title' => 'ไม่มีเรื่องค้างของการจองนี้',
            'text' => $upcoming
                ? 'บิลถัดไป: '.$billName($upcoming).' '.$money($upcoming['amount']).' ครบกำหนด '.$date($upcoming['record']->due_date)
                : (in_array($b->status, ManagedAssets::HOLDING_STATUSES, true) ? 'ชำระครบทุกรายการที่ออกแล้ว' : 'สัญญาจบแล้ว ไม่มียอดค้าง'),
        ];
    }
@endphp

<a href="{{ route('bookings.index') }}" data-back class="tap-target-y inline-flex items-center gap-1.5 text-sm font-semibold text-gray-600 hover:text-brand-700 mb-3">
    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
    กลับไปรายการจอง
</a>

<x-ag-hero :title="$tenant" :sub="ManagedAssets::propertyName($property)">
    <x-slot:eyebrow>การจอง <span class="font-mono font-bold">{{ $b->booking_code }}</span></x-slot:eyebrow>
    <div class="flex flex-wrap items-center gap-2 mt-2.5">
        @include('bookings.partials.status', ['b' => $b])
        @if($left)
            <span class="inline-flex items-center text-xs font-bold px-2.5 py-1 rounded-full border bg-white whitespace-nowrap {{ $left['ended'] ? 'text-red-700 border-red-200' : 'text-gray-800 border-gray-300' }}">{{ $left['label'] }}</span>
        @endif
    </div>
    @if($renewal)
        {{-- ต่อสัญญาได้เองทุกเวลา (BookingInfoController::renewal) → หน้า /renewals/{booking} 3 ขั้น --}}
        <x-slot:actions>
            <a href="{{ $renewal['url'] }}"
               class="tap-target inline-flex items-center justify-center gap-2 rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-bold text-white shadow-sm hover:bg-brand-700 transition-colors whitespace-nowrap">
                <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                {{ $renewal['label'] }}
            </a>
        </x-slot:actions>
    @endif
    <x-slot:stats class="grid-cols-3">
        <div class="text-center min-w-0 px-1">
            <p class="text-base sm:text-2xl font-black text-brand-950 tabular-nums leading-tight">{{ PriceTerms::money($b->monthly_rent) }}</p>
            <p class="text-[12px] font-medium mt-0.5" style="color: var(--ag-hero-muted)">ค่าเช่า ฿/เดือน</p>
        </div>
        <div class="text-center min-w-0 px-1" style="border-left:1px solid var(--ag-hero-line)">
            <p class="text-base sm:text-2xl font-black text-brand-950 leading-tight sm:whitespace-nowrap">{{ ThaiDate::format($b->check_in, 'j M y') }}</p>
            <p class="text-[12px] font-medium mt-0.5" style="color: var(--ag-hero-muted)">เริ่มสัญญา</p>
        </div>
        <div class="text-center min-w-0 px-1" style="border-left:1px solid var(--ag-hero-line)">
            <p class="text-base sm:text-2xl font-black text-brand-950 leading-tight sm:whitespace-nowrap">{{ ThaiDate::format($b->check_out, 'j M y') }}</p>
            <p class="text-[12px] font-medium mt-0.5" style="color: var(--ag-hero-muted)">สิ้นสุดสัญญา</p>
        </div>
    </x-slot:stats>
</x-ag-hero>

<x-attention :items="$attention" />

<x-readonly-note :copy="$reference" :attach="$attachable->isNotEmpty()" />

<x-section-nav :sections="$sections" :badges="$badges" />

<x-info-columns>
    <x-slot:left>
        <x-info-card id="tenant" title="ผู้เช่า" :icon="$icons['user']">
            <dl>
                <x-info-row label="ประเภทผู้เช่า" :value="$juristic ? 'นิติบุคคล' : 'บุคคลธรรมดา'" />
                {{-- ลูกค้านิติบุคคลส่วนใหญ่เก็บชื่อบริษัทไว้ในช่องชื่อ ไม่ใช่ company_name --}}
                @if($company !== '')
                    <x-info-row label="ชื่อบริษัท" :value="$company" />
                @endif
                <x-info-row field="tenant_name" :label="$company !== '' ? 'ผู้ติดต่อ' : 'ชื่อผู้เช่า'" :value="$person === '-' ? null : $person" />
                <x-info-row label="เบอร์โทร" none="ไม่ได้ระบุ">
                    @if(trim((string) $c?->mobile) !== '')
                        @include('property-info.partials.contact', ['phone' => $c->mobile, 'email' => ''])
                    @endif
                </x-info-row>
                <x-info-row label="อีเมล" none="ไม่ได้ระบุ">
                    @if(ManagedAssets::email($c) !== '')
                        {{-- ตัดบรรทัดที่ @ ก่อน ไม่ตัดกลางชื่อโดเมน --}}
                        {!! str_replace('@', '<wbr>@', e(ManagedAssets::email($c))) !!}
                    @endif
                </x-info-row>
                <x-info-row label="เลขผู้เสียภาษี" :value="$c?->tax_id" none="ไม่ได้ระบุ" hint="ใช้ในใบแจ้งหนี้" />
                <x-info-row label="ที่อยู่" :value="$c?->address" none="ไม่ได้ระบุ" hint="ใช้ในใบแจ้งหนี้" />
                <x-info-row label="ประกอบกิจการ" :value="$b->business_purpose" none="ไม่ได้ระบุ" />
                @if(trim((string) $b->guest_message) !== '')
                    <x-info-row label="ข้อความจากผู้จอง"><span class="whitespace-pre-line">{{ trim($b->guest_message) }}</span></x-info-row>
                @endif
            </dl>
        </x-info-card>
        <x-info-card id="rent" title="ค่าเช่าและเงินมัดจำ" :icon="$icons['money']">
            <dl>
                <x-info-row label="ค่าเช่าต่อเดือน" :value="$money($b->monthly_rent)" :hint="$rentUp['text'] ?? null" />
                @if((float) $b->listed_monthly_rent > 0 && (float) $b->listed_monthly_rent != (float) $b->monthly_rent)
                    <x-info-row label="ราคาที่ตกลง" :value="$money($b->listed_monthly_rent)" hint="ราคารวมภาษีหัก ณ ที่จ่ายแล้ว" />
                @endif
                @if($b->first_month_prorated_rent !== null && ! $cancelled)
                    <x-info-row label="ค่าเช่าเดือนแรก"
                        :value="$b->use_prorated_first_month ? $money($b->first_month_prorated_rent).' (เศษวัน)' : $money($b->monthly_rent).' (เต็มเดือน)'"
                        :hint="$b->use_prorated_first_month ? 'คิด '.$b->first_month_days.' วัน จาก '.$b->first_month_total_days_in_month.' วัน' : null" />
                @endif
                <x-info-row label="เงินมัดจำ" :value="$money($b->deposit)" :hint="$b->isHalfDeposit() ? 'แบ่งจ่าย 2 งวด' : 'จ่ายครั้งเดียว'" />
                @if($b->deposit_forfeited_at !== null)
                    <x-info-row label="ริบมัดจำ" :value="(float) $b->deposit_forfeit_amount > 0 ? $money($b->deposit_forfeit_amount) : 'ริบแล้ว'" :hint="'เมื่อ '.ThaiDate::format($b->deposit_forfeited_at, 'j M Y')" />
                @endif
                @if((float) $b->short_term_fee > 0)
                    <x-info-row label="ค่าดำเนินการ" :value="$money($b->short_term_fee)" />
                @endif
                <x-info-row label="ภาษีที่ดิน/เดือน" :value="(float) $b->land_tax_amount > 0 ? $money($b->land_tax_amount) : null" none="ไม่มี" :hint="$b->land_tax_to_investor ? 'เข้าบัญชีเจ้าของทรัพย์' : 'เข้าบัญชีมีสุข'" />
                <x-info-row label="อากรแสตมป์" :value="(float) $b->stamp_duty_amount > 0 ? $money($b->stamp_duty_amount) : null" none="ไม่มี" />
                <x-info-row label="หัก ณ ที่จ่ายค่าเช่า" :value="$whtRate > 0 ? PriceTerms::percent($whtRate) : null" none="ไม่หัก" />
            </dl>
        </x-info-card>
    </x-slot:left>

    <x-slot:right>
        <x-info-card id="contract" title="สัญญา" :icon="$icons['contract']">
            <dl>
                <x-info-row label="สถานะการจอง" :value="$b->getStatusLabel()" />
                <x-info-row label="วันเริ่มสัญญา" :value="$date($b->check_in)" />
                <x-info-row label="วันสิ้นสุดสัญญา" :value="$date($b->check_out)" />
                <x-info-row label="ระยะสัญญา" :value="ManagedAssets::termLabel($b)" />
                @if($b->contract_start_date && ! $b->contract_start_date->equalTo($b->check_in))
                    <x-info-row label="วันเริ่มใช้พื้นที่ตามสัญญา" :value="$date($b->contract_start_date)" />
                @endif
                {{-- แอดมินไม่มีช่องกรอก (มาจากนำเข้าสัญญาเก่า) - แสดงแบบตารางการจองในหน้าทรัพย์ของแอดมิน: เฉพาะวันที่ต่างจากวันเริ่มสัญญา --}}
                @if($b->actual_move_in_date && $b->check_in && ! $b->actual_move_in_date->isSameDay($b->check_in))
                    <x-info-row label="เข้าใช้พื้นที่จริง" :value="$date($b->actual_move_in_date)" />
                @endif
                <x-info-row label="ขั้นตอนสัญญา" :value="$b->getContractStatusLabel()" />
                <x-info-row label="สัญญาเช่าในระบบ" none="ยังไม่มี">
                    @if($lease)
                        {{ $lease['no'] ?: 'ยังไม่มีเลขที่' }}
                        <span class="block text-xs leading-5 font-medium text-gray-500">{{ implode(' · ', array_filter([$lease['status'], $date($lease['date'])])) }}</span>
                    @endif
                </x-info-row>
                @if(trim((string) $b->contract_reference) !== '')
                    <x-info-row label="เลขอ้างอิงสัญญา" :value="$b->contract_reference" />
                @endif
                @if($files)
                    <x-info-row label="ไฟล์สัญญาที่แนบ">
                        @foreach($files as $name)<span class="block">{{ $name }}</span>@endforeach
                    </x-info-row>
                @endif
                <x-info-row label="ตัวแทนของการจอง" none="ไม่มี">
                    @if($b->agent)
                        {{ trim($b->agent->prefix.$b->agent->name) }}
                        <span class="block text-xs leading-5 font-medium text-gray-500"><span class="inline-block">รหัส {{ $b->agent->agent_code }}</span>@if(trim((string) $b->agent->phone) !== '') · @include('property-info.partials.contact', ['phone' => $b->agent->phone, 'email' => ''])@endif</span>
                    @endif
                </x-info-row>
                @if($cancelled)
                    <x-info-row :label="$b->status === 'rejected' ? 'เหตุผลที่ปฏิเสธ' : 'เหตุผลที่ยกเลิก'" :value="$b->cancellation_reason ?: $b->rejection_reason" :hint="$b->cancelled_at ? 'เมื่อ '.ThaiDate::format($b->cancelled_at, 'j M Y') : null" />
                @endif
                <x-info-row label="วันที่จอง" :value="$date($b->created_at)" />
            </dl>
        </x-info-card>

        <x-info-card id="property" title="ทรัพย์" :icon="$icons['building']">
            <dl>
                <x-info-row label="รหัสทรัพย์" :value="$property->property_code" none="ไม่ได้ระบุ" />
                <x-info-row field="property_title" label="ชื่อทรัพย์" :value="$property->title" />
                <x-info-row label="สถานะพื้นที่">@include('property-info.partials.area-status', ['ps' => $property->propertyStatus])</x-info-row>
                <x-info-row field="property_owner" label="เจ้าของทรัพย์" :value="$owner ? ManagedAssets::personName($owner) : null" />
            </dl>
            <a href="{{ route('property-info.show', $property->id) }}" class="tap-target self-start mt-3 inline-flex items-center gap-1.5 rounded-xl border border-brand-600 px-3.5 py-2 text-xs font-bold text-brand-700 hover:bg-brand-50 transition-colors">ดูข้อมูลทรัพย์ทั้งหมด</a>
        </x-info-card>
    </x-slot:right>
</x-info-columns>

{{-- การชำระเงินทุกรายการ: ยอดและเลขใบแจ้งหนี้กติกาเดียวกับหน้าแนบสลิป --}}
<x-info-card id="payments" title="การชำระเงิน" :icon="$icons['list']" :count="$payments->count().' รายการ'" class="mt-4">
    @if($payments->isEmpty())
        <p class="text-sm text-gray-500">ยังไม่มีรายการชำระ</p>
    @else
        @if(! $tracks)
            <p class="mb-3 rounded-xl border border-gray-200 bg-gray-50 px-3 py-2 text-xs leading-5 text-gray-700">การจองนี้{{ $b->status === 'rejected' ? 'ถูกปฏิเสธ' : 'ยกเลิกก่อนยืนยันมัดจำ' }} รายการที่ยังไม่ชำระไม่นับเป็นยอดค้าง</p>
        @else
            <div class="flex flex-wrap gap-2 mb-3 text-xs font-semibold">
                <span class="px-2.5 py-1 rounded-full border text-emerald-700 bg-emerald-50 border-emerald-200">ชำระแล้ว {{ $pay->paid_count }}/{{ $pay->total_count }} รายการ · {{ $money($pay->paid_amount) }}</span>
                @if($pay->verifying_count > 0)<span class="px-2.5 py-1 rounded-full border text-blue-700 bg-blue-50 border-blue-200">รอตรวจสลิป {{ $pay->verifying_count }}</span>@endif
                @if($owedLate > 0)<span class="px-2.5 py-1 rounded-full border text-red-700 bg-red-50 border-red-200">ค้างชำระ {{ $owedLate }}</span>@endif
                @if($heldLate > 0)<span class="px-2.5 py-1 rounded-full border text-indigo-700 bg-indigo-50 border-indigo-200" title="ครบกำหนดแล้วแต่ยังรอแอดมิน (ออกใบ/อนุมัติใบ) ผู้เช่าอาจยังไม่ได้รับบิล">เลยกำหนด {{ $heldLate }} · รอแอดมิน</span>@endif
            </div>
        @endif

        @include('properties.partials.invoice-check-note', ['class' => 'mb-3'])

        <div class="hidden lg:grid grid-cols-[minmax(0,1.5fr)_7rem_7rem_minmax(0,1.5fr)_7.5rem_8rem] gap-x-4 px-2 pb-2 text-xs font-semibold text-gray-500" aria-hidden="true">
            <span>รายการ</span><span>ครบกำหนด</span><span class="text-right">ยอด</span><span>ใบแจ้งหนี้</span><span>สถานะ</span><span>สลิป</span>
        </div>
        @foreach($now as $row)
            @include('bookings.partials.payment-row', $row)
        @endforeach

        @if($later->isNotEmpty())
            <details class="group border-t border-gray-100 mt-1 pt-1">
                <summary class="cursor-pointer list-none flex items-center gap-1.5 py-2.5 px-2 text-sm font-bold text-brand-700 hover:text-brand-800">
                    <svg class="w-4 h-4 transition-transform group-open:rotate-90" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                    งวดที่ยังไม่ถึงกำหนด {{ $later->count() }} รายการ
                </summary>
                @foreach($later as $row)
                    @include('bookings.partials.payment-row', $row)
                @endforeach
            </details>
        @endif
    @endif
</x-info-card>

@if($attachable->isNotEmpty())
    @include('properties.partials.slip-modal', ['slipMeta' => $attachable->mapWithKeys(fn ($r) => [$r['record']->id => [
        'display_label' => $billName($r),
        'own_amount' => $r['amount'],
        'payment_type' => $r['record']->payment_type,
        'applicable_tags' => $r['record']->applicableRentalTypeTags(),
        'late_fee' => $r['record']->lateFeeFreeUntil($booking),
    ]])->all()])
@endif
@endsection

@push('scripts')
<script>
    // กลับไปรายการเดิมพร้อมตัวกรอง/หน้าที่เลือกไว้ ถ้ามาจากหน้ารายการ
    document.querySelector('[data-back]')?.addEventListener('click', function (e) {
        if (e.ctrlKey || e.metaKey || e.shiftKey) return;
        try {
            var from = new URL(document.referrer);
            if (from.origin === location.origin && from.pathname === new URL(this.href).pathname) { e.preventDefault(); history.back(); }
        } catch (err) {}
    });
@if($attachedId || session('error') || $errors->any())

    // หลังส่งสลิปหน้าโหลดใหม่ที่ตำแหน่งเดิม (หัวข้อการชำระเงินอยู่ล่างสุด) แต่กล่องข้อความอยู่บนสุด:
    // สำเร็จ = เลื่อนไปที่บิลนั้นพร้อมข้อความมุมจอ · ไม่ผ่าน = ขึ้นไปที่เหตุผล
    window.addEventListener('load', function () {
        var row = document.getElementById(@json('pay-'.$attachedId));
        setTimeout(function () {
            if (! row) return window.scrollTo(0, 0);
            window.scrollTo(0, window.scrollY + row.getBoundingClientRect().top - window.innerHeight / 2);
            row.classList.add('info-flash');
            setTimeout(function () { row.classList.remove('info-flash'); }, 2600);
            Toast.success(@json(e(session('success'))), { duration: 8000 });
        }, 60);
    });
@endif
</script>
@endpush
