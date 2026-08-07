<?php

use Init\PublicationAi\Actions\DispatchPublicationAiSectionsAction;

it('resolves DispatchPublicationAiSectionsAction from the container', function () {
    expect(app(DispatchPublicationAiSectionsAction::class))->toBeInstanceOf(DispatchPublicationAiSectionsAction::class);
});

it('covers DispatchPublicationAiSectionsAction behavior')->todo();
