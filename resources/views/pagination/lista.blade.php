{{-- Pagination of every list. Inside Livewire the wire:click handlers take over; without JavaScript the links still work. --}}
@if ($paginator->hasPages())
    @php($pageName = $paginator->getPageName())
    <nav class="paginacao" aria-label="{{ $label ?? 'Paginação' }}">
        <p class="resumo-paginacao">
            Mostrando {{ $paginator->firstItem() }}–{{ $paginator->lastItem() }} de {{ $paginator->total() }}
        </p>
        <ul>
            <li>
                @if ($paginator->onFirstPage())
                    <span aria-disabled="true">Anterior</span>
                @else
                    <a href="{{ $paginator->previousPageUrl() }}" rel="prev"
                       wire:click.prevent="previousPage('{{ $pageName }}')">Anterior</a>
                @endif
            </li>
            @foreach ($elements as $element)
                @if (is_string($element))
                    <li><span aria-hidden="true">{{ $element }}</span></li>
                @endif
                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        <li wire:key="paginator-{{ $pageName }}-{{ $page }}">
                            @if ($page == $paginator->currentPage())
                                <span aria-current="page">{{ $page }}</span>
                            @else
                                <a href="{{ $url }}" aria-label="Página {{ $page }}"
                                   wire:click.prevent="gotoPage({{ $page }}, '{{ $pageName }}')">{{ $page }}</a>
                            @endif
                        </li>
                    @endforeach
                @endif
            @endforeach
            <li>
                @if ($paginator->hasMorePages())
                    <a href="{{ $paginator->nextPageUrl() }}" rel="next"
                       wire:click.prevent="nextPage('{{ $pageName }}')">Próxima</a>
                @else
                    <span aria-disabled="true">Próxima</span>
                @endif
            </li>
        </ul>
    </nav>
@endif
