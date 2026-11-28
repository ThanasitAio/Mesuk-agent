<?php

namespace App\Helpers;

use App\Models\HrPropertyMedia;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * รูปของการ์ดทรัพย์ในหน้า "วิเคราะห์พอร์ตทรัพย์" (/portfolio): รูปอาคารจริงรูปแรกของประกาศ ไม่ใช่ผังโครงการ/แปลน
 * คัดลอกจาก happyest App\Helpers\PortfolioCoverPhoto (หน้า /host/portfolio) ทั้งกฎและเกณฑ์ - เปลี่ยนที่นั่น = เปลี่ยนที่นี่
 *
 * ไล่รูปตามลำดับของประกาศ (รูปปกก่อน แล้วตาม sort_order) เลือกรูปแรกที่เป็นภาพถ่าย · ไม่มีภาพถ่ายเลย = รูปปกของประกาศเอง
 * · plan_only (หน้าวาดตึกแทน) เฉพาะประกาศที่ไม่มีรูปสักรูป · รูปปกในระบบไม่ถูกแก้
 * แยกภาพถ่ายกับผังจากพิกเซล: ผังมีพื้นสีสดแบนๆ หรือเป็นลายเส้นบนพื้นสีเดียว · ผลของแต่ละไฟล์เก็บใน cache ถาวร (ชื่อ + ขนาด + เวลาแก้ไฟล์)
 * ไฟล์รูปอยู่ที่ storage ของ happyest (disk happyest_public ใน config/filesystems.php) · จำกัดเวลาต่อหน้า รูปที่ยังไม่ได้วัดใช้รูปปกเดิมไปก่อน
 */
class PortfolioCoverPhoto
{
    /** รูปต่อประกาศที่ไล่ดูมากสุด (เกินนี้ถือว่าไม่มีภาพถ่าย) */
    private const MAX_PER_PROPERTY = 8;

    /**
     * @param  array<int, int>  $propertyIds
     * @return array<int, array{url: ?string, plan_only: bool}>
     */
    public static function pick(array $propertyIds, float $budgetSeconds = 2.5): array
    {
        $ids = array_values(array_unique(array_map('intval', $propertyIds)));
        if (! $ids) {
            return [];
        }
        $media = HrPropertyMedia::query()
            ->whereIn('property_id', $ids)
            ->where('media_type', 'image')
            ->whereNotNull('file_path')
            ->orderByDesc('is_cover')->orderBy('sort_order')->orderBy('id')
            ->get(['property_id', 'file_path'])
            ->groupBy('property_id');

        $deadline = microtime(true) + $budgetSeconds;
        $gd = extension_loaded('gd') && function_exists('imagecreatefromstring');
        $out = [];
        foreach ($ids as $id) {
            $list = $media->get($id);
            if (! $list || $list->isEmpty()) {
                $out[$id] = ['url' => null, 'plan_only' => true];

                continue;
            }
            $chosen = null;
            foreach ($list->take(self::MAX_PER_PROPERTY) as $m) {
                $kind = $gd ? self::kind((string) $m->file_path, $deadline) : 'photo';
                if ($kind === 'photo') {
                    $chosen = $m->file_path;
                    break;
                }
                if ($kind === null) {
                    break; // อ่านไม่ได้/หมดเวลา: ไม่เดา (ใช้รูปปกของประกาศด้านล่าง)
                }
            }
            // ไม่มีภาพถ่ายเลย (มีแต่ผัง/รูปแทน) หรืออ่านไม่ได้ = ใช้รูปปกของประกาศเอง ไม่วาดทับ
            if ($chosen === null) {
                $chosen = $list->first()->file_path;
            }
            $out[$id] = $chosen !== null
                ? ['url' => self::url((string) $chosen), 'plan_only' => false]
                : ['url' => null, 'plan_only' => true];
        }

        return $out;
    }

