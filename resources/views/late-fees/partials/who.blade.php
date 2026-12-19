{{-- ทรัพย์ + ผู้เช่าของบิล ($r = แถวของ LateFees::rows()) --}}
@php $b = $r['booking']; $p = $b->property; @endphp
<a href="{{ route('bookings.show', $b->id) }}" class="text-sm font-bold text-gray-900 hover:text-brand-700">{{ $p->property_code }}</a>
<p class="text-xs text-gray-600 line-clamp-1">{{ $p->title }}</p>
<p class="text-xs text-gray-500">{{ \App\Helpers\ManagedAssets::tenantName($b) }}</p>
