<?php

declare(strict_types=1);

namespace Afiqiqmal\MalaysiaStatutory;

/**
 * One contribution in sen, with what is needed to show how it was worked out.
 */
final readonly class Contribution
{
    /**
     * @param int $wages the wages it was worked out from
     * @param int $employee the employee's share
     * @param int $employer the employer's share
     * @param string $ratesFrom the first day (Y-m-d) of the rate table used
     * @param string|null $source where the rate stands in the official document; null when no rate was needed
     * @param array<string, int> $working the figures of the calculation by name, money in sen
     */
    public function __construct(
        public int $wages,
        public int $employee,
        public int $employer,
        public string $ratesFrom,
        public ?string $source = null,
        public array $working = [],
    ) {}

    public function total(): int
    {
        return $this->employee + $this->employer;
    }
}
