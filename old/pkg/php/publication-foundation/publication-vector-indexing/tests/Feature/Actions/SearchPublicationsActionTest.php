<?php

use Init\PublicationVectorIndexing\Actions\SearchPublicationsAction;

it('resolves SearchPublicationsAction from the container', function () {
    expect(app(SearchPublicationsAction::class))->toBeInstanceOf(SearchPublicationsAction::class);
});

it('covers SearchPublicationsAction behavior')->todo();
