<?php

declare(strict_types=1);

use App\Modules\Jobs\Domain\Enums\WorkMode;
use App\Modules\Jobs\Infrastructure\Classifiers\RuleBasedWorkModeClassifier;
use App\Modules\Providers\Infrastructure\Sources\Adzuna\AdzunaNormalizer;
use App\Modules\Providers\Infrastructure\Sources\Adzuna\AdzunaProvider;
use App\Modules\Providers\Infrastructure\Sources\Arbeitnow\ArbeitnowNormalizer;
use App\Modules\Providers\Infrastructure\Sources\Arbeitnow\ArbeitnowProvider;
use App\Modules\Providers\Infrastructure\Sources\Arbetsformedlingen\ArbetsformedlingenNormalizer;
use App\Modules\Providers\Infrastructure\Sources\Arbetsformedlingen\ArbetsformedlingenProvider;
use App\Modules\Providers\Infrastructure\Sources\Ats\Ashby\AshbyNormalizer;
use App\Modules\Providers\Infrastructure\Sources\Ats\Ashby\AshbyProvider;
use App\Modules\Providers\Infrastructure\Sources\Ats\Greenhouse\GreenhouseNormalizer;
use App\Modules\Providers\Infrastructure\Sources\Ats\Greenhouse\GreenhouseProvider;
use App\Modules\Providers\Infrastructure\Sources\Ats\Lever\LeverNormalizer;
use App\Modules\Providers\Infrastructure\Sources\Ats\Lever\LeverProvider;
use App\Modules\Providers\Infrastructure\Sources\Ats\SmartRecruiters\SmartRecruitersNormalizer;
use App\Modules\Providers\Infrastructure\Sources\Ats\SmartRecruiters\SmartRecruitersProvider;
use App\Modules\Providers\Infrastructure\Sources\Ats\Workable\WorkableNormalizer;
use App\Modules\Providers\Infrastructure\Sources\Ats\Workable\WorkableProvider;
use App\Modules\Providers\Infrastructure\Sources\BingJobs\BingJobsProvider;
use App\Modules\Providers\Infrastructure\Sources\FranceTravail\FranceTravailNormalizer;
use App\Modules\Providers\Infrastructure\Sources\FranceTravail\FranceTravailProvider;
use App\Modules\Providers\Infrastructure\Sources\GetOnBoard\GetOnBoardNormalizer;
use App\Modules\Providers\Infrastructure\Sources\GetOnBoard\GetOnBoardProvider;
use App\Modules\Providers\Infrastructure\Sources\GoogleJobs\GoogleJobsProvider;
use App\Modules\Providers\Infrastructure\Sources\Himalayas\HimalayasNormalizer;
use App\Modules\Providers\Infrastructure\Sources\Himalayas\HimalayasProvider;
use App\Modules\Providers\Infrastructure\Sources\Jobicy\JobicyNormalizer;
use App\Modules\Providers\Infrastructure\Sources\Jobicy\JobicyProvider;
use App\Modules\Providers\Infrastructure\Sources\Jooble\JoobleNormalizer;
use App\Modules\Providers\Infrastructure\Sources\Jooble\JoobleProvider;
use App\Modules\Providers\Infrastructure\Sources\JSearch\JSearchNormalizer;
use App\Modules\Providers\Infrastructure\Sources\JSearch\JSearchProvider;
use App\Modules\Providers\Infrastructure\Sources\LinkedIn\LinkedInProvider;
use App\Modules\Providers\Infrastructure\Sources\PuenteTalent\PuenteTalentNormalizer;
use App\Modules\Providers\Infrastructure\Sources\PuenteTalent\PuenteTalentProvider;
use App\Modules\Providers\Infrastructure\Sources\Reed\ReedNormalizer;
use App\Modules\Providers\Infrastructure\Sources\Reed\ReedProvider;
use App\Modules\Providers\Infrastructure\Sources\RemoteJobsOrg\RemoteJobsOrgNormalizer;
use App\Modules\Providers\Infrastructure\Sources\RemoteJobsOrg\RemoteJobsOrgProvider;
use App\Modules\Providers\Infrastructure\Sources\RemoteLanders\RemoteLandersNormalizer;
use App\Modules\Providers\Infrastructure\Sources\RemoteLanders\RemoteLandersProvider;
use App\Modules\Providers\Infrastructure\Sources\RemoteOk\RemoteOkNormalizer;
use App\Modules\Providers\Infrastructure\Sources\RemoteOk\RemoteOkProvider;
use App\Modules\Providers\Infrastructure\Sources\Remotive\RemotiveNormalizer;
use App\Modules\Providers\Infrastructure\Sources\Remotive\RemotiveProvider;
use App\Modules\Providers\Infrastructure\Sources\SerpApi\SerpApiNormalizer;
use App\Modules\Providers\Infrastructure\Sources\SerpApi\SerpApiProvider;
use App\Modules\Providers\Infrastructure\Sources\TheMuse\TheMuseNormalizer;
use App\Modules\Providers\Infrastructure\Sources\TheMuse\TheMuseProvider;
use App\Modules\Providers\Infrastructure\Sources\UsaJobs\UsaJobsNormalizer;
use App\Modules\Providers\Infrastructure\Sources\UsaJobs\UsaJobsProvider;
use App\Modules\Providers\Infrastructure\Sources\WeWorkRemotely\WeWorkRemotelyNormalizer;
use App\Modules\Providers\Infrastructure\Sources\WeWorkRemotely\WeWorkRemotelyProvider;
use App\Modules\Providers\Infrastructure\Sources\WorkingNomads\WorkingNomadsNormalizer;
use App\Modules\Providers\Infrastructure\Sources\WorkingNomads\WorkingNomadsProvider;

