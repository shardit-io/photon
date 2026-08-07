<?php

use Init\PublicationAi\Actions\DispatchPublicationAiSectionRewriteAction;

it('resolves DispatchPublicationAiSectionRewriteAction from the container', function () {
    expect(app(DispatchPublicationAiSectionRewriteAction::class))->toBeInstanceOf(DispatchPublicationAiSectionRewriteAction::class);
});

it('covers DispatchPublicationAiSectionRewriteAction behavior')->todo();
