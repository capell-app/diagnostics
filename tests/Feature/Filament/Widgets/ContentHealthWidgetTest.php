<?php

declare(strict_types=1);

use Capell\Admin\Contracts\Dashboard\ContentHealthDataProvider;
use Capell\Admin\Data\Dashboard\ContentHealthData;
use Capell\Admin\Data\Dashboard\ContentHealthIssueData;
use Capell\Diagnostics\Filament\Widgets\Health\ContentHealthFilamentWidget;
use Capell\Tests\Support\Concerns\CreatesAdminUser;

use function Pest\Livewire\livewire;

use Spatie\LaravelData\DataCollection;
use Spatie\Permission\Models\Role;

uses(CreatesAdminUser::class)
    ->group('widget');

beforeEach(function (): void {
    Role::findOrCreate(config('capell.roles.editor', 'editor'));
});

it('shows for an editor once an extension checks the content', function (): void {
    $user = $this->createUser();
    $user->assignRole(config('capell.roles.editor', 'editor'));
    $this->actingAs($user);

    expect(ContentHealthFilamentWidget::canView())->toBeFalse();

    app()->instance(ContentHealthDataProvider::class, new class implements ContentHealthDataProvider
    {
        public function build(): ContentHealthData
        {
            return new ContentHealthData(issues: ContentHealthIssueData::collect([
                new ContentHealthIssueData(id: 'stale', label: 'Stale pages', count: 0, filterUrl: null),
            ], DataCollection::class));
        }
    });

    livewire(ContentHealthFilamentWidget::class)->assertOk()->assertSee('Stale pages');
});
