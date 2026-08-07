<?php

namespace Init\Qdrant\Dtos\Shared;

enum PayloadFieldIndexSchema: string
{
    case KEYWORD = 'keyword';
    case INTEGER = 'integer';
    case FLOAT = 'float';
    case GEO = 'geo';
    case TEXT = 'text';
    case BOOL = 'bool';
    case DATETIME = 'datetime';
    case UUID = 'uuid';
}
