<?php

namespace App\Domain\Companies\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A public holiday of the company (T-118): one day or a few in a row.
 *
 * @property int $id
 * @property int $company_id
 * @property string $name
 * @property Carbon $starts_on
 * @property Carbon $ends_on
 * @property int|null $created_by
 */
class Holiday extends Model
{
    use BelongsToCompany;

    /** The longest holiday, in days. */
    public const MAX_DAYS = 14;

    protected $fillable = ['company_id', 'name', 'starts_on', 'ends_on', 'created_by'];

    /**
     * A company's holidays from $from to $to (Y-m-d, both included), day
     * by day. Read by company id, so it works outside a request too.
     *
     * @return array<string, string> Y-m-d => the holiday's name
     */
    public static function between(int $companyId, string $from, string $to): array
    {
        $days = [];
        // SQLite keeps a time on dates, so the end is the day after.
        $holidays = self::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('starts_on', '<', CarbonImmutable::parse($to)->addDay()->toDateString())
            ->where('ends_on', '>=', $from)
            ->orderBy('starts_on')
            ->get(['name', 'starts_on', 'ends_on']);

        foreach ($holidays as $holiday) {
            $last = $holiday->ends_on->toDateString();

            for ($day = CarbonImmutable::parse($holiday->starts_on->toDateString()); $day->toDateString() <= $last; $day = $day->addDay()) {
                $key = $day->toDateString();

                if ($key >= $from && $key <= $to) {
                    $days[$key] ??= $holiday->name;
                }
            }
        }

        return $days;
    }

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'starts_on' => 'date',
            'ends_on' => 'date',
            'created_by' => 'integer',
        ];
    }
}
