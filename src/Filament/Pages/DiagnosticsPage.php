<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Filament\Pages;

use BackedEnum;
use Capell\Admin\Contracts\RegistryInspectorInterface;
use Capell\Admin\Enums\NavigationGroupEnum;
use Capell\Admin\Filament\Actions\Makers\RunMakerFilamentAction;
use Capell\Core\Contracts\Makers\Maker;
use Capell\Core\Contracts\Makers\MakerRegistryInterface;
use Capell\Core\Data\Makers\MakerDefinitionData;
use Capell\Core\Support\Makers\MakerSafety;
use Capell\Diagnostics\Enums\DiagnosticsPermission;
use Capell\Diagnostics\Support\DiagnosticsAuthorization;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;
use Override;
use Symfony\Component\Filesystem\Path;

class DiagnosticsPage extends Page implements HasActions
{
    use InteractsWithActions;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCommandLine;

    protected static ?string $slug = 'diagnostics';

    protected static ?int $navigationSort = 9;

    protected string $view = 'capell-diagnostics::filament.pages.diagnostics';

    #[Override]
    public static function getNavigationLabel(): string
    {
        return __('capell-diagnostics::package.diagnostics');
    }

    #[Override]
    public static function getNavigationGroup(): NavigationGroupEnum
    {
        return NavigationGroupEnum::Reports;
    }

    #[Override]
    public static function canAccess(): bool
    {
        return config('capell.dashboard.developer_page_enabled', true) === true
            && DiagnosticsAuthorization::allows(DiagnosticsPermission::ViewDiagnosticsPage->value);
    }

    public static function userCanRunMakers(): bool
    {
        return DiagnosticsAuthorization::allows(DiagnosticsPermission::ExecuteDiagnosticsPage->value);
    }

    #[Override]
    public function getTitle(): string|Htmlable
    {
        return __('capell-diagnostics::package.diagnostics');
    }

    /**
     * @return Collection<array-key, mixed>
     */
    public function makers(): Collection
    {
        return resolve(MakerRegistryInterface::class)->all()
            ->map(fn (Maker $maker): MakerDefinitionData => $maker->definition());
    }

    /**
     * @return array<array-key, mixed>
     */
    public function safety(): array
    {
        $safety = resolve(MakerSafety::class)->current();

        return [
            ...$safety->toArray(),
            'allowedRoots' => $safety->allowedRoots->map($this->displayPath(...))->all(),
        ];
    }

    public function displayPath(string $path): string
    {
        if (! Path::isAbsolute($path)) {
            return $path;
        }

        // Maker roots arrive canonicalised (realpath), so a base path reached
        // through a symlink such as /var -> /private/var must be canonical too.
        $base = base_path();
        $canonicalBase = realpath($base);

        if ($canonicalBase !== false && ! Path::isBasePath($base, $path) && Path::isBasePath($canonicalBase, $path)) {
            $base = $canonicalBase;
        }

        return Path::makeRelative($path, $base);
    }

    /**
     * @return Collection<array-key, mixed>
     */
    public function configurators(): Collection
    {
        return resolve(RegistryInspectorInterface::class)->configurators();
    }

    /**
     * @return Collection<array-key, mixed>
     */
    public function components(): Collection
    {
        return resolve(RegistryInspectorInterface::class)->components();
    }

    /**
     * @return Collection<array-key, mixed>
     */
    public function blocks(): Collection
    {
        return resolve(RegistryInspectorInterface::class)->blocks();
    }

    /**
     * @return array<int, Action>
     */
    #[Override]
    protected function getHeaderActions(): array
    {
        return $this->makers()
            ->map(
                fn (MakerDefinitionData $maker): Action => RunMakerFilamentAction::make($maker->key)
                    ->authorize(fn (): bool => self::userCanRunMakers())
                    ->hidden(fn (): bool => ! self::userCanRunMakers()),
            )
            ->values()
            ->all();
    }
}
