<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AdsController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BookingInfoController;
use App\Http\Controllers\CommissionController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeployController;
use App\Http\Controllers\LateFeeController;
use App\Http\Controllers\LogController;
use App\Http\Controllers\MasterMeterReadingController;
use App\Http\Controllers\MeterPortfolioController;
use App\Http\Controllers\MeterReadingController;
use App\Http\Controllers\PortfolioController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PropertyBillingController;
use App\Http\Controllers\PropertyInfoController;
use App\Http\Controllers\RenewalController;
use App\Http\Controllers\RentalRateController;
use App\Http\Controllers\SlipAlertController;
use App\Http\Controllers\TenantInvoiceController;

// Redirect root to dashboard (if logged in) or login (if not)
Route::get('/', function () {
    if (session('agent_logged_in') && session('agent_id')) {
        return redirect()->route('dashboard');
    }

    return redirect()->route('login');
});

// --- Auth Routes ---
Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->name('login.post');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout')->middleware('auth.agent');

// happyest admin "เข้าสู่ระบบในนามผู้บริหารโครงการ" - token ใช้ครั้งเดียวจาก hr_admin_agent_sso_tokens
// (ตารางที่ happyest สร้าง/insert ใน DB เดียวกัน) - ดู AuthController::ssoLogin()
Route::get('/sso/{token}', [AuthController::class, 'ssoLogin'])->name('sso.login')->middleware('throttle:20,1');

