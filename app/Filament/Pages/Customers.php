<?php

namespace App\Filament\Pages;

use App\Customers\CustomerException;
use App\Customers\EraseCustomer;
use App\Enums\Ability;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\PointsEntry;
use App\Models\User;
use App\Support\Money;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Livewire\WithPagination;

/** Customer accounts: allergies, notes, points, blocking and privacy requests. */
class Customers extends Page
{
    use WithPagination;

    public const REASONS = [
        'goodwill' => 'Goodwill (problem with an order)',
        'missing' => 'Points missing from an order',
        'birthday' => 'Birthday or special occasion',
        'correction' => 'Correction',
    ];

    public const FILTERS = [
        'all' => 'All',
        'regular' => 'Regulars',
        'fresh' => 'New this month',
        'allergy' => 'Allergy notes',
        'blocked' => 'Blocked',
        'deletion' => 'Deletion requests',
    ];

    private const REGULAR_ORDERS = 10;

    private const VIP_ORDERS = 20;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUser;

    protected static ?int $navigationSort = 3;

    protected ?string $subheading = 'Accounts, points, allergies and privacy requests';

    protected string $view = 'filament.pages.customers';

    public string $search = '';

    public string $filter = 'all';

    public ?int $selected = null;

    /** Which question is open: block, delete or none. */
    public string $asking = '';

    public ?string $allergy = null;

    public ?string $note = null;

    public ?string $points = null;

    public string $reason = 'goodwill';

    public static function canAccess(): bool
    {
        return auth()->user()?->can(Ability::CustomersManage->value) ?? false;
    }

