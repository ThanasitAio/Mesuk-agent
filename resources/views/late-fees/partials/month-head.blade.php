{{-- หัวรอบเดือน: ชื่อเดือนครบกำหนด + จำนวนบิลและยอดค่าปรับของทั้งเดือนในแท็บนี้ ($months จาก LateFeeController::index)
     + ปุ่ม "ไม่คิดค่าปรับทั้งเดือน" / แท็บไม่คิดค่าปรับ "กลับมาคิดค่าปรับทั้งเดือน" ($bulkMonths = จำนวนบิลที่ทำได้ของเดือนนั้นในแท็บนี้ทุกหน้า, ผู้ใช้ 2026-12-18)
     $table = แถวหัวในตารางจอใหญ่ · ไม่ใช่ = หัวคั่นการ์ดบนมือถือ --}}
@php
    $m = $months[$ym] ?? ['n' => 0, 'amount' => null];
    $meta = number_format($m['n']).($isHistory ? ' ใบ' : ' บิล').($monthAmountLabel && $m['amount'] !== null ? ' · '.$monthAmountLabel.' '.$baht($m['amount']) : '');
    $bulkN = $bulkMonths[$ym] ?? 0;
    $bulkHeading = $bulkScope('ทั้งเดือน '.$monthFull($ym));
@endphp
@if($bulkN)
    @php
        $bulkBtn = '<button type="button" onclick="openLateFeeBulkMonth('.e(json_encode($ym)).', '.e(json_encode($bulkHeading, JSON_UNESCAPED_UNICODE)).')"'
            .' class="tap-target-y inline-flex items-center gap-1.5 flex-shrink-0 rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 text-xs font-semibold text-gray-700 hover:bg-gray-50 transition-colors whitespace-nowrap">'
            .$bulkIcon.e($bulkVerb).'ทั้งเดือน ('.number_format($bulkN).')</button>';
    @endphp
@endif
@if($table)
    <tr class="border-t border-brand-100 bg-brand-50">
        <th colspan="{{ $pickable ? 6 : 5 }}" scope="colgroup" class="px-4 py-2 text-left">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <span class="text-sm font-bold text-brand-900">{{ $monthFull($ym) }}</span>
                    <span class="ml-2 text-xs font-medium text-gray-600">{{ $meta }}</span>
                </div>
                @if($bulkN){!! $bulkBtn !!}@endif
            </div>
        </th>
    </tr>
@else
    <div class="flex flex-wrap items-center justify-between gap-x-2 gap-y-1.5 px-1 pt-2 first:pt-0">
        <div class="min-w-0">
            <h3 class="text-sm font-bold text-brand-900">{{ $monthFull($ym) }}</h3>
            <p class="text-xs font-medium text-gray-600">{{ $meta }}</p>
        </div>
        @if($bulkN){!! $bulkBtn !!}@endif
    </div>
@endif
