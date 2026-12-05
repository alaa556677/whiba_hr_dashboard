<!DOCTYPE html>
<html lang="{{ $locale }}">
<head>
    <meta charset="utf-8">
    <title>{{ __('pdf.certificate') }}</title>
    @include('pdf._style')
    <style>
        body { font-size: 14px; line-height: 2; }
        .title { text-align: center; font-size: 22px; color: #435629; font-weight: bold; margin: 30px 0 20px; }
        .signature { margin-top: 60px; }
    </style>
</head>
<body>
    @php
        $addressedTo = $request->payloadValue('addressed_to');
        $entity = $request->payloadValue('entity_name');
    @endphp

    <h1>{{ $company }}</h1>
    <p class="muted">{{ __('pdf.reference', ['number' => $request->id]) }} · {{ now()->toDateString() }}</p>

    <div class="title">{{ __('pdf.certificate') }}</div>

    <p>{{ __('pdf.addressed.'.$addressedTo) }}{{ $entity ? ' — '.$entity : '' }}</p>

    <p>
        {{ __('pdf.certify', [
            'company' => $company,
            'name' => $employee->full_name,
            'code' => $employee->employee_code,
            'job' => $employee->jobTitle?->translated('name') ?? '-',
            'department' => $employee->department?->translated('name') ?? '-',
            'date' => $employee->hire_date?->toDateString() ?? '-',
        ]) }}
    </p>

    @if ($request->payloadValue('show_details'))
        <p>{{ __('pdf.salary_line', ['amount' => number_format($gross, 2), 'currency' => $currency]) }}</p>
    @endif

    <p>{{ __('pdf.issued_on_request') }}</p>

    <div class="signature">
        <p>{{ __('pdf.hr_department') }}</p>
        <p class="hint">{{ __('pdf.copies', ['count' => $request->payloadValue('copies', 1)]) }}</p>
    </div>
</body>
</html>
