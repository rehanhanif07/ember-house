<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Support\Carbon;

/**
 * A message from the contact page. Deleted after 2 years, as the privacy policy says.
 *
 * @property int $id
 * @property int|null $user_id
 * @property string $topic
 * @property string $name
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $order_number
 * @property string $message
 * @property Carbon|null $event_date catering and events only
 * @property int|null $guests
 * @property Carbon|null $handled_at
 * @property Carbon $created_at
 */
#[Fillable(['user_id', 'topic', 'name', 'email', 'phone', 'order_number', 'message', 'event_date', 'guests'])]
class ContactMessage extends Model
{
    use Prunable;

    public const TOPICS = [
        'general' => 'General question',
        'feedback' => 'Feedback on an order',
        'events' => 'Catering and events',
        'lost' => 'Lost and found',
        'careers' => 'Jobs',
        'press' => 'Press',
    ];

    /** Reported from the not-found page. Not a topic people can pick. */
    public const BROKEN_LINK = 'broken-link';

    protected function casts(): array
    {
        return ['handled_at' => 'datetime', 'event_date' => 'date', 'guests' => 'integer'];
    }

    public function topicLabel(): string
    {
        return self::TOPICS[$this->topic] ?? 'Broken link';
    }

    /** @return Builder<self> */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subYears(2));
    }
}
