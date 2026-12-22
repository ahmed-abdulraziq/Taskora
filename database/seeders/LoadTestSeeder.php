<?php

namespace Database\Seeders;

use Database\Seeders\Demo\DemoCompany;
use Illuminate\Database\Seeder;

/**
 * Many companies full of data, to see how the app holds up (T-415):
 * 300 by default (SEED_COMPANIES to change it), six in ten small, three
 * medium and one large, two thirds in Arabic. Measure the pages after
 * with `php artisan taskora:perf`.
 */
class LoadTestSeeder extends Seeder
{
    /** Leaves room for the demo companies' people. */
    private const FIRST_INDEX = 1000;

    public function run(DemoCompany $builder): void
    {
        $count = max(1, (int) (config('taskora.seed_companies') ?? 300));
        $bar = $this->command->getOutput()->createProgressBar($count);
        $started = microtime(true);

        for ($i = 0; $i < $count; $i++) {
            $size = match (true) {
                $i % 10 === 0 => 'large',
                $i % 10 <= 3 => 'medium',
                default => 'small',
            };

            $builder->build(self::FIRST_INDEX + $i, $size, $i % 3 === 2 ? 'en' : 'ar');
            $bar->advance();
        }

        $bar->finish();
        $this->command->newLine();
        $this->command->info(sprintf('Seeded %d companies in %.0f seconds.', $count, microtime(true) - $started));
    }
}
