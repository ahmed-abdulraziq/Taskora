<?php

namespace App\Domain\Erp\Support;

use App\Domain\Erp\Enums\PayrollStatus;
use App\Domain\Erp\Enums\PayslipLineKind as Kind;
use App\Domain\Erp\Models\EmployeeFile;
use App\Domain\Erp\Models\ErpSettings;
use App\Domain\Erp\Models\Payroll;
use App\Domain\Erp\Models\Payslip;
use App\Domain\Erp\Models\PayslipLine;
use Illuminate\Support\Collection;

/**
 * The wages file Saudi banks take for the Wages Protection System, as the
 * ministry's "Wages File Technical Specification" on hrsd.gov.sa lays it
 * out: text split by tabs, the header's tags and values, then a line of
 * tags and one for each person, amounts with a comma, and a dash to end.
 *
 * What only the bank fills in stays empty. Banks may ask for a change of
 * their own, so a company tries the first file with its bank.
 */
class WagesFile
{
    /**
     * The first four letters of each bank's SWIFT code, by the two digits
     * its accounts have in an IBAN.
     */
    public const BANKS = [
        '05' => 'INMA', '10' => 'NCBK', '15' => 'ALBI', '20' => 'RIBL', '30' => 'ARNB', '40' => 'NCBK', '45' => 'SABB', '50' => 'SABB',
        '55' => 'BSFR', '60' => 'BJAZ', '65' => 'SIBC', '80' => 'RJHI', '90' => 'GULF', '95' => 'EBIL',
    ];

    private const HEADER = ['DEST-ID', 'ESTB-ID', 'BANK-ACC', '32A-CCY', '32A-VAL', '32A-AMT', 'D-DATE', 'FILE-REF', 'FILE-REJCDE', 'MOL-ESTBID'];

    private const DETAIL = [
        '32B-AMT', '59-ACC', '59-NAME', '57-BANK', '70-DET', 'RET-CODE', 'MOL-BAS', 'MOL-HAL', 'MOL-OEA', 'MOL-DED', 'MOL-ID', 'TRN-REF',
        'TRN-STATUS', 'TRN-DATE',
    ];

    public function __construct(private Erp $erp) {}

    /**
     * Whether the month has one, and who it would leave out and why.
     *
     * @return array{ready: bool, people: int, left_out: list<array{name: string, why: list<string>}>, unknown_bank: list<string>}|null
     */
    public function check(Payroll $payroll): ?array
    {
        $settings = $this->erp->settings();

        if ($settings->payroll_country !== 'SA' || $payroll->currency !== 'SAR' || $payroll->status === PayrollStatus::Draft) {
            return null;
        }

        $rows = $this->people($payroll);

        return [
            'ready' => $this->isReady($settings),
            'people' => $rows->where('why', [])->count(),
            'left_out' => array_values($rows->where('why', '!=', [])->map(fn (array $row) => ['name' => $row['slip']->person_name, 'why' => $row['why']])->all()),
            // Their bank isn't one we know the letters of, so that column is empty.
            'unknown_bank' => array_values($rows->where('why', [])->filter(fn (array $row) => $row['bank'] === null)->map(fn (array $row) => $row['slip']->person_name)->all()),
        ];
    }

    public function isReady(ErpSettings $settings): bool
    {
        return array_filter($settings->wages_file ?? []) !== [];
    }

    /**
     * @param  string  $day  Y-m-d, when the bank should pay
     */
    public function content(Payroll $payroll, string $day): string
    {
        /** @var array{bank: string, account: string, establishment: string, labor_id: string} $company */
        $company = $this->erp->settings()->wages_file;
        $rows = $this->people($payroll)->where('why', []);
        $lines = [
            self::tags(self::HEADER),
            self::row([
                $company['bank'], $company['establishment'], $company['account'], $payroll->currency, str_replace('-', '', $day),
                self::amount(Money::sum($rows->map(fn (array $row) => $row['slip']->net))), '',
                // A bank turns down one it has seen, so it says when it was made.
                'T'.now()->format('ymdHis'), '', $company['labor_id'],
            ]),
            self::tags(self::DETAIL),
        ];

        foreach ($rows as ['slip' => $slip, 'file' => $file, 'bank' => $bank]) {
            $sum = fn (Kind ...$kinds) => self::amount(Money::sum($slip->lines->filter(fn (PayslipLine $line) => in_array($line->kind, $kinds, true))->pluck('amount')));
            $lines[] = self::row([
                self::amount($slip->net), $file->iban, $slip->person_name, $bank === $company['bank'] ? '' : (string) $bank, '', '',
                $sum(Kind::Basic), $sum(Kind::Housing), $sum(Kind::Transport, Kind::Other, Kind::Overtime, Kind::Addition), self::amount($slip->deductions),
                $file->id_number, '', '', '',
            ]);
        }

        return implode("\r\n", [...$lines, '-', '']);
    }

    /**
     * @return Collection<int, array{slip: Payslip, file: EmployeeFile|null, bank: string|null, why: list<string>}>
     */
    private function people(Payroll $payroll): Collection
    {
        $slips = $payroll->payslips()->with('lines')->get();
        $files = EmployeeFile::query()->whereIn('user_id', $slips->pluck('user_id')->filter())->get()->keyBy('user_id');

        return $slips->toBase()->map(function (Payslip $slip) use ($files) {
            $file = $files->get($slip->user_id);

            return [
                'slip' => $slip,
                'file' => $file,
                'bank' => self::BANKS[substr((string) $file?->iban, 4, 2)] ?? null,
                'why' => self::missing($slip, $file),
            ];
        });
    }

    /**
     * What keeps someone out of the file.
     *
     * @return list<string>
     */
    private static function missing(Payslip $slip, ?EmployeeFile $file): array
    {
        $name = $slip->person_name;

        return array_keys(array_filter([
            'nothing' => Money::compare($slip->net, 0) <= 0,
            // A Saudi's ID or a residence permit.
            'id' => preg_match('/^[12]\d{9}$/', (string) $file?->id_number) !== 1,
            'iban' => preg_match('/^SA\d{4}[0-9A-Z]{18}$/', (string) $file?->iban) !== 1,
            // One field can't mix the two.
            'name' => preg_match('/\p{Arabic}/u', $name) === 1 && preg_match('/[A-Za-z]/', $name) === 1,
        ]));
    }

    /**
     * @param  list<string>  $names
     */
    private static function tags(array $names): string
    {
        return implode("\t", array_map(fn (string $name) => '['.$name.']', $names));
    }

    /**
     * @param  list<string|null>  $values
     */
    private static function row(array $values): string
    {
        return implode("\t", array_map(fn (?string $value) => trim((string) preg_replace('/\s+/u', ' ', (string) $value)), $values));
    }

    private static function amount(string $amount): string
    {
        return str_replace('.', ',', Money::round($amount));
    }
}
