<x-filament-panels::page>
    <div @class(['cu', 'cu-open' => $customer])>
        <section aria-label="Customers" class="cu-list">
            <div class="cu-top">
                <label class="cu-search">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#5C5348" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><path d="M20 20l-4-4"></path></svg>
                    <span class="fi-sr-only">Search customers</span>
                    <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search by name, email or phone">
                </label>
                <span class="eh-note">{{ number_format($total) }} {{ str('customer')->plural($total) }} · {{ number_format($joined) }} joined this month · showing {{ $rows->count() }}</span>
            </div>

            <div role="group" aria-label="Filter customers" class="eh-chips" style="flex-wrap: wrap;">
                @foreach ($filters as $key => $label)
                    <button type="button" class="eh-chip" wire:click="pickFilter('{{ $key }}')" aria-pressed="{{ $filter === $key ? 'true' : 'false' }}">{{ $label }}</button>
                @endforeach
            </div>

            <div class="cu-table">
                <div aria-hidden="true" class="cu-row cu-head"><span>Customer</span><span>Orders</span><span>Spent</span><span>Points</span><span>Last order</span></div>
                @forelse ($rows as $row)
                    <button type="button" class="cu-row" wire:key="customer-{{ $row['id'] }}" wire:click="open({{ $row['id'] }})" aria-pressed="{{ $selected === $row['id'] ? 'true' : 'false' }}">
                        <span class="cu-who">
                            <span aria-hidden="true" class="cu-avatar">{{ $row['initials'] }}</span>
                            <span class="cu-name">
                                <b>{{ $row['name'] }}</b>
                                @include('filament.pages.customer-tags', ['tags' => $row['tags']])
                            </span>
                        </span>
                        <span><span class="cu-mobile">Orders</span>{{ number_format($row['orders']) }}</span>
                        <span><span class="cu-mobile">Spent</span>{{ \App\Support\Money::format($row['spent']) }}</span>
                        <span><span class="cu-mobile">Points</span>{{ number_format($row['points']) }}</span>
                        <span style="color: #5C5348;"><span class="cu-mobile">Last order</span>{{ $row['last'] }}</span>
                    </button>
                @empty
                    <p style="padding: 24px 16px; font-size: 14px; color: #5C5348;">No customers match. Try another name or filter.</p>
                @endforelse
            </div>

            @if ($rows->hasPages())
                <x-filament::pagination :paginator="$rows" />
            @endif
        </section>

        @if ($customer)
            <aside aria-label="Customer {{ $customer['name'] }}" class="cu-panel" wire:key="panel-{{ $selected }}">
                <div style="display: flex; align-items: flex-start; gap: 12px;">
                    <span aria-hidden="true" class="cu-avatar cu-avatar-big">{{ $customer['initials'] }}</span>
                    <div style="flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 4px;">
                        <h2 class="cu-title">{{ $customer['name'] }}</h2>
                        <span class="eh-note">{{ $customer['since'] }}</span>
                        @include('filament.pages.customer-tags', ['tags' => $customer['tags']])
                    </div>
                    <button type="button" wire:click="close" aria-label="Close customer" class="cu-close">×</button>
                </div>

                <div class="cu-stats">
                    @foreach ($customer['stats'] as $label => $value)
                        <div><b>{{ $value }}</b><span>{{ $label }}</span></div>
                    @endforeach
                </div>

                <div style="display: flex; flex-direction: column; gap: 4px; font-size: 14px;">
                    @if ($customer['phone'])
                        <a href="tel:{{ preg_replace('/[^0-9+]/', '', $customer['phone']) }}" style="font-weight: 700;">{{ $customer['phone'] }}</a>
                    @else
                        <span style="color: #5C5348;">No phone number</span>
                    @endif
                    <a href="mailto:{{ $customer['email'] }}" style="color: #B8431A; overflow-wrap: anywhere;">{{ $customer['email'] }}</a>
                </div>

                <form wire:submit="saveNotes" class="cu-form">
                    <label>Allergies and dietary needs
                        <input type="text" wire:model="allergy" maxlength="200" placeholder="None noted" class="cu-input">
                        <small>Shows on every kitchen ticket for {{ $customer['first'] }}.</small>
                    </label>
                    @error('allergy') <span role="alert" class="cu-error">{{ $message }}</span> @enderror
                    <label>Staff notes
                        <textarea wire:model="note" rows="2" maxlength="2000" placeholder="Only your team sees this" class="cu-input"></textarea>
                    </label>
                    @error('note') <span role="alert" class="cu-error">{{ $message }}</span> @enderror
                    <button type="submit" class="cu-btn" style="align-self: flex-start;">Save notes</button>
                </form>

                <div class="cu-block">
                    <h3>Recent orders</h3>
                    @forelse ($customer['recent'] as $order)
                        <div class="cu-order">
                            <span><b>{{ $order['number'] }}</b> · {{ $order['when'] }}</span>
                            <span>{{ $order['total'] }} · <span style="color: #5C5348;">{{ $order['status'] }}</span></span>
                        </div>
                    @empty
                        <span class="cu-none">None yet</span>
                    @endforelse
                </div>

                <div class="cu-block">
                    <h3>Saved addresses</h3>
                    @forelse ($customer['addresses'] as $address)
                        <span><b>{{ $address['label'] }}:</b> {{ $address['line'] }}</span>
                    @empty
                        <span class="cu-none">None saved</span>
                    @endforelse
                </div>

                <div class="cu-block">
                    <h3>Favorites</h3>
                    <span class="cu-none">{{ $customer['favourites'] ?: 'None saved yet' }}</span>
                </div>

                <form wire:submit="updatePoints" aria-label="Adjust points" class="cu-points">
                    <h3>Add or remove points</h3>
                    <div style="display: grid; grid-template-columns: 110px minmax(0, 1fr); gap: 8px;">
                        <input type="text" wire:model="points" aria-label="Points to add, use minus to remove" placeholder="50" maxlength="6" class="cu-input" @error('points') aria-invalid="true" @enderror>
                        <select wire:model="reason" aria-label="Reason" class="cu-input">
                            @foreach (\App\Filament\Pages\Customers::REASONS as $key => $label)
                                <option value="{{ $key }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    @error('points') <span role="alert" class="cu-error">{{ $message }}</span> @enderror
                    <button type="submit" class="cu-btn cu-dark" wire:loading.attr="disabled" wire:target="updatePoints">Update points</button>
                    @foreach ($customer['history'] as $line)
                        <span style="font-size: 12px; color: #5C5348;">{{ $line }}</span>
                    @endforeach
                </form>

                <section aria-label="Account actions" class="cu-actions">
                    @if ($asking === 'block')
                        <div role="alertdialog" aria-label="Confirm block" class="cu-confirm">
                            <span>Block {{ $customer['name'] }}? They won’t be able to order or book a table. You can undo this.</span>
                            <div><button type="button" wire:click="block" class="cu-btn cu-red">Block</button><button type="button" wire:click="ask('')" class="cu-btn">Keep</button></div>
                        </div>
                    @elseif ($asking === 'delete')
                        <div role="alertdialog" aria-label="Confirm delete" class="cu-confirm">
                            <span>Delete {{ $customer['name'] }}’s account? Their name, contact details, addresses, points and favorites are erased for good. Past orders stay without their name, for tax records.</span>
                            <div><button type="button" wire:click="erase" wire:loading.attr="disabled" class="cu-btn cu-red">Delete for good</button><button type="button" wire:click="ask('')" class="cu-btn">Keep</button></div>
                        </div>
                    @else
                        @if ($customer['deletionBy'])
                            <p class="cu-request">This customer asked us to delete their account. Your privacy policy promises it within 30 days, so by {{ $customer['deletionBy'] }}.</p>
                        @endif
                        <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                            @if ($customer['blocked'])
                                <button type="button" wire:click="unblock" class="cu-btn" style="border-color: #2F5214; color: #2F5214;">Unblock</button>
                            @else
                                <button type="button" wire:click="ask('block')" class="cu-btn">Block customer</button>
                            @endif
                            <button type="button" wire:click="toggleDeletionRequest" class="cu-btn">{{ $customer['deletionBy'] ? 'Remove deletion request' : 'Note a deletion request' }}</button>
                            <button type="button" wire:click="ask('delete')" class="cu-btn" style="border-color: transparent; background: none; color: #A3261B;">Delete account and data</button>
                        </div>
                    @endif
                </section>
            </aside>
        @endif
    </div>
</x-filament-panels::page>
