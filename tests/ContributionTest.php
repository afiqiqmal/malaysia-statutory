<?php

declare(strict_types=1);

namespace Afiqiqmal\MalaysiaStatutory\Tests;

use Afiqiqmal\MalaysiaStatutory\Contribution;
use Afiqiqmal\MalaysiaStatutory\Enums\Citizenship;
use Afiqiqmal\MalaysiaStatutory\Enums\EpfPart;
use Afiqiqmal\MalaysiaStatutory\Enums\HrdfClass;
use Afiqiqmal\MalaysiaStatutory\Enums\SocsoCategory;
use Afiqiqmal\MalaysiaStatutory\Exceptions\RatesUnavailableException;
use Afiqiqmal\MalaysiaStatutory\MalaysiaStatutory;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * EPF, SOCSO, EIS and the HRD levy against figures read from the official documents.
 */
final class ContributionTest extends TestCase
{
    /**
     * @param array{0: int, 1: int} $shares the employee's and the employer's
     */
    private static function assertShares(array $shares, Contribution $contribution): void
    {
        self::assertSame($shares, [$contribution->employee, $contribution->employer]);
    }

    private static function december(): MalaysiaStatutory
    {
        return MalaysiaStatutory::on('2026-12-31');
    }

    #[DataProvider('epf')]
    public function test_epf(EpfPart $part, int $wages, int $bonus, int $employee, int $employer): void
    {
        self::assertShares([$employee, $employer], self::december()->epf($wages, $part, $bonus));
    }

    public static function epf(): array
    {
        return [
            'nothing on the first ten ringgit' => [EpfPart::A, 1000, 0, 0, 0],
            'one sen above ten ringgit' => [EpfPart::A, 1001, 0, 300, 300],
            'the last band at 13%' => [EpfPart::A, 500000, 0, 55000, 65000],
            'the first band at 12%' => [EpfPart::A, 500001, 0, 56100, 61200],
            'the last band' => [EpfPart::A, 2000000, 0, 220000, 240000],
            'one sen above the last band' => [EpfPart::A, 2000001, 0, 220100, 240100],
            'a permanent resident from 60' => [EpfPart::C, 500000, 0, 27500, 32500],
            'a citizen from 60 pays nothing' => [EpfPart::E, 500000, 0, 0, 20000],
            'a foreigner pays 2% of all wages' => [EpfPart::F, 300000, 0, 6000, 6000],
            'a foreigner, with sen' => [EpfPart::F, 300001, 0, 6100, 6100],
            'a bonus on RM 5,000.00 keeps 13%' => [EpfPart::A, 600000, 100000, 66000, 78000],
            'a bonus on RM 5,000.01 does not' => [EpfPart::A, 600000, 99999, 66000, 72000],
            'a bonus above the last band' => [EpfPart::A, 2400000, 2000000, 264000, 312000],
        ];
    }

    public function test_extra_epf_is_added(): void
    {
        self::assertShares([58500, 65300], self::december()->epf(450000, extraEmployee: 200, extraEmployer: 150));
    }

    #[DataProvider('parts')]
    public function test_epf_part(Citizenship $citizenship, int $age, bool $elected, EpfPart $part): void
    {
        self::assertSame($part, EpfPart::for($citizenship, $age, $elected));
    }

    public static function parts(): array
    {
        return [
            [Citizenship::Citizen, 59, false, EpfPart::A],
            [Citizenship::Citizen, 60, false, EpfPart::E],
            [Citizenship::PermanentResident, 59, false, EpfPart::A],
            [Citizenship::PermanentResident, 60, false, EpfPart::C],
            [Citizenship::Foreigner, 30, false, EpfPart::F],
            [Citizenship::Foreigner, 59, true, EpfPart::A],
            [Citizenship::Foreigner, 60, true, EpfPart::C],
        ];
    }

    public function test_nothing_is_deducted_for_injuries_outside_work_before_the_scheme_began(): void
    {
        self::assertShares([2975, 10415], MalaysiaStatutory::on('2026-05-31')->socso(600000, SocsoCategory::First, true));
        self::assertShares([7440, 10415], MalaysiaStatutory::on('2026-06-30')->socso(600000, SocsoCategory::First, true));
    }

