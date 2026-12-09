<x-filament-panels::page>
    <div class="lo-cols">
        <div class="lo-col">
            <section aria-labelledby="rd-where" class="eh-card">
                <h2 id="rd-where">Address</h2>
                <div
                    wire:ignore
                    x-data
                    x-init="window.emberPlacePicker ? window.emberPlacePicker($el, $wire) : window.addEventListener('ember-admin-map', () => window.emberPlacePicker($el, $wire), { once: true })"
                    data-config="{{ json_encode(['tiles' => config('services.map_tiles.url'), 'credit' => config('services.map_tiles.credit'), 'sign' => \App\Support\Money::sign()]) }}"
                >
                    <div data-map role="application" aria-label="Map. Click where the restaurant is." style="height: 280px; border-radius: 16px; border: 1px solid #EADFCF; overflow: hidden; background: #EFE6D6;"></div>
                    @vite('resources/js/admin-map.ts')
                </div>
                <div class="lo-line">
                    <small class="lo-small" style="flex: 1;">Click the map or drag the flame to the restaurant’s door. We fill in the address from it for you to check.</small>
                    <button type="button" wire:click="findOnMap" wire:loading.attr="disabled" wire:target="findOnMap" class="op-link" style="white-space: nowrap;">Find this address on the map</button>
                </div>
                @error('form.lat') <span role="alert" class="cu-error">{{ $message }}</span> @enderror
                <label class="lo-field">Street address
                    <input type="text" wire:model.live.debounce.400ms="form.address" maxlength="120" placeholder="12 High Street" class="cu-input" @error('form.address') aria-invalid="true" @enderror>
                    @error('form.address') <span role="alert" class="cu-error">{{ $message }}</span> @enderror
                </label>
                <label class="lo-field">Town and postcode
                    <input type="text" wire:model.live.debounce.400ms="form.city_line" maxlength="120" placeholder="London SE1 7PB" class="cu-input" @error('form.city_line') aria-invalid="true" @enderror>
                    @error('form.city_line') <span role="alert" class="cu-error">{{ $message }}</span> @enderror
                </label>
                <small class="lo-small">Shown on the Contact page, in the footer, on receipts and in emails. The pin is the restaurant’s place on every map and for delivery distances.</small>
            </section>

            <section aria-labelledby="rd-reach" class="eh-card">
                <h2 id="rd-reach">Contact</h2>
                <div class="op-three">
                    <label class="lo-field">Phone
                        <input type="tel" wire:model.live.debounce.400ms="form.phone" maxlength="30" placeholder="020 7946 0123" class="cu-input" @error('form.phone') aria-invalid="true" @enderror>
                    </label>
                    <label class="lo-field">Email
                        <input type="email" wire:model.live.debounce.400ms="form.email" maxlength="255" placeholder="hello@yourrestaurant.co.uk" class="cu-input" @error('form.email') aria-invalid="true" @enderror>
                    </label>
                </div>
                @error('form.phone') <span role="alert" class="cu-error">{{ $message }}</span> @enderror
                @error('form.email') <span role="alert" class="cu-error">{{ $message }}</span> @enderror
                <small class="lo-small">Customers see these on the website and in every email. Contact page messages are sent to this email.</small>
                <label class="lo-field" style="max-width: 200px;">Year founded <span class="eh-note" style="font-weight: 400;">(optional)</span>
                    <input type="text" inputmode="numeric" maxlength="4" wire:model.live.debounce.400ms="form.founded" placeholder="2014" class="cu-input" @error('form.founded') aria-invalid="true" @enderror>
                </label>
                @error('form.founded') <span role="alert" class="cu-error">{{ $message }}</span> @enderror
            </section>
        </div>

        <div class="lo-col">
            <section aria-labelledby="rd-social" class="eh-card">
                <h2 id="rd-social">Social links</h2>
                @foreach (['Instagram' => 'https://instagram.com/yourpage', 'Facebook' => 'https://facebook.com/yourpage', 'TikTok' => 'https://tiktok.com/@yourpage'] as $name => $example)
                    <label class="lo-field">{{ $name }}
                        <input type="url" wire:model.live.debounce.400ms="form.social.{{ $name }}" maxlength="255" placeholder="{{ $example }}" class="cu-input" @error("form.social.{$name}") aria-invalid="true" @enderror>
                        @error("form.social.{$name}") <span role="alert" class="cu-error">{{ $message }}</span> @enderror
                    </label>
                @endforeach
                <small class="lo-small">Leave one empty to hide it on the Contact page.</small>
            </section>

            <section aria-labelledby="rd-getting" class="eh-card">
                <h2 id="rd-getting">Getting here</h2>
                @foreach (['car' => ['By car', 'Free parking behind the restaurant'], 'bus' => ['By bus', 'Buses 4 and 11 stop outside'], 'access' => ['Accessibility', 'Step-free entrance and accessible toilet']] as $key => [$label, $example])
                    <label class="lo-field">{{ $label }}
                        <textarea wire:model.live.debounce.400ms="form.getting_here.{{ $key }}" rows="2" maxlength="200" placeholder="{{ $example }}" class="cu-input"></textarea>
                        @error("form.getting_here.{$key}") <span role="alert" class="cu-error">{{ $message }}</span> @enderror
                    </label>
                @endforeach
                <small class="lo-small">Shown under the map on the Contact page. Leave one empty to hide it.</small>
            </section>
        </div>
    </div>

    <div class="lo-save">
        <span class="eh-note" style="flex: 1 1 300px;">{{ $dirty ? 'You have unsaved changes.' : 'Saved. This is what customers see.' }}</span>
        @if ($errors->any()) <span role="alert" class="cu-error" style="font-weight: 700;">Fix the highlighted fields</span> @endif
        <button type="button" wire:click="save" class="cu-btn lo-submit" wire:loading.attr="disabled" wire:target="save">Save changes</button>
    </div>
</x-filament-panels::page>
