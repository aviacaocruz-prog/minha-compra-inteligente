@props(['product'])
@php $dias = $product->daysToExpire(); @endphp
@if ((float) $product->quantity <= 0)
    <x-badge color="vermelho">Acabou</x-badge>
@elseif ($product->isLow())
    <x-badge color="amarelo">Acabando</x-badge>
@endif
@if ($dias !== null && $dias <= \App\Models\Product::EXPIRY_WARNING_DAYS && (float) $product->quantity > 0)
    <x-badge :color="$dias < 0 ? 'vermelho' : 'amarelo'">{{ $product->expiryLabel() }}</x-badge>
@endif
