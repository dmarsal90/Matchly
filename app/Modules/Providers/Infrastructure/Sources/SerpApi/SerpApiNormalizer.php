<?php

declare(strict_types=1);

namespace App\Modules\Providers\Infrastructure\Sources\SerpApi;

use App\Modules\Jobs\Domain\Data\JobDraft;
use App\Modules\Jobs\Domain\Enums\EmploymentType;
use App\Modules\Providers\Domain\Contracts\JobNormalizer;
use App\Modules\Providers\Domain\Data\RawJob;
use App\Modules\Providers\Infrastructure\Sources\Support\Payload;
use App\Modules\Providers\Infrastructure\Sources\Support\Text;
use Carbon\CarbonImmutable;

final class SerpApiNormalizer implements JobNormalizer
{
    public function normalize(RawJob $raw): ?JobDraft
    {
        $job = Payload::of($raw->payload);

        $title = Text::clean($job->string('title'));
        $company = Text::clean($job->string('company_name'));

        $options = [];
        foreach ($job->array('apply_options') as $option) {
            $option = Payload::of(is_array($option) ? $option : []);
            $publisher = Text::clean($option->string('title'));
            $url = $option->string('link');

            if ($publisher !== null && $url !== null) {
                // SerpApi does not say whether a link is the employer's own form.
                $options[] = ['publisher' => mb_substr($publisher, 0, 120), 'url' => $url, 'is_direct' => false];
            }
        }

        if ($title === null || $company === null || $options === []) {
            return null;
        }

        $extensions = Payload::of($job->array('detected_extensions'));

        return new JobDraft(
            source: $raw->source,
            externalId: $raw->externalId,
            title: $title,
            company: $company,
            description: '<p>'.nl2br(e($job->string('description') ?? '')).'</p>',
            applyUrl: $options[0]['url'],
            sourceUrl: $job->string('share_link'),
            locationText: $job->string('location') ?? '',
            employmentType: EmploymentType::fromLabel($extensions->string('schedule_type')),
            salaryText: $extensions->string('salary'),
            postedAt: $this->postedAt($extensions->string('posted_at')),
            remoteByDefault: $extensions->bool('work_from_home') === true,
            applyOptions: $options,
        );
    }

    /** "4 days ago" (requests are sent with hl=en). */
    private function postedAt(?string $ago): ?CarbonImmutable
    {
        if (preg_match('/^(\d+)\+? (hour|day|week|month)s? ago$/', (string) $ago, $match) !== 1) {
            return null;
        }

        return CarbonImmutable::now()->sub($match[2], (int) $match[1]);
    }
}
