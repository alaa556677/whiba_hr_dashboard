<!DOCTYPE html>
<html lang="ar">
<head>
    <meta charset="utf-8">
    @include('pdf._style')
    <style>
        body { text-align: center; }
        .title { font-size: 26px; color: #435629; font-weight: bold; margin-top: 30px; }
        .qr { margin: 30px auto; width: 420px; }
        .hint { font-size: 14px; color: #5B6152; }
    </style>
</head>
<body>
    <div class="title">{{ $company }}</div>
    <div class="hero">
        <div class="big">{{ $site->name_ar }}</div>
        <div>{{ $site->name_en }}</div>
    </div>
    <img class="qr" src="{{ $qr }}" alt="">
    <p class="hint">امسح الرمز من تطبيق وهيبة لتسجيل الحضور والانصراف</p>
    <p class="hint">Scan with the Whiba app to check in and out · v{{ $site->qr_version }}</p>
</body>
</html>
