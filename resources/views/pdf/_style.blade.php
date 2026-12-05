<style>
    @font-face { font-family: 'Cairo'; font-style: normal; font-weight: normal; src: url('{{ str_replace('\\', '/', resource_path('fonts/Cairo-Regular.ttf')) }}') format('truetype'); }
    @font-face { font-family: 'Cairo'; font-style: normal; font-weight: bold; src: url('{{ str_replace('\\', '/', resource_path('fonts/Cairo-Bold.ttf')) }}') format('truetype'); }
    @page { margin: 28px 32px; }
    * { font-family: 'Cairo', sans-serif; }
    body { color: #1F2617; font-size: 12px; text-align: {{ $rtl ? 'right' : 'left' }}; }
    .muted { color: #5B6152; }
    .hint { color: #6B7280; font-size: 10px; }
    h1 { font-size: 20px; margin: 0; color: #435629; }
    h2 { font-size: 14px; margin: 16px 0 6px; }
    table { width: 100%; border-collapse: collapse; }
    .card { border: 1px solid #E1E7D8; border-radius: 16px; padding: 10px 14px; margin-bottom: 10px; }
    .rows td { padding: 6px 4px; border-bottom: 1px solid #EEF1EA; }
    .rows tr:last-child td { border-bottom: none; }
    .amount { white-space: nowrap; }
    .start { text-align: {{ $rtl ? 'right' : 'left' }}; }
    .end { text-align: {{ $rtl ? 'left' : 'right' }}; }
    .hero { background: #435629; color: #FFFFFF; border-radius: 20px; padding: 14px 18px; margin: 12px 0; }
    .hero .big { font-size: 26px; font-weight: bold; }
    .chip { display: inline-block; padding: 2px 10px; border-radius: 999px; font-size: 10px; background: #E3F1EA; color: #435629; }
    .danger { color: #B42318; }
    .total td { font-weight: bold; border-top: 1px solid #E1E7D8; }
</style>
