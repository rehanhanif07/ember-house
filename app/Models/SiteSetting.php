<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Website wording and pictures set in the admin. Read them through the section's own
 * class (e.g. App\Site\HomeHero), which fills in the starting values.
 *
 * @property string $key
 * @property array<string, mixed> $data
 */
#[Fillable(['key', 'data'])]
class SiteSetting extends Model
{
    protected function casts(): array
    {
        return ['data' => 'array'];
    }
}
