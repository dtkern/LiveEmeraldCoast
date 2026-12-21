<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use RuntimeException;

/**
 * Base of every Feature test: each one starts from a clean
 * liveemeraldcoast_test database. RefreshDatabase is used here, not through
 * Pest's ->use(), so that beforeRefreshingDatabase() below overrides the
 * trait's empty hook.
 */
abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    /**
     * The only database RefreshDatabase may wipe, plus the per-process copies
     * `php artisan test --parallel` creates from it (`liveemeraldcoast_test_test_<n>`).
     */
    private const string TEST_DATABASE = 'liveemeraldcoast_test';

    private const string TEST_DATABASE_PATTERN = '/^liveemeraldcoast_test(_test_\d+)?$/';

    /**
     * The suite never touches the network: any HTTP call without a matching
     * Http::fake() throws a StrayRequestException. Pages render without the
     * Vite manifest (the assets are built in the image, not in the checkout).
     * Sleeps are faked, so a source's retry backoff costs no time.
     */
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Sleep::fake();
        $this->withoutVite();
    }

    /**
     * Runs before RefreshDatabase's migrate:fresh. A cached configuration
     * (bootstrap/cache/config.php) ignores phpunit.xml and .env.testing, so
     * the refresh would wipe the dev database: refuse it, and refuse any
     * database other than liveemeraldcoast_test.
     */
    protected function beforeRefreshingDatabase(): void
    {
        if ($this->app->configurationIsCached()) {
            throw new RuntimeException(
                'The configuration is cached (bootstrap/cache/config.php), so the tests would run against the dev database. Run `php artisan config:clear` first.'
            );
        }

        $databaseName = DB::connection()->getDatabaseName();

        if (preg_match(self::TEST_DATABASE_PATTERN, $databaseName) !== 1) {
            throw new RuntimeException(sprintf(
                'RefreshDatabase refused to wipe "%s": tests only run against %s.',
                $databaseName,
                self::TEST_DATABASE,
            ));
        }
    }
}
