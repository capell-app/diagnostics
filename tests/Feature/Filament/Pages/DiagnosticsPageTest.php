<?php

declare(strict_types=1);

use Capell\Admin\Contracts\RegistryInspectorInterface;
use Capell\Admin\Data\Diagnostics\RegistrySourceData;
use Capell\Admin\Support\Extensions\ExtensionPageRegistry;
use Capell\Core\Contracts\Makers\MakerRegistryInterface;
use Capell\Core\Support\Makers\MakerSafety;
use Capell\Diagnostics\Filament\Pages\DiagnosticsPage;
use Capell\Diagnostics\Filament\Pages\PermissionAuditPage;
use Capell\Diagnostics\Filament\Pages\QueueHealthPage;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    Role::findOrCreate(config('capell.roles.super_admin', 'super_admin'));
    Permission::findOrCreate('View:DiagnosticsPage');
    Permission::findOrCreate('Execute:DiagnosticsPage');
});

it('documents extension authoring on the developer tools page', function (): void {
    $user = $this->createUserWithPermission('View:DiagnosticsPage');

    $this->actingAs($user);

    Livewire::test(DiagnosticsPage::class)
        ->assertSuccessful()
        ->assertSee(__('capell-diagnostics::package.extension_authoring_heading'))
        ->assertSee('https://docs.capell.app/packages/build-extension-end-to-end');
});

it('allows super admins to access developer tools', function (): void {
    $user = $this->createUserWithRole(config('capell.roles.super_admin', 'super_admin'));

    $this->actingAs($user);

    expect(DiagnosticsPage::canAccess())->toBeTrue();
});

it('does not expose maker actions to view-only diagnostics users', function (): void {
    $user = $this->createUserWithPermission('View:DiagnosticsPage');

    $this->actingAs($user);

    expect(DiagnosticsPage::canAccess())->toBeTrue()
        ->and(DiagnosticsPage::userCanRunMakers())->toBeFalse();
});

it('allows access diagnostics users to run maker actions', function (): void {
    $user = $this->createUserWithPermission([
        'View:DiagnosticsPage',
        'Execute:DiagnosticsPage',
    ]);

    $this->actingAs($user);

    expect(DiagnosticsPage::userCanRunMakers())->toBeTrue();
});

it('registers developer tools and health pages as extension pages', function (): void {
    $extensionPages = collect(resolve(ExtensionPageRegistry::class)->entries())
        ->pluck('page');

    expect($extensionPages)->toContain(DiagnosticsPage::class)
        ->and($extensionPages)->toContain(QueueHealthPage::class)
        ->and($extensionPages)->toContain(PermissionAuditPage::class);
});

it('presents portable diagnostic paths without changing maker write boundaries', function (): void {
    $this->actingAs($this->createUserWithPermission('View:DiagnosticsPage'));
    $root = base_path('app/Actions');
    config(['capell.diagnostics.allowed_roots' => [$root]]);
    $safety = resolve(MakerSafety::class);
    $before = $safety->current()->allowedRoots->all();

    Livewire::test(DiagnosticsPage::class)
        ->assertSuccessful()
        ->assertSee('app/Actions')
        ->assertDontSee($root);

    expect($safety->current()->allowedRoots->all())->toBe($before)
        ->and($safety->pathIsAllowed($root . '/ExampleAction.php'))->toBeTrue()
        ->and($safety->pathIsAllowed(base_path('outside/ExampleAction.php')))->toBeFalse();
});

it('presents canonical maker roots relative to a base path reached through a symlink', function (): void {
    $real = sys_get_temp_dir() . '/capell-diagnostics-base-' . bin2hex(random_bytes(4));
    $link = $real . '-link';
    mkdir($real . '/app/Actions', 0777, true);
    symlink($real, $link);
    $original = base_path();
    $this->app->setBasePath($link);

    try {
        expect((new DiagnosticsPage)->displayPath(realpath($real) . '/app/Actions'))->toBe('app/Actions')
            ->and((new DiagnosticsPage)->displayPath($link . '/app/Actions'))->toBe('app/Actions');
    } finally {
        $this->app->setBasePath($original);
        unlink($link);
        rmdir($real . '/app/Actions');
        rmdir($real . '/app');
        rmdir($real);
    }
});

it('keeps registry source identifiers and canonical paths while presenting relative file labels', function (): void {
    $this->actingAs($this->createUserWithPermission('View:DiagnosticsPage'));
    $absolute = base_path('../linked-package/src/Panel.php');
    $source = new RegistrySourceData(
        key: 'capell-example::components.panel',
        label: 'Panel',
        kind: 'component',
        class: null,
        view: 'capell-example::components.panel',
        path: $absolute,
        sourcePackage: 'capell-app/example',
        sourceMode: 'manifest',
        cachePath: null,
        statePath: null,
        flow: collect(),
    );
    $inspector = Mockery::mock(RegistryInspectorInterface::class);
    $inspector->shouldReceive('components')->andReturn(collect([$source]));
    $inspector->shouldReceive('configurators', 'blocks')->andReturn(collect());
    app()->instance(RegistryInspectorInterface::class, $inspector);

    Livewire::test(DiagnosticsPage::class)
        ->assertSuccessful()
        ->assertSee('../linked-package/src/Panel.php')
        ->assertSee('capell-example::components.panel')
        ->assertDontSee($absolute);
    expect($source->path)->toBe($absolute);
});

it('opens with the lists of makers and registry entries closed and counted', function (): void {
    $this->actingAs($this->createUserWithPermission('View:DiagnosticsPage'));

    $page = Livewire::test(DiagnosticsPage::class)->assertSuccessful();
    $makers = resolve(MakerRegistryInterface::class)->all()->count();

    $page->assertSee(__('capell-diagnostics::package.makers') . ' (' . $makers . ')');
    expect(preg_match_all('/isCollapsed:\s*true/', $page->html()))->toBe(2);
});
