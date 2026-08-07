<?php

use Init\PublicationAi\Actions\RegeneratePublicationAiOutlineSectionAction;

it('resolves RegeneratePublicationAiOutlineSectionAction from the container', function () {
    expect(app(RegeneratePublicationAiOutlineSectionAction::class))->toBeInstanceOf(RegeneratePublicationAiOutlineSectionAction::class);
});

it('covers RegeneratePublicationAiOutlineSectionAction behavior')->todo();
