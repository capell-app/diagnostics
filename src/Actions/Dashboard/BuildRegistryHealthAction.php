<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Actions\Dashboard;

use Capell\Admin\Contracts\Extenders\PageSchemaExtender;
use Capell\Admin\Support\AdminSurfaceLookup;
use Capell\Core\Data\PageTypeData;
use Capell\Core\Facades\CapellCore;
use Capell\Core\Support\PackageRegistry\CapellPackageRegistry;
use Capell\Core\Support\Settings\SettingsSchemaRegistry;
use Capell\Diagnostics\Data\Dashboard\RegistryEntryData;
use Capell\Diagnostics\Data\Dashboard\RegistryHealthData;
use Capell\Diagnostics\Data\Dashboard\RegistrySectionData;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Spatie\LaravelData\DataCollection;

final class BuildRegistryHealthAction
{
    use AsFake;
    use AsObject;

    private const string BLOCK_DEFINITION_PROVIDER_TAG = 'capell.content_blocks.definition_providers';

    private const int MAX_REGISTRY_ENTRIES_PER_SECTION = 100;

    public function handle(): RegistryHealthData
    {
        $sections = [
            $this->buildPageTypesSection(),
            $this->buildConfiguratorsSection(),
            $this->buildSchemaExtendersSection(),
            $this->buildSettingsSchemasSection(),
        ];

        $blockLibrarySection = $this->buildBlockLibrarySection();

        if ($blockLibrarySection instanceof RegistrySectionData) {
            $sections[] = $blockLibrarySection;
        }

        return new RegistryHealthData(
            sections: RegistrySectionData::collect($sections, DataCollection::class),
        );
    }

    private function buildPageTypesSection(): RegistrySectionData
    {
        $entries = CapellCore::getPageTypes()
            ->map(function (PageTypeData $type): RegistryEntryData {
                $class = $type->model ?? 'unavailable:' . $type->name;

                return new RegistryEntryData(
                    class: $class,
                    sourcePackage: $this->sourcePackageOf($class),
                    autoDiscovered: $this->isAutoDiscovered($class),
                );
            })
            ->values()
            ->all();

        return new RegistrySectionData(
            name: 'Page types',
            count: count($entries),
            entries: RegistryEntryData::collect($entries, DataCollection::class),
        );
    }

    private function buildConfiguratorsSection(): RegistrySectionData
    {
        $allConfigurators = AdminSurfaceLookup::configuratorGroups();

        $entries = [];
        foreach ($allConfigurators as $configuratorClasses) {
            foreach ($configuratorClasses as $class) {
                $entries[] = new RegistryEntryData(
                    class: $class,
                    sourcePackage: $this->sourcePackageOf($class),
                    autoDiscovered: $this->isAutoDiscovered($class),
                );
            }
        }

        return new RegistrySectionData(
            name: 'Configurators',
            count: count($entries),
            entries: RegistryEntryData::collect($entries, DataCollection::class),
        );
    }

    private function buildSchemaExtendersSection(): RegistrySectionData
    {
        $tagged = app()->tagged(PageSchemaExtender::TAG);

        $entries = [];
        foreach ($tagged as $extender) {
            $class = is_object($extender) ? $extender::class : (string) $extender;
            $entries[] = new RegistryEntryData(
                class: $class,
                sourcePackage: $this->sourcePackageOf($class),
                autoDiscovered: $this->isAutoDiscovered($class),
            );
        }

        return new RegistrySectionData(
            name: 'Page schema extenders',
            count: count($entries),
            entries: RegistryEntryData::collect($entries, DataCollection::class),
        );
    }

    private function buildSettingsSchemasSection(): RegistrySectionData
    {
        $registry = resolve(SettingsSchemaRegistry::class);

        $entries = [];
        foreach ($registry->all() as $schemaClasses) {
            foreach ($schemaClasses as $class) {
                $entries[] = new RegistryEntryData(
                    class: $class,
                    sourcePackage: $this->sourcePackageOf($class),
                    autoDiscovered: $this->isAutoDiscovered($class),
                );
            }
        }

        return new RegistrySectionData(
            name: 'Settings schemas',
            count: count($entries),
            entries: RegistryEntryData::collect($entries, DataCollection::class),
        );
    }

    private function buildBlockLibrarySection(): ?RegistrySectionData
    {
        $entries = [];
        $definitionCount = 0;
        $hasProvider = false;

        foreach (app()->tagged(self::BLOCK_DEFINITION_PROVIDER_TAG) as $provider) {
            if (! is_object($provider) || ! method_exists($provider, 'definitions')) {
                continue;
            }

            $hasProvider = true;

            foreach ($provider->definitions() as $definition) {
                $definitionCount++;

                if (count($entries) >= self::MAX_REGISTRY_ENTRIES_PER_SECTION) {
                    continue;
                }

                $key = is_object($definition) && property_exists($definition, 'key')
                    ? (string) $definition->key
                    : 'unknown';
                $sourcePackage = is_object($definition) && property_exists($definition, 'sourcePackage')
                    ? (string) $definition->sourcePackage
                    : 'unknown';

                $entries[] = new RegistryEntryData(
                    class: 'block:' . $key,
                    sourcePackage: $sourcePackage,
                    autoDiscovered: false,
                );
            }
        }

        if (! $hasProvider) {
            return null;
        }

        return new RegistrySectionData(
            name: 'Block library',
            count: $definitionCount,
            entries: RegistryEntryData::collect($entries, DataCollection::class),
        );
    }

    private function sourcePackageOf(string $class): string
    {
        $map = resolve(CapellPackageRegistry::class)->namespaceMap();
        $map['Capell\\Core\\'] = 'core';
        $map['App\\'] = 'host-app';

        foreach ($map as $prefix => $shortName) {
            if (str_starts_with($class, $prefix)) {
                return $shortName;
            }
        }

        return 'unknown';
    }

    private function isAutoDiscovered(string $class): bool
    {
        return str_starts_with($class, 'App\\');
    }
}
