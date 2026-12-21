<?php

declare(strict_types=1);

namespace Afiqiqmal\MalaysiaStatutory\Enums;

/**
 * The PCB category of an employee, as LHDN numbers them.
 */
enum TaxCategory: string
{
    case Single = '1';

    /** Married, and the spouse is not working. */
    case SpouseNotWorking = '2';

    /** Married with a working spouse, divorced, widowed, or single with an adopted child. */
    case SpouseWorking = '3';
}
