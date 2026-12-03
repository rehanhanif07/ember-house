<?php

namespace App\Filament\Pages;

use App\Enums\Ability;
use App\Enums\DishStatus;
use App\Enums\OrderStatus;
use App\Filament\Resources\Dishes\DishResource;
use App\Filament\Resources\Messages\MessageResource;
use App\Filament\Resources\PromoCodes\PromoCodeResource;
use App\Models\ContactMessage;
use App\Models\Dish;
use App\Models\OnlineOrdering;
use App\Models\Order;
use App\Models\OrderRefund;
use App\Models\PromoCode;
use App\Reports\SalesOverview;
use BackedEnum;
use Filament\Pages\Dashboard;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;

/** The admin's first page. Sales numbers need "Reports and revenue"; everyone sees what needs attention. */
class Overview extends Dashboard
{
    protected static ?string $title = 'Overview';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.pages.overview';

    #[Url]
    public int $days = 7;

    public function showDays(int $days): void
    {
        $this->days = $days;
    }

    public function getHeader(): ?View
    {
        return view('filament.pages.overview-header', ['canSeeReports' => $this->canSeeReports(), 'days' => $this->range()]);
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        return [
            'report' => $this->canSeeReports() ? (new SalesOverview($this->range()))->get() : null,
            'rangeLabel' => "last {$this->range()} days",
            'attention' => $this->attention(),
        ];
    }

    private function range(): int
    {
        return $this->days === 30 ? 30 : 7;
    }

    private function canSeeReports(): bool
    {
        return auth()->user()?->can(Ability::ReportsView->value) ?? false;
    }

    /**
     * Only things this person can do something about.
     *
     * @return array<int, array{text: string, action: string, url: string}>
     */
    private function attention(): array
    {
        $user = auth()->user();
        $items = [];

        if ($user->can(Ability::OrdersManage->value)) {
            if (OnlineOrdering::current()->isPaused()) {
                $items[] = ['text' => 'Online ordering is paused', 'action' => 'Open Menu & slots', 'url' => route('staff.availability')];
            }

            $waiting = Order::query()
                ->where('status', OrderStatus::Received->value)
                ->where(fn ($query) => $query->whereNull('scheduled_for')->orWhere('scheduled_for', '<=', now()->addMinutes(45)))
                ->count();

            if ($waiting > 0) {
                $items[] = ['text' => $waiting.' '.str('order')->plural($waiting).' waiting to be accepted', 'action' => 'Open orders board', 'url' => route('staff.orders')];
            }
        }

        if ($user->can('refund', Order::class)) {
            $review = Order::query()->where(fn ($any) => $any->whereHas('problems')->orWhereHas('refunds', fn ($query) => $query->where('status', OrderRefund::PENDING)))->count();

            if ($review > 0) {
                $items[] = ['text' => $review.' '.str('order')->plural($review).($review === 1 ? ' needs' : ' need').' a refund decision', 'action' => 'Review', 'url' => Orders::getUrl()];
            }
        }

        if ($user->can(Ability::CustomersManage->value)) {
            $messages = ContactMessage::query()->whereNull('handled_at')->count();

            if ($messages > 0) {
                $items[] = ['text' => $messages.' '.str('message')->plural($messages).' to answer', 'action' => 'Open messages', 'url' => MessageResource::getUrl()];
            }
        }

        if ($user->can(Ability::MenuSoldOut->value)) {
            $soldOut = Dish::query()->where('status', DishStatus::SoldOut->value)->count();

            if ($soldOut > 0) {
                $items[] = [
                    'text' => $soldOut.' '.str('dish')->plural($soldOut).' marked sold out',
                    'action' => 'Open menu',
                    'url' => $user->can(Ability::MenuEdit->value) ? DishResource::getUrl() : route('staff.availability'),
                ];
            }
        }

        if ($user->can(Ability::PromotionsManage->value)) {
            $ending = PromoCode::query()
                ->where('is_active', true)
                ->whereBetween('ends_at', [now(), now()->addDays(14)])
                ->orderBy('ends_at')
                ->limit(3)
                ->get();

            foreach ($ending as $promo) {
                $used = $promo->max_uses ? "{$promo->uses()} of {$promo->max_uses} used" : "used {$promo->uses()} times";
                $items[] = [
                    'text' => "{$promo->code} promo ends {$promo->ends_at->setTimezone(config('ember.timezone'))->format('M j')} ({$used})",
                    'action' => 'View',
                    'url' => PromoCodeResource::getUrl(),
                ];
            }
        }

        return $items;
    }
}
