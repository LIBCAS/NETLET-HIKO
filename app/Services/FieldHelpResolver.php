<?php

namespace App\Services;

use App\Models\FieldHelp;
use Illuminate\Support\Collection;

class FieldHelpResolver
{
    private ?Collection $entries = null;

    public function text(?string $key): ?string
    {
        if (!$key) {
            return null;
        }

        // One central query per request, including requests rendering nested Livewire components
        $this->entries ??= FieldHelp::all()->keyBy('field_key');
        $entry = $this->entries->get($key);
        if (!$entry) {
            return null;
        }

        $locale = in_array(app()->getLocale(), ['cs', 'en'], true)
            ? app()->getLocale() : config('app.fallback_locale');
        $locale = in_array($locale, ['cs', 'en'], true) ? $locale : 'en';
        $text = trim((string) $entry->getAttribute("content_{$locale}"));

        return $text === '' ? null : $text;
    }
}
