@php
    $records = $this->getTableRecords();
    $total = match (true) {
        $records instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator => $records->total(),
        $records instanceof \Illuminate\Support\Collection => $records->count(),
        default => null,
    };

    /** @var array<string, string> $notes Extra facts a page shows beside the total (e.g. the allowed scan distance). */
    $notes = method_exists($this, 'getTableToolbarNotes') ? $this->getTableToolbarNotes() : [];
@endphp

{{-- How many records the table holds in all (with its search and filters), not only the ones on this page. --}}
@if ($total !== null || $notes)
    <div class="whiba-table-meta">
        @if ($total !== null)
            <span class="whiba-table-total">
                {{ __('Total') }}:
                <strong>{{ \Illuminate\Support\Number::format($total, locale: 'en') }}</strong>
            </span>
        @endif

        @foreach ($notes as $label => $value)
            <span class="whiba-table-total">
                {{ $label }}:
                <strong>{{ $value }}</strong>
            </span>
        @endforeach
    </div>
@endif
