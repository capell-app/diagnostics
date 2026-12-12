<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Filament\Widgets\Health;

use Capell\Admin\Contracts\CapellFilamentWidgetContract;
use Capell\Admin\Filament\Concerns\GatedByRoleAndSettings;
use Capell\Admin\Settings\AdminSettings;
use Capell\Admin\Support\SiteScope;
use Capell\Core\Models\Site;
use Capell\Diagnostics\Actions\Dashboard\BuildCacheHealthAction;
use Capell\Diagnostics\Data\Dashboard\CacheHealthData;
use Filament\Notifications\Notification;
use Filament\Widgets\Widget;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;

final class CacheHealthFilamentWidget extends Widget implements CapellFilamentWidgetContract
{
    use GatedByRoleAndSettings;

    public ?int $selectedSiteId = null;

    /** @var list<string> */
    protected static array $rolesConfigKeys = ['administrator', 'super_admin'];

    // The System health page is this widget's only home and has no settings form, so the main
    // dashboard's widget switches must not hide it. Page access and roles still apply.
    protected static string $settingsKey = '';

    protected string $view = 'capell-diagnostics::widgets.cache-health';

    /** @var int|string|array<string, int|null> */
    protected int|string|array $columnSpan = ['md' => 1];

    public static function getDescription(): string
    {
        return (string) __('capell-admin::dashboard.widget_cache_health_description');
    }

    public function mount(): void
    {
        $this->selectedSiteId = $this->siteQuery()->value('id');
    }

    public function getPollingInterval(): string
    {
        $seconds = resolve(AdminSettings::class)->cache_health_refresh_interval_seconds;

        return $seconds . 's';
    }

    #[Computed]
    public function data(): ?CacheHealthData
    {
        if ($this->selectedSiteId === null) {
            return null;
        }

        $site = $this->siteQuery()->find($this->selectedSiteId);

        if (! $site instanceof Site) {
            return null;
        }

        return BuildCacheHealthAction::run($site);
    }

    /**
     * @return array<int, array{id: int, name: string}>
     */
    #[Computed]
    public function sites(): array
    {
        return $this->siteQuery()
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Site $site): array => ['id' => $site->id, 'name' => $site->name])
            ->all();
    }

    public function warmCache(): void
    {
        abort_unless(self::canView(), 403);
        if ($this->selectedSiteId === null) {
            return;
        }

        $site = $this->siteQuery()->find($this->selectedSiteId);

        if (! $site instanceof Site) {
            return;
        }

        Notification::make('cache-warming-unavailable')
            ->title(__('capell-diagnostics::package.cache_warming_unavailable'))
            ->warning()
            ->send();
    }

    /**
     * @return Builder<Site>
     */
    private function siteQuery(): Builder
    {
        return SiteScope::applyForCurrentActor(Site::query(), 'id');
    }
}
