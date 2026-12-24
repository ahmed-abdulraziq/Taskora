<?php

namespace App\Domain\Erp\Models;

use App\Domain\Companies\Support\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/**
 * Somewhere people clock in: a point on the map and how far around it
 * still counts, in metres.
 *
 * @property int $id
 * @property int $company_id
 * @property string $name
 * @property float $latitude
 * @property float $longitude
 * @property int $radius
 */
class WorkPlace extends Model
{
    use BelongsToCompany;

    protected $table = 'erp_work_places';

    protected $fillable = ['company_id', 'name', 'latitude', 'longitude', 'radius'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'latitude' => 'float',
            'longitude' => 'float',
            'radius' => 'integer',
        ];
    }

    /**
     * Metres from here to a point, along the ground.
     */
    public function distanceTo(float $latitude, float $longitude): float
    {
        $lat = deg2rad($latitude - $this->latitude);
        $lng = deg2rad($longitude - $this->longitude);
        $a = sin($lat / 2) ** 2 + cos(deg2rad($this->latitude)) * cos(deg2rad($latitude)) * sin($lng / 2) ** 2;

        return 6371000 * 2 * asin(min(1, sqrt($a)));
    }
}
