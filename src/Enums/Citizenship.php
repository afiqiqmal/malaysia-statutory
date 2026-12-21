<?php

declare(strict_types=1);

namespace Afiqiqmal\MalaysiaStatutory\Enums;

enum Citizenship: string
{
    case Citizen = 'citizen';
    case PermanentResident = 'permanent_resident';
    case Foreigner = 'foreigner';
}
