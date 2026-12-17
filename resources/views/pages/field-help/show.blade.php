@use('App\Services\FieldHelpRegistry')
<x-app-layout :title="$title">
    <x-success-alert />
    <x-form-errors />
    @can('manage-users')
        <x-page-lock scope="global" resource-type="field_help_edit" :resource-id="$family"
            :redirect-url="route('field-help.show', $family)" :read-only-on-deny="true" form-id="field-help-form" :allow-takeover="false" />
    @endcan

    <div class="mb-6 space-y-3">
        @if(!in_array($family, ['nationalities', 'religions']) || auth()->user()->can('manage-users'))
        <a href="{{ route($definition['route'] ?? $family) }}" class="inline-flex items-center gap-1 text-sm font-semibold">← {{ __($definition['label']) }}</a>
        @endif
        <div class="rounded-md border border-yellow-300 bg-yellow-50 p-4">{!! __('field_help.intro') !!}</div>
        <div class="space-y-3 text-sm text-gray-600">{!! __('field_help.instructions') !!}</div>
        @cannot('manage-users')
            <p class="text-sm text-gray-600">{{ __('field_help.read_only') }}</p>
        @endcannot
    </div>

    <nav class="mb-6 flex flex-wrap gap-4" aria-label="{{ __('field_help.title') }}">
        @foreach(config('field_help') as $otherFamily => $otherDefinition)
            <a href="{{ route('field-help.show', $otherFamily) }}" class="text-sm text-primary hover:underline" @if($family === $otherFamily) aria-current="page" @endif>{{ __($otherDefinition['label']) }}</a>
        @endforeach
    </nav>
    <form id="field-help-form" method="POST" action="{{ route('field-help.update', $family) }}" class="space-y-8">
        @csrf
        @method('PUT')
        <fieldset data-lock-pending @disabled(auth()->user()->can('manage-users')) class="space-y-8">
        @foreach ($definition['sections'] as $section => $sectionFields)
            <section class="space-y-4">
                <h2 class="text-xl font-semibold">{{ str_starts_with($section, 'global_') || in_array($family, ['nationalities', 'religions']) ? __('field_help.global_fields') : __('field_help.local_fields') }}</h2>
                @foreach ($fields as $token => $field)
                    @continue($field['section'] !== $section)
                    @php($entry = $entries->get($field['key']))
                    <div class="rounded-md border border-gray-200 bg-white p-4 space-y-3">
                        <h3 class="font-semibold">{{ __($field['label']) }}@if(str_contains($field['key'], '.')) <span class="text-sm font-normal text-gray-600">{{ app(FieldHelpRegistry::class)->contextLabel($field['key']) }}</span>@endif</h3>

                        <div class="grid gap-4 md:grid-cols-2">
                            @foreach (['cs' => 'Čeština', 'en' => 'English'] as $locale => $language)
                                <div>
                                    <x-label :for="$token.'-'.$locale" :value="$language" />
                                    <x-textarea :id="$token.'-'.$locale" name="contents[{{ $token }}][{{ $locale }}]"
                                        rows="4" maxlength="10000" class="mt-1 block w-full" :readonly="!auth()->user()->can('manage-users')">{{ old('contents.'.$token.'.'.$locale, $entry?->getAttribute('content_'.$locale)) }}</x-textarea>
                                    @error('contents.'.$token.'.'.$locale)
                                        <p class="text-sm text-red-600">{{ $message }}</p>
                                    @enderror
                                </div>
                            @endforeach
                        </div>
                        @error('contents.'.$token)
                            <p class="text-sm text-red-600">{{ $message }}</p>
                        @enderror
                        @if ($entry)
                            <p class="text-xs text-gray-600">{{ __('field_help.updated', [
                                'time' => $entry->updated_at->timezone(config('app.timezone'))->format('d.m.Y H:i T'),
                                'user' => $entry->updated_by_user_name,
                                'tenant' => $entry->updated_by_tenant_name,
                            ]) }}</p>
                        @endif
                    </div>
                @endforeach
            </section>
        @endforeach
        @can('manage-users')
            <div class="field-help-save-bar sticky bottom-0 z-20 bg-white py-6 text-right">
                <x-button-simple class="!mt-0">{{ __('hiko.save') }}</x-button-simple>
            </div>
        @endcan
        </fieldset>
    </form>
</x-app-layout>
