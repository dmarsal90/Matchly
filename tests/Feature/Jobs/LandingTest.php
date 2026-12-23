<?php

declare(strict_types=1);

use App\Modules\Jobs\Infrastructure\Models\JobListing;
use App\Modules\Providers\Infrastructure\Models\Source;
use Inertia\Testing\AssertableInertia as Assert;

it('tells the landing how many jobs each source has open, leaving out closed ones', function (): void {
    [$big, $small] = collect(['remotive' => 'Remotive', 'jobicy' => 'Jobicy', 'lever' => 'Lever'])
        ->map(fn (string $name, string $key): Source => Source::query()->create(['key' => $key, 'name' => $name, 'homepage_url' => 'https://example.com']))
        ->values()
        ->all();
    JobListing::factory()->count(2)->create(['source_id' => $big->id]);
    JobListing::factory()->create(['source_id' => $small->id]);
    JobListing::factory()->closed()->create(['source_id' => $small->id]);

    $this->get('/')->assertInertia(fn (Assert $page) => $page
        ->component('Welcome')
        ->where('jobSources', [
            ['name' => 'Remotive', 'count' => 2],
            ['name' => 'Jobicy', 'count' => 1],
        ]));
});
