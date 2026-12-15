<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SaveDocumentationRequest extends FormRequest
{
    /** Only whoever can edit the resource (admin, via Policy::update) saves the doc. */
    public function authorize(): bool
    {
        $model = $this->route('notebook');

        return $model !== null && $this->user()->can('update', $model);
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            // Markdown + extended GitBook notation. Nullable: the doc can be emptied out.
            'documentation' => ['nullable', 'string', 'max:500000'],
            // The page version the editor's text is based on
            // (DocumentationPage::version()); a stale one is a 409
            // (SavePageContent). Required since 2026-12-15: a save that does
            // not say what it read could overwrite what the MCP or another
            // tab wrote since, which is the one thing the version prevents.
            'base_version' => ['required', 'string', 'size:32'],
        ];
    }
}
