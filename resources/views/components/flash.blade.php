@if (session('status'))
    <div role="status" class="mb-4 flex items-start gap-2 rounded-xl border border-marca-200 bg-marca-50 px-4 py-3 text-sm text-marca-800">
        <x-icon name="check" class="mt-0.5 size-4 shrink-0" />
        <span>{{ session('status') }}</span>
    </div>
@endif
@if ($errors->has('code') || $errors->has('family') || $errors->has('ia'))
    <div role="alert" class="mb-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
        {{ $errors->first('code') ?: ($errors->first('family') ?: $errors->first('ia')) }}
    </div>
@endif
