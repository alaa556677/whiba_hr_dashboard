<x-filament-widgets::widget>
    @if ($period)
        <a href="{{ $url }}" class="whiba-hero" style="display: block">
            <div style="display: flex; justify-content: space-between; gap: 1rem; flex-wrap: wrap; align-items: start">
                <div>
                    <div class="whiba-hero-label">{{ __('Payroll') }} · {{ $period->label }}</div>
                    <div class="whiba-hero-value">{{ number_format($net, 2) }} <span style="font-size: 1rem">{{ $currency }}</span></div>
                    <div class="whiba-hero-meta">{{ __('Net salaries of :count employees', ['count' => $employees]) }}</div>
                </div>
                <div style="text-align: end">
                    <span class="whiba-hero-chip">{{ $period->status->label() }}</span>
                    <div class="whiba-hero-meta" style="margin-top: .5rem">
                        {{ __('Pay date') }}: {{ $period->pay_date->format('d/m/Y') }}
                        @if ($daysToPay !== null && $daysToPay >= 0)
                            · <span class="whiba-gold">{{ trans_choice('{0} today|{1} in 1 day|[2,*] in :count days', $daysToPay, ['count' => $daysToPay]) }}</span>
                        @endif
                    </div>
                </div>
            </div>
            <div class="whiba-hero-grid">
                <div>
                    <div class="whiba-hero-label">{{ __('Earnings') }}</div>
                    <div style="font-size: 1.25rem; font-weight: 800">{{ number_format($earnings, 2) }}</div>
                </div>
                <div>
                    <div class="whiba-hero-label">{{ __('Deductions') }}</div>
                    <div style="font-size: 1.25rem; font-weight: 800">{{ number_format($deductions, 2) }}</div>
                </div>
            </div>
        </a>
    @else
        <div class="whiba-hero">
            <div class="whiba-hero-label">{{ __('Payroll') }}</div>
            <div class="whiba-hero-meta">{{ __('No payroll month yet. Generate one from the payroll page.') }}</div>
        </div>
    @endif
</x-filament-widgets::widget>
