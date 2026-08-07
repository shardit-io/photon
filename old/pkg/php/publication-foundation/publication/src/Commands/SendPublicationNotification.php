<?php

declare(strict_types=1);

namespace Init\Publication\Commands;

use Init\Photon\VersionedState\Command;

final class SendPublicationNotification extends Command
{
    public function __construct(
        public readonly string $publicationId,
        public readonly string $template,
        public readonly ?string $entityCode = null,
    ) {
        parent::__construct();
    }
}
