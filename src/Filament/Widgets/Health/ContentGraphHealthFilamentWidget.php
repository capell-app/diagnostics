<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Filament\Widgets\Health;

use Capell\Admin\Contracts\CapellFilamentWidgetContract;
use Capell\Admin\Filament\Concerns\GatedByRoleAndSettings;
use Capell\Diagnostics\Actions\Dashboard\BuildContentGraphHealthAction;
use Capell\Diagnostics\Data\Dashboard\ContentGraphHealthData;
use Filament\Widgets\Widget;
use Livewire\Attributes\Computed;

final class ContentGraphHealthFilamentWidget extends Widget implements CapellFilamentWidgetContract
{
    use GatedByRoleAndSettings;

    /** @var list<string> */
    protected static array $rolesConfigKeys = ['super_admin'];

    // The System health page is this widget's only home and has no settings form, so the main
    // dashboard's widget switches must not hide it. Page access and roles still apply.
    protected static string $settingsKey = '';

    protected string $view = 'capell-diagnostics::widgets.content-graph-health';

    /** @var int|string|array<string, int|null> */
    protected int|string|array $columnSpan = ['md' => 1];

    public static function getDescription(): string
    {
        return (string) __('capell-diagnostics::package.widget_content_graph_health_description');
    }

    #[Computed(persist: true, seconds: 300)]
    public function data(): ContentGraphHealthData
    {
        return BuildContentGraphHealthAction::run();
    }
}
