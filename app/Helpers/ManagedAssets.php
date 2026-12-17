<?php

namespace App\Helpers;

use App\Models\HrBooking;
use App\Models\HrPaymentRecord;
use App\Models\HrProperty;
use App\Models\HrPropertyMedia;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * เมนู "ข้อมูลในความดูแล" (/property-info + /bookings): ข้อมูลทั้งหมดของทรัพย์ที่ผู้บริหารโครงการคนนี้ดูแล ดูอย่างเดียว
 * ให้ตรวจความถูกต้อง (ผู้ใช้ 2026-12-16) - ไม่ถูกต้อง/ต้องการแก้ = แจ้งแอดมินนอกระบบ ไม่มีปุ่มเพิ่ม แก้ไข หรือลบที่ใดเลย
 *
 * ขอบเขต: hr_properties.manager_agent_code = คนนี้ · ไม่นับทรัพย์ที่ลบ/ทรัพย์ทดสอบ · ทุกสถานะประกาศ (รวมเก็บถาวร)
 * ชื่อสถานะและกติกาเป็นชุดเดียวกับหน้าแอดมินของ happyest (admin/properties/show, admin/bookings/show)
 */
final class ManagedAssets
{
    // = happyest Booking::AREA_HOLDING_STATUSES
    public const HOLDING_STATUSES = ['pending', 'deposit_confirmed', 'confirmed', 'checked_in'];

    // = happyest Booking::AUTO_COMPLETE_STATUSES (เลยวันสิ้นสุดแล้วแต่ยังไม่ปิด = "หมดสัญญาแล้ว")
    private const OPEN_AFTER_END_STATUSES = ['deposit_confirmed', 'confirmed', 'checked_in', 'checked_out'];

    /** สถานะประกาศ = happyest admin/properties/partials/status-badge */
    public const LISTING_STATUSES = [
        'published' => ['label' => 'อนุมัติ', 'cls' => 'text-emerald-700 bg-emerald-50 border-emerald-200'],
        'pending' => ['label' => 'รออนุมัติ', 'cls' => 'text-amber-700 bg-amber-50 border-amber-200'],
        'draft' => ['label' => 'ไม่อนุมัติ', 'cls' => 'text-red-700 bg-red-50 border-red-200'],
        'unavailable' => ['label' => 'หยุดเผยแพร่', 'cls' => 'text-gray-700 bg-gray-50 border-gray-200'],
        'archived' => ['label' => 'เก็บถาวร', 'cls' => 'text-indigo-700 bg-indigo-50 border-indigo-200'],
    ];

    /** สีป้ายสถานะการจอง = โทนเดียวกับ happyest Booking::getStatusColorAttribute() */
    public const BOOKING_TONES = [
        'pending' => 'text-amber-700 bg-amber-50 border-amber-200',
        'deposit_confirmed' => 'text-sky-700 bg-sky-50 border-sky-200',
        'confirmed' => 'text-emerald-700 bg-emerald-50 border-emerald-200',
        'checked_in' => 'text-blue-700 bg-blue-50 border-blue-200',
        'checked_out' => 'text-gray-700 bg-gray-50 border-gray-200',
        // เสร็จสิ้น = เขียว (user 2026-12-17; happyest ใช้ dark) - เข้มกว่า "ยืนยันการจอง" (emerald อ่อน) จะได้ไม่เหมือนกัน
        'completed' => 'text-green-800 bg-green-100 border-green-300',
        'cancelled' => 'text-red-700 bg-red-50 border-red-200',
        'rejected' => 'text-red-700 bg-red-50 border-red-200',
    ];

    /** ป้ายสถานะรายการชำระ (ชื่อจาก HrPaymentRecord::getStatusLabel()) */
    public const PAYMENT_TONES = [
        'pending' => 'text-gray-700 bg-gray-50 border-gray-200',
        'pending_verification' => 'text-blue-700 bg-blue-50 border-blue-200',
        'partially_paid' => 'text-orange-700 bg-orange-50 border-orange-200',
        'paid' => 'text-emerald-700 bg-emerald-50 border-emerald-200',
        'failed' => 'text-red-700 bg-red-50 border-red-200',
        'refunded' => 'text-gray-700 bg-gray-100 border-gray-300',
    ];

