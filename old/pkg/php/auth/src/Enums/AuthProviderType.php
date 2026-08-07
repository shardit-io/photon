<?php

namespace Init\Auth\Enums;

enum AuthProviderType: string
{
    case Credentials = 'credentials';
    case Google = 'google';
}
