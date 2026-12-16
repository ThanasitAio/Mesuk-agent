<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>502 - เปิดเอกสารไม่สำเร็จ</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ @filemtime(public_path('css/app.css')) }}">
</head>
{{-- พื้นเขียวใบไม้อ่อนแบบหน้าเข้าสู่ระบบ (เดิมเขียวเข้มตัวหนังสือขาว - user 2026-11-28: เขียวแก่ไม่สบายตา) --}}
<body class="min-h-screen bg-brand-50 flex items-center justify-center p-4"
      style="min-height: 100vh; min-height: 100dvh; background: radial-gradient(900px 500px at 0 0, rgba(195,234,142,0.45), rgba(195,234,142,0) 65%), linear-gradient(160deg, #f5faf2 0%, #eef6ea 45%, #e2eedb 100%);">
<div class="w-full max-w-md text-center">

    <div class="inline-flex items-center justify-center w-20 h-20 bg-white border border-brand-100 shadow-lg shadow-brand-900/10 rounded-2xl mb-6">
        <svg class="w-10 h-10 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                  d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.964-.833-2.732 0L3.07 16.5c-.77.833.192 2.5 1.732 2.5z"/>
        </svg>
    </div>

    <p class="text-red-700 text-sm font-semibold uppercase tracking-widest mb-2">Error 502</p>
    <h1 class="text-4xl font-bold text-brand-950 mb-3">เปิดเอกสารไม่สำเร็จ</h1>
    <p class="text-gray-600 text-base mb-8">
        กรุณาลองใหม่อีกครั้ง หรือติดต่อผู้ดูแลระบบ
    </p>
    @if($exception->getMessage())
        <p class="text-gray-500 text-xs mb-8 break-words">สาเหตุ: {{ $exception->getMessage() }}</p>
    @endif

    <div class="flex flex-col sm:flex-row gap-3 justify-center">
        <button onclick="location.reload()"
                class="inline-flex items-center justify-center gap-2 bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 font-semibold px-6 py-3 rounded-xl transition-colors">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                      d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
            </svg>
            ลองใหม่
        </button>
        <a href="{{ route('dashboard') }}"
           class="inline-flex items-center justify-center gap-2 bg-brand-600 hover:bg-brand-700 text-white font-semibold px-6 py-3 rounded-xl transition-colors">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                      d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>
            </svg>
            หน้าหลัก
        </a>
    </div>

    <p class="text-gray-500 text-xs mt-10">ระบบผู้บริหารโครงการ &copy; {{ date('Y') }}</p>
</div>
</body>
</html>
