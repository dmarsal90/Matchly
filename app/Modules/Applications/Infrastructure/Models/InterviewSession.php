<?php

declare(strict_types=1);

namespace App\Modules\Applications\Infrastructure\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One finished mock interview, as it was: later edits of an answer do not change it.
 *
 * @property int $id
 * @property int $application_id
 * @property int $score
 * @property int $answered
 * @property int $total
 * @property list<array{category: string, question: string, answer: string|null, feedback: array<string, mixed>|null}> $content
 * @property CarbonImmutable $created_at
 * @property-read Application $application
 */
final class InterviewSession extends Model
{
    /**
     * @return BelongsTo<Application, $this>
     */
    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    protected function casts(): array
    {
        return ['score' => 'integer', 'answered' => 'integer', 'total' => 'integer', 'content' => 'encrypted:array'];
    }
}
