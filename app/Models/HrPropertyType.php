<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * ประเภททรัพย์ (hr_property_types ของ happyest - อ่านอย่างเดียว) · ชื่อไทย name_th, slug (เช่น land), ไอคอน Bootstrap Icons
 * ลบแบบ soft delete เหมือน happyest PropertyType: ประเภทที่ถูกลบ = ทรัพย์นั้น "ไม่ระบุประเภท"
 */
class HrPropertyType extends Model
{
    use SoftDeletes;

    protected $table = 'hr_property_types';

    protected $guarded = [];
}
