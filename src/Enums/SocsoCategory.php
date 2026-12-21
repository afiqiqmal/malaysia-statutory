<?php

declare(strict_types=1);

namespace Afiqiqmal\MalaysiaStatutory\Enums;

/**
 * First: employment injury and invalidity, for employees under 60. Second: employment injury only, for employees from 60 and
 * those who first contribute at 55 or later.
 */
enum SocsoCategory: string
{
    case First = 'first';
    case Second = 'second';
}
