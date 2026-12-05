@php
    $scan = $getRecord();
    $points = [];
    if ($scan->lat !== null) {
        $points[] = ['lat' => $scan->lat, 'lng' => $scan->lng, 'radius' => null, 'color' => $scan->isAccepted() ? '#6B7F4D' : '#B42318', 'label' => $scan->employee?->full_name];
    }
    if ($scan->site) {
        $points[] = ['lat' => $scan->site->latitude, 'lng' => $scan->site->longitude, 'radius' => $scan->site->radius_meters, 'color' => '#435629', 'label' => $scan->site->name];
    }
@endphp
@include('filament.forms.scan-map', ['points' => $points])
