<?php

declare(strict_types=1);

namespace Afiqiqmal\MalaysiaStatutory\Enums;

/**
 * The part of the EPF Act's Third Schedule an employee is paid under. Parts B and D were deleted from 1 October 2025.
 */
enum EpfPart: string
{
    /** Citizens, permanent residents and foreigners who elected before 1 August 1998, under 60. */
    case A = 'A';

    /** Permanent residents and foreigners who elected before 1 August 1998, from 60. */
    case C = 'C';

    /** Citizens from 60. */
    case E = 'E';

    /** Other foreigners. */
    case F = 'F';

    /**
     * @param int $age the employee's age on the last day of the wage month
     */
    public static function for(Citizenship $citizenship, int $age, bool $electedBeforeAugust1998 = false): self
    {
        return match (true) {
            $citizenship === Citizenship::Citizen => $age < 60 ? self::A : self::E,
            $citizenship === Citizenship::PermanentResident, $electedBeforeAugust1998 => $age < 60 ? self::A : self::C,
            default => self::F,
        };
    }
}
