<?php

namespace App\Filament\Pages;

use App\Enums\Ability;
use App\Enums\PromoType;
use App\Models\PromoCode;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;

/** Deals & promos → Promo codes: what customers type at checkout for money off. */
class PromoCodes extends Page
{
    protected static ?string $title = 'Promo codes';

    protected static ?string $slug = 'promo-codes';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.promo-codes';

    /** The code being edited; null for a new one. */
    public ?int $editing = null;

    /** @var array<string, mixed> */
    public array $form = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->can(Ability::PromotionsManage->value) ?? false;
    }

    public function hydrate(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public function getHeader(): ?View
    {
        return view('filament.pages.menu-header', ['section' => 'deals', 'tab' => 'promos']);
    }

    public function mount(): void
    {
        $this->fresh();
    }

    public function updated(string $property): void
    {
        $this->resetValidation($property);
    }

    public function setType(string $type): void
    {
        if (PromoType::tryFrom($type)) {
            $this->form['type'] = $type;
            $this->resetValidation('form.value');
        }
    }

    public function edit(int $id): void
    {
        $p = PromoCode::query()->findOrFail($id);
        $this->resetValidation();
        $this->editing = $p->id;
        $this->form = [
            'code' => $p->code,
            'type' => $p->type->value,
            'value' => $p->type === PromoType::Percent ? rtrim(rtrim(number_format((float) $p->value, 2, '.', ''), '0'), '.') : number_format((float) $p->value, 2, '.', ''),
            'min_subtotal' => $p->min_subtotal !== null ? number_format((float) $p->min_subtotal, 2, '.', '') : '',
            'max_uses' => (string) ($p->max_uses ?? ''),
            'max_uses_per_customer' => (string) ($p->max_uses_per_customer ?? ''),
            'ends_on' => $p->ends_at?->setTimezone(config('ember.timezone'))->toDateString() ?? '',
            'first_order_only' => $p->first_order_only,
        ];
    }

    public function fresh(): void
    {
        $this->resetValidation();
        $this->editing = null;
        $this->form = ['code' => '', 'type' => PromoType::Percent->value, 'value' => '15', 'min_subtotal' => '', 'max_uses' => '', 'max_uses_per_customer' => '1', 'ends_on' => '', 'first_order_only' => false];
    }

    public function toggle(string $id): void
    {
        $p = PromoCode::query()->findOrFail((int) $id);
        $p->update(['is_active' => ! $p->is_active]);
        Notification::make()->title($p->code.($p->is_active ? ' is on' : ' is paused'))->success()->send();
    }

    public function save(): void
    {
        $this->form['code'] = strtoupper(trim((string) $this->form['code']));
        $percent = $this->form['type'] === PromoType::Percent->value;
        $free = $this->form['type'] === PromoType::FreeDelivery->value;

        $f = $this->validate([
            'form.code' => ['required', 'string', 'max:40', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('promo_codes', 'code')->ignore($this->editing)],
            'form.type' => ['required', Rule::enum(PromoType::class)],
            'form.value' => $free ? ['nullable'] : ['required', 'numeric', 'decimal:0,2', $percent ? 'between:1,100' : 'between:0.01,1000'],
            'form.min_subtotal' => ['nullable', 'numeric', 'decimal:0,2', 'between:0,10000'],
            'form.max_uses' => ['nullable', 'integer', 'between:1,1000000'],
            'form.max_uses_per_customer' => ['nullable', 'integer', 'between:1,1000'],
            'form.ends_on' => ['nullable', 'date_format:Y-m-d', $this->editing ? 'date' : 'after_or_equal:'.now(config('ember.timezone'))->toDateString()],
            'form.first_order_only' => ['boolean'],
        ], [
            'form.code.required' => 'Enter a code.',
            'form.code.regex' => 'Use letters, numbers, - and _ only.',
            'form.code.unique' => 'That code already exists.',
            'form.value.*' => $percent ? 'Use 1 to 100.' : 'Use 0.01 to 1,000.',
            'form.min_subtotal.*' => 'Use 0 to 10,000, or leave it empty.',
            'form.max_uses.*' => 'Use a whole number, or leave it empty.',
            'form.max_uses_per_customer.*' => 'Use 1 to 1,000, or leave it empty for no limit.',
            'form.ends_on.*' => 'Choose today or a later date.',
        ])['form'];

        $data = [
            'code' => $f['code'],
            'type' => $f['type'],
            'value' => $free ? 0 : (float) $f['value'],
            'min_subtotal' => $f['min_subtotal'] === '' || $f['min_subtotal'] === null ? null : (float) $f['min_subtotal'],
            'max_uses' => $f['max_uses'] === '' || $f['max_uses'] === null ? null : (int) $f['max_uses'],
            // Empty: the same customer can use it on every order.
            'max_uses_per_customer' => ($f['max_uses_per_customer'] ?? '') === '' ? null : (int) $f['max_uses_per_customer'],
            // Works until the end of that day, restaurant time.
            'ends_at' => $f['ends_on'] ? CarbonImmutable::parse($f['ends_on'], config('ember.timezone'))->endOfDay()->utc() : null,
            'first_order_only' => (bool) $f['first_order_only'],
        ];

        $promo = $this->editing
            ? tap(PromoCode::query()->findOrFail($this->editing))->update($data)
            : PromoCode::query()->create([...$data, 'is_active' => true]);

        Notification::make()->title($this->editing ? "{$promo->code} saved" : "{$promo->code} created. Customers can use it now.")->success()->send();
        $this->fresh();
    }

    public function delete(): void
    {
        $promo = PromoCode::query()->withCount('orders')->findOrFail($this->editing);

        if ($promo->orders_count > 0) {
            Notification::make()->title('Orders used this code, so it stays. Pause it instead.')->danger()->send();

            return;
        }

        $promo->delete();
        Notification::make()->title("{$promo->code} deleted")->success()->send();
        $this->fresh();
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $tz = config('ember.timezone');
        $type = PromoType::tryFrom($this->form['type'] ?? '') ?? PromoType::Percent;
        $value = is_numeric($this->form['value'] ?? null) ? (float) $this->form['value'] : 0;
        $min = is_numeric($this->form['min_subtotal'] ?? null) ? (float) $this->form['min_subtotal'] : null;
        $code = strtoupper(trim((string) ($this->form['code'] ?? ''))) ?: 'YOURCODE';

        return [
            'codes' => PromoCode::query()->withUses()->latest('id')->get()->map(function (PromoCode $p) use ($tz) {
                $used = $p->uses();
                $status = match (true) {
                    $p->max_uses !== null && $used >= $p->max_uses => ['Used up', 'warn'],
                    $p->ends_at && $p->ends_at->isPast() => ['Expired', 'off'],
                    ! $p->is_active => ['Paused', 'off'],
                    $p->starts_at && $p->starts_at->isFuture() => ['Starts '.$p->starts_at->setTimezone($tz)->format('M j'), 'warn'],
                    default => ['Active', 'good'],
                };

                return [
                    'id' => $p->id,
                    'code' => $p->code,
                    'on' => $p->is_active,
                    'status' => $status,
                    'summary' => collect([
                        $p->summary(),
                        $p->min_subtotal !== null ? 'min '.Money::format((float) $p->min_subtotal, (float) $p->min_subtotal == floor((float) $p->min_subtotal) ? 0 : 2) : null,
                        $p->first_order_only ? 'first order only' : null,
                        $p->first_order_only ? null : self::perCustomer($p->max_uses_per_customer),
                    ])->filter()->join(' · '),
                    'usage' => ($p->max_uses ? "{$used} / {$p->max_uses}" : $used).' used · '.($p->ends_at ? 'Ends '.$p->ends_at->setTimezone($tz)->format('M j') : 'No end date'),
                ];
            }),
            'preview' => $code.' · '.match ($type) {
                PromoType::Percent => rtrim(rtrim(number_format($value, 2), '0'), '.').'% off your order',
                PromoType::Fixed => Money::format($value).' off your order',
                PromoType::FreeDelivery => 'free delivery',
            }.($min ? ' over '.Money::format($min) : '').(($this->form['first_order_only'] ?? false) ? ', on their first order' : (($per = self::perCustomer(($this->form['max_uses_per_customer'] ?? '') === '' ? null : (int) $this->form['max_uses_per_customer'])) ? ", {$per}" : '')),
            'deletable' => $this->editing && ! PromoCode::query()->whereKey($this->editing)->whereHas('orders')->exists(),
        ];
    }

    /** "once per customer", "up to 3 times per customer", or null for no limit. */
    private static function perCustomer(?int $limit): ?string
    {
        return match (true) {
            $limit === null || $limit < 1 => null,
            $limit === 1 => 'once per customer',
            default => "up to {$limit} times per customer",
        };
    }
}
