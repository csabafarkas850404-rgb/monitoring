{{--
    Az aktuális oldal tartalomjegyzéke - a fejlécek horgonyai
    (App\Support\DocHeadings), kis dobozként a cikk fölött (lásd
    resources/views/admin/docs/show.blade.php). Kattintásra natív böngésző-
    viselkedéssel ugrik a horgonyra (href="#id"), nincs hozzá JS.
--}}
<nav class="doc-toc mb-4" aria-label="{{ __('admin-docs.ui.toc') }}">
    <div class="doc-toc-title"><i class="bi bi-list-ul"></i> {{ __('admin-docs.ui.toc') }}</div>
    <ul class="list-unstyled mb-0">
        @foreach ($toc as $entry)
            <li class="doc-toc-level-{{ $entry['level'] }}">
                <a href="#{{ $entry['id'] }}">{{ $entry['text'] }}</a>
            </li>
        @endforeach
    </ul>
</nav>