    /** 'photo' | 'diagram' | null (อ่านไม่ได้ หรือยังไม่เคยวัดแล้วหมดเวลาของหน้านี้) */
    public static function kind(string $filePath, ?float $deadline = null): ?string
    {
        if (str_starts_with($filePath, 'http')) {
            return null;
        }
        $abs = self::path($filePath);
        if (! is_file($abs)) {
            return null;
        }
        // v4 = เกณฑ์เดียวกับ happyest (เปลี่ยนเกณฑ์ใน classify() = เปลี่ยนเลขนี้ ผลเก่าจะถูกวัดใหม่)
        $key = 'opf-cover-kind:v4:'.md5($abs.'|'.@filesize($abs).'|'.@filemtime($abs));
        $hit = Cache::get($key);
        if ($hit === 'photo' || $hit === 'diagram') {
            return $hit;
        }
        if ($deadline !== null && microtime(true) > $deadline) {
            return null;
        }
        $kind = self::classify($abs);
        if ($kind !== null) {
            Cache::forever($key, $kind);
        }

        return $kind;
    }

    /** วัดจากพิกเซลจริง: ตาราง 48x48 จุด ไม่ย่อรูป (การย่อเฉลี่ยสีทำให้ผังดูเหมือนภาพถ่าย) */
    public static function classify(string $abs): ?string
    {
        $info = @getimagesize($abs);
        if (! $info || $info[0] < 8 || $info[1] < 8 || $info[0] * $info[1] > 40000000) {
            return null;
        }
        $im = @imagecreatefromstring((string) @file_get_contents($abs));
        if (! $im) {
            return null;
        }
        if (! imageistruecolor($im)) {
            imagepalettetotruecolor($im); // PNG แบบ palette: imagecolorat คืนเลขช่องสี ไม่ใช่ RGB
        }
        $w = imagesx($im);
        $h = imagesy($im);
        $grid = 48;
        $bins = [];
        $vivid = 0;
        $n = 0;
        for ($y = 0; $y < $grid; $y++) {
            for ($x = 0; $x < $grid; $x++) {
                $c = imagecolorat($im, (int) (($x + .5) * $w / $grid), (int) (($y + .5) * $h / $grid));
                $r = ($c >> 16) & 255;
                $g = ($c >> 8) & 255;
                $b = $c & 255;
                $k = ($r >> 5) * 64 + ($g >> 5) * 8 + ($b >> 5);
                $bins[$k] = ($bins[$k] ?? 0) + 1;
                $mx = max($r, $g, $b);
                $mn = min($r, $g, $b);
                if ($mx > 128 && ($mx - $mn) / $mx > .6) {
                    $vivid++;
                }
                $n++;
            }
        }
        arsort($bins);
        $top = array_sum(array_slice($bins, 0, 6)) / $n;
        $vividShare = $vivid / $n;
        $bpp = @filesize($abs) / max(1, $w * $h);

        // ผังสีบนพื้นขาว · ผังเต็มกรอบ · แปลนลายเส้น (เกณฑ์ที่ happyest วัดกับรูปจริงของเจ้าของทรัพย์ 2026-11-25)
        $diagram = ($vividShare >= .02 && $top >= .82)
            || ($vividShare >= .1 && $top >= .65)
            || ($top >= .9 && $bpp < .06);

        return $diagram ? 'diagram' : 'photo';
    }

    /** path ของไฟล์บนดิสก์ storage สาธารณะของ happyest */
    private static function path(string $filePath): string
    {
        return Storage::disk('happyest_public')->path(self::relative($filePath));
    }

    /** URL แบบเดียวกับรูปประกาศที่หน้าอื่นของแอปนี้ใช้ ({HAPPYEST_APP_URL}/storage/...) */
    private static function url(string $filePath): string
    {
        if (str_starts_with($filePath, 'http')) {
            return $filePath;
        }

        return rtrim((string) env('HAPPYEST_APP_URL', 'http://127.0.0.1/happyest/public'), '/').'/storage/'.self::relative($filePath);
    }

    /** "storage/properties/x.jpg" หรือ "/properties/x.jpg" → "properties/x.jpg" (แบบ happyest Property::coverImageUrl()) */
    private static function relative(string $filePath): string
    {
        return ltrim(str_replace('storage/', '', $filePath), '/');
    }
}
