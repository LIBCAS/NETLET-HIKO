<?php

namespace App\Services;

class FieldHelpRegistry
{
    public function family(string $family): array
    {
        $definition = config("field_help.{$family}");
        abort_unless(is_array($definition), 404);

        return $definition;
    }

    public function fields(string $family): array
    {
        $fields = [];
        foreach ($this->family($family)['sections'] as $prefix => $section) {
            foreach ($section as $field => $label) {
                $key = "{$prefix}.{$field}";
                $fields[$this->token($key)] = ['key' => $key, 'label' => $label, 'section' => $prefix];
            }
        }

        return $fields;
    }

    public function contextLabel(string $key): string
    {
        $parts = explode('.', $key);
        array_shift($parts);
        $field = array_pop($parts);
        $labels = [
            'authors' => 'hiko.author', 'recipients' => 'hiko.recipient',
            'origins' => 'hiko.origin', 'destinations' => 'hiko.destination',
            'copies' => 'hiko.manifestation_location', 'attachments' => 'hiko.attachment',
            'related_names' => 'hiko.related_names', 'related_identity_resources' => 'hiko.related_resources',
            'related_resources' => 'hiko.related_resources',
        ];
        $context = array_map(fn ($part) => __($labels[$part] ?? $part), $parts);
        if (in_array($field, ['cs', 'en', 'abstract_cs', 'abstract_en'], true)) {
            $context[] = str_ends_with($field, 'cs') ? 'CS' : 'EN';
        }
        if (str_starts_with($field, 'range_')) {
            $context[] = __('field_help.range_end');
        }

        return $context ? '('.implode(' / ', $context).')' : '';
    }

    public function token(string $key): string
    {
        return str_replace('.', '__', $key);
    }
}
