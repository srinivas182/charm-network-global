<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
<meta charset="utf-8">
<title>{{ __('Certificate') }} · {{ $course }}</title>
<style>
    @page { margin: 0; }
    body { font-family: DejaVu Sans, sans-serif; color: #231F20; margin: 0; }
    .frame { position: absolute; top: 28px; left: 28px; right: 28px; bottom: 28px; border: 3px solid #990000; border-radius: 12px; text-align: center; padding: 90px 70px 0; }
    .logo { display: inline-block; width: 40px; height: 40px; line-height: 40px; background: #990000; color: #fff; font-weight: bold; border-radius: 8px; font-size: 22px; }
    .brand { font-size: 14px; letter-spacing: 3px; text-transform: uppercase; color: #990000; margin-top: 10px; }
    h1 { font-size: 38px; margin: 44px 0 26px; font-family: DejaVu Serif, serif; }
    .name { font-size: 32px; font-weight: bold; margin: 22px 0 26px; border-bottom: 1px solid #e3c7c7; display: inline-block; padding: 0 30px 8px; }
    .course { font-size: 22px; margin-top: 12px; font-weight: bold; color: #231F20; }
    .muted { color: #57606a; font-size: 12px; }
    .foot { position: absolute; bottom: 56px; left: 0; right: 0; }
</style>
</head>
<body>
<div class="frame">
    <img src="data:image/png;base64,{{ base64_encode((string) file_get_contents(public_path('brand/wordmark-dark.png'))) }}" alt="Charm Network Global" style="height:70px">
    <div class="brand">Charm Network Global Academy</div>
    <h1>{{ __('Certificate of completion') }}</h1>
    <div class="muted">{{ __('This certifies that') }}</div>
    <div class="name">{{ $name }}</div>
    <div class="muted">{{ __('has completed the course') }}</div>
    <div class="course">{{ $course }}</div>
    <div class="foot">
        <div>{{ $date }}</div>
        <div class="muted" style="margin-top:6px">{{ __('Certificate :code · Check it at :url', ['code' => $code, 'url' => $verify]) }}</div>
    </div>
</div>
</body>
</html>
