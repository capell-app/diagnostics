<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Data;

use Spatie\LaravelData\Data;

/**
 * Composer metadata and the resolved Capell manifest for one installed
 * extension. A missing manifest is retained so installed-package reporting can
 * still show the Composer package while health reporting safely skips it.
 */
final class InstalledExtensionManifestData extends Data
{
    /**
     * @param  array<string, mixed>|null  $manifest
     */
    public function __construct(
        public readonly string $composerName,
        public readonly string $version,
        public readonly ?string $packagePath,
        public readonly ?string $manifestPath,
        public readonly ?array $manifest,
    ) {}
}
