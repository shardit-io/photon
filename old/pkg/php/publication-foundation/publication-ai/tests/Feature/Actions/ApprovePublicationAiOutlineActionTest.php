<?php

use Init\PublicationAi\Actions\ApprovePublicationAiOutlineAction;

it('resolves ApprovePublicationAiOutlineAction from the container', function () {
    expect(app(ApprovePublicationAiOutlineAction::class))->toBeInstanceOf(ApprovePublicationAiOutlineAction::class);
});

it('covers ApprovePublicationAiOutlineAction behavior')->todo();
