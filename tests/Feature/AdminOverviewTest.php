<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Filament\Pages\Overview;
use App\Models\Order;
use App\Models\User;
use App\Reports\SalesOverview;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class AdminOverviewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['ember.timezone' => 'Asia/Karachi']);
        // Monday 7 Dec 2026, 8 pm in the restaurant.
        Carbon::setTestNow(Carbon::parse('2026-12-07 15:00', 'UTC'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @param array<string, mixed> $overrides */
    private function order(float $total, string $placedAt, array $overrides = []): Order
    {
        $order = Order::query()->create([
            'user_id' => User::factory()->create()->id,
            'status' => OrderStatus::Completed,
            'fulfilment' => 'delivery',
            'contact_name' => 'Ayesha Khan',
            'contact_phone' => '5550100',
            'contact_email' => 'a@example.com',
            'payment_method' => 'cash',
            'payment_status' => 'unpaid',
            'subtotal' => $total, 'discount' => 0, 'delivery_fee' => 0, 'service_fee' => 0, 'tax' => 0,
            'tip_percent' => 0, 'tip' => 0, 'total' => $total,
            'placed_at' => $placedAt,
            ...$overrides,
        ]);
        $order->items()->create(['name' => 'Ribs', 'unit_price' => $total, 'quantity' => 2, 'choices' => [], 'line_total' => $total]);

        return $order;
    }

    public function test_the_numbers_come_from_real_orders(): void
    {
        $this->order(100, '2026-12-07 09:00');
        // 20:00 UTC on the 5th is already the 6th in the restaurant.
        $this->order(50, '2026-12-05 20:00', ['fulfilment' => 'pickup']);
        $this->order(75, '2026-11-30 09:00');
        $this->order(999, '2026-12-07 09:00', ['status' => OrderStatus::Cancelled, 'payment_status' => 'refunded'])
            ->refunds()->create(['amount' => 999, 'lines' => [], 'reason' => 'Cancelled', 'method' => 'card', 'status' => 'done']);
        $this->order(999, '2026-12-07 09:00', ['status' => OrderStatus::AwaitingPayment]);

        $report = (new SalesOverview(7))->get();

        $this->assertSame(['$150', '2', '$75.00', '$999'], array_column($report['kpis'], 'value'));
        $this->assertSame('▲ 100.0% vs previous 7 days', $report['kpis'][0]['note']);
        $this->assertSame([0.0, 0.0, 0.0, 0.0, 0.0, 50.0, 100.0], $report['daily']->pluck('revenue')->all());
        $this->assertSame([67, 33], $report['mix']->pluck('percent')->all());
        $this->assertSame([['name' => 'Ribs', 'sold' => 4, 'width' => 100]], $report['best']);
        $this->assertSame('Mon 2p · 1 order an hour', $report['busy']['rows'][0]['cells'][2]['tip']);
        $this->assertSame(225.0, (float) (new SalesOverview(30))->get()['daily']->sum('revenue'));
    }

    public function test_owner_sees_the_overview_and_can_switch_range(): void
    {
        $this->order(100, '2026-12-07 09:00', ['status' => OrderStatus::Received]);
        $this->actingAs(User::factory()->create()->assignRole('owner'));

        $this->get('/admin')->assertOk()->assertSee('Daily revenue')->assertSee('1 order waiting to be accepted')->assertSee('Open staff view');
        Livewire::test(Overview::class)->call('showDays', 30)->assertSee('last 30 days')->call('showDays', 5000)->assertSee('last 7 days');
    }

    public function test_an_empty_restaurant_still_shows_the_page(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('manager'))->get('/admin')->assertOk()->assertSee('All clear');
    }

    public function test_sales_stay_hidden_without_the_reports_permission(): void
    {
        $this->order(100, '2026-12-07 09:00');

        foreach (['staff', 'kitchen'] as $role) {
            $this->actingAs(User::factory()->create()->assignRole($role));
            $this->get('/admin')->assertOk()->assertSee('Needs attention')->assertDontSee('Daily revenue')->assertDontSee('$100');
        }
    }
}
