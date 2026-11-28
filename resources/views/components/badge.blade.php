@props(['color' => 'slate'])
@php
    $cores = [
        'slate' => 'bg-slate-100 text-slate-700',
        'verde' => 'bg-marca-100 text-marca-800',
        'amarelo' => 'bg-amber-100 text-amber-800',
        'vermelho' => 'bg-red-100 text-red-700',
    ];
@endphp
<span {{ $attributes->merge(['class' => 'inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium '.($cores[$color] ?? $cores['slate'])]) }}>{{ $slot }}</span>
