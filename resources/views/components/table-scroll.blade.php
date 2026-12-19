@props(['label'])

{{-- A wide table scrolls sideways inside this box on a phone, instead of pushing the page. It is
     focusable so that the arrow keys scroll it too, and the label tells what the box holds. --}}
<div class="tabela-rolavel" role="region" aria-label="{{ $label }}" tabindex="0">
    {{ $slot }}
</div>
