<?php

declare(strict_types=1);

use App\Modules\Jobs\Infrastructure\Models\JobListing;
use Inertia\Testing\AssertableInertia as Assert;

it('tells the landing how many jobs are open, leaving out closed ones', function (): void {
    JobListing::factory()->count(2)->create();
    JobListing::factory()->closed()->create();

    $this->get('/')->assertInertia(fn (Assert $page) => $page
        ->component('Welcome')
        ->where('openJobs', 2));
});
