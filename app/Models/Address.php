<?php

namespace App\Models;

use Database\Factories\AddressFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A customer's saved delivery address.
 *
 * @property int $id
 * @property int $user_id
 * @property string|null $label
 * @property string $line1
 * @property string|null $line2
 * @property string $city
 * @property string $postcode
 * @property string|null $instructions
 * @property bool $is_default
 * @property string|null $latitude found on the map at checkout
 * @property string|null $longitude
 */
#[Fillable(['label', 'line1', 'line2', 'city', 'postcode', 'instructions', 'is_default'])]
class Address extends Model
{
    /** @use HasFactory<AddressFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['is_default' => 'boolean'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function oneLine(): string
    {
        return collect([$this->line1, $this->line2, $this->city, $this->postcode])->filter()->join(', ');
    }

    /** @return array{line1: string, line2: string|null, city: string, postcode: string} */
    public function snapshot(): array
    {
        return ['line1' => $this->line1, 'line2' => $this->line2, 'city' => $this->city, 'postcode' => $this->postcode];
    }
}
