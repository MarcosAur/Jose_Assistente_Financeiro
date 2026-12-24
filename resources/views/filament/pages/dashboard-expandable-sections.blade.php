@php
    use Filament\Support\Enums\IconSize;
    use Filament\Support\Icons\Heroicon;
    use Filament\Support\View\ComponentAttributeBag;
    use Filament\Support\View\Components\SectionComponent\IconComponent;

    $sections = [
        [
            'key' => 'accounts',
            'heading' => 'Contas',
            'description' => 'Saldo ativo por conta',
            'icon' => Heroicon::OutlinedBuildingLibrary,
        ],
        [
            'key' => 'credit_cards',
            'heading' => 'Cartões de Crédito',
            'description' => 'Despesas e faturas por cartão',
            'icon' => Heroicon::OutlinedCreditCard,
        ],
        [
            'key' => 'investments',
            'heading' => 'Investimentos',
            'description' => 'Investimentos ativos por conta',
            'icon' => Heroicon::OutlinedArrowTrendingUp,
        ],
    ];
@endphp

<div x-data="{ openSection: null }">
    <div
        class="fi-grid md:fi-grid-cols"
        style="--cols-default: repeat(1, minmax(0, 1fr)); --cols-md: repeat(3, minmax(0, 1fr)); gap: 1rem; align-items: stretch;"
    >
        @foreach ($sections as $section)
            <section
                x-on:click="openSection = openSection === '{{ $section['key'] }}' ? null : '{{ $section['key'] }}'"
                x-bind:class="openSection !== '{{ $section['key'] }}' && 'fi-collapsed'"
                x-bind:aria-expanded="openSection === '{{ $section['key'] }}' ? 'true' : 'false'"
                role="button"
                tabindex="0"
                x-on:keydown.enter.prevent="openSection = openSection === '{{ $section['key'] }}' ? null : '{{ $section['key'] }}'"
                x-on:keydown.space.prevent="openSection = openSection === '{{ $section['key'] }}' ? null : '{{ $section['key'] }}'"
                class="fi-section fi-section-has-header fi-collapsible"
                style="height: 100%; cursor: pointer;"
            >
                <header class="fi-section-header">
                    {{
                        \Filament\Support\generate_icon_html(
                            $section['icon'],
                            attributes: (new ComponentAttributeBag)->color(IconComponent::class, 'gray'),
                            size: IconSize::Large
                        )
                    }}

                    <div class="fi-section-header-content fi-section-header-content-has-heading">
                        <div class="fi-section-header-text-ctn">
                            <h2 class="fi-section-header-heading">
                                {{ $section['heading'] }}
                            </h2>

                            <p class="fi-section-header-description">
                                {{ $section['description'] }}
                            </p>
                        </div>
                    </div>

                    <x-filament::icon-button
                        color="gray"
                        :icon="Heroicon::ChevronUp"
                        class="fi-section-collapse-btn"
                        type="button"
                    />
                </header>
            </section>
        @endforeach
    </div>

    <div
        x-show="openSection === 'accounts'"
        x-cloak
        style="width: 100%; margin-top: 1rem;"
    >
        @livewire(\App\Filament\Widgets\AccountBalancesTable::class)
    </div>

    <div
        x-show="openSection === 'credit_cards'"
        x-cloak
        style="width: 100%; margin-top: 1rem;"
    >
        @livewire(\App\Filament\Widgets\CreditCardExpensesTable::class)
    </div>

    <div
        x-show="openSection === 'investments'"
        x-cloak
        style="width: 100%; margin-top: 1rem;"
    >
        @livewire(\App\Filament\Widgets\InvestmentsByAccountTable::class)
    </div>
</div>
