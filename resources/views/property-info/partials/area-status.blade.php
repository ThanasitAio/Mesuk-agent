{{-- ป้ายสถานะพื้นที่ (hr_property_statuses) - $ps = HrPropertyStatus|null --}}
@if($ps)
    @php $c = \App\Helpers\ManagedAssets::statusColors($ps); @endphp
    <span class="inline-flex items-center gap-1.5 text-xs font-semibold px-2.5 py-1 rounded-full border whitespace-nowrap"
          style="color: {{ $c['ink'] }}; background: {{ $c['dot'] }}18; border-color: {{ $c['dot'] }}40;">
        <span class="w-1.5 h-1.5 rounded-full flex-shrink-0" style="background: {{ $c['dot'] }};"></span>{{ $ps->name }}
    </span>
@else
    <x-missing label="ยังไม่ระบุสถานะ" />
@endif
