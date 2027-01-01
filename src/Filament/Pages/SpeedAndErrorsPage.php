<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Filament\Pages;

use BackedEnum;
use Capell\Admin\Contracts\Diagnostics\SiteHealthSubpage;
use Capell\Admin\Enums\NavigationGroupEnum;
use Capell\Admin\Filament\Pages\SiteHealthPage;
use Capell\Admin\Filament\Resources\Redirects\RedirectResource;
use Capell\Admin\Support\AdminSurfaceLookup;
use Capell\Core\Actions\LoadSiteDomainFromUrlAction;
use Capell\Core\Models\Site;
use Capell\Core\Support\Database\RuntimeSchemaState;
use Capell\Core\Support\Permissions\SiteAccess;
use Capell\Diagnostics\Actions\Visits\BuildSiteSpeedSummaryAction;
use Capell\Diagnostics\Actions\Visits\BuildSpeedAndErrorsAction;
use Capell\Diagnostics\Actions\Visits\PreparePageAction;
use Capell\Diagnostics\Actions\Visits\SuggestImprovementsAction;
use Capell\Diagnostics\Data\Visits\ImprovementsData;
use Capell\Diagnostics\Data\Visits\SpeedAndErrorsData;
use Capell\Diagnostics\Data\Visits\SpeedData;
use Capell\Diagnostics\Data\Visits\VisitedPageData;
use Capell\Diagnostics\Enums\DiagnosticsPermission;
use Capell\Diagnostics\Enums\PreparedPage;
use Capell\Diagnostics\Models\PageVisit;
use Capell\Diagnostics\Support\DiagnosticsAuthorization;
use Capell\Diagnostics\Support\Visits\SpeedText;
use Carbon\CarbonImmutable;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Override;

class SpeedAndErrorsPage extends Page implements SiteHealthSubpage
{
    public const array PERIODS = [7, 30];

    #[Url]
    public int $days = 7;

    /** Empty for all sites the person may see. */
    #[Url]
    public ?string $site = null;

    protected static bool $shouldRegisterNavigation = true;

    protected static ?string $slug = 'diagnostics/speed-and-errors';

    protected static BackedEnum|string|null $navigationIcon = Heroicon::OutlinedBolt;

    protected static ?int $navigationSort = 1;

    protected string $view = 'capell-diagnostics::filament.pages.speed-and-errors';

    /** @var array<int, bool> */
    private array $preparable = [];

    #[Override]
    public static function getNavigationLabel(): string
    {
        return __('capell-diagnostics::speed.title');
    }

    #[Override]
    public static function canAccess(): bool
    {
        return DiagnosticsAuthorization::allows(DiagnosticsPermission::ViewSpeedAndErrorsPage->value)
            && resolve(RuntimeSchemaState::class)->hasTable((new PageVisit)->getTable());
    }

    #[Override]
    public static function getNavigationParentItem(): ?string
    {
        return SiteHealthPage::canAccess() ? SiteHealthPage::getNavigationLabel() : null;
    }

    #[Override]
    public static function getNavigationGroup(): NavigationGroupEnum
    {
        // Site Health children must share its group to nest beneath it.
        return SiteHealthPage::getNavigationGroup();
    }

    #[Override]
    public function getTitle(): string
    {
        return __('capell-diagnostics::speed.title');
    }

    /** @return array<int, string> the sites this person may see, by id */
    #[Computed]
    public function sites(): array
    {
        return SiteAccess::current()->query(Site::class)->orderBy('name')->get(['id', 'name'])->mapWithKeys(static fn (Site $site): array => [$site->id => $site->name])->all();
    }

    #[Computed]
    public function speed(): SpeedData
    {
        return BuildSiteSpeedSummaryAction::run($this->period(), $this->siteId());
    }

    #[Computed]
    public function pages(): SpeedAndErrorsData
    {
        return BuildSpeedAndErrorsAction::run($this->period(), $this->siteId());
    }

    #[Computed]
    public function improvements(): ImprovementsData
    {
        return SuggestImprovementsAction::run();
    }

    public function period(): int
    {
        return in_array($this->days, self::PERIODS, true) ? $this->days : self::PERIODS[0];
    }

    /**
     * What is known about a page, in words.
     *
     * @return list<string>
     */
    public function facts(VisitedPageData $page, string $list): array
    {
        return array_values(array_filter([
            count($this->sites()) > 1 ? $this->sites()[$page->siteId] ?? null : null,
            trans_choice('capell-diagnostics::speed.' . $list . '_times', $page->times, ['about' => $page->isExact ? '' : __('capell-diagnostics::speed.about')]),
            $page->usualMilliseconds === null ? null : __('capell-diagnostics::speed.usually', ['time' => SpeedText::duration($page->usualMilliseconds)]),
            $page->longestMilliseconds === null ? null : __('capell-diagnostics::speed.longest', ['time' => SpeedText::duration($page->longestMilliseconds)]),
            __('capell-diagnostics::speed.last_seen', ['day' => CarbonImmutable::parse($page->lastDay)->isoFormat('ll')]),
        ]));
    }

    public function canPrepare(int $siteId): bool
    {
        return $this->preparable[$siteId] ??= PreparePageAction::isPossible($siteId);
    }

    public function prepare(int $siteId, string $address): void
    {
        $prepared = PreparePageAction::run($siteId, $address);

        Notification::make()
            ->title(__('capell-diagnostics::speed.prepare_' . $prepared->value))
            ->body(__('capell-diagnostics::speed.prepare_' . $prepared->value . '_body'))
            ->status($prepared === PreparedPage::Started ? 'success' : 'warning')
            ->send();
    }

    /** Opens the form of Core's redirects with the missing address filled in, or null for people who may not add one. */
    public function forwardUrl(int $siteId, string $address): ?string
    {
        /** @var class-string<RedirectResource> $redirects */
        $redirects = AdminSurfaceLookup::resource('Redirect');
        $resolved = $redirects::canCreate() ? LoadSiteDomainFromUrlAction::run($address) : null;

        return $resolved === null ? null : $redirects::getUrl('index', [
            'create_redirect' => 1,
            'site_id' => $siteId,
            'language_id' => $resolved[0]->language_id,
            'url' => '/' . trim($resolved[1], '/'),
        ]);
    }

    /** An address with a site this person may not see shows nothing: the figures ask for the allowed sites as well. */
    private function siteId(): ?int
    {
        return is_numeric($this->site) ? (int) $this->site : null;
    }
}
