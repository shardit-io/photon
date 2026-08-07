<?php

use Init\PublicationAi\Actions\GeneratePublicationAiSectionAction;

it('resolves GeneratePublicationAiSectionAction from the container', function () {
    expect(app(GeneratePublicationAiSectionAction::class))->toBeInstanceOf(GeneratePublicationAiSectionAction::class);
});

it('covers GeneratePublicationAiSectionAction behavior')->todo();
