@props(['name', 'label', 'options', 'value' => null])
<div>
    <label for="{{ $attributes->get('id', $name) }}" class="rotulo">{{ $label }}</label>
    <select id="{{ $attributes->get('id', $name) }}" name="{{ $name }}" {{ $attributes->except('id')->merge(['class' => 'campo']) }}>
        {{ $slot }}
        @foreach ($options as $chave => $rotulo)
            <option value="{{ $chave }}" @selected((string) old($name, $value) === (string) $chave)>{{ $rotulo }}</option>
        @endforeach
    </select>
    @error($name) <p class="erro">{{ $message }}</p> @enderror
</div>
