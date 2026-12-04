{{-- Menu and Deals & promos: the title, an action button, and the tabs under them. --}}
@php
    $tabs = ($section ?? 'menu') === 'deals'
        ? ['deals' => ['Deals & combos', \App\Filament\Pages\Deals::getUrl()], 'promos' => ['Promo codes', \App\Filament\Pages\PromoCodes::getUrl()]]
        : ['products' => ['Products', \App\Filament\Pages\MenuProducts::getUrl()], 'categories' => ['Categories', \App\Filament\Pages\MenuCategories::getUrl()], 'options' => ['Options & sizes', \App\Filament\Pages\MenuOptions::getUrl()]];
@endphp
<div class="mn-top">
    <header class="eh-head">
        <div>
            <h1 class="fi-header-heading">{{ ($section ?? 'menu') === 'deals' ? 'Deals & promotions' : 'Menu' }}</h1>
            <p class="fi-header-subheading">{{ ($section ?? 'menu') === 'deals' ? 'Combo deals and promo codes' : 'Products, categories, options and serving sizes' }}</p>
        </div>
        @if ($action ?? null)
            <button type="button" wire:click="{{ $action['click'] }}" class="cu-btn lo-submit">{{ $action['label'] }}</button>
        @endif
    </header>
    <nav aria-label="{{ ($section ?? 'menu') === 'deals' ? 'Deals & promotions' : 'Menu' }} sections" class="mn-tabs">
        @foreach ($tabs as $key => [$label, $url])
            <a href="{{ $url }}" wire:navigate @if ($key === $tab) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
</div>
