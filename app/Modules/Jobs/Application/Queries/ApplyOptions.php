<?php

declare(strict_types=1);

namespace App\Modules\Jobs\Application\Queries;

use App\Modules\Jobs\Domain\Enums\JobStatus;
use App\Modules\Jobs\Domain\Services\CanonicalUrl;
use App\Modules\Jobs\Infrastructure\Models\JobListing;

/**
 * Every place a posting can be applied to: its own options plus those of the
 * same posting from other sources. Direct ones (the employer's own board) first.
 */
final class ApplyOptions
{
    /** Sources that are the employer's own application form. */
    private const array EMPLOYER_BOARDS = ['greenhouse', 'lever', 'ashby', 'workable', 'smartrecruiters'];

    /** @return list<array{publisher: string, url: string, is_direct: bool}> */
    public function for(JobListing $job): array
    {
        $listings = collect([$job])->concat($job->duplicates()->where('status', JobStatus::Open)->get());
        $listings->each->loadMissing(['applyOptions', 'source']);

        $options = [];
        foreach ($listings as $listing) {
            foreach ($listing->applyOptions as $option) {
                $options[CanonicalUrl::from($option->url)] ??= ['publisher' => $option->publisher, 'url' => $option->url, 'is_direct' => $option->is_direct];
            }

            $direct = in_array($listing->source->key, self::EMPLOYER_BOARDS, true);
            $options[CanonicalUrl::from($listing->apply_url)] ??= [
                'publisher' => $direct ? $listing->company : $listing->source->name,
                'url' => $listing->apply_url,
                'is_direct' => $direct,
            ];
        }

        $options = array_values($options);
        usort($options, fn (array $a, array $b): int => $b['is_direct'] <=> $a['is_direct']);

        return $options;
    }
}
