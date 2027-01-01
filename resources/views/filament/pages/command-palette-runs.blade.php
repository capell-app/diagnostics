@php
    /** @var list<\Capell\Diagnostics\Data\CommandPaletteRunData> $runs */
@endphp

@if ($runs === [])
    <p class="text-sm text-gray-500 dark:text-gray-400">
        {{ __('capell-diagnostics::package.command_palette_runs_empty') }}
    </p>
@else
    <ol class="space-y-5">
        @foreach ($runs as $run)
            <li class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <span
                        class="text-sm font-medium text-gray-950 dark:text-gray-100"
                    >
                        {{ $run->label }}
                    </span>
                    <x-filament::badge
                        :color="match ($run->status) {
                            'succeeded' => 'success',
                            'failed' => 'danger',
                            default => 'gray',
                        }"
                        size="sm"
                    >
                        {{ __('capell-diagnostics::package.command_palette_run_status.' . (in_array($run->status, ['queued', 'running', 'succeeded', 'failed'], true) ? $run->status : 'queued')) }}
                    </x-filament::badge>
                </div>

                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                    {{ $run->ranBy ?? __('capell-diagnostics::package.command_palette_run_by_unknown') }} ·
                    <time
                        datetime="{{ $run->startedAt->toIso8601String() }}"
                        title="{{ $run->startedAt->isoFormat('LLL') }}"
                    >
                        {{ $run->startedAt->diffForHumans() }}
                    </time>
                </p>

                @if ($run->answer !== null)
                    <pre
                        class="mt-2 max-h-80 overflow-auto rounded-md bg-gray-50 p-3 text-xs whitespace-pre-wrap text-gray-700 dark:bg-gray-900 dark:text-gray-300"
                        role="region"
                        tabindex="0"
                        aria-label="{{ __('capell-diagnostics::package.command_palette_run_answer', ['label' => $run->label]) }}"
                        >{{ $run->answer }}</pre
                    >
                @elseif (in_array($run->status, ['succeeded', 'failed'], true))
                    <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">
                        {{ __('capell-diagnostics::package.command_palette_run_no_answer') }}
                    </p>
                @endif
            </li>
        @endforeach
    </ol>
@endif
