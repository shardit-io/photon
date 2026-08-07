<?php

use Init\VectorIndexing\Actions\GenerateEmbeddingsAction;

it('resolves GenerateEmbeddingsAction from the container', function () {
    expect(app(GenerateEmbeddingsAction::class))->toBeInstanceOf(GenerateEmbeddingsAction::class);
});

it('covers GenerateEmbeddingsAction behavior')->todo();
