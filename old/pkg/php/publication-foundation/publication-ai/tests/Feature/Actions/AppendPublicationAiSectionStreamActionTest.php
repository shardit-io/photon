<?php

use Init\PublicationAi\Actions\AppendPublicationAiSectionStreamAction;

it('resolves AppendPublicationAiSectionStreamAction from the container', function () {
    expect(app(AppendPublicationAiSectionStreamAction::class))->toBeInstanceOf(AppendPublicationAiSectionStreamAction::class);
});

it('covers AppendPublicationAiSectionStreamAction behavior')->todo();
