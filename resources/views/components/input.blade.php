@props(['name', 'label', 'type' => 'text', 'value' => null, 'hint' => null, 'bag' => 'default'])
@php $erro = $errors->getBag($bag)->first($name); @endphp
<div>
    <label for="{{ $attributes->get('id', $name) }}" class="rotulo">{{ $label }}</label>
    <input id="{{ $attributes->get('id', $name) }}" name="{{ $name }}" type="{{ $type }}"
           value="{{ $type === 'password' ? '' : old($name, $value) }}"
           @if ($erro) aria-invalid="true" aria-describedby="{{ $name }}-erro" @endif
           {{ $attributes->except('id')->merge(['class' => 'campo'.($erro ? ' border-red-400' : '')]) }}>
    @if ($erro)
        <p id="{{ $name }}-erro" class="erro">{{ $erro }}</p>
    @elseif ($hint)
        <p class="mt-1.5 text-xs text-slate-500">{{ $hint }}</p>
    @endif
</div>
