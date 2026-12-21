<?php

declare(strict_types=1);

namespace Afiqiqmal\MalaysiaStatutory\Tests;

use Afiqiqmal\MalaysiaStatutory\Contribution;
use Afiqiqmal\MalaysiaStatutory\Enums\PcbFormula;
use Afiqiqmal\MalaysiaStatutory\Enums\TaxCategory;
use Afiqiqmal\MalaysiaStatutory\Exceptions\RatesUnavailableException;
use Afiqiqmal\MalaysiaStatutory\MalaysiaStatutory;
use Afiqiqmal\MalaysiaStatutory\PcbInputs;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * PCB against LHDN's specification for 2026: its worked example from January to April, its zakat tables (page 19), and figures
 * worked out by hand from its tables where it prints no example.
 */
final class PcbTest extends TestCase
{
    private static function pcb(int $month, mixed ...$inputs): Contribution
    {
        return MalaysiaStatutory::on(sprintf('2026-%02d-28', $month))->pcb(new PcbInputs(...$inputs));
    }

    /**
     * A December pay whose PCB before zakat is exactly $monthly, with $additional of PCB on a bonus.
     */
    private static function december(int $monthly, int $zakat = 0, int $additional = 0): Contribution
    {
        return self::pcb(12, paidBefore: 10900000, pcbBefore: 940000 - $monthly, zakat: $zakat, additional: $additional * 4);
    }

    #[DataProvider('official')]
    public function test_the_official_worked_example(int $month, array $inputs, array $working, int $pcb): void
    {
        $result = self::pcb($month, ...['category' => TaxCategory::SpouseWorking, 'children' => 3, 'normal' => 550000, 'epfNormal' => 60500, ...$inputs]);

        self::assertSame($working, array_intersect_key($result->working, $working));
        self::assertSame($pcb, $result->employee);
    }

    public static function official(): array
    {
        return [
            'January' => [1, [], ['k2' => 30863, 'p' => 4700007], 11000],
            'February' => [2, ['paidBefore' => 550000, 'epfBefore' => 60500, 'pcbBefore' => 11000], ['k2' => 27900, 'p' => 4700000], 11000],
            'March, with a deduction claimed' => [3, ['paidBefore' => 1100000, 'epfBefore' => 121000, 'pcbBefore' => 22000, 'reliefs' => 30000], ['k2' => 24277, 'p' => 4670007], 10820],
            'April, with a bonus' => [
                4,
                ['paidBefore' => 1650000, 'epfBefore' => 181500, 'pcbBefore' => 32820, 'reliefsBefore' => 30000, 'reliefs' => 30000, 'additional' => 825000, 'epfAdditional' => 90800],
                ['k2' => 19750, 'p' => 4640000, 'month_before_zakat' => 10620, 'additional_k2' => 8400, 'additional_p' => 5465000, 'year_without_additional' => 128400, 'additional' => 72750, 'additional_tax' => 201150],
                83370,
            ],
        ];
    }

    #[DataProvider('zakat')]
    public function test_zakat(int $monthly, int $zakat, int $additional, int $pcb): void
    {
        self::assertSame($pcb, self::december($monthly, $zakat, $additional)->employee);
    }

    public static function zakat(): array
    {
        return [
            'below RM 10.00 before zakat' => [800, 500, 0, 0],
            'zakat above the PCB' => [1500, 2000, 0, 0],
            'below RM 10.00 after zakat is still deducted' => [1500, 800, 0, 700],
            'zakat below the PCB' => [12000, 10000, 0, 2000],
            'zakat above, with a bonus' => [1500, 2000, 3255, 2755],
            'zakat below, with a bonus' => [1500, 800, 12730, 13430],
            'RM 120.00 with zakat of RM 100.00 and a bonus' => [12000, 10000, 39225, 41225],
            'PCB on the bonus below RM 10.00' => [1500, 0, 900, 1500],
            'PCB on the bonus of RM 10.00' => [1500, 0, 1000, 2500],
        ];
    }

