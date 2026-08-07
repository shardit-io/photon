<?php

namespace Init\VectorIndexing\Enums;

enum VectorIndexSyncOperation: string
{
    case UPSERT = 'upsert';
    case DELETE = 'delete';
}
