<?php

namespace App\Http\Requests;

use App\Services\FieldHelpRegistry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class SaveFieldHelpRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-users') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $contents = $this->input('contents');
        if (!is_array($contents)) {
            return;
        }
        foreach ($contents as &$translations) {
            if (!is_array($translations)) {
                continue;
            }
            foreach ($translations as &$text) {
                if (is_string($text)) {
                    $text = trim(str_replace(["\r\n", "\r"], "\n", $text));
                }
            }
        }
        $this->merge(['contents' => $contents]);
    }

    public function rules(): array
    {
        $fields = app(FieldHelpRegistry::class)->fields($this->route('family'));
        $rules = ['contents' => ['required', 'array:'.implode(',', array_keys($fields))]];
        foreach ($fields as $token => $field) {
            $rules["contents.{$token}"] = ['required', 'array:cs,en', 'required_array_keys:cs,en'];
            foreach (['cs', 'en'] as $locale) {
                $rules["contents.{$token}.{$locale}"] = ['nullable', 'string', 'max:10000'];
            }
        }

        return $rules;
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            foreach (app(FieldHelpRegistry::class)->fields($this->route('family')) as $token => $field) {
                $cs = $this->input("contents.{$token}.cs");
                $en = $this->input("contents.{$token}.en");
                if ((is_string($cs) && $cs !== '') !== (is_string($en) && $en !== '')) {
                    $validator->errors()->add("contents.{$token}", __('field_help.both_languages'));
                }
            }
        });
    }
}
