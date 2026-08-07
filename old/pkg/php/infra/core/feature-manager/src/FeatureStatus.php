<?php

namespace Init\Core\FeatureManager;

enum FeatureStatus: int
{
    case Unavailable = 0;
    case Locked = 1;
    case Active = 2;
}
