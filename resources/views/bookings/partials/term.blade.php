{{-- ระยะสัญญา + นับถอยหลังเมื่อใกล้หมด/เลยวันสิ้นสุด - $b = HrBooking --}}
@php $left = \App\Helpers\ManagedAssets::countdown($b); @endphp
<p class="text-sm font-semibold text-gray-800 whitespace-nowrap">{{ \App\Helpers\ThaiDate::format($b->check_in, 'j M y') }} - {{ \App\Helpers\ThaiDate::format($b->check_out, 'j M y') }}</p>
<p class="text-xs text-gray-500">{{ \App\Helpers\ManagedAssets::termLabel($b) }}</p>
@if($left)<p class="text-xs font-semibold {{ $left['ended'] ? 'text-red-700' : 'text-gray-900' }}">{{ $left['label'] }}</p>@endif
