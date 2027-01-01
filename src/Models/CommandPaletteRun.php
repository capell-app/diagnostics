<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Models;

use Capell\Core\Concerns\HasCapellTable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Override;

/**
 * @property int $id
 * @property int|string|null $user_id
 * @property string $command_id
 * @property string $status
 * @property string|null $output
 * @property int|null $exit_code
 * @property array<string, mixed> $parameters
 * @property CarbonInterface $started_at
 */
final class CommandPaletteRun extends Model
{
    use HasCapellTable;

    /** @use HasFactory<Factory<static>> */
    use HasFactory;

    /**
     * @var array<string>
     */
    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    #[Override]
    protected function casts(): array
    {
        return [
            'parameters' => 'encrypted:array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }
}