    /** = happyest LeaseContract::STATUS_LABELS */
    private const LEASE_LABELS = [
        'draft' => 'ร่างสัญญา',
        'awaiting_tenant' => 'รอเซ็นสด',
        'awaiting_company' => 'รอทำต้นฉบับ/คู่ฉบับ',
        'completed' => 'เสร็จสมบูรณ์',
        'cancelled' => 'ยกเลิกแล้ว',
    ];

    public static function properties(string $agentCode): Builder
    {
        return HrProperty::query()
            ->where('hr_properties.manager_agent_code', $agentCode)
            ->whereNull('hr_properties.deleted_at')
            ->where(fn ($q) => $q->whereNull('hr_properties.is_test')->orWhere('hr_properties.is_test', '<>', 1));
    }

    /** การจองทั้งหมด (ทุกสถานะ) ของทรัพย์ในความดูแล */
    public static function bookings(string $agentCode): Builder
    {
        return HrBooking::query()->whereIn('hr_bookings.property_id', self::properties($agentCode)->select('hr_properties.id'));
    }

    /** LIKE ที่ % _ \ ในคำค้นเป็นตัวอักษรธรรมดา */
    public static function like(string $text): string
    {
        return '%'.addcslashes($text, '%_\\').'%';
    }

    /**
     * ทรัพย์ที่ไม่แสดง "ผู้เช่าปัจจุบัน" (ผู้ใช้ 2026-12-17): ประกาศเก็บถาวร หรือสถานะพื้นที่ "โครงการในอนาคต"
     * - ยังไม่ใช่ทรัพย์ที่ให้เช่าอยู่จริง จึงไม่มีผู้เช่า/ว่างมานาน ให้ดู
     * ต้องโหลด propertyStatus มาแล้ว
     */
    public static function hidesTenant(HrProperty $property): bool
    {
        return self::hidesMissing($property);
    }

    /**
     * ทรัพย์ที่ไม่ตรวจ/ไม่แสดง "ข้อมูลยังไม่ระบุ" (ผู้ใช้ 2026-12-17: "โครงการในอนาคต ไม่ต้องแสดง ข้อมูลยังไม่ระบุ",
     * แล้วเห็นเก็บถาวรยังขึ้นป้ายส้ม: "ทำไมยังแสดงอยู่ ตรวจสอบและแก้ไข"): ประกาศเก็บถาวร หรือสถานะพื้นที่ "โครงการในอนาคต"
     * - ทรัพย์เลิกให้เช่า/ยังสร้างไม่เสร็จ ข้อมูลไม่ครบเป็นเรื่องปกติ · ต้องโหลด propertyStatus มาแล้ว
     */
    public static function hidesMissing(HrProperty $property): bool
    {
        return $property->status === 'archived' || $property->propertyStatus?->slug === 'future_project';
    }

    /**
     * การจองปัจจุบันของแต่ละทรัพย์ = happyest Property::areaStatusesFromBookings() + ผู้เช่าที่ "เข้าใช้พื้นที่ · หาผู้เช่าใหม่"
     * ลำดับ: เข้าใช้พื้นที่แล้ว → จ่ายค่าเช่าเดือนที่ 1 แล้ว → การจองที่ยังครองพื้นที่ (เริ่มเร็วสุดก่อน) → ผู้เช่าที่ปล่อยพื้นที่แล้ว
     *
     * @return array<int, HrBooking> keyed by property id (ไม่มีการจองที่ยังมีผล = ไม่มี key)
     */
    public static function currentBookings(array $propertyIds): array
    {
        if ($propertyIds === []) {
            return [];
        }

        $rows = HrBooking::query()
            ->with('customer')
            ->whereIn('property_id', $propertyIds)
            ->whereIn('status', self::HOLDING_STATUSES)
            ->where(fn ($q) => $q->where('status', 'checked_in')->orWhereDate('check_out', '>', today()))
            ->orderBy('check_in')->orderBy('id')
            ->get();
        $firstMonthPaid = HrPaymentRecord::query()
            ->whereIn('booking_id', $rows->where('status', '!=', 'checked_in')->pluck('id'))
            ->where('payment_type', 'monthly_rent')->where('month_number', 1)
            ->where('payment_status', 'paid')->where('is_hidden', false)
            ->pluck('booking_id')->flip();

        $rank = fn (HrBooking $b) => match (true) {
            $b->status === 'checked_in' && $b->area_released_at === null => 0,
            $b->status === 'checked_in' => 3,
            $firstMonthPaid->has($b->id) => 1,
            default => 2,
        };

        return $rows->groupBy('property_id')
            ->map(fn (Collection $g) => $g->sortBy($rank)->first())
            ->all();
    }

