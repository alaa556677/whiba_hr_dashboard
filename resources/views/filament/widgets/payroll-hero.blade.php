<x-filament-widgets::widget>
    @if ($period)
        {{-- One row: net pay, earnings, deductions, then the month's status and pay date. --}}
        <a href="{{ $url }}" class="whiba-hero whiba-hero-row">
            <div>
                <div class="whiba-hero-label">{{ __('Payroll') }} · {{ $period->label }}</div>
                <div class="whiba-hero-value">{{ number_format($net, 2) }} <span style="font-size: 1rem">{{ $currency }}</span></div>
                <div class="whiba-hero-meta">{{ __('Net salaries of :count employees', ['count' => $employees]) }}</div>
            </div>
            <div class="whiba-hero-figure">
                <div class="whiba-hero-label">{{ __('Earnings') }}</div>
                <div class="whiba-hero-figure-value">{{ number_format($earnings, 2) }}</div>
            </div>
            <div class="whiba-hero-figure">
                <div class="whiba-hero-label">{{ __('Deductions') }}</div>
                <div class="whiba-hero-figure-value">{{ number_format($deductions, 2) }}</div>
            </div>
            <div class="whiba-hero-end">
                <span class="whiba-hero-chip">{{ $period->status->label() }}</span>
                <div class="whiba-hero-meta" style="margin-top: .5rem">
                    {{ __('Pay date') }}: {{ $period->pay_date->format('d/m/Y') }}
                    @if ($daysToPay !== null && $daysToPay >= 0)
                        · <span class="whiba-gold">{{ trans_choice('{0} today|{1} in 1 day|[2,*] in :count days', $daysToPay, ['count' => $daysToPay]) }}</span>
                    @endif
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
