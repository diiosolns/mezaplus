<?php

namespace App\Enums\Access;

/** Platform permissions and tenant permissions never mix (SRS §02 platform boundary). */
enum PermissionScope: string
{
    case Platform = 'platform';
    case Tenant = 'tenant';
}
