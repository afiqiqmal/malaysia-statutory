<?php

declare(strict_types=1);

namespace Afiqiqmal\MalaysiaStatutory;

use Afiqiqmal\MalaysiaStatutory\Enums\PcbFormula;
use Afiqiqmal\MalaysiaStatutory\Enums\TaxCategory;
use Afiqiqmal\MalaysiaStatutory\Exceptions\RatesUnavailableException;

/**
 * PCB by LHDN's "Specification for MTD calculations using computerised calculation": the normal formula, the 15% formulas, the flat
 * rate for a non-resident and additional remuneration. Every figure drops what is beyond two decimals, and the deduction is rounded
 * up to five sen.
 *
 * @internal
 */
final readonly class PcbCalculator
{
    public function __construct(private Rates $rates) {}

    /**
     * @param int $month the month the pay is paid in, 1 to 12
     */
    public function calculate(PcbInputs $in, int $month): Contribution
    {
        $minimum = (int) $this->rates->row('pcb_limits', 'code', 'MTD_MINIMUM')['amount_sen'];

        if (! $in->resident) {
            $row = $this->rates->row('pcb_limits', 'code', 'NON_RESIDENT_RATE');
            $rate = (int) $row['rate_bp'];
            $tax = intdiv(($in->normal + $in->additional) * $rate, 10_000);

            return $this->contribution($in, $tax < $minimum ? 0 : $tax, ['rate_bp' => $rate, 'tax' => $tax], $row['source_ref']);
        }

        $limit = (int) $this->rates->row('pcb_limits', 'code', 'EPF_QUALIFYING_TOTAL')['amount_sen'];
        $k = min($in->epfBefore, $limit);
        $k1 = min($in->epfNormal, $limit - $k);
        $n = 12 - $month;
        $reliefs = $this->reliefs($in);
        $taken = array_sum($reliefs) + $in->reliefsBefore + $in->reliefs;

        $k2 = $this->laterEpf($k1, $limit - $k - $k1, $n);
        $income = $in->paidBefore - $k + $in->normal - $k1 + ($in->normal - $in->notRepeated - $k2) * $n - $taken;
        $year = $this->yearlyTax($in, $income);
        $monthly = max(0, intdiv($year['tax'] - $in->zakatBefore - $in->pcbBefore, $n + 1));
        $monthly = $monthly < $minimum ? 0 : $monthly;
        $net = $monthly - $in->zakat;

        $working = [
            'n' => $n, 'y' => $in->paidBefore, 'k' => $k, 'y1' => $in->normal, 'k1' => $k1, 'y2' => $in->normal - $in->notRepeated, 'k2' => $k2, ...$reliefs,
            'lp' => $in->reliefsBefore, 'lp1' => $in->reliefs, 'z' => $in->zakatBefore, 'x' => $in->pcbBefore, 'p' => $income, ...$year,
            'month_before_zakat' => $monthly, 'zakat' => $in->zakat,
        ];

        if ($in->additional > 0) {
            $kt = min($in->epfAdditional, $limit - $k - $k1);
            $k2 = $this->laterEpf($k1, $limit - $k - $k1 - $kt, $n);
            $income = $in->paidBefore - $k + $in->normal - $k1 + ($in->normal - $in->notRepeated - $k2) * $n + $in->additional - $kt - $taken;
            $year = $this->yearlyTax($in, $income);
            $withoutAdditional = $in->pcbBefore + $monthly * ($n + 1);
            $additional = max(0, $year['tax'] - $withoutAdditional - $in->zakatBefore);
            $additional = $additional < $minimum ? 0 : $additional;
            $net += $additional;

            $working += ['yt' => $in->additional, 'kt' => $kt, 'additional_k2' => $k2, 'additional_p' => $income, 'year_without_additional' => $withoutAdditional, 'additional' => $additional];

            foreach ($year as $name => $value) {
                $working["additional_{$name}"] = $value;
            }
        }

        return $this->contribution($in, max(0, $net), $working, $this->bracket($in, $income)['source_ref'] ?? null);
    }

    /**
     * K2: what is left of the yearly EPF limit spread over the later months, and never more than this month's.
     */
    private function laterEpf(int $thisMonth, int $left, int $months): int
    {
        return $months === 0 ? 0 : min($thisMonth, intdiv($left, $months));
    }

    /**
     * @return array{d: int, s: int, du: int, su: int, qc: int}
     */
    private function reliefs(PcbInputs $in): array
    {
        $amount = fn (string $code): int => (int) $this->rates->row('pcb_reliefs', 'code', $code)['amount_sen'];

        return [
            'd' => $amount('D'),
            's' => $in->hasSpouseRelief() ? $amount('S') : 0,
            'du' => $in->disabled ? $amount('DU') : 0,
            'su' => $in->spouseDisabled ? $amount('SU') : 0,
            'qc' => $in->category === TaxCategory::Single ? 0 : $amount('Q') * $in->children,
        ];
    }

    /**
     * (P − M) R + B, or PR − T under the 15% formulas. Income up to the first printed row of Table 1 has no tax.
     *
     * @return array{m: int, rate_bp: int, b: int, tax: int}
     */
    private function yearlyTax(PcbInputs $in, int $income): array
    {
        $row = $this->bracket($in, $income);

        if ($row === null) {
            return $in->formula === PcbFormula::Normal
                ? ['m' => 0, 'rate_bp' => 0, 'b' => 0, 'tax' => 0]
                : throw new RatesUnavailableException("LHDN prints no PCB rate for the {$in->formula->value} formula at this yearly income.");
        }

        $fixed = (int) $row[$in->hasSpouseRelief() ? 'amount_category_2_sen' : 'amount_category_1_3_sen'];
        $fixed = $row['amount_kind'] === 't' ? -$fixed : $fixed;
        $m = (int) $row['m_sen'];
        $rate = (int) $row['rate_bp'];

        return ['m' => $m, 'rate_bp' => $rate, 'b' => $fixed, 'tax' => max(0, intdiv(($income - $m) * $rate, 10_000) + $fixed)];
    }

    /**
     * @return array<string, string>|null
     */
    private function bracket(PcbInputs $in, int $income): ?array
    {
        return $this->rates->band('pcb_brackets', $income, 'p_lower_sen', 'p_upper_sen', ['formula' => $in->formula->value]);
    }

    /**
     * @param array<string, int> $working
     */
    private function contribution(PcbInputs $in, int $tax, array $working, ?string $source): Contribution
    {
        return new Contribution($in->normal + $in->additional, intdiv($tax + 4, 5) * 5, 0, $this->rates->from, $source, [...$working, 'before_rounding' => $tax]);
    }
}
