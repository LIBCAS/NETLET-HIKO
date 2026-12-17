@use('App\Services\FieldHelpResolver')
@use('Illuminate\Support\Str')
@props(['field' => null, 'target' => null])
@php($text = app(FieldHelpResolver::class)->text($field))
@if ($text !== null)
    @php($helpId = 'field-help-'.Str::uuid())
    <span class="field-help" data-field-help @if($target) data-field-help-target="{{ $target }}" @endif>
        <button type="button" class="field-help-trigger" aria-label="{{ __('field_help.info') }}"
            aria-describedby="{{ $helpId }}" aria-expanded="false" data-field-help-trigger>
            <svg aria-hidden="true" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4">
                <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0ZM9 6a1 1 0 112 0 1 1 0 01-2 0Zm1 3a1 1 0 00-1 1v4a1 1 0 102 0v-4a1 1 0 00-1-1Z" clip-rule="evenodd" />
            </svg>
        </button>
        <span id="{{ $helpId }}" role="tooltip" data-field-help-tooltip hidden>{{ $text }}</span>
    </span>
@endif
