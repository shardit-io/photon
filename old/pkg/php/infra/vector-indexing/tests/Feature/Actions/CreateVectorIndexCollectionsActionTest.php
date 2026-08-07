<?php

use Init\VectorIndexing\Actions\CreateVectorIndexCollectionsAction;

it('resolves CreateVectorIndexCollectionsAction from the container', function () {
    expect(app(CreateVectorIndexCollectionsAction::class))->toBeInstanceOf(CreateVectorIndexCollectionsAction::class);
});

it('covers CreateVectorIndexCollectionsAction behavior')->todo();
