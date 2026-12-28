<?php

declare(strict_types=1);

use Capell\Diagnostics\Filament\Pages\QueueHealthPage;
use Capell\Diagnostics\Support\DiagnosticsAssetManager;
use Croustibat\FilamentJobsMonitor\FilamentJobsMonitorServiceProvider;
use Filament\Support\Assets\AssetManager;
use Filament\Support\Facades\FilamentAsset;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    // Testbench does not auto-discover the upstream provider, which registers its stylesheet on boot in a real app.
    $this->app->register(FilamentJobsMonitorServiceProvider::class);
});

it('does not register the upstream jobs monitor stylesheet', function (): void {
    $styleIds = collect(FilamentAsset::getStyles())->map(fn ($style): string => $style->getId());

    expect(app(AssetManager::class)::class)->toBe(DiagnosticsAssetManager::class)
        ->and($styleIds)->not->toContain('filament-jobs-monitor-styles')
        ->and(FilamentAsset::getStyles(['croustibat/filament-jobs-monitor']))->toBeEmpty()
        ->and(FilamentAsset::renderStyles())->not->toContain('filament-jobs-monitor');
});

it('keeps stylesheets registered by other packages', function (): void {
    $styleIds = collect(FilamentAsset::getStyles())->map(fn ($style): string => $style->getId());

    expect($styleIds)->toContain('tiny-css');
});

it('does not load the upstream jobs monitor stylesheet on the Background jobs page or the dashboard', function (): void {
    $superAdmin = config('capell.roles.super_admin', 'super_admin');
    Role::findOrCreate(is_string($superAdmin) ? $superAdmin : 'super_admin');
    $this->actingAsAdmin();

    foreach ([QueueHealthPage::getUrl(), url('/admin')] as $url) {
        $response = $this->get($url);

        $response->assertOk();
        expect($response->getContent())
            ->not->toContain('filament-jobs-monitor')
            ->toContain('css/capell-app/admin/admin-layer-order.css');
    }
});
