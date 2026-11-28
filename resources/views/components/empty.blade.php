@props(['icon', 'title', 'text' => null])
<div class="flex items-start gap-3">
    <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-slate-100 text-slate-500">
        <x-icon :name="$icon" class="size-5" />
    </span>
    <div class="min-w-0">
        <h3 class="font-semibold text-slate-800">{{ $title }}</h3>
        @if ($text)<p class="mt-0.5 text-sm text-slate-500">{{ $text }}</p>@endif
        {{ $slot }}
    </div>
</div>
