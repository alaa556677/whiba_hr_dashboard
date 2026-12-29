{{-- The open page's title, in the top bar on wide screens; theme.css hides the copy in the page there. On smaller screens it stays in the page. --}}
@if ($title = request()->attributes->get('whiba.page_title'))
    <h1 class="whiba-topbar-title">{{ $title }}</h1>
@endif
