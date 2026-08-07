<?php

use Init\PublicationAi\Actions\GeneratePublicationOutlineAction;

it('resolves GeneratePublicationOutlineAction from the container', function () {
    expect(app(GeneratePublicationOutlineAction::class))->toBeInstanceOf(GeneratePublicationOutlineAction::class);
});

it('covers GeneratePublicationOutlineAction behavior')->todo();
