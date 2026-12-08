<?php

declare(strict_types=1);

namespace App\Modules\Applications\Application\Queries;

use App\Modules\Applications\Domain\Services\CompanyKey;
use App\Modules\Applications\Infrastructure\Models\Application;
use App\Modules\Identity\Infrastructure\Models\User;
use App\Modules\Jobs\Domain\Enums\JobStatus;
use App\Modules\Jobs\Domain\Enums\WorkMode;
use App\Modules\Jobs\Infrastructure\Models\JobListing;
use App\Modules\Profiles\Domain\Services\SkillCatalog;
use App\Modules\Profiles\Infrastructure\Models\UserSkill;
use App\Modules\Providers\Infrastructure\Models\AtsCompany;

/**
 * Companies worth a spontaneous application, from the jobs already imported:
 * the technologies they ask for that the person has (60), roles the person
 * targets (25) and hiring remotely or in their country (15). Companies the
 * person already tracks an application with are left out.
 *
 * @phpstan-type Suggestion array{company: string, score: int, skills: list<string>, role: bool, location: bool, url: string, board: bool}
 */
final readonly class SuggestedCompanies
{
    private const array BOARDS = [
        'greenhouse' => 'https://boards.greenhouse.io/',
        'lever' => 'https://jobs.lever.co/',
        'ashby' => 'https://jobs.ashbyhq.com/',
        'workable' => 'https://apply.workable.com/',
        'smartrecruiters' => 'https://careers.smartrecruiters.com/',
    ];

    // shortcut: ranks the newest postings in PHP on every visit; precompute per company when this gets slow.
    private const int RECENT_JOBS = 3000;

    private const int LIMIT = 30;

    public function __construct(private SkillCatalog $catalog) {}

    /**
     * @return list<Suggestion>
     */
    public function for(User $user): array
    {
        $skills = UserSkill::query()->where('user_id', $user->id)->pluck('skill')->unique()->values()->all();
        if ($skills === []) {
            return [];
        }

        $roles = $user->profile->target_roles ?? [];
        $country = $user->profile?->country;
        $applied = Application::query()->where('user_id', $user->id)->with('job:id,company')->get()
            ->mapWithKeys(fn (Application $application): array => [CompanyKey::from($application->job->company) => true]);

        $companies = [];
        $slugs = [];
        $jobs = JobListing::query()
            ->whereNull('duplicate_of_id')
            ->where('status', '!=', JobStatus::Flagged)
            ->latest('id')
            ->limit(self::RECENT_JOBS)
            ->get(['id', 'company', 'tags', 'role', 'country_code', 'work_mode', 'apply_url']);

        foreach ($jobs as $job) {
            $key = CompanyKey::from($job->company);
            if ($key === '' || $applied->has($key)) {
                continue;
            }

            $companies[$key] ??= ['company' => $job->company, 'skills' => [], 'role' => false, 'location' => false, 'url' => $job->apply_url];
            foreach ($job->tags as $tag) {
                $slug = $slugs[$tag] ??= $this->catalog->normalize($tag)->slug ?? '';
                if (in_array($slug, $skills, true)) {
                    $companies[$key]['skills'][$slug] = true;
                }
            }
            $companies[$key]['role'] = $companies[$key]['role'] || ($job->role !== null && in_array($job->role->value, $roles, true));
            $companies[$key]['location'] = $companies[$key]['location'] || $job->work_mode === WorkMode::Remote || ($country !== null && $job->country_code === $country);
        }

        $boards = AtsCompany::query()->where('enabled', true)->get()->keyBy(fn (AtsCompany $company): string => CompanyKey::from($company->name));

        $suggestions = [];
        foreach ($companies as $key => $company) {
            // A shared technology is the minimum: location alone is not a reason to write to anyone.
            if ($company['skills'] === []) {
                continue;
            }

            $board = $boards->get($key);
            $names = array_map(fn (string $slug): string => $this->catalog->label($slug, $slug), array_keys($company['skills']));
            $suggestions[] = [
                'company' => $company['company'],
                'score' => min(60, 20 * count($names)) + ($company['role'] ? 25 : 0) + ($company['location'] ? 15 : 0),
                'skills' => $names,
                'role' => $company['role'],
                'location' => $company['location'],
                'url' => $board !== null && isset(self::BOARDS[$board->platform]) ? self::BOARDS[$board->platform].rawurlencode($board->identifier) : $company['url'],
                'board' => $board !== null,
            ];
        }

        usort($suggestions, fn (array $a, array $b): int => [$b['score'], $a['company']] <=> [$a['score'], $b['company']]);

        return array_slice($suggestions, 0, self::LIMIT);
    }
}