    /**
     * สรุปการชำระต่อการจอง ใน query เดียว = happyest AdminPropertyController::show() ($bookingPaySummary)
     *
     * @return Collection<int, object{total_count: int, total_amount: string, paid_count: int, paid_amount: string, verifying_count: int, overdue_count: int, next_due_date: ?string}>
     */
    public static function paySummary(array $bookingIds): Collection
    {
        if ($bookingIds === []) {
            return collect();
        }

        return DB::table('hr_payment_records')
            ->whereIn('booking_id', $bookingIds)
            ->whereNull('deleted_at')
            ->where('is_hidden', false)
            ->groupBy('booking_id')
            ->selectRaw("booking_id,
                COUNT(*) AS total_count,
                SUM(amount) AS total_amount,
                SUM(CASE WHEN payment_status = 'paid' THEN 1 ELSE 0 END) AS paid_count,
                SUM(CASE WHEN payment_status = 'paid' THEN amount
                         WHEN payment_status = 'partially_paid' THEN COALESCE(amount_paid, 0) ELSE 0 END) AS paid_amount,
                SUM(CASE WHEN payment_status = 'pending_verification' THEN 1 ELSE 0 END) AS verifying_count,
                SUM(CASE WHEN payment_status IN ('pending', 'partially_paid') AND DATE(due_date) < CURDATE() THEN 1 ELSE 0 END) AS overdue_count,
                MIN(CASE WHEN payment_status IN ('pending', 'partially_paid') THEN due_date END) AS next_due_date")
            ->get()
            ->keyBy('booking_id');
    }

    /** = happyest Booking::tracksOutstanding(): ปฏิเสธ / ยกเลิกก่อนยืนยันมัดจำ ไม่นับเป็นยอดค้าง */
    public static function tracksOutstanding(HrBooking $booking): bool
    {
        return ! ($booking->status === 'rejected'
            || ($booking->status === 'cancelled' && $booking->confirmed_at === null));
    }

    /**
     * ขนาดพื้นที่พร้อมทุกหน่วยที่กรอก = happyest Property::areaLabel() ("1 ไร่ 2 งาน" / "420 ตร.ม.")
     *
     * @param  iterable<HrProperty>  $properties
     * @return array<int, ?string> keyed by property id
     */
    public static function areaLabels(iterable $properties): array
    {
        // รวมหน่วยที่ถูกลบภายหลัง (ทรัพย์เก่ายังอ้างถึง)
        $units = DB::table('hr_area_units')->pluck('name', 'id');
        $out = [];
        foreach ($properties as $p) {
            $parts = [];
            foreach ((array) json_decode((string) $p->area_values, true) as $part) {
                if (is_array($part) && isset($part['unit_id'], $part['value'])) {
                    $parts[(int) $part['unit_id']] = PriceTerms::money($part['value']).' '.($units[(int) $part['unit_id']] ?? 'ตร.ม.');
                }
            }
            if ($parts === [] && (float) $p->area > 0) {
                $parts[] = PriceTerms::money($p->area).' '.($units[(int) $p->area_unit_id] ?? 'ตร.ม.');
            }
            $out[(int) $p->id] = $parts === [] ? null : implode(' ', $parts);
        }

        return $out;
    }

    /** ค่าบริหารที่แสดง = happyest ServicePackage::option_label ("10% - Smart Leasing" / "ทรัพย์มีสุข") · null = ยังไม่ระบุ */
    public static function managementFeeLabel(HrProperty $property): ?string
    {
        if ($property->no_management_fee) {
            return 'ไม่ประสงค์ค่าบริหาร'.((float) $property->markup_percent > 0
                ? ' · บวกค่าเช่าเพิ่ม '.PriceTerms::percent((float) $property->markup_percent) : '');
        }
        $package = $property->service_package_id
            ? DB::table('hr_service_packages')->where('id', $property->service_package_id)->first(['name', 'commission_rate', 'is_free_tier'])
            : null;
        if (! $package) {
            return null;
        }

        return ! $package->is_free_tier && (float) $package->commission_rate <= 0
            ? 'ทรัพย์มีสุข'
            : (float) $package->commission_rate.'% - '.$package->name;
    }

    /** พื้นที่สี - แสดงเฉพาะประเภทที่เปิดช่องนี้ (= happyest Property::zoningColorForDisplay()) */
    public static function zoning(HrProperty $property): ?object
    {
        if (! $property->zoning_color_id || ! $property->propertyType?->show_zoning_color) {
            return null;
        }

        return DB::table('hr_zoning_colors')->where('id', $property->zoning_color_id)->whereNull('deleted_at')
            ->first(['name', 'color_hex', 'meaning']);
    }

    /**
     * ช่องที่หน้าทรัพย์แสดง "ยังไม่ระบุ" ของแต่ละทรัพย์ เรียงตามลำดับบนหน้า - ป้ายในหน้ารายการ + กล่องสรุปบนหน้าทรัพย์ใช้ชุดเดียวกัน
     * เพิ่ม/ลด x-info-row ที่ไม่มี none ใน property-info/show.blade.php = แก้ที่นี่ด้วย (key = field ของแถว, section = id ของการ์ด)
     * นับเฉพาะช่องที่หน้าทรัพย์ของแอดมินบังคับ (*) หรือที่แอดมินเองเตือน (happyest PropertySetupCheckService: หัวบิล ค่าเช่า รูป
     * หมุด ค่าบริหาร ภาษีที่ดิน ฿0 มิเตอร์) · ช่อง "(ไม่บังคับ)" ของแอดมิน = เทา "ไม่ได้ระบุ" ไม่อยู่ในนี้: รหัสทรัพย์ กลุ่มทรัพย์
     * พื้นที่สี โฉนด เลขที่ดิน เจ้าของทรัพย์ (ผู้ใช้ 2026-12-16: "ตรวจสอบจากฝั่งแอดมินได้ ไม่ใช่อยากแสดงอะไรก็แสดง")
     *
     * @param  iterable<HrProperty>  $properties  โหลด propertyType, propertyGroup, owner, subleaseOwner, meters มาแล้ว
     * @return array<int, array<string, array{label: string, section: string}>> keyed by property id
     */
    public static function missingFields(iterable $properties): array
    {
        $properties = collect($properties);
        $areas = self::areaLabels($properties);
        $packages = DB::table('hr_service_packages')->whereIn('id', $properties->pluck('service_package_id')->filter()->unique())->pluck('id')->flip();
        $withImage = HrPropertyMedia::whereIn('property_id', $properties->pluck('id'))
            ->where('media_type', 'image')->whereNotNull('file_path')->distinct()->pluck('property_id')->flip();
        $blank = fn ($v) => trim((string) $v) === '';

        $out = [];
        foreach ($properties as $p) {
            // โครงการในอนาคต = ไม่ตรวจ: ป้ายในรายการ ปุ่ม "ข้อมูลทรัพย์ยังไม่ครบ" ตัวเลขหลังเมนู และกล่องสรุปหน้าทรัพย์ต้องตรงกัน
            if (self::hidesMissing($p)) {
                $out[(int) $p->id] = [];

                continue;
            }
            $type = $p->propertyType;
            $checks = [
                ['info', 'title', 'ชื่อทรัพย์', $blank($p->title)],
                ['info', 'type', 'ประเภททรัพย์', $blank($type?->name_th)],
                ['info', 'area', 'ขนาดพื้นที่', $areas[(int) $p->id] === null],
                ['place', 'address', 'ที่อยู่', $blank($p->address.$p->subdistrict.$p->district.$p->province.$p->postal_code)],
                ['place', 'point', 'พิกัด', ! self::hasPoint($p)],
                ['people', 'bill_owner', 'หัวบิลผู้บริหาร', $p->owner === null],
                ['price', 'rent', 'ค่าเช่าต่อเดือน', (float) $p->price_per_month <= 0],
                ['price', 'land_tax', 'ยอดภาษีที่ดิน', $p->land_tax_enabled && round((float) $p->land_tax_amount, 2) <= 0],
                ['price', 'management_fee', 'ค่าบริหาร', ! $p->no_management_fee && ! isset($packages[$p->service_package_id])],
            ];
            foreach ($p->meters as $meter) {
                $checks[] = ['utility', 'meter_'.$meter->id, $meter->meter_type === 'water' ? 'ค่าน้ำต่อหน่วย' : 'ค่าไฟต่อหน่วย', self::meterPriceNeeded($p, $meter) && (float) $meter->price_per_unit <= 0];
            }
            array_push($checks,
                ['utility', 'meter_price', 'มิเตอร์น้ำ/ไฟ', self::noActiveMeter($p)],
                ['utility', 'shipping_address', 'ที่อยู่จัดส่งเอกสาร', self::shippingAddressNeeded($p) && $blank($p->shipping_address)],
                ['listing', 'photos', 'รูปทรัพย์', ! isset($withImage[$p->id])],
                ['listing', 'description', 'คำอธิบาย', $blank($p->description)],
            );

            $out[(int) $p->id] = [];
            foreach ($checks as [$section, $field, $label, $missing]) {
                if ($missing) {
                    $out[(int) $p->id][$field] = ['label' => $label, 'section' => $section];
                }
            }
        }

        return $out;
    }

    /**
     * ช่องที่หน้าการจองแสดง "ยังไม่ระบุ" (แถวใน bookings/show.blade.php ที่ไม่มี none) - รูปแบบเดียวกับ missingFields()
     * เฉพาะช่องที่แอดมินบังคับ: ชื่อลูกค้า (ฟอร์มลูกค้า *), ชื่อทรัพย์, หัวบิล · เบอร์/อีเมล (บังคับอย่างใดอย่างหนึ่งตามช่องทางสมัคร)
     * เลขผู้เสียภาษี ที่อยู่ รหัสทรัพย์ = ไม่บังคับที่แอดมิน จึงเป็นเทา
     *
     * @return array<string, array{label: string, section: string}>
     */
    public static function missingBookingFields(HrBooking $booking): array
    {
        $c = $booking->customer;
        $property = $booking->property;
        $blank = fn ($v) => trim((string) $v) === '';
        $checks = [
            ['tenant', 'tenant_name', 'ชื่อผู้เช่า', self::personName($c) === '-'],
            ['property', 'property_title', 'ชื่อทรัพย์', $blank($property->title)],
            ['property', 'property_owner', 'เจ้าของทรัพย์', ! ($property->subleaseOwner ?? $property->owner)],
        ];

        $out = [];
        foreach ($checks as [$section, $field, $label, $missing]) {
            if ($missing) {
                $out[$field] = ['label' => $label, 'section' => $section];
            }
        }

        return $out;
    }

    public static function hasPoint(HrProperty $property): bool
    {
        return (float) $property->latitude != 0.0 && (float) $property->longitude != 0.0;
    }

    /** = happyest PropertySetupCheckService "เปิดระบบมิเตอร์แล้ว แต่ยังไม่มีมิเตอร์น้ำ/ไฟที่เปิดใช้งาน" */
    public static function noActiveMeter(HrProperty $property): bool
    {
        return (bool) $property->is_utility_metering_enabled && ! $property->meters->contains(fn ($m) => (bool) $m->is_active);
    }

    /** = happyest PropertySetupCheckService: ตั้งให้พิมพ์ที่อยู่จัดส่งบนใบแจ้งหนี้น้ำ/ไฟ (เฉพาะทรัพย์ที่เปิดระบบมิเตอร์) */
    public static function shippingAddressNeeded(HrProperty $property): bool
    {
        return (bool) $property->is_utility_metering_enabled && (bool) $property->show_shipping_address_on_invoice;
    }

    /** ราคาต่อหน่วยต้องมีเมื่อเปิดจดมิเตอร์และมิเตอร์ยังใช้งาน */
    public static function meterPriceNeeded(HrProperty $property, object $meter): bool
    {
        return (bool) $property->is_utility_metering_enabled && (bool) $meter->is_active;
    }

    /**
     * "2 / 1 ห้อง" ตามช่องที่ประเภททรัพย์เปิดไว้ = หน้าทรัพย์ของแอดมิน (PropertyType::hiddenRoomFields() + ซ่อนเมื่อเป็น 0)
     *
     * @return array{label: string, value: ?string}|null null = ประเภทนี้ไม่ใช้ช่องห้อง
     */
    public static function rooms(HrProperty $property): ?array
    {
        $type = $property->propertyType;
        $fields = array_filter([
            'ห้องนอน' => ! $type || $type->show_bedrooms ? (int) $property->bedrooms : null,
            'ห้องน้ำ' => ! $type || $type->show_bathrooms ? (int) $property->bathrooms : null,
        ], fn ($v) => $v !== null);

        return $fields === [] ? null : [
            'label' => implode(' / ', array_keys($fields)),
            'value' => array_sum($fields) > 0 ? implode(' / ', $fields).' ห้อง' : null,
        ];
    }

    /** สัญญาเช่าล่าสุดที่ไม่ถูกยกเลิกของการจอง (กติกาเดียวกับหน้าสัญญาเช่าของแอดมิน) */
    public static function leaseContract(int $bookingId): ?array
    {
        $row = DB::table('hr_lease_contracts')->where('booking_id', $bookingId)
            ->whereNull('deleted_at')->where('status', '<>', 'cancelled')
            ->orderByDesc('id')->first(['contract_no', 'status', 'contract_date']);

        return $row ? [
            'no' => (string) $row->contract_no,
            'status' => self::LEASE_LABELS[$row->status] ?? (string) $row->status,
            'date' => $row->contract_date,
        ] : null;
    }

    /** = happyest Booking::contractLengthLabel() / contractTerm(): "12 เดือน" / "12 เดือน 16 วัน" */
    public static function termLabel(HrBooking $booking): string
    {
        $months = max(0, (int) $booking->rental_months);
        $days = 0;

        if ($booking->check_in && $booking->check_out && $months >= 1) {
            $start = $booking->check_in->copy()->startOfDay();
            $end = $booking->check_out->copy()->startOfDay();
            // ตารางแบบปฏิทิน: จำนวนงวด = จำนวนเดือนปฏิทินที่สัญญาแตะ (hasCalendarSchedule()) · แบบวันชนวันใช้ rental_months ตรงๆ
            if (($end->year - $start->year) * 12 + $end->month - $start->month + 1 === $months) {
                $endExclusive = $end->copy()->addDay();
                $months = max(0, (int) $start->diffInMonths($endExclusive)) + 1;
                while ($months > 0 && $start->copy()->addMonthsNoOverflow($months)->gt($endExclusive)) {
                    $months--;
                }
                $days = max(0, (int) $start->copy()->addMonthsNoOverflow($months)->diffInDays($endExclusive));
            }
        }

        if ($months === 0) {
            return $days > 0 ? "{$days} วัน" : '-';
        }

        return $days > 0 ? "{$months} เดือน {$days} วัน" : "{$months} เดือน";
    }

    /**
     * นับถอยหลังวันสิ้นสุดสัญญา = happyest Booking::contractCountdown() แต่เริ่มเตือนที่ 3 เดือน
     * ให้ตรงกับการ์ดสัญญาใกล้หมดของแอปนี้ (ExpiringContracts::WITHIN_MONTHS) · null = ไม่ต้องแสดง
     *
     * @return array{ended: bool, label: string}|null
     */
    public static function countdown(HrBooking $booking): ?array
    {
        if (! $booking->check_out) {
            return null;
        }

        $today = today();
        $end = $booking->check_out->copy()->startOfDay();
        if ($end->lt($today)) {
            return in_array($booking->status, self::OPEN_AFTER_END_STATUSES, true)
                ? ['ended' => true, 'label' => 'หมดสัญญาแล้ว '.ExpiringContracts::monthsDaysBetween($end, $today)]
                : null;
        }
        if (! in_array($booking->status, self::HOLDING_STATUSES, true)
            || $end->gt($today->copy()->addMonthsNoOverflow(ExpiringContracts::WITHIN_MONTHS))) {
            return null;
        }

        return ['ended' => false, 'label' => $end->equalTo($today) ? 'หมดสัญญาวันนี้' : 'เหลือ '.ExpiringContracts::monthsDaysBetween($today, $end)];
    }

    /** ชื่อผู้เช่าที่แสดงเป็นหลัก: นิติบุคคล = ชื่อบริษัท (แบบตารางการจองของแอดมิน) */
    public static function tenantName(HrBooking $booking): string
    {
        $company = $booking->renter_type === 'juristic' ? trim((string) $booking->customer?->company_name) : '';

        return $company !== '' ? $company : self::personName($booking->customer);
    }

    /** รหัส + ชื่อทรัพย์ ไม่ซ้ำรหัสเมื่อชื่อขึ้นต้นด้วยรหัสอยู่แล้ว ("R18D โกดังให้เช่า ...") */
    public static function propertyName(HrProperty $property): string
    {
        $code = trim((string) $property->property_code);
        $title = \Illuminate\Support\Str::squish((string) $property->title);

        return $code === '' || str_starts_with($title, $code) ? $title : trim($code.' '.$title);
    }

    public static function personName(?object $person): string
    {
        return $person ? (trim($person->first_name.' '.$person->last_name) ?: (trim((string) $person->company_name) ?: '-')) : '-';
    }

    /** อีเมลจริง - บัญชีที่สมัครด้วยเบอร์โทรมีอีเมลที่ระบบสร้างเอง (@phone.local) = ไม่มีอีเมล (happyest Customer::displayEmail()) */
    public static function email(?object $person): string
    {
        $email = trim((string) ($person->email ?? ''));

        return str_ends_with(strtolower($email), '.local') ? '' : $email;
    }

    /** URL ไฟล์รูป/วิดีโอของประกาศที่ storage ของ happyest */
    public static function mediaUrl(?string $filePath): ?string
    {
        if (! $filePath) {
            return null;
        }

        return str_starts_with($filePath, 'http')
            ? $filePath
            : self::happyestUrl('storage/'.ltrim(str_replace('storage/', '', $filePath), '/'));
    }

    public static function happyestUrl(string $path): string
    {
        return rtrim((string) env('HAPPYEST_APP_URL', 'http://127.0.0.1/happyest/public'), '/').'/'.ltrim($path, '/');
    }

    /**
     * สีสถานะพื้นที่มาจาก happyest (บางสีสว่างเกินใช้เป็นตัวหนังสือ) - จุดใช้สีจริง ตัวหนังสือลดความสว่างจนอ่านออก (WCAG AA 4.5:1 บนพื้นอ่อน)
     *
     * @return array{dot: string, ink: string}
     */
    public static function statusColors(?object $status): array
    {
        $dot = $status && preg_match('/^#[0-9A-Fa-f]{6}$/', (string) $status->color) ? (string) $status->color : '#6b7280';
        $ink = array_map(hexdec(...), str_split(substr($dot, 1), 2));
        $tint = array_map(fn ($c) => $c * 0x18 / 255 + 255 * (1 - 0x18 / 255), $ink);
        $lum = function (array $rgb): float {
            [$r, $g, $b] = array_map(fn ($c) => $c / 255 <= 0.03928 ? $c / 255 / 12.92 : (($c / 255 + 0.055) / 1.055) ** 2.4, $rgb);

            return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
        };
        while (($lum($tint) + 0.05) / ($lum($ink) + 0.05) < 4.5) {
            $ink = array_map(fn ($c) => $c * 0.94, $ink);
        }

        return ['dot' => $dot, 'ink' => vsprintf('#%02x%02x%02x', array_map(fn ($c) => (int) round($c), $ink))];
    }
}
