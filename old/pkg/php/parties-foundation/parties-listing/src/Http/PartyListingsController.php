<?php

namespace Init\Parties\Listing\Http;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Validation\Rule;
use Init\Parties\Listing\Models\PartyListing;
use Init\Parties\Listing\Support\TranslatableLocales;
use Init\Taxonomy\Models\TaxonomyTerm;

class PartyListingsController
{
    public function index(Request $request): array
    {
        $data = $request->validate([
            'locale' => ['nullable', 'string', Rule::in(TranslatableLocales::publicLocales())],
        ]);

        if ($locale = ($data['locale'] ?? null)) {
            App::setLocale($locale);
        }

        return [
            'data' => PartyListing::query()
                ->withTranslation()
                ->with(['terms.taxonomy'])
                ->get()
                ->map(function (PartyListing $listing): array {
                    return [
                        'id' => $listing->id,
                        'party_id' => $listing->party_id,
                        'display_name' => $listing->display_name,
                        'slug' => $listing->slug,
                        'description' => $listing->description,
                        'status' => $listing->status?->value ?? $listing->getRawOriginal('status'),
                        'type' => $listing->type,
                        'subject_type' => $listing->subject_type,
                        'subject_id' => $listing->subject_id,
                        'categories' => $listing->terms
                            ->map(static fn (TaxonomyTerm $term): array => [
                                'id' => $term->id,
                                'name' => $term->name,
                                'slug' => $term->slug,
                            ])
                            ->all(),
                        'meta' => $listing->meta,
                        'created_at' => $listing->created_at?->toIso8601String(),
                        'updated_at' => $listing->updated_at?->toIso8601String(),
                    ];
                })
                ->all(),
        ];
    }
}
