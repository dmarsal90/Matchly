<?php

declare(strict_types=1);

namespace App\Modules\Jobs\Infrastructure\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $job_listing_id
 * @property string $publisher
 * @property string $url
 * @property bool $is_direct
 */
final class JobApplyOption extends Model
{
    public $timestamps = false;

    protected $fillable = ['publisher', 'url', 'is_direct'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_direct' => 'boolean'];
    }
}
