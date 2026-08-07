<?php

use Init\TaxonomyVectorIndexing\Actions\SearchTaxonomyTermsAction;

it('resolves SearchTaxonomyTermsAction from the container', function () {
    expect(app(SearchTaxonomyTermsAction::class))->toBeInstanceOf(SearchTaxonomyTermsAction::class);
});

it('covers SearchTaxonomyTermsAction behavior')->todo();
