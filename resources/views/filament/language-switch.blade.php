<div class="whiba-lang-switch flex items-center gap-1">
    <a href="{{ route('dashboard.locale', 'ar') }}" @class(['is-active' => app()->getLocale() === 'ar'])>العربية</a>
    <a href="{{ route('dashboard.locale', 'en') }}" @class(['is-active' => app()->getLocale() === 'en'])>English</a>
</div>
