<?php

declare(strict_types=1);

namespace Afiqiqmal\MalaysiaStatutory\Enums;

/**
 * How the employer is registered with HRD Corp, which decides the levy rate.
 */
enum HrdfClass: string
{
    case Mandatory = 'mandatory';
    case Optional = 'optional';
}
