<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Support;

use Filament\Support\Assets\Asset;
use Filament\Support\Assets\AssetManager;
use Filament\Support\Assets\Css;
use Override;

/**
 * Keeps the upstream jobs monitor stylesheet out of every admin page.
 *
 * The upstream package registers a Tailwind 3 build for a resource that Diagnostics disables and replaces with its own
 * Background jobs page. Its utilities (such as `.ring-1`) read variables that only exist in Tailwind 3, so under the
 * admin's Tailwind 4 theme they reset `box-shadow` and remove the borders of unrelated cards. Filament has no way to
 * deregister an asset, so the manager skips this one when it is registered.
 */
final class DiagnosticsAssetManager extends AssetManager
{
    public const string JOBS_MONITOR_PACKAGE = 'croustibat/filament-jobs-monitor';

    public const string JOBS_MONITOR_STYLES = 'filament-jobs-monitor-styles';

    /**
     * @param  array<Asset>  $assets
     */
    #[Override]
    public function register(array $assets, string $package = 'app'): void
    {
        parent::register(
            array_values(array_filter(
                $assets,
                static fn (mixed $asset): bool => ! ($package === self::JOBS_MONITOR_PACKAGE
                    && $asset instanceof Css
                    && $asset->getId() === self::JOBS_MONITOR_STYLES),
            )),
            $package,
        );
    }
}
