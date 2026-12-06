<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $site->name_ar }} · QR</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=cairo:400,600,700,800" rel="stylesheet">
    <style>
        * { box-sizing: border-box; }
        html, body { margin: 0; height: 100%; }
        body {
            font-family: 'Cairo', sans-serif; background: #FFFFFF; color: #1F2617;
            display: flex; align-items: center; justify-content: center;
        }
        .wrap { width: min(92vw, 720px); text-align: center; }
        .brand { display: flex; align-items: center; justify-content: center; gap: 14px; margin-bottom: 18px; }
        .brand img { height: 56px; }
        .brand .name { font-size: 26px; font-weight: 800; color: #435629; }
        .hero { background: #435629; color: #fff; border-radius: 28px; padding: 22px 28px; margin-bottom: 18px; }
        .hero .site { font-size: 22px; font-weight: 700; opacity: .9; }
        .hero .clock { font-size: 44px; font-weight: 800; letter-spacing: 1px; direction: ltr; }
        .hero .date { font-size: 14px; opacity: .85; }
        .card { background: #fff; border: 1px solid #E1E7D8; border-radius: 28px; padding: 24px; }
        .qr svg { width: min(70vw, 460px); height: auto; display: block; margin: 0 auto; }
        .hint { color: #5B6152; font-size: 16px; margin-top: 12px; }
        .bar { height: 6px; background: #EEF1EA; border-radius: 999px; overflow: hidden; margin-top: 16px; }
        .bar > div { height: 100%; background: #435629; width: 100%; transition: width 1s linear; }
        .offline { display: none; margin-top: 12px; background: #FBECE9; color: #B42318; border-radius: 16px; padding: 8px 12px; font-weight: 700; }
    </style>
</head>
<body>
<div class="wrap">
    <div class="brand">
        @if ($logo)<img src="{{ $logo }}" alt="">@endif
        <div class="name">{{ $company }} · {{ $companyEn }}</div>
    </div>

    <div class="hero">
        <div class="site">{{ $site->name_ar }} · {{ $site->name_en }}</div>
        <div class="clock" id="clock">--:--:--</div>
        <div class="date" id="date"></div>
    </div>

    <div class="card">
        <div class="qr" id="qr">{!! $initialSvg !!}</div>
        <div class="hint">امسح الرمز من تطبيق وهيبة لتسجيل الحضور أو الانصراف · Scan with the Whiba app to check in or out</div>
        <div class="bar"><div id="bar"></div></div>
        <div class="offline" id="offline">تعذر تحديث الرمز، تحقق من الاتصال · Cannot refresh the code, check the connection</div>
    </div>
</div>

<script>
    const refreshSeconds = {{ (int) $refreshSeconds }};
    const codeUrl = @json($codeUrl);
    const timezone = @json($site->timezone);
    let remaining = refreshSeconds;

    function tick() {
        const now = new Date();
        document.getElementById('clock').textContent = now.toLocaleTimeString('en-GB', { timeZone: timezone });
        document.getElementById('date').textContent = now.toLocaleDateString('ar-EG', { timeZone: timezone, weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
        remaining -= 1;
        document.getElementById('bar').style.width = Math.max(0, remaining / refreshSeconds * 100) + '%';
        if (remaining <= 0) { refresh(); }
    }

    async function refresh() {
        remaining = refreshSeconds;
        try {
            const response = await fetch(codeUrl, { headers: { 'Accept': 'application/json' }, cache: 'no-store', credentials: 'same-origin' });
            if (!response.ok) { throw new Error(response.status); }
            const data = await response.json();
            document.getElementById('qr').innerHTML = data.svg;
            document.getElementById('offline').style.display = 'none';
        } catch (e) {
            document.getElementById('offline').style.display = 'block';
        }
    }

    tick();
    setInterval(tick, 1000);
</script>
</body>
</html>
