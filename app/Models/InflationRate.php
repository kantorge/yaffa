<?php

namespace App\Models;

use App\Casts\DecimalCast;
use App\Http\Traits\ModelOwnedByUserTrait;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Recorded (historical) inflation of one calendar year, in the user's base currency.
 *
 * The rate is the annual average change compared to the previous year, so the rate of 2023
 * converts amounts of 2022 to the prices of 2023. Not related to the inflation assumption of
 * budgets and schedules, which projects future amounts.
 *
 * @property int $id
 * @property int $user_id
 * @property int $year
 * @property-read BigDecimal $rate
 * @property-write BigDecimal|string|int|float $rate
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read User $user
 * @method static \Database\Factories\InflationRateFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InflationRate newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InflationRate newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|InflationRate query()
 * @mixin \Eloquent
 */
#[Fillable('year', 'rate')]
class InflationRate extends Model
{
    use HasFactory;
    use ModelOwnedByUserTrait;

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'rate' => DecimalCast::class . ':2',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
