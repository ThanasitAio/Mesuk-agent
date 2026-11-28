<?php

namespace App\Helpers;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * วันที่ภาษาไทยแบบ พ.ศ. สำหรับข้อความที่แสดงบนหน้าจอ
 *
 * Carbon `->locale('th')->translatedFormat('j M Y')` ยังให้ปี ค.ศ. ("28 พ.ย. 2026") แต่ระบบนี้และ happyest
 * แสดงปี พ.ศ. ทุกที่ (หัวหน้า/ปฏิทิน/เมนูเลือกปี) - หน้าที่ใช้ Carbon ตรงๆ จึงเห็นปีสองแบบปนกัน (ตรวจ UX/UI 2026-11-28)
 *
 * ThaiDate::format($date, 'j M Y') = translatedFormat ภาษาไทย ที่แทน Y (ปี 4 หลัก) / y (2 หลัก) ด้วยปี พ.ศ.
 * ตัวอักษรที่ escape ด้วย \ ยังเป็นตัวอักษรธรรมดาเหมือน date() · วันที่ว่าง (null / '') = $empty
 *
 * ใช้กับข้อความแสดงผลเท่านั้น: ค่าในฟอร์ม, URL (?month=2026-11), ไฟล์ Excel, ข้อความที่บันทึกลง ag_logs ยังเป็น ค.ศ.
 * ใบแจ้งหนี้ (invoices/partials/sheet) ใช้รูปแบบเดียวกับเอกสารจริงของ happyest ไม่ได้ผ่านตัวนี้
 */
class ThaiDate
{
    public static function format(CarbonInterface|string|null $date, string $format, string $empty = '-'): string
    {
        if ($date === null || $date === '') {
            return $empty;
        }

        $d = $date instanceof CarbonInterface ? $date->copy() : Carbon::parse($date);
        $be = (string) ($d->year + 543);

        // ไล่ทีละไบต์ได้: ไบต์ของอักษรไทย (UTF-8) ไม่มีไบต์ใดเท่ากับ 'Y' 'y' หรือ '\'
        // ตัวเลขไม่ใช่ตัวจัดรูปแบบของ date() จึงใส่ปี พ.ศ. ลงในรูปแบบได้ตรงๆ
        $out = '';
        $len = strlen($format);
        for ($i = 0; $i < $len; $i++) {
            $c = $format[$i];
            if ($c === '\\') {
                $out .= $c . ($format[$i + 1] ?? '');
                $i++;
            } elseif ($c === 'Y') {
                $out .= $be;
            } elseif ($c === 'y') {
                $out .= substr($be, -2);
            } else {
                $out .= $c;
            }
        }

        return $d->locale('th')->translatedFormat($out);
    }
}
