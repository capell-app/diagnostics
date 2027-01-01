<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Filament\Widgets\Health;

use Capell\Admin\Contracts\CapellFilamentWidgetContract;
use Capell\Admin\Contracts\Dashboard\ContentHealthDataProvider;
use Capell\Admin\Data\Dashboard\ContentHealthData;
use Capell\Admin\Filament\Concerns\GatedByRoleAndSettings;
use Capell\Admin\Support\Dashboard\NullContentHealthDataProvider;
use Filament\Widgets\Widget;
use Livewire\Attributes\Computed;
use Override;

final class ContentHealthFilamentWidget extends Widget implements CapellFilamentWidgetContract
{
    use GatedByRoleAndSettings;

    /** @var list<string> */
    protected static array $rolesConfigKeys = ['author', 'editor', 'administrator', 'super_admin'];

    // The System health page is this widget's only home and has no settings form, so the main
    // dashboard's widget switches must not hide it. Page access and roles still apply.
    protected static string $settingsKey = '';

    protected string $view = 'capell-diagnostics::widgets.content-health';

    /** @var int|string|array<string, int|null> */
    protected int|string|array $columnSpan = ['md' => 1];

    /** Capell's own provider lists nothing: without an extension that checks content, the card would be a heading only. */
    #[Override]
    public static function canView(): bool
    {
        return self::canViewCheck()
            && ! resolve(ContentHealthDataProvider::class) instanceof NullContentHealthDataProvider;
    }

    public static function getDescription(): string
    {
        return (string) __('capell-admin::dashboard.widget_content_health_description');
    }

    #[Computed(persist: true, seconds: 300)]
    public function data(): ContentHealthData
    {
        return resolve(ContentHealthDataProvider::class)->build();
    }
}
