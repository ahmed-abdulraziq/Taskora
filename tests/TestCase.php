<?php

namespace Tests;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Fortify\Features;

abstract class TestCase extends BaseTestCase
{
    /**
     * Relations a test loaded lazily (H14).
     *
     * @var list<string>
     */
    private static array $lazyLoads = [];

    protected function setUp(): void
    {
        parent::setUp();

        // Lazy loading is off outside production. Its exception becomes a
        // 500 that a test which doesn't check the response never sees, so
        // each one is written down here, the code goes on, and the test
        // fails at the end with the list.
        self::$lazyLoads = [];
        Model::handleLazyLoadingViolationUsing(function (Model $model, string $relation): void {
            if ($model->exists && ! $model->wasRecentlyCreated) {
                self::$lazyLoads[] = $model::class.'::'.$relation;
            }
        });
    }

    protected function assertPostConditions(): void
    {
        $lazy = array_values(array_unique(self::$lazyLoads));
        self::$lazyLoads = [];

        $this->assertSame([], $lazy, 'Relations loaded lazily. Load them with with() or load() first.');
    }

    protected function tearDown(): void
    {
        Model::handleLazyLoadingViolationUsing(null);

        parent::tearDown();
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