    /** canAccess only runs when the page opens; this covers every click after that. */
    public function hydrate(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function pickFilter(string $filter): void
    {
        $this->filter = array_key_exists($filter, self::FILTERS) ? $filter : 'all';
        $this->resetPage();
    }

    public function open(int $id): void
    {
        $customer = $this->customers()->findOrFail($id);

        $this->resetValidation();
        $this->fill([
            'selected' => $customer->id, 'asking' => '', 'points' => null, 'reason' => 'goodwill',
            'allergy' => $customer->allergy_note, 'note' => $customer->staff_note,
        ]);
    }

    public function close(): void
    {
        $this->reset('selected', 'asking', 'allergy', 'note', 'points', 'reason');
    }

    public function ask(string $what): void
    {
        $this->asking = in_array($what, ['block', 'delete'], true) ? $what : '';
    }

    public function saveNotes(): void
    {
        $this->validate(['allergy' => ['nullable', 'string', 'max:200'], 'note' => ['nullable', 'string', 'max:2000']]);

        $this->customer()->forceFill([
            'allergy_note' => trim((string) $this->allergy) ?: null,
            'staff_note' => trim((string) $this->note) ?: null,
        ])->save();

        $this->done('Notes saved');
    }

    public function updatePoints(): void
    {
        $this->validate([
            'points' => ['required', 'integer', 'not_in:0', 'between:-10000,10000'],
            'reason' => ['required', 'in:'.implode(',', array_keys(self::REASONS))],
        ], ['points.*' => 'Enter points, like 50 or -50.']);

        $customer = $this->customer();
        $first = $this->firstName($customer);
        $amount = (int) $this->points;

        $balance = DB::transaction(function () use ($customer, $amount) {
            User::query()->whereKey($customer->id)->lockForUpdate()->first();
            $balance = $customer->pointsBalance();

            if ($balance + $amount >= 0) {
                $customer->pointsEntries()->create(['points' => $amount, 'reason' => self::REASONS[$this->reason], 'added_by' => auth()->id()]);
            }

            return $balance;
        });

        if ($balance + $amount < 0) {
            $this->addError('points', "{$first} only has {$balance} points.");

            return;
        }

        $this->reset('points', 'reason');
        $this->done(($amount > 0 ? 'Added ' : 'Removed ').abs($amount).' points '.($amount > 0 ? 'to ' : 'from ').$first);
    }

    public function block(): void
    {
        $customer = $this->customer();
        $customer->forceFill(['blocked_at' => now()])->save();
        $this->asking = '';
        $this->done($this->firstName($customer).' is blocked. They can’t place orders or book tables.');
    }

    public function unblock(): void
    {
        $customer = $this->customer();
        $customer->forceFill(['blocked_at' => null])->save();
        $this->done($this->firstName($customer).' can order again');
    }

    /** For requests that come in by email or phone. */
    public function toggleDeletionRequest(): void
    {
        $customer = $this->customer();
        $customer->forceFill(['deletion_requested_at' => $customer->deletion_requested_at ? null : now()])->save();
        $this->done($customer->deletion_requested_at ? 'Deletion request noted' : 'Deletion request removed');
    }

    public function erase(EraseCustomer $erase): void
    {
        $customer = $this->customer();
        $this->asking = '';

        try {
            $erase->handle($customer);
        } catch (CustomerException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();

            return;
        }

        $this->close();
        $this->done("Personal details for {$customer->name} deleted. Order records stay, without their name, for tax.");
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $tz = config('ember.timezone');
        $rows = $this->filtered($this->withNumbers($this->customers()), $this->filter)
            ->when(trim($this->search) !== '', fn (Builder $query) => $this->matching($query, trim($this->search)))
            ->orderByRaw('last_order_at desc nulls last')
            ->orderByDesc('users.id')
            ->paginate(20);

        $rows->through(fn (User $c) => [
            'id' => $c->id,
            'name' => $c->name,
            'initials' => $this->initials($c->name),
            'orders' => (int) $c->order_count,
            'spent' => (float) $c->spent,
            'points' => (int) $c->points_balance,
            'last' => $this->day($c->last_order_at, $tz),
            'tags' => $this->tags($c, $tz),
        ]);

        return [
            'rows' => $rows,
            'filters' => collect(self::FILTERS)->map(fn (string $label, string $key) => $label.' · '.number_format($this->filtered($this->customers(), $key)->count())),
            'total' => $this->customers()->count(),
            'joined' => $this->filtered($this->customers(), 'fresh')->count(),
            'customer' => $this->details($tz),
        ];
    }

    /** @return array<string, mixed>|null */
    private function details(string $tz): ?array
    {
        $c = $this->selected ? $this->withNumbers($this->customers())->find($this->selected) : null;

        if (! $c) {
            return null;
        }

        $spent = (float) $c->spent;

        return [
            'name' => $c->name,
            'first' => $this->firstName($c),
            'initials' => $this->initials($c->name),
            'email' => $c->email,
            'phone' => $c->phone,
            'since' => 'Customer since '.$c->created_at?->setTimezone($tz)->format('F Y').' · last order '.lcfirst($this->day($c->last_order_at, $tz)),
            'tags' => $this->tags($c, $tz),
            'stats' => [
                'orders' => number_format($c->order_count),
                'spent' => Money::format($spent, 0),
                'average order' => Money::format($c->order_count ? $spent / $c->order_count : 0),
                'points' => number_format((int) $c->points_balance),
            ],
            'recent' => $c->orders()->where('status', '!=', OrderStatus::AwaitingPayment->value)->latest('placed_at')->limit(5)->get()
                ->map(fn (Order $o) => [
                    'number' => $o->number,
                    'when' => $this->day($o->placed_at, $tz),
                    'total' => Money::format((float) $o->total),
                    'status' => $o->status->label(),
                ]),
            'addresses' => $c->addresses()->orderByDesc('is_default')->get()->map(fn ($a) => ['label' => $a->label ?: 'Address', 'line' => $a->oneLine()]),
            'favourites' => $c->favouriteDishes()->pluck('name')->join(', '),
            'history' => $c->pointsEntries()->with('addedBy')->latest('id')->limit(8)->get()->map(fn (PointsEntry $e) => $this->day($e->created_at, $tz)
                .' · '.($e->points > 0 ? '+' : '−').abs($e->points).' points, '.lcfirst($e->reason)
                .($e->addedBy ? ' ('.$this->firstName($e->addedBy).')' : '')),
            'blocked' => $c->blocked_at !== null,
            'deletionBy' => $c->deletion_requested_at?->setTimezone($tz)->addDays(30)->format('M j'),
        ];
    }

    private function customer(): User
    {
        return $this->customers()->findOrFail($this->selected);
    }

    /**
     * @return Builder<User>
     */
    private function customers(): Builder
    {
        return User::query()->customers();
    }

    /** @param Builder<User> $query */
    private function withNumbers(Builder $query): Builder
    {
        $real = fn (Builder $orders) => $this->realOrders($orders);

        return $query
            ->withCount(['orders as order_count' => $real])
            ->withSum(['orders as spent' => $real], 'total')
            ->withMax(['orders as last_order_at' => $real], 'placed_at')
            ->withSum('pointsEntries as points_balance', 'points');
    }

    private function realOrders(Builder $orders): Builder
    {
        return $orders->whereNotIn('status', [OrderStatus::Cancelled->value, OrderStatus::AwaitingPayment->value]);
    }

    /** @param Builder<User> $query */
    private function filtered(Builder $query, string $filter): Builder
    {
        return match ($filter) {
            'regular' => $query->whereHas('orders', fn (Builder $orders) => $this->realOrders($orders), '>=', self::REGULAR_ORDERS),
            'fresh' => $query->where('users.created_at', '>=', now(config('ember.timezone'))->startOfMonth()->utc()),
            'allergy' => $query->whereNotNull('allergy_note'),
            'blocked' => $query->whereNotNull('blocked_at'),
            'deletion' => $query->whereNotNull('deletion_requested_at'),
            default => $query,
        };
    }

    /** @param Builder<User> $query */
    private function matching(Builder $query, string $search): Builder
    {
        $like = '%'.addcslashes($search, '%_\\').'%';
        $digits = preg_replace('/\D/', '', $search);

        return $query->where(fn (Builder $any) => $any
            ->where('name', 'ilike', $like)
            ->orWhere('email', 'ilike', $like)
            // "5550102030" finds "(555) 010-2030".
            ->when(strlen($digits) >= 3, fn (Builder $phone) => $phone->orWhereRaw("regexp_replace(phone, '[^0-9]', '', 'g') like ?", ["%{$digits}%"])));
    }

    /** @return array<int, string> */
    private function tags(User $c, string $tz): array
    {
        return array_keys(array_filter([
            'VIP' => $c->order_count >= self::VIP_ORDERS,
            'New' => $c->created_at?->gte(now($tz)->startOfMonth()),
            'Allergy' => $c->allergy_note !== null,
            'Blocked' => $c->blocked_at !== null,
            'Deletion request' => $c->deletion_requested_at !== null,
        ]));
    }

    private function day(mixed $moment, string $tz): string
    {
        if (! $moment) {
            return 'Never';
        }

        $at = now()->parse($moment)->setTimezone($tz);

        return match (true) {
            $at->isSameDay(now($tz)) => 'Today',
            $at->isSameDay(now($tz)->subDay()) => 'Yesterday',
            $at->isSameYear(now($tz)) => $at->format('M j'),
            default => $at->format('M j, Y'),
        };
    }

    private function firstName(User $user): string
    {
        return str($user->name)->before(' ')->value();
    }

    private function initials(string $name): string
    {
        return str($name)->squish()->explode(' ')->take(2)->map(fn (string $w) => mb_strtoupper(mb_substr($w, 0, 1)))->join('');
    }

    private function done(string $message): void
    {
        Notification::make()->title($message)->success()->send();
    }
}
