<?php

namespace Init\VectorIndexing\Enums;

enum VectorIndexSyncStatus: string
{
    case PENDING = 'pending';
    case RESERVED = 'reserved';
}
