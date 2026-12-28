<?php

namespace App\Console\Commands;

use App\Actions\Billing\ActivatePlan;
use App\Models\Office;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Throwable;

class ActivateOfficeCommand extends Command
{
    protected $signature = 'office:activate
        {office : Office ID, slug, or owner email}
        {--plan=pro : Plan key (starter, pro, firm)}
        {--months=1 : Number of months to activate (extends an active plan)}
        {--until= : Explicit end date (YYYY-MM-DD, office timezone); overrides --months}';

    protected $description = 'Manually activate a paid plan for an office (design partners / manual invoices)';

    public function handle(ActivatePlan $activatePlan): int
    {
        $office = $this->findOffice((string) $this->argument('office'));

        if (! $office) {
            $this->error(__('app.commands.office_not_found', ['office' => (string) $this->argument('office')]));

            return self::FAILURE;
        }

        $plan = strtolower(trim((string) $this->option('plan')));
        $plans = array_keys((array) config('plans.plans', []));

        if ($plan === '' || ! in_array($plan, $plans, true)) {
            $this->error(__('app.commands.activate_invalid_plan', ['plan' => $plan, 'plans' => implode(', ', $plans)]));

            return self::FAILURE;
        }

        $endsAt = $this->resolveEndDate($office, $plan);

        if ($endsAt === false) {
            return self::FAILURE;
        }

        $office = $activatePlan->handle($office, $plan, $endsAt);

        $planConfig = (array) config("plans.plans.{$plan}");
        $planName = app()->getLocale() === 'ar' ? $planConfig['name_ar'] : $planConfig['name_en'];
        $timezone = $office->timezone ?: 'UTC';
        $date = $office->plan_ends_at
            ? $office->plan_ends_at->copy()->timezone($timezone)->locale(app()->getLocale())->translatedFormat('j F Y')
            : __('app.billing.no_end_date');

        $this->info(__('app.commands.office_activated', [
            'plan' => $planName,
            'office' => $office->name,
            'date' => $date,
        ]));

        return self::SUCCESS;
    }

    private function findOffice(string $needle): ?Office
    {
        $needle = trim($needle);

        if ($needle === '') {
            return null;
        }

        $office = Office::query()->where('slug', $needle)->first();

        if (! $office && ctype_digit($needle)) {
            $office = Office::query()->find((int) $needle);
        }

        if (! $office) {
            $user = User::query()->whereRaw('lower(email) = ?', [mb_strtolower($needle)])->first();
            $office = $user?->office;
        }

        return $office;
    }

    /**
     * Returns the UTC end of the paid period, or false after printing an error.
     */
    private function resolveEndDate(Office $office, string $plan): CarbonInterface|false|null
    {
        $until = trim((string) $this->option('until'));

        if ($until !== '') {
            $timezone = $office->timezone ?: 'UTC';

            try {
                $date = Carbon::createFromFormat('!Y-m-d', $until, $timezone);
            } catch (Throwable) {
                $date = null;
            }

            if (! $date || $date->format('Y-m-d') !== $until) {
                $this->error(__('app.commands.activate_invalid_until'));

                return false;
            }

            $endOfDay = $date->endOfDay();

            if (! $endOfDay->isFuture()) {
                $this->error(__('app.commands.activate_invalid_until'));

                return false;
            }

            return $endOfDay->utc();
        }

        $months = trim((string) $this->option('months'));
        $minMonths = (int) config('plans.min_months', 1);
        $maxMonths = (int) config('plans.max_months', 36);

        if (! ctype_digit($months) || (int) $months < $minMonths || (int) $months > $maxMonths) {
            $this->error(__('app.commands.activate_invalid_months', ['min' => $minMonths, 'max' => $maxMonths]));

            return false;
        }

        // Adding months to an active plan extends it from its current end date;
        // otherwise the new period starts now. A different plan starts a fresh
        // period from now.
        $base = $office->plan === $plan && $office->plan_ends_at !== null && $office->plan_ends_at->isFuture()
            ? $office->plan_ends_at->copy()
            : now()->utc();

        return $base->addMonthsNoOverflow((int) $months)->utc();
    }
}
