<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Filament\Widgets\Health;

use Capell\Admin\Contracts\CapellFilamentWidgetContract;
use Capell\Admin\Filament\Concerns\GatedByRoleAndSettings;
use Capell\Diagnostics\Actions\Dashboard\BuildSiteHealthSummaryAction;
use Capell\Diagnostics\Data\Dashboard\SiteHealthSummaryData;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Computed;

final class SiteHealthFilamentWidget extends Widget implements CapellFilamentWidgetContract
{
    use GatedByRoleAndSettings;

    /** @var list<string> */
    protected static array $rolesConfigKeys = [];

    protected static string $settingsKey = 'site_health';

    protected string $view = 'capell-diagnostics::widgets.site-health';

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 6;

    /** The first visit has to run every check, so this panel then comes by itself and the others do not wait for it. */
    public static function loadsAlone(): bool
    {
        return ! Cache::has(self::keptAs());
    }

    /**
     * Calculated from setup checks, content checks, and the same registered extension health-check declarations the
     * System Health page and `capell:diagnostics:health` command already use. That runs every extension's checks, so
     * the result is kept for the person who opened it: for five minutes as it is, and up to an hour while a new one
     * is made after the page was sent. A dashboard never waits for the checks twice.
     */
    #[Computed]
    public function summary(): SiteHealthSummaryData
    {
        // Kept as plain values: a new application's cache gives back no objects.
        return SiteHealthSummaryData::from(Cache::flexible(self::keptAs(), [300, 3600], static fn (): array => BuildSiteHealthSummaryAction::run()->toArray()));
    }

    private static function keptAs(): string
    {
        return implode(':', ['capell-diagnostics.site-health', auth()->id() ?? 'guest', app()->getLocale()]);
    }
}
