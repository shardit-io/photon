<?php

namespace Init\Qdrant\Dtos\Collection\Create;

enum Distance: string
{
    case COSINE = 'Cosine';
    case EUCLID = 'Euclid';
    case DOT = 'Dot';
    case MANHATTAN = 'Manhattan';
}
