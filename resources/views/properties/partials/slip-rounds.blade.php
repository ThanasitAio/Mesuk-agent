{{--
    ใครแนบสลิป และแนบเมื่อไหร่ ทีละรอบ - ข้อมูลจาก HrPaymentRecord::slipRounds()
    1 รอบ = 1 ประโยคสั้น เช่น "ผู้เช่าแนบเอง · ผ่านไลน์ · 2 ต.ค. 69 17:09 น." / "แอดมินแนบให้ (ชื่อ) · ..." / "คุณแนบเอง · ..."
    ผ่านไลน์/ผ่านเว็บไซต์ บอกเฉพาะรอบที่ผู้เช่าแนบเอง (ผู้ใช้ 2026-12-19) · เวลาแนบ = uploaded_at ไม่ใช่วันที่โอน
    ใช้ในตาราง (คอลัมน์รายการ) และการ์ดมือถือของ /properties/{id} · $record = บิล, $class = ระยะห่างด้านบน
    สีวงกลมเป็น style (ไม่ต้อง build CSS ใหม่): ค่าเดียวกับ Tailwind {sky,brand,emerald,indigo,violet,gray}-100/700
--}}
@php
    $slipRoundList = $record->slipRounds((int) session('agent_id'), (string) session('agent_name'));
    $slipTones = [
        'tenant'  => ['bg' => '#e0f2fe', 'fg' => '#0369a1', 'icon' => 'M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z'],
        'you'     => ['bg' => '#dff5bc', 'fg' => '#38692a', 'icon' => 'M5 13l4 4L19 7'],
        'manager' => ['bg' => '#d1fae5', 'fg' => '#047857', 'icon' => 'M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m4 6h.01M5 20h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z'],
        'admin'   => ['bg' => '#e0e7ff', 'fg' => '#4338ca', 'icon' => 'M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z'],
        'agent'   => ['bg' => '#ede9fe', 'fg' => '#6d28d9', 'icon' => 'M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z'],
        'system'  => ['bg' => '#f3f4f6', 'fg' => '#4b5563', 'icon' => 'M13 10V3L4 14h7v7l9-11h-7z'],
        'unknown' => ['bg' => '#f3f4f6', 'fg' => '#6b7280', 'icon' => 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z'],
    ];
@endphp
@if($slipRoundList)
    <div class="{{ $class ?? 'mt-2' }} flex flex-col items-start gap-1" data-slip-rounds>
        @foreach($slipRoundList as $sri => $sr)
            @php
                $tone = $slipTones[$sr['tone']] ?? $slipTones['unknown'];
                $hint = $sr['channel_detail'] ?? ($sr['legacy'] ? 'สลิปนี้แนบก่อนที่ระบบจะเริ่มบันทึกผู้แนบและเวลาแนบ' : null);
            @endphp
            <div class="inline-flex items-center gap-2 max-w-full rounded-xl bg-white border border-gray-100 pl-1 pr-2.5 py-1 text-[12px] leading-snug text-gray-500"
                 @if($hint) title="{{ $hint }}" @endif>
                <span class="w-5 h-5 rounded-full flex items-center justify-center flex-shrink-0" style="background:{{ $tone['bg'] }}; color:{{ $tone['fg'] }}" aria-hidden="true">
                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="{{ $tone['icon'] }}"/>
                    </svg>
                </span>
                <span class="min-w-0">
                    @if(count($slipRoundList) > 1)
                        <span class="text-gray-500">รอบ {{ $sri + 1 }}</span>
                        <span class="text-gray-300" aria-hidden="true">·</span>
                    @endif
                    <span class="font-semibold" style="color:{{ $tone['fg'] }}">{{ $sr['label'] }}</span>@if($sr['name'])<span class="text-gray-600"> ({{ $sr['name'] }})</span>@endif
                    @if($sr['channel'] === 'line')
                        <span class="text-gray-300" aria-hidden="true">·</span>
                        <span class="font-semibold whitespace-nowrap" style="color:#05843a">ผ่านไลน์</span>
                    @elseif($sr['channel'] === 'web')
                        <span class="text-gray-300" aria-hidden="true">·</span>
                        <span class="font-semibold text-gray-600 whitespace-nowrap">ผ่านเว็บไซต์</span>
                    @endif
                    @php $manyFiles = ($sr['files'] ?? 0) > 1; @endphp
                    @if($sr['at'] || $manyFiles)
                        {{-- จอเล็ก: เวลาแนบขึ้นบรรทัดใหม่ (ไม่ให้ · ค้างท้ายบรรทัด) · จอใหญ่: ต่อท้ายบรรทัดเดียว --}}
                        <span class="hidden sm:inline text-gray-300" aria-hidden="true">·</span>
                        <span class="block sm:inline">
                            @if($sr['at'])
                                <span class="whitespace-nowrap tabular-nums">{{ \App\Helpers\ThaiDate::format($sr['at'], 'j M y H:i') }} น.</span>
                            @endif
                            @if($sr['at'] && $manyFiles)
                                <span class="text-gray-300" aria-hidden="true">·</span>
                            @endif
                            @if($manyFiles)
                                <span class="whitespace-nowrap">{{ $sr['files'] }} ไฟล์</span>
                            @endif
                        </span>
                    @endif
                </span>
            </div>
        @endforeach
    </div>
@endif
