@php
    use Capell\Diagnostics\Support\Visits\SpeedText;
    use Capell\Diagnostics\Support\Visits\VisitSettings;

    $speed = $this->speed;
    $pages = $this->pages;
    $severalSites = count($this->sites) > 1;
    $lists = [
        'slow' => $pages->slow,
        'failed' => $pages->failed,
        'missing' => $pages->missing,
    ];
@endphp

<x-filament-panels::page>
    <div class="capell-speed-page">
        <div class="capell-speed-filters">
            <x-filament::tabs
                :label="__('capell-diagnostics::speed.period')"
                :contained="false"
            >
                @foreach ($this::PERIODS as $period)
                    <x-filament::tabs.item
                        :active="$this->period() === $period"
                        wire:click="$set('days', {{ $period }})"
                    >
                        {{ __('capell-diagnostics::speed.last_days', ['days' => $period]) }}
                    </x-filament::tabs.item>
                @endforeach
            </x-filament::tabs>

            @if ($severalSites)
                <x-filament::input.wrapper class="capell-speed-site">
                    <x-filament::input.select
                        wire:model.live="site"
                        :aria-label="__('capell-diagnostics::speed.site')"
                    >
                        <option value="">
                            {{ __('capell-diagnostics::speed.all_sites') }}
                        </option>
                        @foreach ($this->sites as $id => $name)
                            <option value="{{ $id }}">{{ $name }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            @endif
        </div>

        <x-filament::section>
            <div class="capell-speed-summary">
                <div class="capell-speed-words">
                    <p class="capell-speed-headline">{{ SpeedText::headline($speed) }}</p>
                    <p class="capell-speed-detail">{{ SpeedText::detail($speed, $this->period()) }}</p>
                    <p class="capell-speed-note">{{ __('capell-diagnostics::speed.not_seen') }}</p>
                </div>
                @if ($speed->milliseconds !== null)
                    @include('capell-diagnostics::speed.trend', ['speed' => $speed])
                @endif
            </div>
        </x-filament::section>

        @include('capell-diagnostics::speed.improvements', ['suggested' => $this->improvements])

        @foreach ($lists as $list => $rows)
            <x-filament::section
                :heading="__('capell-diagnostics::speed.' . $list . '_heading')"
                :description="$rows === [] ? null : __('capell-diagnostics::speed.' . $list . '_description', ['time' => SpeedText::duration(VisitSettings::slowMilliseconds())])"
            >
                @if ($rows === [])
                    <p class="capell-speed-none">
                        <x-filament::icon
                            icon="heroicon-o-check-circle"
                            class="capell-speed-none-icon"
                        />
                        {{ __('capell-diagnostics::speed.' . $list . '_none') }}
                    </p>
                @else
                    <ul class="capell-speed-list">
                        @foreach ($rows as $page)
                            <li
                                class="capell-speed-row"
                                wire:key="{{ $list . '-' . md5($page->siteId . $page->address) }}"
                            >
                                <div class="capell-speed-main">
                                    <span
                                        class="capell-speed-address"
                                        title="{{ $page->address }}"
                                        >{{ $page->path() }}</span
                                    >
                                    <span
                                        class="capell-speed-facts"
                                        >{{ implode(' · ', $this->facts($page, $list)) }}</span
                                    >
                                </div>
                                <div class="capell-speed-buttons">
                                    @if ($list === 'missing')
                                        @if ($forward = $this->forwardUrl($page->siteId, $page->address))
                                            <x-filament::button
                                                tag="a"
                                                :href="$forward"
                                                size="sm"
                                                color="gray"
                                                icon="heroicon-o-arrow-uturn-right"
                                            >
                                                {{ __('capell-diagnostics::speed.forward') }}
                                            </x-filament::button>
                                        @endif
                                    @else
                                        @if ($list === 'slow' && $this->canPrepare($page->siteId))
                                            <x-filament::button
                                                size="sm"
                                                color="gray"
                                                icon="heroicon-o-bolt"
                                                wire:click="prepare({{ $page->siteId }}, {{ \Illuminate\Support\Js::from($page->address) }})"
                                                :tooltip="__('capell-diagnostics::speed.prepare_help')"
                                            >
                                                {{ __('capell-diagnostics::speed.prepare') }}
                                            </x-filament::button>
                                        @endif
                                        <x-filament::button
                                            tag="a"
                                            :href="$page->address"
                                            target="_blank"
                                            rel="noopener"
                                            size="sm"
                                            color="gray"
                                            icon="heroicon-o-arrow-top-right-on-square"
                                        >
                                            {{ __('capell-diagnostics::speed.open') }}
                                        </x-filament::button>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-filament::section>
        @endforeach
    </div>
</x-filament-panels::page>
