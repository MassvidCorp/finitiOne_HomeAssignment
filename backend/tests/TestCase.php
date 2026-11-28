<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    private const string TEST_DATABASE = 'marketplace_test';

    /**
     * Runs before RefreshDatabase and the other database traits: a test must never touch the dev
     * database, because RefreshDatabase drops every table it finds.
     *
     * @return array<class-string, class-string>
     */
    #[\Override]
    protected function setUpTraits(): array
    {
        $database = config('database.connections.' . config('database.default') . '.database');

        if ($database !== self::TEST_DATABASE) {
            throw new RuntimeException(
                "Refusing to run tests against database [{$database}]; expected [" . self::TEST_DATABASE . '].',
            );
        }

        return parent::setUpTraits();
    }
}