    public function test_the_minimum_and_rounding_up_to_five_sen(): void
    {
        foreach ([999 => 0, 1000 => 1000, 28702 => 28705, 15206 => 15210, 15205 => 15205, -5000 => 0] as $monthly => $pcb) {
            self::assertSame($pcb, self::december($monthly)->employee);
        }

        self::assertSame(15000, self::december(-5000, additional: 20000)->employee);
    }

    #[DataProvider('brackets')]
    public function test_brackets(int $income, int $tax): void
    {
        self::assertSame($tax, self::pcb(12, paidBefore: $income + 900000)->working['tax']);
    }

    public static function brackets(): array
    {
        return [[500000, 0], [2000000, 0], [3500000, 20000], [3500100, 60006], [5000000, 150000], [5000050, 150005], [200000000, 52840000], [200010000, 52843000]];
    }

    #[DataProvider('reliefs')]
    public function test_reliefs(array $inputs, int $income): void
    {
        self::assertSame($income, self::pcb(12, ...['paidBefore' => 10000000, ...$inputs])->working['p']);
    }

    public static function reliefs(): array
    {
        return [
            'single has no child relief' => [['children' => 2], 9100000],
            'spouse not working' => [['category' => TaxCategory::SpouseNotWorking, 'children' => 2], 8300000],
            'spouse working' => [['category' => TaxCategory::SpouseWorking, 'children' => 2], 8700000],
            'joint assessment' => [['category' => TaxCategory::SpouseWorking, 'children' => 2, 'jointAssessment' => true], 8300000],
            'disabled person and spouse' => [['category' => TaxCategory::SpouseNotWorking, 'disabled' => true, 'spouseDisabled' => true], 7400000],
        ];
    }

    public function test_epf_counts_up_to_the_yearly_limit(): void
    {
        $working = self::pcb(2, paidBefore: 4000000, epfBefore: 440000, normal: 4000000, epfNormal: 440000, additional: 100000, epfAdditional: 11000)->working;

        self::assertSame([400000, 0, 0, 0], [$working['k'], $working['k1'], $working['k2'], $working['kt']]);
    }

    public function test_pay_that_is_not_repeated(): void
    {
        self::assertSame(1000000 + 2 * 722300 - 900000, self::pcb(10, normal: 1000000, notRepeated: 277700)->working['p']);
    }

    public function test_a_non_resident_pays_a_flat_rate_without_reliefs(): void
    {
        self::assertSame(90000, self::pcb(1, resident: false, normal: 250000, additional: 50000, zakat: 10000)->employee);
        self::assertSame(0, self::pcb(1, resident: false, normal: 3333)->employee);
        self::assertSame(1000, self::pcb(1, resident: false, normal: 3334)->employee);
    }

    #[DataProvider('formulas')]
    public function test_the_15_percent_formulas(PcbFormula $formula, TaxCategory $category, int $income, int $tax): void
    {
        $paid = $income + 900000 + ($category === TaxCategory::SpouseNotWorking ? 400000 : 0);

        self::assertSame($tax, self::pcb(12, formula: $formula, category: $category, paidBefore: $paid)->working['tax']);
    }

    public static function formulas(): array
    {
        return [
            [PcbFormula::ReturningExpert, TaxCategory::Single, 3500000, 485000],
            [PcbFormula::ReturningExpert, TaxCategory::SpouseNotWorking, 3500000, 445000],
            [PcbFormula::ReturningExpert, TaxCategory::SpouseNotWorking, 3500100, 525015],
            [PcbFormula::KnowledgeWorker, TaxCategory::SpouseWorking, 3500000, 485000],
            [PcbFormula::KnowledgeWorker, TaxCategory::SpouseWorking, 10000000, 1500000],
            [PcbFormula::CSuite, TaxCategory::SpouseNotWorking, 3500100, 525015],
        ];
    }

    public function test_a_rate_lhdn_does_not_print_is_not_guessed(): void
    {
        $this->expectException(RatesUnavailableException::class);
        self::pcb(12, formula: PcbFormula::CSuite, paidBefore: 4400000);
    }

    public function test_negative_amounts_are_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new PcbInputs(normal: -1);
    }
}
