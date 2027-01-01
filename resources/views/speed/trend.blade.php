{{-- One bar for each day. The figures are written out for everybody who does not see the bars. --}}
@props(['speed'])
@php
    use Capell\Diagnostics\Support\Visits\SpeedText;
    use Carbon\CarbonImmutable;

    $highest = max(1, ...array_map(intval(...), array_values($speed->days)));
    $week = count($speed->days) <= 7;
@endphp

<ol
    @class(['capell-speed-trend', 'capell-speed-trend-long' => ! $week])
    aria-label="{{ __('capell-diagnostics::speed.trend_label') }}"
>
    @foreach ($speed->days as $day => $milliseconds)
        @php
            $date = CarbonImmutable::parse($day)->locale(app()->getLocale());
            $said = $milliseconds === null
                ? __('capell-diagnostics::speed.day_without_figure')
                : SpeedText::duration($milliseconds);
        @endphp
        <li title="{{ $date->isoFormat('ll') }}: {{ $said }}">
            <span
                class="capell-speed-column"
                aria-hidden="true"
            >
                <span
                    @class(['capell-speed-bar', 'capell-speed-bar-empty' => $milliseconds === null])
                    style="height: {{ $milliseconds === null ? 4 : max(6, (int) round($milliseconds / $highest * 100)) }}%"
                ></span>
            </span>
            @if ($week)
                <span
                    class="capell-speed-value"
                    aria-hidden="true"
                    >{{ $milliseconds === null ? '–' : __('capell-diagnostics::speed.seconds_short', ['seconds' => SpeedText::seconds($milliseconds)]) }}</span
                >
                <span
                    class="capell-speed-day"
                    aria-hidden="true"
                    >{{ $date->isoFormat('dd') }}</span
                >
            @elseif ($loop->first || $loop->last)
                <span
                    class="capell-speed-day"
                    aria-hidden="true"
                    >{{ $date->isoFormat(__('capell-diagnostics::speed.day_format')) }}</span
                >
            @endif
            <span class="sr-only"
                >{{ $date->isoFormat('ll') }}: {{ $said }}</span
            >
        </li>
    @endforeach
</ol>
