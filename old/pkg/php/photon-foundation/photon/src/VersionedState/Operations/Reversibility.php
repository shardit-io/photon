<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Operations;

enum Reversibility: string
{
    case StateOnly = 'state_only';
    case Compensating = 'compensating';
    case Irreversible = 'irreversible';
}
