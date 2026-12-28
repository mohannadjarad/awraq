<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database for local development and demos.
     *
     * 1. The system template library (12 bilingual templates).
     * 2. The demo office "Noor Accounting Office" with realistic clients,
     *    requests, files, portal links, reminders and activity logs.
     *
     * Demo accounts: owner@awraq.test / password and member@awraq.test / password.
     *
     * Never run this seeder in production: it creates accounts with known
     * passwords. Production only needs `php artisan migrate --force`.
     */
    public function run(): void
    {
        $this->call([
            TemplatePackSeeder::class,
            DemoOfficeSeeder::class,
        ]);
    }
}
