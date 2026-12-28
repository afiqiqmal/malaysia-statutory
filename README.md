# Malaysia Statutory

Malaysian payroll contributions in PHP: EPF (KWSP), SOCSO (PERKESO), EIS (SIP), the HRD Corp levy and PCB/MTD, read from the official rate tables.

```php
use Afiqiqmal\MalaysiaStatutory\MalaysiaStatutory;
use Afiqiqmal\MalaysiaStatutory\PcbInputs;

$statutory = MalaysiaStatutory::on('2026-01-31');

$epf = $statutory->epf(550000);     // wages of RM 5,500.00
$epf->employee;                     // 60500 = RM 605.00
$epf->employer;                     // 66000 = RM 660.00

$statutory->socso(550000);
$statutory->eis(550000);
$statutory->hrdf(550000);

$pcb = $statutory->pcb(new PcbInputs(normal: 550000, epfNormal: $epf->employee));
$pcb->employee;                     // what to deduct
```

**All money is whole sen**, in and out: RM 4,500.00 is `450000`. There is no floating point anywhere.

## Installation

```bash
composer require afiqiqmal/malaysia-statutory
```

Requires PHP 8.2+. No other dependencies.

## The date picks the rates

`on()` takes a date object or `Y-m-d`. For EPF, SOCSO, EIS and the levy, use the last day of the wage month. For PCB, use the day the pay is paid.

| Scheme | Rates from | Source |
|---|---|---|
| EPF | 1 Oct 2025 | KWSP, Third Schedule |
| SOCSO | 1 Oct 2024 | PERKESO, Act 4 contribution table |
| EIS | 1 Oct 2024 | PERKESO, Act 800 contribution table |
| HRD levy | 1 Jan 2026 (this package's choice: the source states no date) | HRD Corp, Levy Calculation Guideline |
| PCB | 1 Jan 2026 | LHDN, MTD computerised calculation 2026 |

- An earlier date throws `RatesUnavailableException`.
- **A later date uses the latest rates this package has**, even if the government has since changed them. Keep the package updated and check `$contribution->ratesFrom`.

Each table's address, checksum and the date it was read are in `data/{scheme}/{date}/manifest.json`.

## Options

```php
use Afiqiqmal\MalaysiaStatutory\Enums\{Citizenship, EpfPart, HrdfClass, SocsoCategory};

// EPF by citizenship and age on the last day of the month
$statutory->epf(550000, EpfPart::for(Citizenship::Foreigner, age: 35));

// RM 4,500 of pay and a RM 1,000 bonus: the employer rate stays at 13%
$statutory->epf(550000, bonus: 100000);

// The employee pays 2% more than required (basis points)
$statutory->epf(550000, extraEmployee: 200);

// SOCSO second category, and the employee's share for injuries outside work (SKBBK, LINDUNG 24 JAM).
// The share is 0 for months before June 2026, when the scheme began
$statutory->socso(550000, SocsoCategory::Second, coveredOutsideWork: true);

$statutory->hrdf(550000, HrdfClass::Optional);
```

### PCB

PCB depends on the year so far, so pass what was paid and deducted in the earlier months:

```php
use Afiqiqmal\MalaysiaStatutory\Enums\TaxCategory;

// April of LHDN's own worked example: RM 5,500 and a bonus of RM 8,250
$pcb = MalaysiaStatutory::on('2026-04-30')->pcb(new PcbInputs(
    normal: 550000,
    epfNormal: 60500,
    additional: 825000,
    epfAdditional: 90800,
    category: TaxCategory::SpouseWorking,
    children: 3,
    paidBefore: 1650000,
    epfBefore: 181500,
    pcbBefore: 32820,
    reliefsBefore: 30000,
    reliefs: 30000,
));

$pcb->employee; // 83370 = RM 833.70
$pcb->working;  // every figure of the formula, by LHDN's letters
```

Also supported: non-residents (`resident: false`), zakat, disabled employees and spouses, and the Returning Expert, Knowledge Worker and C-suite formulas (`PcbFormula`).

## What you decide

The package does the arithmetic. You decide:

- which pay items count as wages for each scheme
- whether the employee is covered at all: EIS, for one, leaves out anyone under 18 or from 60
- the SOCSO category, the PCB category and how many children count

This is not tax or legal advice. Check the results against the official calculators before you pay anyone from them.

## Testing

```bash
composer test
```

## License

MIT
