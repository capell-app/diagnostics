@php
    use Capell\Diagnostics\Enums\SiteHealthHeadline;

    $summary = $this->summary;
@endphp

<x-filament-widgets::widget class="capell-site-health">
    <x-filament::section
        :heading="__('capell-admin::dashboard.health_heading')"
    >
        <div class="space-y-4">
            {{-- Scoped headline --}}
            <div class="flex items-center gap-2">
                <span
                    class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold {{ $summary->headline->badgeColorClass() }}"
                >
                    <span
                        class="h-1.5 w-1.5 rounded-full {{ $summary->headline->dotColorClass() }}"
                    ></span>
                    {{ $summary->headline->label() }}
                </span>

                @if ($summary->headline === SiteHealthHeadline::Healthy)
                    <span class="text-sm text-gray-500 dark:text-gray-400">
                        {{ __('capell-diagnostics::package.dashboard_all_clear') }}
                    </span>
                @endif
            </div>

            {{-- Ranked issues: failing, warning, unknown, unavailable — before healthy detail --}}
            @if ($summary->issues->count() > 0)
                <div class="space-y-2">
                    @foreach ($summary->issues as $issue)
                        <div
                            class="flex items-start justify-between gap-4 rounded-lg bg-gray-50 px-3 py-2 dark:bg-gray-800/40"
                        >
                            <div class="flex items-start gap-3">
                                <span
                                    class="mt-1 h-2 w-2 shrink-0 rounded-full {{ $issue->status->dotColorClass() }}"
                                ></span>
                                <div>
                                    <div class="text-sm font-medium">
                                        {{ $issue->label }}
                                    </div>
                                    @if ($issue->reason)
                                        <div
                                            class="text-xs text-gray-500 dark:text-gray-400"
                                        >
                                            {{ $issue->reason }}
                                        </div>
                                    @endif
                                </div>
                            </div>

                            @if ($issue->actionUrl && $issue->actionLabel)
                                <a
                                    href="{{ $issue->actionUrl }}"
                                    class="text-primary-600 shrink-0 text-xs font-semibold hover:underline"
                                >
                                    {{ $issue->actionLabel }}
                                </a>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif

            {{-- Healthy detail, collapsed --}}
            @if ($summary->healthy->count() > 0)
                <details class="group">
                    <summary
                        class="cursor-pointer text-xs font-medium text-gray-500 dark:text-gray-400"
                    >
                        {{ __('capell-diagnostics::package.dashboard_healthy_checks_heading', ['count' => $summary->healthy->count()]) }}
                    </summary>

                    <div class="mt-2 space-y-1 pl-4">
                        @foreach ($summary->healthy as $check)
                            <div
                                class="flex items-center gap-2 text-xs text-gray-500 dark:text-gray-400"
                            >
                                <span
                                    class="h-1.5 w-1.5 rounded-full bg-green-500"
                                ></span>
                                {{ $check->label }}
                            </div>
                        @endforeach
                    </div>
                </details>
            @endif

            {{-- Single route to the complete report --}}
            @if ($summary->systemHealthUrl)
                <div class="border-t pt-2 dark:border-gray-700">
                    <a
                        href="{{ $summary->systemHealthUrl }}"
                        class="text-primary-600 text-xs font-semibold hover:underline"
                    >
                        {{ __('capell-diagnostics::package.dashboard_view_full_report') }}
                    </a>
                </div>
            @endif
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
