@php
    use Illuminate\Support\HtmlString;
@endphp

<x-filament::section
    :heading="__('capell-diagnostics::improvements.heading')"
    :description="__('capell-diagnostics::improvements.description')"
>
    @if ($suggested->improvements === [])
        <p class="capell-speed-none">
            <x-filament::icon
                icon="heroicon-o-check-circle"
                class="capell-speed-none-icon"
            />
            {{ __('capell-diagnostics::improvements.none') }}
        </p>
    @else
        <ul class="capell-speed-list">
            @foreach ($suggested->improvements as $suggestion)
                <li
                    class="capell-speed-row"
                    wire:key="improvement-{{ $suggestion->improvement->value }}"
                >
                    <div class="capell-speed-main">
                        <span
                            class="capell-speed-address"
                            >{{ $suggestion->improvement->label() }}</span
                        >
                        <span
                            class="capell-speed-detail"
                            >{{ $suggestion->reason() }}</span
                        >
                        <span
                            class="capell-speed-facts"
                            >{{ $suggestion->improvement->gain() }}</span
                        >
                        <details class="capell-speed-steps">
                            <summary>
                                {{ __('capell-diagnostics::improvements.how') }}
                            </summary>
                            <ol>
                                @foreach ($suggestion->steps() as $step)
                                    <li>
                                        {{ new HtmlString(preg_replace('/`([^`]+)`/', '<code>$1</code>', e($step))) }}
                                    </li>
                                @endforeach
                            </ol>
                        </details>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif

    @if ($suggested->unknown !== [])
        <p class="capell-speed-note capell-speed-unknown">
            {{ __('capell-diagnostics::improvements.unknown', ['items' => implode(', ', $suggested->unknown)]) }}
        </p>
    @endif
</x-filament::section>
