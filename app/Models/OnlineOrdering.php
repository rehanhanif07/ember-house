<?php

namespace App\Models;

use App\Enums\OnlineStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Whether the site takes orders right now. There is only ever one row.
 *
 * @property OnlineStatus $status
 * @property int $extra_minutes
 */
#[Fillable(['status', 'extra_minutes'])]
class OnlineOrdering extends Model
{
    public const EXTRA_CHOICES = [0, 10, 15, 20];

    public const BUSY_MINUTES = 15;

    protected $table = 'online_ordering';

    protected $attributes = ['status' => 'open', 'extra_minutes' => 0];

    protected function casts(): array
    {
        return ['status' => OnlineStatus::class, 'extra_minutes' => 'integer'];
    }

    public static function current(): self
    {
        return self::query()->oldest('id')->first() ?? new self;
    }

    public function isPaused(): bool
    {
        return $this->status === OnlineStatus::Paused;
    }

    /** Busy adds at least 15 minutes, Open goes back to normal, Paused keeps what was set. */
    public function switchTo(OnlineStatus $status): void
    {
        $this->extra_minutes = match ($status) {
            OnlineStatus::Open => 0,
            OnlineStatus::Busy => max(self::BUSY_MINUTES, $this->extra_minutes),
            OnlineStatus::Paused => $this->extra_minutes,
        };
        $this->status = $status;
        $this->save();
    }

    public function setExtraMinutes(int $minutes): void
    {
        $this->extra_minutes = $minutes;

        // "Busy" with normal times would contradict itself.
        if ($minutes === 0 && $this->status === OnlineStatus::Busy) {
            $this->status = OnlineStatus::Open;
        }

        $this->save();
    }

    /** "25–35 min" with 15 extra minutes becomes "40–50 min". */
    public function quoted(string $eta): string
    {
        return $this->extra_minutes === 0
            ? $eta
            : (string) preg_replace_callback('/\d+/', fn (array $m) => (string) ((int) $m[0] + $this->extra_minutes), $eta);
    }
}
