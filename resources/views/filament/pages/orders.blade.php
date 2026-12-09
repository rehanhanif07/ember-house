<x-filament-panels::page>
    <div @class(['cu', 'cu-open' => $order]) wire:poll.20s>
        <section aria-label="Orders" class="cu-list">
            <div class="cu-top">
                <label class="cu-search">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#5C5348" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><path d="M20 20l-4-4"></path></svg>
                    <span class="fi-sr-only">Search orders</span>
                    <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search by order number or customer">
                </label>
                <div role="group" aria-label="Filter orders" class="eh-chips" style="flex-wrap: wrap;">
                    @foreach (\App\Filament\Pages\Orders::FILTERS as $key => $label)
                        <button type="button" class="eh-chip" wire:click="pickFilter('{{ $key }}')" aria-pressed="{{ $filter === $key ? 'true' : 'false' }}">{{ $label }}{{ $key === 'review' && $reviewCount ? ' · '.$reviewCount : '' }}</button>
                    @endforeach
                </div>
            </div>

            <div class="cu-table">
                <div aria-hidden="true" class="cu-row or-row cu-head"><span>Order</span><span>Placed</span><span>Customer</span><span>Type</span><span>Total</span><span>Status</span></div>
                @forelse ($rows as $row)
                    <button type="button" class="cu-row or-row" wire:key="order-{{ $row['id'] }}" wire:click="open({{ $row['id'] }})" aria-label="Open order {{ $row['number'] }}" aria-pressed="{{ $selected === $row['id'] ? 'true' : 'false' }}">
                        <b>{{ $row['number'] }}</b>
                        <span class="cu-none">{{ $row['when'] }}</span>
                        <span>{{ $row['customer'] }}</span>
                        <span class="cu-none">{{ $row['type'] }}</span>
                        <b>{{ $row['total'] }}</b>
                        <span><span class="cu-tag or-{{ $row['status']['tone'] }}">{{ $row['status']['label'] }}</span></span>
                    </button>
                @empty
                    <p style="padding: 28px; text-align: center; color: #5C5348;">No orders match this search.</p>
                @endforelse
            </div>

            @if ($rows->hasPages())
                <x-filament::pagination :paginator="$rows" />
            @endif
        </section>

        @if ($order)
            <aside aria-label="Order {{ $order['number'] }}" class="cu-panel" wire:key="panel-{{ $selected }}">
                <div class="lo-line" style="align-items: flex-start;">
                    <div style="display: flex; flex-direction: column; align-items: flex-start; gap: 6px;">
                        <h2 class="cu-title">{{ $order['number'] }}</h2>
                        <span class="cu-tag or-{{ $order['status']['tone'] }}">{{ $order['status']['label'] }}</span>
                    </div>
                    <button type="button" wire:click="close" aria-label="Close order details" class="cu-close">×</button>
                </div>

                @unless ($order['status']['label'] === 'Awaiting payment')
                    <div class="or-prints">
                        <a href="{{ route('staff.orders.print', [$order['number'], 'receipt']) }}?close=1" target="_blank" class="or-print"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9V3h12v6"/><rect x="6" y="14" width="12" height="7" rx="1"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/></svg> Print receipt</a>
                        <a href="{{ route('staff.orders.print', [$order['number'], 'ticket']) }}?close=1" target="_blank" class="or-print"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9V3h12v6"/><rect x="6" y="14" width="12" height="7" rx="1"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/></svg> Kitchen ticket</a>
                    </div>
                @endunless

                <div class="cu-block cu-none" style="gap: 2px;">
                    <span>{{ $order['summary'] }}</span>
                    @foreach (array_filter([$order['due'], $order['address'], $order['cancelReason']]) as $line) <span>{{ $line }}</span> @endforeach
                </div>

                @foreach ($order['problems'] as $problem)
                    <p class="or-problem"><b>The customer reported a problem:</b> {{ $problem }}</p>
                @endforeach

                @if ($order['next'] || $order['canCancel'])
                    @if ($asking === 'cancel')
                        <div role="alertdialog" aria-label="Confirm cancel" class="cu-confirm">
                            <span>Cancel {{ $order['number'] }}? The customer sees it as cancelled. A card payment is refunded in full.</span>
                            <div><button type="button" wire:click="stopAsking" class="cu-btn">Go back</button><button type="button" wire:click="cancel" wire:loading.attr="disabled" class="cu-btn cu-red">Cancel order</button></div>
                        </div>
                    @else
                        <div style="display: flex; flex-wrap: wrap; gap: 8px;">
                            @if ($order['next']) <button type="button" wire:click="advance('{{ $order['from'] }}')" wire:loading.attr="disabled" class="cu-btn">{{ $order['next'] }}</button> @endif
                            @if ($order['canCancel']) <button type="button" wire:click="askCancel" class="cu-btn" style="color: #A3261B;">Cancel order</button> @endif
                        </div>
                    @endif
                @endif

                <div>
                    @foreach ($order['items'] as $item)
                        <div class="cu-order" style="font-size: 14px;">
                            <span>{{ $item['name'] }} @if ($item['detail']) <small class="lo-small" style="display: block;">{{ $item['detail'] }}</small> @endif</span>
                            <span>{{ $item['price'] }}</span>
                        </div>
                    @endforeach
                    @if ($order['discounts']) <div class="or-sum"><span>Promo and rewards</span><span>{{ $order['discounts'] }}</span></div> @endif
                    <div class="or-sum"><span>Fees, tax and tip</span><span>{{ $order['fees'] }}</span></div>
                    <div class="or-sum or-total"><span>{{ $order['totalLabel'] }}</span><span>{{ $order['total'] }}</span></div>
                    @if ($order['refunded']) <div class="or-sum" style="color: #7A1F15;"><span>Refunded</span><span>{{ $order['refunded'] }}</span></div> @endif
                </div>

                @if ($order['history']->isNotEmpty())
                    <div class="cu-block">
                        <h3>Refunds</h3>
                        @foreach ($order['history'] as $refund)
                            <div style="display: flex; flex-direction: column; align-items: flex-start; gap: 4px;">
                                <span>{{ $refund['text'] }}</span>
                                <small class="lo-small">{{ $refund['meta'] }}{{ $refund['status'] === 'failed' ? ' · Failed, nothing was sent back' : '' }}</small>
                                @if ($refund['status'] === 'pending')
                                    <span class="or-problem">Stripe hasn’t confirmed this one.</span>
                                    @can('refund', \App\Models\Order::class)
                                        <button type="button" wire:click="checkAgain({{ $refund['id'] }})" wire:loading.attr="disabled" class="cu-btn">Check again</button>
                                    @endcan
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif

                @if ($order['parts']->isNotEmpty())
                    <div class="cu-points" role="group" aria-label="Refund">
                        @if ($asking === 'refund')
                            <div role="alertdialog" aria-label="Confirm refund" class="cu-confirm" style="border: 2px solid #A3261B; background: #FFFFFF;">
                                <b style="color: #7A1F15;">Refund {{ \App\Support\Money::format($confirming) }} {{ $order['cash'] ? 'in cash' : 'to their card' }}?</b>
                                <span>Reason: {{ $reason }}. The customer is emailed a receipt. Refunds can’t be undone.{{ $order['cash'] ? ' This only records it: give the customer the money yourself.' : '' }}</span>
                                <div><button type="button" wire:click="stopAsking" class="cu-btn" style="flex: 1;">Go back</button><button type="button" wire:click="refund" wire:loading.attr="disabled" class="cu-btn cu-red" style="flex: 1;">Refund now</button></div>
                            </div>
                        @else
                            <div class="lo-line"><h3>Refund</h3><button type="button" wire:click="selectAll" class="op-link">Select all</button></div>
                            @foreach ($order['parts'] as $part)
                                @php($on = (int) ($selection[$part['key']] ?? 0) > 0)
                                <div class="lo-line" wire:key="part-{{ $part['key'] }}" style="font-size: 14px;">
                                    <label class="dl-check" style="flex: 1;"><input type="checkbox" wire:click="togglePart('{{ $part['key'] }}')" @checked($on)> {{ $part['label'] }}</label>
                                    @if ($on && $part['quantity'] > 1)
                                        <select wire:model.live="selection.{{ $part['key'] }}" aria-label="How many {{ $part['label'] }}" class="cu-input" style="width: auto; min-height: 36px; padding-block: 4px;">
                                            @foreach (range(1, $part['quantity']) as $n) <option value="{{ $n }}">{{ $n }} of {{ $part['quantity'] }}</option> @endforeach
                                        </select>
                                    @endif
                                    <span>{{ \App\Support\Money::format($part['amount']) }}</span>
                                </div>
                            @endforeach
                            <small class="lo-small">Dish amounts include their tax and take off their share of any promo or reward.</small>
                            <label class="lo-field">Reason
                                <select wire:model="reason" class="cu-input">
                                    @foreach (\App\Refunds\RefundOrder::REASONS as $option) <option value="{{ $option }}">{{ $option }}</option> @endforeach
                                </select>
                            </label>
                            <button type="button" wire:click="askRefund" class="cu-btn cu-dark" style="min-height: 48px;" @disabled(! $order['amount'])>{{ $order['amount'] ? 'Refund '.$order['amount'] : 'Select items to refund' }}</button>
                        @endif
                    </div>
                @elseif ($order['note'])
                    <span class="eh-note">{{ $order['note'] }}</span>
                @endif

                @if ($order['problems']->isNotEmpty())
                    @can('refund', \App\Models\Order::class)
                        <button type="button" wire:click="dismissProblem" class="cu-btn">Dealt with, no refund needed</button>
                    @endcan
                @endif
            </aside>
        @endif
    </div>
</x-filament-panels::page>
