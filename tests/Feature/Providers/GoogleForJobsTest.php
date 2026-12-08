<?php

declare(strict_types=1);

use App\Modules\Jobs\Application\Queries\ApplyOptions;
use App\Modules\Jobs\Domain\Data\JobDraft;
use App\Modules\Jobs\Domain\Enums\WorkMode;
use App\Modules\Jobs\Domain\Services\JobFingerprint;
use App\Modules\Jobs\Domain\Services\PostingText;
use App\Modules\Jobs\Infrastructure\Classifiers\RuleBasedWorkModeClassifier;
use App\Modules\Jobs\Infrastructure\Models\JobListing;
use App\Modules\Providers\Application\Actions\IngestProvider;
use App\Modules\Providers\Application\MonthlyQuota;
use App\Modules\Providers\Domain\Data\RawJob;
use App\Modules\Providers\Domain\Exceptions\ProviderRequestFailed;
use App\Modules\Providers\Infrastructure\Sources\SerpApi\SerpApiNormalizer;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

it('strips repost marks and salaries glued to titles, and nothing else', function (string $raw, string $title, ?string $salary): void {
    expect(PostingText::title($raw))->toBe(['title' => $title, 'salary' => $salary]);
})->with([
    ['PHP Developer #J-18808-Ljbffr', 'PHP Developer', null],
    ['PHP Developer - $90k - $110k', 'PHP Developer', '$90k - $110k'],
    ['Programador PHP (30.000€ - 40.000€ bruto)', 'Programador PHP', '30.000€ - 40.000€ bruto'],
    ['Engineer | up to £70,000 per year', 'Engineer', 'up to £70,000 per year'],
    ['Engineer - 120k-150k', 'Engineer', '120k-150k'],
    ['Engineer - $2B fintech', 'Engineer - $2B fintech', null],
    ['Support Engineer (24/7)', 'Support Engineer (24/7)', null],
    ['Engineer, Level 3', 'Engineer, Level 3', null],
]);

it('reads city and country from free text', function (string $location, ?string $city, ?string $country): void {
    $classification = app(RuleBasedWorkModeClassifier::class)->classify(new JobDraft('x', '1', 'Developer', 'Acme', '', 'https://acme.test', locationText: $location));

    expect([$classification->city, $classification->countryCode])->toBe([$city, $country]);
})->with([
    ['Madrid, Community of Madrid, Spain', 'Madrid', 'ES'],
    ['New York, NY', 'New York', 'US'],
    ['Spain', null, 'ES'],
    ['Remote', null, null],
    ['Worldwide', null, null],
]);

it('tells the same posting in two cities apart', function (): void {
    expect(JobFingerprint::make('Developer', 'Acme', 'Madrid'))->not->toBe(JobFingerprint::make('Developer', 'Acme', 'Valencia'))
        ->and(JobFingerprint::make('Developer', 'Acme Inc.', 'MADRID'))->toBe(JobFingerprint::make('Developer', 'Acme', 'Madrid'));
});

it('merges the apply options of the same posting from two sources', function (): void {
    $this->travelTo('2026-10-14 12:00:00');
    config(['jobs.providers.jsearch.options.api_key' => 'test-key']);
    $remotive = [
        'id' => 1, 'url' => 'https://remotive.com/remote-jobs/1', 'title' => 'Senior Laravel Developer', 'company_name' => 'Acme',
        'publication_date' => '2026-10-13T10:00:00', 'candidate_required_location' => 'Worldwide', 'description' => '<p>Build and scale our APIs with Laravel.</p>',
    ];
    Http::fake([
        'remotive.com/*' => Http::response(['jobs' => [$remotive]]),
        'api.openwebninja.com/*' => Http::response(providerFixture('jsearch.json')),
    ]);

    app(IngestProvider::class)->handle('remotive');
    app(IngestProvider::class)->handle('jsearch');

    $original = JobListing::query()->whereNull('duplicate_of_id')->sole();
    $copy = JobListing::query()->whereNotNull('duplicate_of_id')->sole();

    expect($copy->title)->toBe('Senior Laravel Developer')
        ->and($copy->salary_text)->toBe('$90k - $110k')
        ->and($copy->description)->not->toContain('Ljbffr')
        // The internal address from the feed is never stored.
        ->and($copy->applyOptions()->pluck('publisher')->all())->toBe(['LinkedIn', 'InfoJobs'])
        ->and(array_column(app(ApplyOptions::class)->for($original), 'publisher'))->toContain('LinkedIn', 'InfoJobs', 'Remotive');

    $this->get("/jobs/{$original->id}")->assertInertia(fn (Assert $page) => $page->has('applyOptions', 3));
});

it('normalizes SerpApi results', function (): void {
    $this->travelTo('2026-10-14 12:00:00');
    $job = providerFixture('serpapi.json')['jobs_results'][0];

    $draft = (new SerpApiNormalizer)->normalize(new RawJob('jsearch', 'x', $job));

    expect($draft?->company)->toBe('Globex')
        ->and($draft?->applyUrl)->toBe('https://www.infojobs.net/oferta/2')
        ->and($draft?->salaryText)->toBe('30K–40K a year')
        ->and($draft?->postedAt?->format('Y-m-d'))->toBe('2026-10-10')
        ->and($draft?->applyOptions)->toHaveCount(1);
});

it('stops at the daily cap of a free plan without calling the API', function (): void {
    config(['jobs.providers.jsearch.daily_limit' => 1, 'jobs.providers.jsearch.options.api_key' => 'test-key']);
    Http::fake();
    app(MonthlyQuota::class)->hit('jsearch');

    expect(fn () => app(IngestProvider::class)->handle('jsearch'))->toThrow(ProviderRequestFailed::class);
    $this->artisan('jobs:ingest', ['sources' => ['jsearch'], '--sync' => true])->expectsOutputToContain('free plan used up');
    Http::assertNothingSent();
});

it('keeps API keys out of error messages', function (): void {
    $error = ProviderRequestFailed::for('jsearch', 'https://serpapi.com/search.json', null, new RuntimeException('cURL error for https://serpapi.com/search.json?q=a&api_key=SECRET'));

    expect($error->getMessage())->not->toContain('SECRET');
});

it('shows on-site jobs only when the search asks for them or names a place', function (): void {
    $remote = JobListing::factory()->create(['work_mode' => WorkMode::Remote]);
    $onsite = JobListing::factory()->create(['work_mode' => WorkMode::Onsite, 'city' => 'Madrid', 'country_code' => 'ES']);
    $ids = fn (string $query) => collect($this->get("/jobs{$query}")->inertiaProps('jobs.data'))->pluck('id')->sort()->values()->all();

    expect($ids(''))->toBe([$remote->id])
        ->and($ids('?work_mode=onsite'))->toBe([$onsite->id])
        ->and($ids('?city=madrid&country=es'))->toBe([$onsite->id]);
});
