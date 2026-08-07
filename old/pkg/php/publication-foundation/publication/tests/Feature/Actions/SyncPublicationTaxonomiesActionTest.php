<?php

use Init\Publication\Actions\SyncPublicationTaxonomiesAction;

it('resolves SyncPublicationTaxonomiesAction from the container', function () {
    expect(app(SyncPublicationTaxonomiesAction::class))->toBeInstanceOf(SyncPublicationTaxonomiesAction::class);
});

it('covers SyncPublicationTaxonomiesAction behavior')->todo();
