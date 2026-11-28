@props(['target', 'mode' => 'barras', 'submit' => false, 'label' => null])
@once
    @push('scripts')
        @vite('resources/js/scanner.js')
    @endpush
@endonce
<button type="button" data-scanner="{{ $target }}" data-scanner-modo="{{ $mode }}" @if ($submit) data-scanner-enviar="1" @endif
        {{ $attributes->merge(['class' => 'botao-secundario shrink-0']) }}>
    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M4 7V5a1 1 0 0 1 1-1h2M17 4h2a1 1 0 0 1 1 1v2M20 17v2a1 1 0 0 1-1 1h-2M7 20H5a1 1 0 0 1-1-1v-2M7 8v8M10 8v8M13 8v8M16 8v8"/></svg>
    {{ $label ?? ($mode === 'qr' ? 'Ler QR Code' : 'Ler código') }}
</button>
