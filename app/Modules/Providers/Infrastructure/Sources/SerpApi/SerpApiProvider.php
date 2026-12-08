<?php

declare(strict_types=1);

namespace App\Modules\Providers\Infrastructure\Sources\SerpApi;

use App\Modules\Providers\Domain\Contracts\JobProvider;
use App\Modules\Providers\Domain\Data\ProviderDefinition;
use App\Modules\Providers\Domain\Data\RawJob;
use App\Modules\Providers\Infrastructure\Http\ProviderHttpClient;
use App\Modules\Providers\Infrastructure\Sources\Support\Payload;
use Illuminate\Contracts\Config\Repository as Config;
use RuntimeException;

/**
 * Alternative driver of the Google for Jobs source (GOOGLE_FOR_JOBS_DRIVER=serpapi),
 * so it keeps the "jsearch" source key. Free plan: 250 searches a month, 50 an hour.
 */
final readonly class SerpApiProvider implements JobProvider
{
    public function __construct(private ProviderHttpClient $client, private Config $config) {}

    public function definition(): ProviderDefinition
    {
        return new ProviderDefinition(
            key: 'jsearch',
            name: 'Google Jobs (SerpApi)',
            homepageUrl: 'https://serpapi.com/google-jobs-api',
            termsUrl: 'https://serpapi.com/legal',
        );
    }

    public function fetch(): iterable
    {
        $options = (array) $this->config->get('jobs.providers.jsearch.options');

        if (empty($options['api_key'])) {
            throw new RuntimeException('SerpApi is selected but SERPAPI_API_KEY is not set.');
        }

        $response = Payload::of($this->client->getJson('jsearch', 'https://serpapi.com/search.json', array_filter([
            'engine' => 'google_jobs',
            'q' => (string) ($options['query'] ?? 'remote developer'),
            'location' => (string) ($options['location'] ?? ''),
            'gl' => strtolower((string) ($options['country'] ?? '')),
            'hl' => 'en',
            'api_key' => (string) $options['api_key'],
        ])));

        foreach ($response->array('jobs_results') as $job) {
            if (is_array($job) && isset($job['job_id'])) {
                // Google's ids are long encoded blobs.
                yield new RawJob('jsearch', hash('xxh128', (string) $job['job_id']), $job);
            }
        }
    }
}
