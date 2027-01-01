<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Filament\Widgets\Health;

use Capell\Admin\Contracts\CapellFilamentWidgetContract;
use Capell\Admin\Filament\Concerns\GatedByRoleAndSettings;
use Capell\Core\Support\Permissions\SiteAccess;
use Capell\Diagnostics\Actions\Visits\BuildSiteSpeedSummaryAction;
use Capell\Diagnostics\Data\Visits\SpeedData;
use Capell\Diagnostics\Filament\Pages\SpeedAndErrorsPage;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Computed;
use Override;

/** "How fast is your site?": one sentence, the last seven days and the way to the pages. */
final class SiteSpeedFilamentWidget extends Widget implements CapellFilamentWidgetContract
{
    use GatedByRoleAndSettings;

    public const int DAYS = 7;

    /** @var list<string> */
    protected static array $rolesConfigKeys = [];

    protected static string $settingsKey = 'site_speed';

    protected string $view = 'capell-diagnostics::widgets.site-speed';

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 7;

    #[Override]
    public static function canView(): bool
    {
        return SpeedAndErrorsPage::canAccess() && self::canViewCheck();
    }

    /** Kept for five minutes for everybody who may see the same sites, as plain values: a cache may give back no objects. */
    #[Computed]
    public function speed(): SpeedData
    {
        $sites = SiteAccess::current()->allowedSiteIds();
        $key = 'capell-diagnostics.site-speed:' . ($sites === null ? 'all' : hash('sha256', implode(',', $sites)));

        return SpeedData::from(Cache::flexible($key, [300, 3600], static fn (): array => BuildSiteSpeedSummaryAction::run(self::DAYS)->toArray()));
    }
}
