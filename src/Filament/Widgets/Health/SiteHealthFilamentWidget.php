<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Filament\Widgets\Health;

use Capell\Admin\Contracts\CapellFilamentWidgetContract;
use Capell\Admin\Filament\Concerns\GatedByRoleAndSettings;
use Capell\Diagnostics\Actions\Dashboard\BuildSiteHealthSummaryAction;
use Capell\Diagnostics\Data\Dashboard\SiteHealthSummaryData;
use Filament\Widgets\Widget;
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

    /**
     * Calculated from setup checks, content checks, and the same registered
     * extension health-check declarations the System Health page and
     * `capell:diagnostics:health` command already use. Persisted like the
     * checks it replaces so a dashboard render never re-runs every extension
     * check on every request.
     */
    #[Computed(persist: true, seconds: 300)]
    public function summary(): SiteHealthSummaryData
    {
        return BuildSiteHealthSummaryAction::run();
    }
}
