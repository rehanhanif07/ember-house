<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Where App\Operations\Operations keeps its settings. Read them there, not here. One row at most.
 *
 * @property array<string, mixed> $data
 */
#[Fillable(['data'])]
class OperationsSettings extends Model
{
    protected function casts(): array
    {
        return ['data' => 'array'];
    }
}
