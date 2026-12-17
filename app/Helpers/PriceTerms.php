<?php

namespace App\Helpers;

use App\Models\HrProperty;
use App\Services\InvoiceBreakdownService;

/**
 * เงื่อนไขราคาของทรัพย์: ราคาที่ตั้งรวม/ไม่รวมภาษีที่ดิน หัก ณ ที่จ่าย VAT อากรแสตมป์ + ยอดที่ผู้เช่าโอนต่อเดือน
 * สำเนาส่วนแสดงผลของ happyest App\Helpers\PropertyPriceTerms::forProperty() (การ์ด "ราคานี้รวมอะไรบ้าง" หน้าทรัพย์ของแอดมิน)
 * happyest เปลี่ยนกติกา = แก้ที่นี่ด้วย แล้วเทียบ forProperty() ของทั้งสองฝั่งใหม่ · อ่านอย่างเดียว ไม่ใช้ออกบิล
 */
final class PriceTerms
{
    private const BASIS_GROSS = 'gross';

    private const INDIVIDUAL_BACKOUT = 'backout';

    /** = happyest Property::DEPOSIT_MONTHS */
    public const DEPOSIT_MONTHS = 2;

    /** = happyest Property::getDisplayRentAttribute(): ไม่ประสงค์ค่าบริหาร = บวก markup_percent แล้วปัดเป็นบาทเต็ม */
    public static function displayRent(HrProperty $property): float
    {
        $base = (float) $property->price_per_month;

        return $property->no_management_fee && (float) $property->markup_percent > 0
            ? round($base * (1 + (float) $property->markup_percent / 100))
            : $base;
    }

    /** = happyest Property::baseDeposit(): ค่าเช่า x 2 เสมอ (ห้ามอ่านคอลัมน์ hr_properties.deposit - ค้างค่าเก่าได้) */
    public static function deposit(HrProperty $property): float
    {
        return (float) round((float) $property->price_per_month * self::DEPOSIT_MONTHS);
    }

    /** อัตราหัก ณ ที่จ่ายค่าเช่าของผู้เช่านิติบุคคล (0 = ไม่คิด) */
    public static function rentWhtRate(HrProperty $property): float
    {
        if (! $property->withholding_tax_enabled || ! ($property->show_withholding_tax_rent ?? true)) {
            return 0.0;
        }
        $rate = (float) ($property->withholding_tax_rate ?? 5.0);

        return $rate > 0 && $rate < 100 ? $rate : 0.0;
    }

    /** "5%" / "3.5%" */
    public static function percent(float $rate): string
    {
        return rtrim(rtrim(number_format($rate, 2, '.', ''), '0'), '.').'%';
    }

    /** = happyest fmt_money(): ทศนิยม 2 ตำแหน่งเฉพาะเมื่อมีเศษสตางค์ */
    public static function money(mixed $value): string
    {
        $rounded = round((float) $value, 2);

        return $rounded != floor($rounded) ? number_format($rounded, 2) : number_format($rounded);
    }