$serpApi = env('GOOGLE_FOR_JOBS_DRIVER') === 'serpapi';

return [

    /*
    |--------------------------------------------------------------------------
    | Freshness
    |--------------------------------------------------------------------------
    |
    | Postings older than this are skipped at ingestion, closed by the hourly
    | clean-up and never shown in listings.
    |
    */

    'max_age_days' => (int) env('JOBS_MAX_AGE_DAYS', 30),

    'per_page' => (int) env('JOBS_PER_PAGE', 20),

    /*
    |--------------------------------------------------------------------------
    | Accepted work modes
    |--------------------------------------------------------------------------
    |
    | On-site postings are stored, but the listing and alerts leave them out
    | unless the search asks for on-site work or names a country or city.
    |
    */

    'accepted_work_modes' => [WorkMode::Remote->value, WorkMode::Hybrid->value, WorkMode::Onsite->value],

    /*
    |--------------------------------------------------------------------------
    | Classifier
    |--------------------------------------------------------------------------
    |
    | Implementation of WorkModeClassifier. Swap for an LLM-backed one once the
    | AI module exists without touching the ingestion pipeline.
    |
    */

    'classifier' => RuleBasedWorkModeClassifier::class,

    /*
    |--------------------------------------------------------------------------
    | Link checks
    |--------------------------------------------------------------------------
    |
    | Open jobs are re-checked every `interval_days`; a 404/410 closes them.
    |
    */

    'link_check' => [
        'interval_days' => (int) env('JOBS_LINK_CHECK_INTERVAL_DAYS', 3),
        'batch_size' => 200,
        'per_host_per_minute' => 30,
    ],

    /*
    |--------------------------------------------------------------------------
    | Outgoing HTTP
    |--------------------------------------------------------------------------
    */

    'http' => [
        'timeout' => 20,
        'connect_timeout' => 10,
        'retries' => 3,
        'retry_base_ms' => 500,
        // Throttling waits at most this long before failing the request.
        'max_throttle_wait_seconds' => 60,
    ],

    /*
    |--------------------------------------------------------------------------
    | Sources
    |--------------------------------------------------------------------------
    |
    | Every source pairs a JobProvider (fetch) with a JobNormalizer (map to the
    | common model). `interval` is the minimum minutes between runs (respect
    | each API's terms), `rate_limit` the requests per minute and `cache_ttl`
    | how long raw responses are reused, in seconds.
    |
    | Adding a source: create the two classes under
    | app/Modules/Providers/Infrastructure/Sources/<Name> and add an entry here.
    |
    */

    'providers' => [

        'remotive' => [
            'enabled' => (bool) env('JOBS_REMOTIVE_ENABLED', true),
            'provider' => RemotiveProvider::class,
            'normalizer' => RemotiveNormalizer::class,
            // Terms: "max. 4 times a day".
            'interval' => 360,
            'rate_limit' => 2,
            'cache_ttl' => 3600,
            'options' => [
                'url' => 'https://remotive.com/api/remote-jobs',
            ],
        ],

        'remoteok' => [
            'enabled' => (bool) env('JOBS_REMOTEOK_ENABLED', true),
            'provider' => RemoteOkProvider::class,
            'normalizer' => RemoteOkNormalizer::class,
            'interval' => 120,
            'rate_limit' => 2,
            'cache_ttl' => 1800,
            'options' => [
                'url' => 'https://remoteok.com/api',
            ],
        ],

        'jobicy' => [
            'enabled' => (bool) env('JOBS_JOBICY_ENABLED', true),
            'provider' => JobicyProvider::class,
            'normalizer' => JobicyNormalizer::class,
            'interval' => 120,
            'rate_limit' => 10,
            'cache_ttl' => 1800,
            'options' => [
                'url' => 'https://jobicy.com/api/v2/remote-jobs',
                'per_page' => 100,
                'max_pages' => 5,
            ],
        ],

        'himalayas' => [
            'enabled' => (bool) env('JOBS_HIMALAYAS_ENABLED', true),
            'provider' => HimalayasProvider::class,
            'normalizer' => HimalayasNormalizer::class,
            'interval' => 120,
            'rate_limit' => 20,
            'cache_ttl' => 1800,
            'options' => [
                'url' => 'https://himalayas.app/jobs/api',
                'per_page' => 20,
                'max_pages' => 50,
            ],
        ],

        'arbeitnow' => [
            'enabled' => (bool) env('JOBS_ARBEITNOW_ENABLED', true),
            'provider' => ArbeitnowProvider::class,
            'normalizer' => ArbeitnowNormalizer::class,
            'interval' => 120,
            'rate_limit' => 10,
            'cache_ttl' => 1800,
            'options' => [
                'url' => 'https://www.arbeitnow.com/api/job-board-api',
                'max_pages' => 5,
            ],
        ],

        'puentetalent' => [
            'enabled' => (bool) env('JOBS_PUENTETALENT_ENABLED', true),
            'provider' => PuenteTalentProvider::class,
            'normalizer' => PuenteTalentNormalizer::class,
            'interval' => 360,
            'rate_limit' => 2,
            'cache_ttl' => 3600,
            'options' => [
                'url' => 'https://puentetalent.com/api/jobs',
                'pages' => 20,
            ],
        ],

        'getonboard' => [
            'enabled' => (bool) env('JOBS_GETONBOARD_ENABLED', true),
            'provider' => GetOnBoardProvider::class,
            'normalizer' => GetOnBoardNormalizer::class,
            'interval' => 240,
            'rate_limit' => 10,
            'cache_ttl' => 1800,
            'options' => [
                'url' => 'https://www.getonbrd.com/api/v0/search/jobs',
                'max_pages' => 5,
            ],
        ],

        'remotelanders' => [
            'enabled' => (bool) env('JOBS_REMOTELANDERS_ENABLED', true),
            'provider' => RemoteLandersProvider::class,
            'normalizer' => RemoteLandersNormalizer::class,
            'interval' => 240,
            'rate_limit' => 10,
            'cache_ttl' => 1800,
            'options' => [
                'url' => 'https://remotelanders.com/api/jobs',
                'max_pages' => 5,
            ],
        ],

        'remotejobsorg' => [
            'enabled' => (bool) env('JOBS_REMOTEJOBSORG_ENABLED', true),
            'provider' => RemoteJobsOrgProvider::class,
            'normalizer' => RemoteJobsOrgNormalizer::class,
            'interval' => 240,
            'rate_limit' => 10,
            'cache_ttl' => 1800,
            'options' => [
                'url' => 'https://remotejobs.org/api/v1/jobs',
                'max_pages' => 6,
            ],
        ],

        'workingnomads' => [
            'enabled' => (bool) env('JOBS_WORKINGNOMADS_ENABLED', true),
            'provider' => WorkingNomadsProvider::class,
            'normalizer' => WorkingNomadsNormalizer::class,
            'interval' => 120,
            'rate_limit' => 10,
            'cache_ttl' => 1800,
            'options' => [
                'url' => 'https://www.workingnomads.com/api/exposed_jobs/',
            ],
        ],

        'weworkremotely' => [
            'enabled' => (bool) env('JOBS_WEWORKREMOTELY_ENABLED', true),
            'provider' => WeWorkRemotelyProvider::class,
            'normalizer' => WeWorkRemotelyNormalizer::class,
            'interval' => 120,
            'rate_limit' => 10,
            'cache_ttl' => 1800,
            'options' => [
                'feeds' => [
                    'https://weworkremotely.com/remote-jobs.rss',
                    'https://weworkremotely.com/categories/remote-programming-jobs.rss',
                    'https://weworkremotely.com/categories/remote-full-stack-programming-jobs.rss',
                    'https://weworkremotely.com/categories/remote-front-end-programming-jobs.rss',
                    'https://weworkremotely.com/categories/remote-back-end-programming-jobs.rss',
                    'https://weworkremotely.com/categories/remote-devops-sysadmin-jobs.rss',
                    'https://weworkremotely.com/categories/remote-design-jobs.rss',
                    'https://weworkremotely.com/categories/remote-product-jobs.rss',
                    'https://weworkremotely.com/categories/remote-customer-support-jobs.rss',
                    'https://weworkremotely.com/categories/remote-sales-and-marketing-jobs.rss',
                ],
            ],
        ],

        'adzuna' => [
            // Free key at https://developer.adzuna.com
            'enabled' => (bool) env('JOBS_ADZUNA_ENABLED', env('ADZUNA_APP_ID') !== null && env('ADZUNA_APP_ID') !== ''),
            'provider' => AdzunaProvider::class,
            'normalizer' => AdzunaNormalizer::class,
            'interval' => 360,
            'rate_limit' => 20,
            'cache_ttl' => 3600,
            'options' => [
                'app_id' => env('ADZUNA_APP_ID'),
                'app_key' => env('ADZUNA_APP_KEY'),
                'countries' => array_filter(explode(',', (string) env('ADZUNA_COUNTRIES', 'gb,us,de,es,fr,nl,ca,au,br'))),
                'what' => 'remote',
                'per_page' => 50,
                'max_pages' => 2,
            ],
        ],

        'jooble' => [
            // Free key at https://jooble.org/api/about
            'enabled' => (bool) env('JOBS_JOOBLE_ENABLED', env('JOOBLE_API_KEY') !== null && env('JOOBLE_API_KEY') !== ''),
            'provider' => JoobleProvider::class,
            'normalizer' => JoobleNormalizer::class,
            'interval' => 360,
            'rate_limit' => 10,
            'cache_ttl' => 3600,
            'options' => [
                'api_key' => env('JOOBLE_API_KEY'),
                'keywords' => 'remote',
                'max_pages' => 3,
            ],
        ],

        'jsearch' => [
            // Google for Jobs. Driver "jsearch" (key at https://app.openwebninja.com, free plan 200 requests a
            // month) or "serpapi" (key at https://serpapi.com/manage-api-key, free plan 250). Never add a card:
            // the caps below keep each one inside its free plan.
            'enabled' => (bool) env('JOBS_JSEARCH_ENABLED', ! empty(env($serpApi ? 'SERPAPI_API_KEY' : 'JSEARCH_API_KEY'))),
            'provider' => $serpApi ? SerpApiProvider::class : JSearchProvider::class,
            'normalizer' => $serpApi ? SerpApiNormalizer::class : JSearchNormalizer::class,
            'interval' => 1440,
            'monthly_limit' => $serpApi ? 250 : 200,
            'daily_limit' => $serpApi ? 8 : 6,
            'search_sample' => true,
            'quota_resets_on' => env('JSEARCH_QUOTA_RESETS_ON'),
            'quota_days' => 30,
            'rate_limit' => 10,
            'cache_ttl' => 21600,
            'options' => [
                'api_key' => env($serpApi ? 'SERPAPI_API_KEY' : 'JSEARCH_API_KEY'),
                'query' => env('JSEARCH_QUERY', 'remote developer'),
                'location' => env('JSEARCH_LOCATION'),
                'country' => env('JSEARCH_COUNTRY'),
                'num_pages' => 1,
            ],
        ],

        'googlejobs' => [
            // Same OpenWeb Ninja account key as JSearch. 100 requests per 31-day window;
            // set GOOGLEJOBS_QUOTA_RESETS_ON (a date from the dashboard) so the window matches the plan.
            'enabled' => (bool) env('JOBS_GOOGLEJOBS_ENABLED', env('GOOGLEJOBS_API_KEY', env('JSEARCH_API_KEY')) !== null && env('GOOGLEJOBS_API_KEY', env('JSEARCH_API_KEY')) !== ''),
            'provider' => GoogleJobsProvider::class,
            'normalizer' => JSearchNormalizer::class,
            'interval' => 1440,
            'monthly_limit' => 100,
            'daily_limit' => 3,
            'search_sample' => true,
            'quota_resets_on' => env('GOOGLEJOBS_QUOTA_RESETS_ON'),
            'quota_days' => 31,
            'rate_limit' => 10,
            'cache_ttl' => 21600,
            'options' => [
                'api_key' => env('GOOGLEJOBS_API_KEY', env('JSEARCH_API_KEY')),
                'query' => env('GOOGLEJOBS_QUERY', 'remote developer'),
                'num_pages' => 1,
            ],
        ],

        'linkedin' => [
            // Same OpenWeb Ninja account key as JSearch. 200 requests per 30-day window.
            'enabled' => (bool) env('JOBS_LINKEDIN_ENABLED', env('LINKEDIN_API_KEY', env('JSEARCH_API_KEY')) !== null && env('LINKEDIN_API_KEY', env('JSEARCH_API_KEY')) !== ''),
            'provider' => LinkedInProvider::class,
            'normalizer' => JSearchNormalizer::class,
            'interval' => 1440,
            'monthly_limit' => 200,
            'daily_limit' => 6,
            'search_sample' => true,
            'quota_resets_on' => env('LINKEDIN_QUOTA_RESETS_ON'),
            'quota_days' => 30,
            'rate_limit' => 10,
            'cache_ttl' => 21600,
            'options' => [
                'api_key' => env('LINKEDIN_API_KEY', env('JSEARCH_API_KEY')),
                'query' => env('LINKEDIN_QUERY', 'remote developer'),
                'num_pages' => 1,
            ],
        ],

        'bingjobs' => [
            // Same OpenWeb Ninja account key as JSearch. 200 requests per 30-day window.
            'enabled' => (bool) env('JOBS_BINGJOBS_ENABLED', env('BINGJOBS_API_KEY', env('JSEARCH_API_KEY')) !== null && env('BINGJOBS_API_KEY', env('JSEARCH_API_KEY')) !== ''),
            'provider' => BingJobsProvider::class,
            'normalizer' => JSearchNormalizer::class,
            'interval' => 1440,
            'monthly_limit' => 200,
            'daily_limit' => 6,
            'search_sample' => true,
            'quota_resets_on' => env('BINGJOBS_QUOTA_RESETS_ON'),
            'quota_days' => 30,
            'rate_limit' => 5,
            'cache_ttl' => 21600,
            'options' => [
                'api_key' => env('BINGJOBS_API_KEY', env('JSEARCH_API_KEY')),
                'query' => env('BINGJOBS_QUERY', 'remote developer'),
                'num_pages' => 1,
            ],
        ],

        // Public ATS boards: one request per company listed in the ats_companies table.

        'themuse' => [
            // Works without a key (500 requests/hour); a free key at https://www.themuse.com/developers/api/v2 raises it to 3,600.
            'enabled' => (bool) env('JOBS_THEMUSE_ENABLED', true),
            'provider' => TheMuseProvider::class,
            'normalizer' => TheMuseNormalizer::class,
            'interval' => 360,
            'rate_limit' => 10,
            'cache_ttl' => 3600,
            'options' => [
                'url' => 'https://www.themuse.com/api/public/jobs',
                'api_key' => env('THEMUSE_API_KEY'),
                'max_pages' => 5,
            ],
        ],

        'arbetsformedlingen' => [
            // Swedish public employment service, open data without a key.
            'enabled' => (bool) env('JOBS_ARBETSFORMEDLINGEN_ENABLED', true),
            'provider' => ArbetsformedlingenProvider::class,
            'normalizer' => ArbetsformedlingenNormalizer::class,
            'interval' => 360,
            'rate_limit' => 10,
            'cache_ttl' => 3600,
            'options' => [
                'url' => 'https://jobsearch.api.jobtechdev.se/search',
                'per_page' => 100,
                'max_pages' => 3,
            ],
        ],

        'reed' => [
            // Free key at https://www.reed.co.uk/developers
            'enabled' => (bool) env('JOBS_REED_ENABLED', env('REED_API_KEY') !== null && env('REED_API_KEY') !== ''),
            'provider' => ReedProvider::class,
            'normalizer' => ReedNormalizer::class,
            'interval' => 360,
            'rate_limit' => 10,
            'cache_ttl' => 3600,
            'options' => [
                'url' => 'https://www.reed.co.uk/api/1.0/search',
                'api_key' => env('REED_API_KEY'),
                'keywords' => 'remote',
                'per_page' => 100,
                'max_pages' => 3,
            ],
        ],

        'usajobs' => [
            // Free key at https://developer.usajobs.gov/apirequest; the email is the one used to request it.
            'enabled' => (bool) env('JOBS_USAJOBS_ENABLED', env('USAJOBS_API_KEY') !== null && env('USAJOBS_API_KEY') !== ''),
            'provider' => UsaJobsProvider::class,
            'normalizer' => UsaJobsNormalizer::class,
            'interval' => 720,
            'rate_limit' => 10,
            'cache_ttl' => 3600,
            'options' => [
                'url' => 'https://data.usajobs.gov/api/search',
                'api_key' => env('USAJOBS_API_KEY'),
                'email' => env('USAJOBS_EMAIL'),
                'per_page' => 100,
                'max_pages' => 3,
            ],
        ],

        'francetravail' => [
            // Free registration at https://francetravail.io (API "Offres d'emploi"); the source must be cited.
            'enabled' => (bool) env('JOBS_FRANCETRAVAIL_ENABLED', env('FRANCETRAVAIL_CLIENT_ID') !== null && env('FRANCETRAVAIL_CLIENT_ID') !== ''),
            'provider' => FranceTravailProvider::class,
            'normalizer' => FranceTravailNormalizer::class,
            'interval' => 360,
            'rate_limit' => 5,
            'cache_ttl' => 3600,
            'options' => [
                'token_url' => 'https://entreprise.francetravail.fr/connexion/oauth2/access_token?realm=%2Fpartenaire',
                'url' => 'https://api.francetravail.io/partenaire/offresdemploi/v2/offres/search',
                'client_id' => env('FRANCETRAVAIL_CLIENT_ID'),
                'client_secret' => env('FRANCETRAVAIL_CLIENT_SECRET'),
                'max_pages' => 3,
            ],
        ],

        'greenhouse' => [
            'enabled' => (bool) env('JOBS_GREENHOUSE_ENABLED', true),
            'provider' => GreenhouseProvider::class,
            'normalizer' => GreenhouseNormalizer::class,
            'interval' => 180,
            'rate_limit' => 60,
            'cache_ttl' => 1800,
            'options' => [
                'url' => 'https://boards-api.greenhouse.io/v1/boards/{company}/jobs?content=true',
            ],
        ],

        'lever' => [
            'enabled' => (bool) env('JOBS_LEVER_ENABLED', true),
            'provider' => LeverProvider::class,
            'normalizer' => LeverNormalizer::class,
            'interval' => 180,
            'rate_limit' => 60,
            'cache_ttl' => 1800,
            'options' => [
                'url' => 'https://api.lever.co/v0/postings/{company}?mode=json',
            ],
        ],

        'ashby' => [
            'enabled' => (bool) env('JOBS_ASHBY_ENABLED', true),
            'provider' => AshbyProvider::class,
            'normalizer' => AshbyNormalizer::class,
            'interval' => 180,
            'rate_limit' => 60,
            'cache_ttl' => 1800,
            'options' => [
                'url' => 'https://api.ashbyhq.com/posting-api/job-board/{company}?includeCompensation=true',
            ],
        ],

        'workable' => [
            'enabled' => (bool) env('JOBS_WORKABLE_ENABLED', true),
            'provider' => WorkableProvider::class,
            'normalizer' => WorkableNormalizer::class,
            'interval' => 180,
            'rate_limit' => 30,
            'cache_ttl' => 1800,
            'options' => [
                'url' => 'https://apply.workable.com/api/v1/widget/accounts/{company}?details=true',
            ],
        ],

        'smartrecruiters' => [
            'enabled' => (bool) env('JOBS_SMARTRECRUITERS_ENABLED', true),
            'provider' => SmartRecruitersProvider::class,
            'normalizer' => SmartRecruitersNormalizer::class,
            'interval' => 360,
            'rate_limit' => 60,
            'cache_ttl' => 3600,
            'options' => [
                'list_url' => 'https://api.smartrecruiters.com/v1/companies/{company}/postings',
                'detail_url' => 'https://api.smartrecruiters.com/v1/companies/{company}/postings/{id}',
                'per_page' => 100,
                'max_pages' => 5,
            ],
        ],

    ],

];
