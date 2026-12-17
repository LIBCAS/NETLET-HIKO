<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveFieldHelpRequest;
use App\Models\FieldHelp;
use App\Services\FieldHelpRegistry;
use App\Services\PageLockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\View as ViewFacade;

class FieldHelpController extends Controller
{
    public function show(string $family, FieldHelpRegistry $registry): View
    {
        $definition = $registry->family($family);
        $fields = $registry->fields($family);

        return ViewFacade::make('pages.field-help.show', [
            'title' => __($definition['label']).' – '.__('field_help.title'),
            'family' => $family,
            'definition' => $definition,
            'fields' => $fields,
            'entries' => FieldHelp::whereIn('field_key', array_column($fields, 'key'))->get()->keyBy('field_key'),
        ]);
    }

    public function update(SaveFieldHelpRequest $request, string $family, FieldHelpRegistry $registry, PageLockService $locks): RedirectResponse
    {
        $fields = $registry->fields($family);
        $key = ['scope' => 'global', 'resource_type' => 'field_help_edit', 'resource_id' => $family];
        $result = $locks->assertOwned($key, $request->user());
        if (!$result['ok']) {
            return Redirect::back()->withErrors(['lock' => __('hiko.page_lock_not_owned')])->withInput();
        }

        $contents = $request->validated('contents');
        $tenant = tenancy()->tenant;
        (new FieldHelp)->getConnection()->transaction(function () use ($fields, $contents, $request, $tenant) {
            foreach ($fields as $token => $field) {
                $cs = $contents[$token]['cs'] === '' ? null : $contents[$token]['cs'];
                $en = $contents[$token]['en'] === '' ? null : $contents[$token]['en'];
                $entry = FieldHelp::firstOrNew(['field_key' => $field['key']]);
                if (($entry->content_cs ?? null) === $cs && ($entry->content_en ?? null) === $en) {
                    continue;
                }
                $entry->fill([
                    'content_cs' => $cs,
                    'content_en' => $en,
                    'updated_by_user_id' => $request->user()->id,
                    'updated_by_user_name' => $request->user()->name,
                    'updated_by_tenant_id' => (string) $tenant->id,
                    'updated_by_tenant_name' => $tenant->name,
                ])->save();
            }
        });

        return Redirect::route('field-help.show', $family)->with('success', __('hiko.saved'));
    }
}
