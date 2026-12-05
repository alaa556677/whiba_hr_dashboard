<!DOCTYPE html>
<html lang="{{ $locale }}">
<head>
    <meta charset="utf-8">
    <title>{{ __('pdf.payslip') }}</title>
    @include('pdf._style')
</head>
<body>
    @php
        /** Render a two-cell row in reading order: label first (right side in Arabic). */
        $pair = fn (string $label, string $value, string $class = '') => $rtl
            ? '<td class="end amount '.$class.'">'.e($value).'</td><td class="start">'.e($label).'</td>'
            : '<td class="start">'.e($label).'</td><td class="end amount '.$class.'">'.e($value).'</td>';
        $money = fn (float $amount) => number_format($amount, 2).' '.$currency;
        $periodLabel = $period->firstDay()->locale($locale)->translatedFormat('F Y');
    @endphp

    <table>
        <tr>
            @if ($rtl)
                <td class="end"><span class="chip">{{ $payslip->status->label() }}</span></td>
                <td class="start"><h1>{{ $company }}</h1><div class="muted">{{ __('pdf.payslip') }} · {{ $periodLabel }}</div></td>
            @else
                <td class="start"><h1>{{ $company }}</h1><div class="muted">{{ __('pdf.payslip') }} · {{ $periodLabel }}</div></td>
                <td class="end"><span class="chip">{{ $payslip->status->label() }}</span></td>
            @endif
        </tr>
    </table>

    <div class="card">
        <table class="rows">
            <tr>{!! $pair(__('pdf.employee'), $employee->full_name) !!}</tr>
            <tr>{!! $pair(__('pdf.employee_code'), $employee->employee_code) !!}</tr>
            <tr>{!! $pair(__('pdf.job_title'), trim(($employee->jobTitle?->translated('name') ?? '').' · '.($employee->department?->translated('name') ?? ''), ' ·')) !!}</tr>
            <tr>{!! $pair(__('pdf.pay_date'), $period->pay_date->toDateString()) !!}</tr>
            <tr>{!! $pair(__('pdf.payment_method'), $payslip->payment_method->label().($payslip->bank_account_last4 ? ' ···· '.$payslip->bank_account_last4 : '')) !!}</tr>
        </table>
    </div>

    <h2>{{ __('pdf.earnings') }}</h2>
    <div class="card">
        <table class="rows">
            @foreach ($earnings as $item)
                <tr>{!! $pair($item->translated('title').($item->translated('description') ? ' — '.$item->translated('description') : ''), $money($item->amount)) !!}</tr>
            @endforeach
            <tr class="total">{!! $pair(__('pdf.earnings_total'), $money($payslip->earnings_total)) !!}</tr>
        </table>
    </div>

    <h2>{{ __('pdf.deductions') }}</h2>
    <div class="card">
        <table class="rows">
            @forelse ($deductions as $item)
                <tr>{!! $pair($item->translated('title').($item->translated('description') ? ' — '.$item->translated('description') : ''), $money($item->amount), 'danger') !!}</tr>
            @empty
                <tr><td class="hint">{{ __('pdf.no_deductions') }}</td></tr>
            @endforelse
            <tr class="total">{!! $pair(__('pdf.deductions_total'), $money($payslip->deductions_total), 'danger') !!}</tr>
        </table>
    </div>

    <div class="hero">
        <div>{{ __('pdf.net_salary') }}</div>
        <div class="big">{{ $money($payslip->net) }}</div>
    </div>

    <p class="hint">{{ __('pdf.generated_at', ['date' => now()->toDateString()]) }}</p>
</body>
</html>