// --- Protected Routes ---
Route::middleware('auth.agent')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // ป๊อปอัป "แนบสลิปเข้ามาใหม่" (ผู้เช่า/แอดมินแนบ) ทุกหน้า (ผู้ใช้ 2026-12-19) - layout ถามทุก 15 วินาที · อ่านอย่างเดียว รับทราบเก็บในเบราว์เซอร์
    Route::get('/slip-alerts', [SlipAlertController::class, 'index'])->name('slip-alerts.index');
    // ประวัติการแจ้งเตือนสลิป (ปุ่มกระดิ่งบนแถบบน, ผู้ใช้ 2026-12-19) - เหตุการณ์ชุดเดียวกับป๊อปอัป ย้อนหลังได้ · เฉพาะผู้บริหารโครงการ
    Route::get('/slip-alerts/history', [SlipAlertController::class, 'history'])->name('slip-alerts.history');

    // วิเคราะห์พอร์ตทรัพย์ - หน้าเดียวกับ happyest /host/portfolio ของทรัพย์ที่ผู้บริหารโครงการคนนี้ดูแล (ดูอย่างเดียว)
    Route::get('/portfolio', [PortfolioController::class, 'index'])->name('portfolio.index');

    // วิเคราะห์พอร์ตมิเตอร์น้ำ/ไฟ - หน้าเดียวกับ happyest /meters (มุมเจ้าของทรัพย์) ของทรัพย์ที่ผู้บริหารโครงการคนนี้ดูแล
    // ดูอย่างเดียว · ไม่ใช่ทรัพย์ในความดูแล = 404 · รูปเลขมิเตอร์ใช้ meters.image (ตรวจ manager_agent_code อยู่แล้ว)
    Route::get('/meter-portfolio', [MeterPortfolioController::class, 'index'])->name('meter-portfolio.index');
    Route::get('/meter-portfolio/{property}', [MeterPortfolioController::class, 'show'])->whereNumber('property')->name('meter-portfolio.show');

    // ข้อมูลในความดูแล (ผู้ใช้ 2026-12-16) - ข้อมูลทั้งหมดของทรัพย์ที่ดูแล ให้ตรวจความถูกต้อง · ดูอย่างเดียว มีแต่ GET
    // ไม่ถูกต้อง/ต้องการแก้ = แจ้งแอดมินนอกระบบ · ไม่ใช่ทรัพย์ในความดูแล = 404 · /properties เดิม = แนบสลิป
    // /bookings/{id} แนบสลิปของบิลที่ออกใบแจ้งหนี้แล้วได้ ผ่าน billing.slip.upload เดิม (ผู้ใช้ 2026-12-16)
    Route::get('/property-info', [PropertyInfoController::class, 'index'])->name('property-info.index');
    Route::get('/property-info/{property}', [PropertyInfoController::class, 'show'])->whereNumber('property')->name('property-info.show');
    Route::get('/bookings', [BookingInfoController::class, 'index'])->name('bookings.index');
    Route::get('/bookings/{booking}', [BookingInfoController::class, 'show'])->whereNumber('booking')->name('bookings.show');

    // Logs
    Route::get('/logs', [LogController::class, 'index'])->name('logs.index');

    // Profile
    Route::get('/profile', [ProfileController::class, 'show'])->name('profile');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');
    Route::put('/profile/bank', [ProfileController::class, 'updateBank'])->name('profile.bank');
    Route::post('/profile/photo', [ProfileController::class, 'uploadPhoto'])->name('profile.photo');

    // Property Billing Management
    Route::get('/properties', [PropertyBillingController::class, 'index'])->name('properties.index');
    Route::get('/properties/{property}', [PropertyBillingController::class, 'show'])->name('properties.show');
    Route::post('/billing/{record}/slip', [PropertyBillingController::class, 'uploadSlip'])->name('billing.slip.upload');
    Route::get('/billing/{record}/slip', [PropertyBillingController::class, 'viewSlip'])->name('billing.slip.view');
    Route::delete('/billing/{record}/slip', [PropertyBillingController::class, 'cancelSlip'])->name('billing.slip.cancel');
    Route::delete('/billing/{record}/slip/batch/{batchIndex}', [PropertyBillingController::class, 'cancelSlipBatch'])->whereNumber('batchIndex')->name('billing.slip.cancel-batch');
    Route::delete('/billing/{record}/slip/{index}', [PropertyBillingController::class, 'deleteSlip'])->whereNumber('index')->name('billing.slip.delete');
    Route::post('/properties/{property}/toggle-prepay', [PropertyBillingController::class, 'togglePrePay'])->name('properties.togglePrePay');
    Route::get('/invoices/{invoice}/print', [PropertyBillingController::class, 'printInvoice'])->name('invoices.print');

    // ค่าปรับล่าช้า (ผู้ใช้ 2026-12-17): บิลที่มี/จะมีค่าปรับของทรัพย์ในความดูแล + แก้วันที่โอนของสลิปที่ผู้บริหารแนบ ระหว่างรอทีมงานตรวจ
    Route::get('/late-fees', [LateFeeController::class, 'index'])->name('late-fees.index');
    Route::post('/late-fees/{record}/transfer-date', [LateFeeController::class, 'updateTransferDate'])->whereNumber('record')->name('late-fees.transfer-date');
    Route::post('/late-fees/{record}/issue', [LateFeeController::class, 'issue'])->whereNumber('record')->middleware('throttle:20,1')->name('late-fees.issue');
    Route::post('/late-fees/{record}/withdraw', [LateFeeController::class, 'withdraw'])->whereNumber('record')->middleware('throttle:20,1')->name('late-fees.withdraw');
    Route::post('/late-fees/waive', [LateFeeController::class, 'waive'])->middleware('throttle:30,1')->name('late-fees.waive');
    Route::post('/late-fees/restore', [LateFeeController::class, 'restoreWaive'])->middleware('throttle:30,1')->name('late-fees.restore');

    // Meter Readings (บันทึกมิเตอร์)
    Route::get('/meters/export/download', [MeterReadingController::class, 'exportDownload'])->name('meters.export.download');
    Route::get('/meters', [MeterReadingController::class, 'index'])->name('meters.index');
    Route::get('/meters/{property}', [MeterReadingController::class, 'show'])->name('meters.show');
    Route::post('/meters/{property}', [MeterReadingController::class, 'store'])->name('meters.store');
    Route::post('/meters/{property}/confirm', [MeterReadingController::class, 'confirm'])->name('meters.confirm');
    Route::delete('/meters/{property}', [MeterReadingController::class, 'destroy'])->name('meters.destroy');
    Route::get('/meters/reading/{reading}/image', [MeterReadingController::class, 'viewImage'])->name('meters.image');

    // Master Meter Readings (บันทึกมิเตอร์หลัก) - เฉพาะมิเตอร์หลักที่ตัวแทนคนนี้เป็นผู้จด (แอดมินกำหนดฝั่ง happyest)
    Route::get('/master-meters', [MasterMeterReadingController::class, 'index'])->name('master-meters.index');
    Route::get('/master-meters/reading/{reading}/image', [MasterMeterReadingController::class, 'viewImage'])->whereNumber('reading')->name('master-meters.image');
    Route::get('/master-meters/{group}', [MasterMeterReadingController::class, 'show'])->whereNumber('group')->name('master-meters.show');
    Route::post('/master-meters/{group}', [MasterMeterReadingController::class, 'store'])->whereNumber('group')->name('master-meters.store');
    Route::delete('/master-meters/{group}', [MasterMeterReadingController::class, 'destroy'])->whereNumber('group')->name('master-meters.destroy');

    // Tenant Invoices (ใบแจ้งหนี้ผู้เช่า)
    Route::get('/tenant-invoices', [TenantInvoiceController::class, 'index'])->name('tenant-invoices.index');
    Route::get('/tenant-invoices/bulk-list', [TenantInvoiceController::class, 'bulkList'])->name('tenant-invoices.bulk-list');
    Route::get('/tenant-invoices/{invoice}/download', [TenantInvoiceController::class, 'download'])->whereNumber('invoice')->name('tenant-invoices.download');
    Route::get('/tenant-invoices/{invoice}/view', [TenantInvoiceController::class, 'view'])->whereNumber('invoice')->name('tenant-invoices.view');
    Route::get('/tenant-invoices/{month}', [TenantInvoiceController::class, 'show'])->where('month', '\d{4}-\d{2}')->name('tenant-invoices.show');

    // Rental Rate Overview
    Route::get('/rental-rates', [RentalRateController::class, 'index'])->name('rental-rates.index');

    // Ads - ลิงก์แอด สำหรับตัวแทนทุกคน
    Route::get('/ads', [AdsController::class, 'index'])->name('ads.index');

    // ค่าคอมมิชชั่น (งาน #163) - ทุกคนดูของตัวเอง (ดูอย่างเดียว); ฝ่ายบัญชีจัดการที่หลังบ้าน happyest /admin/agent-commissions
    Route::get('/commissions', [CommissionController::class, 'index'])->name('commissions.index');

    // ต่อสัญญาให้ผู้เช่าเอง (ผู้ใช้ 2026-12-14) - การ์ดสัญญาใกล้หมด → หน้าแนะนำทีละขั้น → ปุ่มพาไปหน้าตัวแทน happyest (ลิงก์เข้าสู่ระบบครั้งเดียว)
    Route::get('/renewals/{booking}', [RenewalController::class, 'show'])->whereNumber('booking')->name('renewals.show');
    Route::get('/renewals/{booking}/go/{target}', [RenewalController::class, 'go'])->whereNumber('booking')
        ->where('target', 'quote-new|quote|booking|contract-new|contract')->name('renewals.go')->middleware('throttle:30,1');

    // Deploy / System (เฉพาะ agent_code 0000390)
    Route::get('/deploy', [DeployController::class, 'show'])->name('deploy.show');
    Route::post('/deploy', [DeployController::class, 'run'])->name('deploy.run');
    Route::post('/deploy/migrate', [DeployController::class, 'runMigrations'])->name('deploy.migrate');
});
