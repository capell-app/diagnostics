@php
    use Capell\Diagnostics\Filament\Pages\SpeedAndErrorsPage;
    use Capell\Diagnostics\Support\Visits\SpeedText;

    $speed = $this->speed;
@endphp

<x-filament-widgets::widget class="capell-site-speed">
    <x-filament::section
        :heading="__('capell-diagnostics::speed.widget_heading')"
    >
        <div class="capell-speed-summary">
            <div class="capell-speed-words">
                <p class="capell-speed-headline">{{ SpeedText::headline($speed) }}</p>
                <p class="capell-speed-detail">{{ SpeedText::detail($speed, 7) }}</p>
                <x-filament::link
                    :href="SpeedAndErrorsPage::getUrl()"
                    size="sm"
                >
                    {{ __('capell-diagnostics::speed.widget_link') }}
                </x-filament::link>
            </div>
            @if ($speed->milliseconds !== null)
                @include('capell-diagnostics::speed.trend', ['speed' => $speed])
            @endif
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