    #[DataProvider('socso')]
    public function test_socso(SocsoCategory $category, bool $covered, int $wages, int $employee, int $employer): void
    {
        self::assertShares([$employee, $employer], self::december()->socso($wages, $category, $covered));
    }

    public static function socso(): array
    {
        return [
            'the first band ends at RM 30.00' => [SocsoCategory::First, false, 3000, 10, 40],
            'the second starts above it' => [SocsoCategory::First, false, 3001, 20, 70],
            'the ceiling' => [SocsoCategory::First, false, 600000, 2975, 10415],
            'far above the ceiling' => [SocsoCategory::First, false, 5000000, 2975, 10415],
            'the ceiling, covered outside work' => [SocsoCategory::First, true, 600000, 7440, 10415],
            'second category' => [SocsoCategory::Second, false, 600000, 0, 7440],
            'second category, covered outside work' => [SocsoCategory::Second, true, 600000, 4465, 7440],
        ];
    }

    #[DataProvider('eis')]
    public function test_eis(int $wages, int $share): void
    {
        self::assertShares([$share, $share], self::december()->eis($wages));
    }

    public static function eis(): array
    {
        return [[3000, 5], [3001, 10], [600000, 1190], [900000, 1190]];
    }

    #[DataProvider('hrdf')]
    public function test_hrdf(HrdfClass $class, int $wages, int $levy): void
    {
        self::assertShares([0, $levy], self::december()->hrdf($wages, $class));
    }

    public static function hrdf(): array
    {
        return [[HrdfClass::Mandatory, 450000, 4500], [HrdfClass::Optional, 450000, 2250], [HrdfClass::Mandatory, 450050, 4501], [HrdfClass::Mandatory, 450049, 4500]];
    }

    public function test_no_wages_no_contribution(): void
    {
        foreach (['epf', 'socso', 'eis', 'hrdf'] as $scheme) {
            self::assertShares([0, 0], self::december()->{$scheme}(0));
        }
    }

    public function test_the_result_says_where_its_rate_comes_from(): void
    {
        $epf = MalaysiaStatutory::on(new DateTimeImmutable('2026-01-31'))->epf(450000);

        self::assertSame('2025-10-01', $epf->ratesFrom);
        self::assertStringContainsString('Part A', (string) $epf->source);
        self::assertSame(108000, $epf->total());
    }

    public function test_a_date_before_the_first_table_is_refused(): void
    {
        self::assertSame(55000, MalaysiaStatutory::on('2025-10-01')->epf(500000)->employee);

        $this->expectException(RatesUnavailableException::class);
        MalaysiaStatutory::on('2025-09-30')->epf(500000);
    }

    #[DataProvider('invalid')]
    public function test_bad_input_is_refused(callable $call): void
    {
        $this->expectException(InvalidArgumentException::class);
        $call();
    }

    public static function invalid(): array
    {
        return [
            'a date that does not exist' => [fn () => MalaysiaStatutory::on('2026-02-30')],
            'another date format' => [fn () => MalaysiaStatutory::on('31/12/2026')],
            'negative wages' => [fn () => self::december()->eis(-1)],
            'a bonus above the wages' => [fn () => self::december()->epf(100, bonus: 101)],
        ];
    }

    /**
     * Each band starts where the one before ends, and the printed total is the sum of the shares.
     */
    public function test_the_tables_have_no_gaps(): void
    {
        foreach (glob(dirname(__DIR__) . '/data/*/*/{epf,socso,eis}_bands.csv', GLOB_BRACE) ?: [] as $path) {
            $file = fopen($path, 'r');
            $names = fgetcsv($file, null, ',', '"', '');
            $ends = [];

            while (($cells = fgetcsv($file, null, ',', '"', '')) !== false) {
                $row = array_combine($names, $cells);
                $group = $row['part'] ?? $row['category'] ?? '';
                self::assertSame($ends[$group] ?? 0, (int) $row['wage_over_sen'], "{$path}: {$row['source_ref']}");
                $ends[$group] = (int) $row['wage_up_to_sen'];

                $shares = array_filter($row, fn (string $name): bool => preg_match('/^(employer|employee)_/', $name) === 1, ARRAY_FILTER_USE_KEY);
                self::assertSame((int) $row['total_sen'], array_sum(array_map(intval(...), $shares)), "{$path}: {$row['source_ref']}");
            }

            fclose($file);
            self::assertNotEmpty($ends);
        }
    }
}
