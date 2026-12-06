<?php

namespace App\Enums\Tenancy;

enum RegistrationSource: string
{
    case SelfService = 'self_service';
    case Platform = 'platform';
}
