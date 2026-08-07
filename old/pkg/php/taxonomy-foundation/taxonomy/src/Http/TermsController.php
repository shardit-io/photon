<?php

namespace Init\Taxonomy\Http;

use Illuminate\Support\Facades\App;
use Illuminate\Http\Request;
use Init\Taxonomy\Actions\MakeTermsTreeAction;
use Init\Taxonomy\Support\TranslatableLocales;
use Illuminate\Validation\Rule;

class TermsController
{
    public function tree(Request $request, string $code, MakeTermsTreeAction $action)
    {
        $data = $request->validate([
            'depth_limit' => ['nullable', 'integer', 'min:1', 'max:10'],
            'locale' => ['nullable', 'string', Rule::in(TranslatableLocales::publicLocales())],
        ]);

        if ($locale = ($data['locale'] ?? null)) {
            App::setLocale($locale);
        }

        return [
            'data' => $action->byTaxonomyCode(
                taxonomyCode: $code,
                maxDepth: $data['depth_limit'] ?? null,
            ),
        ];
    }
}
