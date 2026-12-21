<?php

declare(strict_types=1);

namespace Afiqiqmal\MalaysiaStatutory;

use Afiqiqmal\MalaysiaStatutory\Enums\PcbFormula;
use Afiqiqmal\MalaysiaStatutory\Enums\TaxCategory;
use InvalidArgumentException;

/**
 * What PCB for one employee and month is worked out from, in sen. The letters are those of LHDN's specification. Amounts of the
 * earlier months include what a previous employer paid this year (Form TP3).
 */
final readonly class PcbInputs
{
    /**
     * @param int $normal Y1: this month's gross normal remuneration
     * @param int $epfNormal K1: the employee's EPF on Y1
     * @param int $additional Yt: this month's gross additional remuneration, such as a bonus
     * @param int $epfAdditional Kt: the employee's EPF on Yt
     * @param int $children children as LHDN counts them: 1 each, 4 in diploma or degree studies or disabled, 8 disabled and studying;
     *                      see data/pcb for the exact rules
     * @param bool $jointAssessment the spouse elected for joint assessment, which gives the spouse relief
     * @param int $paidBefore Y: gross taxable pay of the earlier months, additional remuneration included
     * @param int $epfBefore K: the employee's EPF on it
     * @param int $pcbBefore X: PCB deducted in the earlier months
     * @param int $zakatBefore Z: zakat of the earlier months
     * @param int $reliefsBefore ∑LP: deductions claimed with Form TP1 in the earlier months
     * @param int $reliefs LP1: deductions claimed with Form TP1 this month
     * @param int $zakat zakat taken from this month's pay
     * @param int $notRepeated the part of Y1 that later months will not have, such as a one-month benefit in kind
     */
    public function __construct(
        public int $normal = 0,
        public int $epfNormal = 0,
        public int $additional = 0,
        public int $epfAdditional = 0,
        public TaxCategory $category = TaxCategory::Single,
        public int $children = 0,
        public bool $jointAssessment = false,
        public bool $disabled = false,
        public bool $spouseDisabled = false,
        public bool $resident = true,
        public PcbFormula $formula = PcbFormula::Normal,
        public int $paidBefore = 0,
        public int $epfBefore = 0,
        public int $pcbBefore = 0,
        public int $zakatBefore = 0,
        public int $reliefsBefore = 0,
        public int $reliefs = 0,
        public int $zakat = 0,
        public int $notRepeated = 0,
    ) {
        foreach (get_object_vars($this) as $name => $value) {
            if (is_int($value) && $value < 0) {
                throw new InvalidArgumentException("{$name} cannot be negative.");
            }
        }

        if ($notRepeated > $normal) {
            throw new InvalidArgumentException('notRepeated is part of normal, so it cannot be more.');
        }
    }

    /**
     * Joint assessment gives the same relief as a spouse without income.
     */
    public function hasSpouseRelief(): bool
    {
        return $this->category === TaxCategory::SpouseNotWorking || $this->jointAssessment;
    }
}
