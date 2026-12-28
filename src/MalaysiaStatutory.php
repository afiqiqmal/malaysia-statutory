<?php

declare(strict_types=1);

namespace Afiqiqmal\MalaysiaStatutory;

use Afiqiqmal\MalaysiaStatutory\Enums\EpfPart;
use Afiqiqmal\MalaysiaStatutory\Enums\HrdfClass;
use Afiqiqmal\MalaysiaStatutory\Enums\SocsoCategory;
use Afiqiqmal\MalaysiaStatutory\Exceptions\RatesUnavailableException;
use DateTimeImmutable;
use DateTimeInterface;
use InvalidArgumentException;

/**
 * Malaysian payroll contributions with the rates in force on one date. All money is whole sen: RM 4,500.00 is 450000.
 */
final readonly class MalaysiaStatutory
{
    /**
     * The first contribution month of SKBBK. PERKESO's table shows its share beside rates that are older.
     */
    private const SKBBK_FROM = '2026-06-01';

    private function __construct(private string $date) {}

    /**
     * @param DateTimeInterface|string $date the last day of the wage month for EPF, SOCSO, EIS and the HRD levy; the day the pay is
     *                                       paid for PCB. As text it is Y-m-d.
     */
    public static function on(DateTimeInterface|string $date): self
    {
        if (is_string($date)) {
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);

            if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
                throw new InvalidArgumentException("[{$date}] is not a date in the form Y-m-d.");
            }

            return new self($date);
        }

        return new self($date->format('Y-m-d'));
    }

    /**
     * EPF from the Third Schedule: the band the wages fall in, or the part's percentages where no band is printed. Every share is in
     * whole ringgit, rounded up.
     *
     * @param int $wages the month's EPF wages, the bonus included
     * @param int $bonus the bonus in those wages: the higher employer rate stays when only the bonus takes them above RM 5,000
     * @param int $extraEmployee what the employee chose to pay on top, in basis points (100 is 1%)
     * @param int $extraEmployer what the employer pays on top, in basis points
     */
    public function epf(int $wages, EpfPart $part = EpfPart::A, int $bonus = 0, int $extraEmployee = 0, int $extraEmployer = 0): Contribution
    {
        $this->check(compact('wages', 'bonus', 'extraEmployee', 'extraEmployer'));

        if ($bonus > $wages) {
            throw new InvalidArgumentException('bonus is part of wages, so it cannot be more.');
        }

        $rates = Rates::of('epf', $this->date);

        if ($wages === 0) {
            return new Contribution(0, 0, 0, $rates->from);
        }

        $rule = $rates->row('epf_parts', 'part', $part->value);

        if ($wages > (int) $rule['percentage_above_sen']) {
            $source = $rule['source_ref'];
            $working = ['employee_rate_bp' => (int) $rule['employee_rate_bp'], 'employer_rate_bp' => (int) $rule['employer_rate_bp']];
            $employee = self::epfShare($wages, $working['employee_rate_bp']);
            $employer = self::epfShare($wages, $working['employer_rate_bp']);
        } else {
            $band = $rates->band('epf_bands', $wages, 'wage_over_sen', 'wage_up_to_sen', ['part' => $part->value])
                ?? throw new RatesUnavailableException('The EPF table has no band for these wages.');
            $source = $band['source_ref'];
            $working = ['band_over' => (int) $band['wage_over_sen'], 'band_up_to' => (int) $band['wage_up_to_sen']];
            $employee = (int) $band['employee_sen'];
            $employer = (int) $band['employer_sen'];
        }

        $threshold = $rule['bonus_threshold_sen'];

        if ($threshold !== '' && $wages > (int) $threshold && $wages - $bonus <= (int) $threshold) {
            $employer = self::epfShare($wages, (int) $rule['bonus_employer_rate_bp']);
            $working += ['bonus' => $bonus, 'bonus_employer_rate_bp' => (int) $rule['bonus_employer_rate_bp']];
        }

        if ($extraEmployee > 0 || $extraEmployer > 0) {
            $working += ['statutory_employee' => $employee, 'statutory_employer' => $employer];
        }

        return new Contribution($wages, $employee + self::epfShare($wages, $extraEmployee), $employer + self::epfShare($wages, $extraEmployer), $rates->from, $source, $working);
    }

    /**
     * SOCSO from the contribution table of Act 4.
     *
     * @param bool $coveredOutsideWork the employee also pays for injuries outside work (SKBBK, LINDUNG 24 JAM), from June 2026
     */
    public function socso(int $wages, SocsoCategory $category = SocsoCategory::First, bool $coveredOutsideWork = false): Contribution
    {
        $this->check(compact('wages'));
        $rates = Rates::of('socso', $this->date);

        if ($wages === 0) {
            return new Contribution(0, 0, 0, $rates->from);
        }

        $band = $rates->band('socso_bands', $wages, 'wage_over_sen', 'wage_up_to_sen', ['category' => $category->value])
            ?? throw new RatesUnavailableException('The SOCSO table has no band for these wages.');
        $invalidity = (int) $band['employee_invalidity_sen'];
        $outsideWork = $coveredOutsideWork && $this->date >= self::SKBBK_FROM ? (int) $band['employee_injury_sen'] : 0;

        return new Contribution($wages, $invalidity + $outsideWork, (int) $band['employer_sen'], $rates->from, $band['source_ref'], ['employee_invalidity' => $invalidity, 'employee_outside_work' => $outsideWork]);
    }

    /**
     * EIS (SIP) from the contribution table of Act 800. Employees under 18 or from 60 are not covered: do not call it for them.
     */
    public function eis(int $wages): Contribution
    {
        $this->check(compact('wages'));
        $rates = Rates::of('eis', $this->date);

        if ($wages === 0) {
            return new Contribution(0, 0, 0, $rates->from);
        }

        $band = $rates->band('eis_bands', $wages, 'wage_over_sen', 'wage_up_to_sen') ?? throw new RatesUnavailableException('The EIS table has no band for these wages.');

        return new Contribution($wages, (int) $band['employee_sen'], (int) $band['employer_sen'], $rates->from, $band['source_ref']);
    }

    /**
     * The HRD Corp levy, all paid by the employer, rounded half up to the sen.
     */
    public function hrdf(int $wages, HrdfClass $class = HrdfClass::Mandatory): Contribution
    {
        $this->check(compact('wages'));
        $rates = Rates::of('hrdf', $this->date);
        $row = $rates->row('hrdf_rates', 'registration_class', $class->value);
        $rate = (int) $row['rate_bp'];

        return new Contribution($wages, 0, intdiv($wages * $rate + 5_000, 10_000), $rates->from, $row['source_ref'], ['rate_bp' => $rate]);
    }

    /**
     * PCB (MTD) by LHDN's computerised calculation, for the month of the date. The amount to deduct is the employee's share.
     *
     * @throws RatesUnavailableException when LHDN prints no rate for the income, as for a C-suite income up to RM 35,000
     */
    public function pcb(PcbInputs $inputs): Contribution
    {
        return (new PcbCalculator(Rates::of('pcb', $this->date)))->calculate($inputs, (int) substr($this->date, 5, 2));
    }

    /**
     * A percentage of the wages, rounded up to the next ringgit.
     */
    private static function epfShare(int $wages, int $basisPoints): int
    {
        return intdiv($wages * $basisPoints + 999_999, 1_000_000) * 100;
    }

    /**
     * @param array<string, int> $amounts
     */
    private function check(array $amounts): void
    {
        foreach ($amounts as $name => $amount) {
            if ($amount < 0) {
                throw new InvalidArgumentException("{$name} cannot be negative.");
            }
        }
    }
}
