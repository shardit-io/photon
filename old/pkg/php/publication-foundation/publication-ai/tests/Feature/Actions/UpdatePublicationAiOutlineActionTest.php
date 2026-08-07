<?php

use Init\PublicationAi\Actions\UpdatePublicationAiOutlineAction;

it('resolves UpdatePublicationAiOutlineAction from the container', function () {
    expect(app(UpdatePublicationAiOutlineAction::class))->toBeInstanceOf(UpdatePublicationAiOutlineAction::class);
});

it('covers UpdatePublicationAiOutlineAction behavior')->todo();
