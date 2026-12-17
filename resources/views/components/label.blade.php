@props(['value', 'help' => null])

@if($help)<div class="flex items-center gap-1">@endif
<label {{ $attributes->merge(['class' => 'block font-medium text-sm text-gray-700']) }}>
    {{ $value ?? $slot }}
</label>

@if($help)
    <x-field-help :field="$help" :target="$attributes->get('for')" />
</div>
@endif
