<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Models;

use Capell\Core\Concerns\HasCapellTable;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One recorded visit to a public page. It stands for `weight` visits, because only a sample is kept.
 *
 * @property int $id
 * @property int $site_id
 * @property string $day
 * @property string $address
 * @property int $status
 * @property int $milliseconds
 * @property bool $is_stored
 * @property int $weight
 */
final class PageVisit extends Model
{
    use HasCapellTable;

    /** @use HasFactory<Factory<self>> */
    use HasFactory;

    public $timestamps = false;

    protected $table = 'diagnostics_page_visits';

    /** @var list<string> */
    protected $fillable = ['site_id', 'day', 'address', 'status', 'milliseconds', 'is_stored', 'weight'];

    /** The first of this many days, today included. */
    public static function firstDay(int $days): string
    {
        return CarbonImmutable::now()->subDays($days - 1)->toDateString();
    }
}
