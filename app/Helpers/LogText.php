<?php

namespace App\Helpers;

/**
 * ข้อความภาษาไทยของหน้าประวัติการใช้งาน (/logs) - แปลตอนแสดงผลเท่านั้น ข้อมูลใน ag_logs ไม่เปลี่ยน (ประวัติต้องตรงตามที่บันทึก)
 *
 * ตรวจ UX/UI 2026-11-28: หน้าประวัติแสดงรหัสภาษาอังกฤษ (Property, VIEW, SSO_LOGIN, GET) และคำอธิบายภาษาอังกฤษ
 * ("Agent logged in: [0000007]") ปนกับภาษาไทย และปี ค.ศ. ("งวด 11/2026") ทั้งที่ระบบแสดง พ.ศ. ทุกที่
 *
 * - module() / action() / userType() / method() = ป้ายภาษาไทยของรหัส · ค่าที่ส่งในตัวกรองยังเป็นรหัสเดิม
 * - description() = แปลประโยคอังกฤษที่โค้ดเดิมบันทึกไว้ (10 แบบ ดูจากข้อมูลจริง) + เปลี่ยนปี ค.ศ. ในข้อความเป็น พ.ศ.
 *   คำอธิบายใหม่ให้เขียนเป็นภาษาไทยตั้งแต่ตอนบันทึก (LogHelper::logSystem) ไม่ต้องมาเพิ่มที่นี่
 * - ค้นหาในหน้า /logs ยังค้นจากข้อความที่บันทึกจริง (รหัสทรัพย์ เลขใบแจ้งหนี้ IP ค้นได้เหมือนเดิม)
 */
class LogText
{
    public const MODULES = [
        'Auth'           => 'เข้าสู่ระบบ',
        'Dashboard'      => 'หน้าหลัก',
        'Profile'        => 'โปรไฟล์',
        'Log'            => 'ประวัติการใช้งาน',
        'Property'       => 'แนบสลิป',
        'PropertyInfo'   => 'ทรัพย์',
        'Booking'        => 'การจอง',
        'Meter'          => 'บันทึกมิเตอร์',
        'MasterMeter'    => 'มิเตอร์หลัก',
        'TenantInvoice'  => 'ใบแจ้งหนี้ผู้เช่า',
        'MeterPortfolio' => 'พอร์ตมิเตอร์',
        'Portfolio'      => 'พอร์ตทรัพย์',
        'RentalRate'     => 'อัตราเช่า',
        'Ads'            => 'โฆษณา',
        'Commission'     => 'ค่าคอมมิชชั่น',
        'Deploy'         => 'ระบบ',
    ];

    public const ACTIONS = [
        'VIEW'            => 'ดู',
        'CREATE'          => 'เพิ่ม',
        'UPDATE'          => 'แก้ไข',
        'DELETE'          => 'ลบ',
        'CONFIRM'         => 'ยืนยัน',
        'LOGIN'           => 'เข้าสู่ระบบ',
        'LOGOUT'          => 'ออกจากระบบ',
        'SSO_LOGIN'       => 'แอดมินเข้าแทน',
        'LOGIN_FAILED'    => 'เข้าระบบไม่สำเร็จ',
        'LOGIN_BLOCKED'   => 'ถูกล็อกการเข้าระบบ',
        'EXPORT'          => 'ส่งออก',
        'UPDATE_INFO'     => 'แก้ข้อมูลส่วนตัว',
        'CHANGE_PASSWORD' => 'เปลี่ยนรหัสผ่าน',
        'UPDATE_BANK'     => 'แก้บัญชีธนาคาร',
        'UPDATE_PHOTO'    => 'เปลี่ยนรูปโปรไฟล์',
        'MIGRATE'         => 'อัปเดตฐานข้อมูล',
        'CLEAR_CACHE'     => 'ล้าง Cache',
    ];

    private const USER_TYPES = [
        'agent' => 'ผู้ใช้',
        'admin' => 'แอดมิน',
    ];

