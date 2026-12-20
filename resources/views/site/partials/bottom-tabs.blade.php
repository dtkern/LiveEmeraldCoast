@inject('navigation', 'App\Services\Navigation\SiteNavigation')
@if ($tabs = $navigation->tabs())
    <nav aria-label="Tabs" class="fixed inset-x-0 bottom-0 z-40 border-t border-line bg-white md:hidden" data-bottom-tabs>
        <ul class="flex justify-around py-2 text-xs font-semibold">
            @foreach ($tabs as $tab)
                <li>
                    <a href="{{ $tab->url }}" @if ($tab->isCurrent) aria-current="page" @endif
                        @class(['block px-3 py-1', 'text-deep' => $tab->isCurrent, 'text-muted-text' => ! $tab->isCurrent])>{{ $tab->label }}</a>
                </li>
            @endforeach
        </ul>
    </nav>
@endif