    /**
     * lines: state = extra (ผู้เช่าจ่ายเพิ่ม) / included (รวมแล้ว) / pending (ไม่รวม ยังไม่กรอกยอด) / none (ไม่มี)
     * examples: ยอดโอนต่อเดือนเต็มของผู้เช่าแต่ละประเภท (ไม่รวมค่าน้ำ/ไฟ) ตามสูตรใบแจ้งหนี้
     *
     * @return array{listed_rent: float, land_pending: bool, lines: array<string, array{label: string, state: string, value: string}>, examples: array<string, array{transfer: float, detail: string}>}
     */
    public static function forProperty(HrProperty $property): array
    {
        $listed = round(self::displayRent($property), 2);
        $landTax = $property->land_tax_enabled ? round((float) ($property->land_tax_amount ?? 0), 2) : 0.0;
        $landState = ! $property->land_tax_enabled ? 'included' : ($landTax > 0 ? 'extra' : 'pending');
        $whtRate = self::rentWhtRate($property);
        $gross = $property->rent_wht_basis === self::BASIS_GROSS;
        $rate = self::percent($whtRate);
        $sideArea = round((float) ($property->side_area_rent_per_month ?? 0), 2);
        $individualRent = self::billedRent($property, $listed, 'individual', $whtRate);
        $individualText = $individualRent < $listed
            ? 'บุคคลธรรมดาถอย '.$rate.' จ่าย ฿'.self::money($individualRent)
            : 'บุคคลธรรมดาจ่ายเต็มราคา';

        $lines = [
            'land_tax' => [
                'label' => 'ภาษีที่ดินและสิ่งปลูกสร้าง',
                'state' => $landState,
                'value' => match ($landState) {
                    'included' => 'รวมในค่าเช่าแล้ว',
                    'extra' => 'ไม่รวม · ผู้เช่าจ่ายเพิ่ม ฿'.self::money($landTax).'/เดือน',
                    default => 'ไม่รวม · ยังไม่กรอกยอด',
                },
            ],
            'wht' => $whtRate > 0
                ? [
                    'label' => "ภาษีหัก ณ ที่จ่าย {$rate} (นิติบุคคล)",
                    'state' => $gross ? 'included' : 'extra',
                    'value' => $gross ? 'รวมแล้ว · นิติบุคคลหักจากราคา '.$individualText : 'ไม่รวม · นิติบุคคลออกเพิ่ม',
                ]
                : ['label' => 'ภาษีหัก ณ ที่จ่าย', 'state' => 'none', 'value' => 'ไม่คิดในใบแจ้งหนี้'],
            'vat' => $property->rent_has_vat
                ? ['label' => 'ภาษีมูลค่าเพิ่ม (VAT)', 'state' => 'extra', 'value' => 'ไม่รวม · บวก VAT 7%']
                : ['label' => 'ภาษีมูลค่าเพิ่ม (VAT)', 'state' => 'none', 'value' => 'ไม่มี VAT'],
            'stamp_duty' => $property->stamp_duty_enabled
                ? ['label' => 'อากรแสตมป์', 'state' => 'extra', 'value' => 'ไม่รวม · ผู้เช่าจ่ายครั้งเดียวเดือนแรก']
                : ['label' => 'อากรแสตมป์', 'state' => 'none', 'value' => 'ไม่เก็บ'],
        ];

        $examples = [];
        foreach (['individual', 'juristic'] as $type) {
            $typeRate = $type === 'juristic' ? $whtRate : 0.0;
            $rent = self::billedRent($property, $listed, $type, $whtRate);
            $items = [['label' => 'ค่าเช่า', 'amount' => $rent]];
            $parts = ['ค่าเช่า ฿'.self::money($rent)];
            if ($landTax > 0) {
                $items[] = ['label' => 'ภาษีที่ดิน', 'amount' => $landTax];
                $parts[] = 'ภาษีที่ดิน ฿'.self::money($landTax);
            }
            if ($sideArea > 0) {
                $items[] = ['label' => 'ค่าเช่าพื้นที่ด้านข้าง', 'amount' => $sideArea];
                $parts[] = 'พื้นที่ด้านข้าง ฿'.self::money($sideArea);
            }

            $bd = InvoiceBreakdownService::computeDisplayBreakdownPreview(
                $items, 'monthly_rent', $type, $typeRate,
                (bool) ($property->show_withholding_tax_rent ?? true),
                (bool) ($property->show_withholding_tax_land ?? true),
                (bool) ($property->show_withholding_tax_side_area ?? true),
                (bool) $property->rent_has_vat,
                (bool) $property->land_tax_has_vat,
            );
            if ($bd['vat_amount'] > 0) {
                $parts[] = 'VAT ฿'.self::money($bd['vat_amount']);
            }

            $examples[$type] = [
                'transfer' => round($bd['net_payable'] + $bd['vat_amount'], 2),
                'detail' => match (true) {
                    $bd['wht_amount'] > 0 => 'ใบแจ้งหนี้ ฿'.self::money(round($bd['gross_total'] + $bd['vat_amount'], 2)).' หัก ณ ที่จ่าย '.self::percent($typeRate).' ฿'.self::money($bd['wht_amount']),
                    $rent < $listed => 'ถอยหัก ณ ที่จ่าย '.$rate.' จากราคา ฿'.self::money($listed).(count($parts) > 1 ? ' · '.implode(' + ', $parts) : ''),
                    default => count($parts) > 1 ? implode(' + ', $parts) : '',
                },
            ];
        }

        return [
            'listed_rent' => $listed,
            'land_pending' => $landState === 'pending',
            'lines' => $lines,
            'examples' => $examples,
        ];
    }

    /** = happyest PropertyPriceTerms::billedRent(): ราคารวมหัก ณ ที่จ่ายแล้ว นิติบุคคล (หรือบุคคลธรรมดาแบบถอยออก) โอนยอดหลังหัก */
    private static function billedRent(HrProperty $property, float $listed, string $type, float $rate): float
    {
        if ($property->rent_wht_basis === self::BASIS_GROSS
            && ($type === 'juristic' || $property->rent_wht_individual === self::INDIVIDUAL_BACKOUT)) {
            return self::netOfWithholding($listed, $rate);
        }

        return round($listed, 2);
    }

    /** = happyest PropertyPriceTerms::netOfWithholding(): ยอดหลังหักที่บวกกลับด้วยสูตรใบแจ้งหนี้แล้วได้ราคาเดิมพอดี */
    private static function netOfWithholding(float $gross, float $rate): float
    {
        $target = round($gross, 2);
        if ($rate <= 0 || $rate >= 100) {
            return $target;
        }

        $net = round($target * (100 - $rate) / 100, 2);
        foreach ([0.0, 0.01, -0.01] as $step) {
            $candidate = round($net + $step, 2);
            if (abs(round($candidate / (1 - $rate / 100), 2) - $target) < 0.005
                && abs(round($candidate * (100 / (100 - $rate)), 2) - $target) < 0.005) {
                return $candidate;
            }
        }

        return $net;
    }
}