    private const METHODS = [
        'GET'    => 'เปิดหน้า',
        'POST'   => 'ส่งข้อมูล',
        'PUT'    => 'แก้ไข',
        'PATCH'  => 'แก้ไข',
        'DELETE' => 'ลบ',
    ];

    /** ประโยคภาษาอังกฤษที่โค้ดเดิมบันทึก (ดูจาก ag_logs จริง 2026-11-28) → ภาษาไทย */
    private const SENTENCES = [
        '/^Admin SSO login as agent: \[(.+?)\] via admin_id #?(\d+)/' => 'แอดมิน #$2 เข้าระบบแทนผู้ใช้ [$1]',
        '/^Agent logged in: \[(.+?)\]/'                             => 'เข้าสู่ระบบ [$1]',
        '/^Agent logged out: \[(.+?)\]/'                            => 'ออกจากระบบ [$1]',
        '/^Agent viewed rental rate overview$/'                     => 'ดูภาพรวมอัตราเช่า',
        '/^Agent viewed property portfolio analysis$/'              => 'ดูวิเคราะห์พอร์ตทรัพย์',
        '/^Agent viewed ads\/listing page$/'                        => 'ดูหน้าโฆษณา',
        '/^Failed login attempt for agent_code: (.*)$/'             => 'เข้าสู่ระบบไม่สำเร็จ (รหัสที่กรอก: $1)',
        '/^Updated profile info for agent: \[(.+?)\]/'              => 'แก้ไขข้อมูลส่วนตัว [$1]',
        '/^Changed password for agent: \[(.+?)\]/'                  => 'เปลี่ยนรหัสผ่าน [$1]',
        '/^Updated bank info for agent: \[(.+?)\]/'                 => 'แก้ไขบัญชีธนาคาร [$1]',
    ];

    public static function module(?string $code): string
    {
        return $code === null || $code === '' ? '-' : (self::MODULES[$code] ?? $code);
    }

    public static function action(?string $code): string
    {
        return $code === null || $code === '' ? '-' : (self::ACTIONS[$code] ?? $code);
    }

    public static function userType(?string $type): string
    {
        return self::USER_TYPES[strtolower((string) $type)] ?? ucfirst((string) $type);
    }

    public static function method(?string $method): string
    {
        return $method === null || $method === '' ? '-' : (self::METHODS[strtoupper($method)] ?? $method);
    }

    public static function description(?string $text): string
    {
        if ($text === null || trim($text) === '') {
            return '-';
        }

        foreach (self::SENTENCES as $pattern => $thai) {
            if (preg_match($pattern, $text)) {
                $text = preg_replace($pattern, $thai, $text, 1);
                break;
            }
        }

        // ปี ค.ศ. ในข้อความเดิม → พ.ศ. เฉพาะรูปแบบวันที่ที่โค้ดบันทึกจริง (ปี 25xx ที่เป็น พ.ศ. อยู่แล้วไม่ตรงรูปแบบ จึงไม่ถูกบวกซ้ำ)
        // 28/11/2026 → 28/11/2569 · งวด 11/2026 → งวด 11/2569 · เดือน 2026-10 → เดือน 10/2569
        // "เลข/ปี" แบบ 2 ส่วนที่ไม่มีคำว่า งวด นำหน้าไม่แปลง: อาจเป็นบ้านเลขที่ในชื่อทรัพย์ (12/2034)
        $text = preg_replace_callback('/\b(\d{1,2})\/(\d{1,2})\/(20\d{2})\b/', fn ($m) => $m[1].'/'.$m[2].'/'.((int) $m[3] + 543), $text);
        $text = preg_replace_callback('/(งวด\s*)(\d{1,2})\/(20\d{2})\b/u', fn ($m) => $m[1].$m[2].'/'.((int) $m[3] + 543), $text);
        $text = preg_replace_callback('/(เดือน|งวด) (20\d{2})-(\d{2})\b/u', fn ($m) => $m[1].' '.$m[3].'/'.((int) $m[2] + 543), $text);

        return $text;
    }
}
