<?php

use Init\PublicationAi\Actions\FinalizePublicationAiGenerationAction;

it('resolves FinalizePublicationAiGenerationAction from the container', function () {
    expect(app(FinalizePublicationAiGenerationAction::class))->toBeInstanceOf(FinalizePublicationAiGenerationAction::class);
});

it('covers FinalizePublicationAiGenerationAction behavior')->todo();
