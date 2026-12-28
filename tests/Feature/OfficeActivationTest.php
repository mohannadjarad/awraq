<?php

namespace Tests\Feature;

use App\Actions\Billing\ActivatePlan;
use App\Enums\ActivityEvent;
use App\Mail\TrialEndingMail;
use App\Models\ActivityLog;
use App\Models\Office;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use InvalidArgumentException;
use Tests\TestCase;

class OfficeActivationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        app()->setLocale('en');
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array{0: Office, 1: User}
     */
    private function office(array $attributes = [], string $ownerEmail = 'owner@awraq.test', string $ownerLocale = 'en'): array
    {
        $office = Office::factory()->create(array_merge([
            'name' => 'Awraq Accounting',
            'slug' => 'awraq-accounting',
            'country' => 'sa',
            'timezone' => 'Asia/Riyadh',
        ], $attributes));

        $owner = User::factory()->ownerOf($office)->create([
            'email' => $ownerEmail,
            'locale' => $ownerLocale,
        ]);

        return [$office, $owner];
    }

    public function test_activates_a_trial_office_by_slug_with_one_month_of_pro_by_default(): void
    {
        $this->travelTo(Carbon::parse('2026-12-28 10:00:00', 'UTC'));

        [$office] = $this->office([
            'trial_ends_at' => now()->addDays(2),
            'plan' => null,
        ]);

        $this->artisan('office:activate', ['office' => 'awraq-accounting'])
            ->expectsOutput(__('app.commands.office_activated', [
                'plan' => 'Pro',
                'office' => 'Awraq Accounting',
                'date' => '28 January 2027',
            ]))
            ->assertSuccessful();

        $fresh = $office->fresh();

        $this->assertSame('pro', $fresh->plan);
        $this->assertSame('2027-01-28 10:00:00', $fresh->plan_ends_at->utc()->format('Y-m-d H:i:s'));
        $this->assertTrue($fresh->isOnPlan());
        $this->assertFalse($fresh->isOnTrial());
        $this->assertFalse($fresh->isReadOnly());
        $this->assertTrue($fresh->hasExpiredPlan() === false);
        $this->assertSame('pro', $fresh->currentPlanKey());
        $this->assertSame('manual', $fresh->settings['plan_activation'] ?? null);
        $this->assertSame('2026-12-28T10:00:00+00:00', $fresh->settings['plan_activated_at'] ?? null);

        // Paid plans are never treated as trials, so trial-ending emails stop.
        $this->artisan('billing:notify-trial-ending')
            ->expectsOutput(__('app.commands.trial_notified', ['count' => 0]))
            ->assertSuccessful();
        Mail::assertNotQueued(TrialEndingMail::class);

        // The activation is recorded in the audit trail as a system event.
        $log = ActivityLog::withoutGlobalScopes()
            ->where('office_id', $office->id)
            ->where('event', ActivityEvent::PlanActivated)
            ->sole();

        $this->assertNull($log->request_id);
        $this->assertSame('system', $log->actor_type);
        $this->assertNull($log->actor_id);
        $this->assertSame('pro', $log->properties['plan']);
        $this->assertSame('manual', $log->properties['source']);
        $this->assertSame('2027-01-28T10:00:00+00:00', $log->properties['plan_ends_at']);
        $this->assertSame(__('app.events.plan.activated', locale: 'en'), $log->event->label());
    }

    public function test_office_can_be_looked_up_by_owner_email_or_id_and_months_control_the_period(): void
    {
        $this->travelTo(Carbon::parse('2026-12-28 10:00:00', 'UTC'));

        [$byEmail] = $this->office([
            'slug' => 'email-office',
            'name' => 'Email Office',
            'trial_ends_at' => now()->addDays(5),
        ]);
        $byId = Office::factory()->create([
            'slug' => 'id-office',
            'name' => 'Id Office',
            'timezone' => 'Africa/Cairo',
            'trial_ends_at' => now()->subDay(),
        ]);

        $this->artisan('office:activate', [
            'office' => 'Owner@Awraq.Test',
            '--plan' => 'starter',
            '--months' => '3',
        ])->expectsOutput(__('app.commands.office_activated', [
            'plan' => 'Starter',
            'office' => 'Email Office',
            'date' => '28 March 2027',
        ]))->assertSuccessful();

        $this->assertSame('starter', $byEmail->fresh()->plan);
        $this->assertSame('2027-03-28 10:00:00', $byEmail->fresh()->plan_ends_at->utc()->format('Y-m-d H:i:s'));

        // An expired-trial office (read-only) becomes writable again when activated by ID.
        $this->assertTrue($byId->isReadOnly());

        $this->artisan('office:activate', [
            'office' => (string) $byId->id,
            '--plan' => 'firm',
            '--months' => '2',
        ])->expectsOutput(__('app.commands.office_activated', [
            'plan' => 'Firm',
            'office' => 'Id Office',
            'date' => '28 February 2027',
        ]))->assertSuccessful();

        $byId = $byId->fresh();

        $this->assertFalse($byId->isReadOnly());
        $this->assertTrue($byId->isOnPlan());
        $this->assertSame('firm', $byId->currentPlanKey());
        $this->assertSame('2027-02-28 10:00:00', $byId->plan_ends_at->utc()->format('Y-m-d H:i:s'));

        // A read-only owner can create clients again after reactivation.
        $owner = User::factory()->ownerOf($byId)->create(['locale' => 'en']);

        $this->actingAs($owner)->post(route('app.clients.store'), [
            'name' => 'New Client',
            'email' => 'new@example.test',
        ])->assertRedirect(route('app.clients.index'))->assertSessionHas('success');

        $this->assertDatabaseHas('clients', ['office_id' => $byId->id, 'name' => 'New Client']);
    }

    public function test_until_sets_the_end_of_day_in_the_office_timezone(): void
    {
        $this->travelTo(Carbon::parse('2026-12-28 10:00:00', 'UTC'));

        [$office] = $this->office(['trial_ends_at' => now()->addDay()]);

        $this->artisan('office:activate', [
            'office' => 'awraq-accounting',
            '--plan' => 'pro',
            '--until' => '2027-03-31',
        ])->expectsOutput(__('app.commands.office_activated', [
            'plan' => 'Pro',
            'office' => 'Awraq Accounting',
            'date' => '31 March 2027',
        ]))->assertSuccessful();

        // 31 March 2027 23:59:59 in Riyadh (UTC+3) is 20:59:59 UTC.
        $expected = Carbon::parse('2027-03-31 23:59:59', 'Asia/Riyadh')->utc();

        $this->assertSame($expected->format('Y-m-d H:i:s'), $office->fresh()->plan_ends_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-28T10:00:00+00:00', $office->fresh()->settings['plan_activated_at'] ?? null);

        $log = ActivityLog::withoutGlobalScopes()
            ->where('office_id', $office->id)
            ->where('event', ActivityEvent::PlanActivated)
            ->sole();

        $this->assertSame($expected->toIso8601String(), $log->properties['plan_ends_at']);

        // A date in another timezone (Cairo, UTC+2) ends at 22:59:59 UTC.
        [$cairo] = $this->office([
            'slug' => 'cairo-office',
            'name' => 'Cairo Office',
            'country' => 'eg',
            'timezone' => 'Africa/Cairo',
            'trial_ends_at' => now()->addDay(),
        ], 'cairo@awraq.test');

        $this->artisan('office:activate', [
            'office' => 'cairo-office',
            '--plan' => 'starter',
            '--until' => '2027-03-31',
        ])->assertSuccessful();

        $this->assertSame(
            Carbon::parse('2027-03-31 23:59:59', 'Africa/Cairo')->utc()->format('Y-m-d H:i:s'),
            $cairo->fresh()->plan_ends_at->utc()->format('Y-m-d H:i:s'),
        );
    }

    public function test_extending_an_active_plan_adds_months_from_its_current_end_date(): void
    {
        $this->travelTo(Carbon::parse('2026-12-28 10:00:00', 'UTC'));

        [$office] = $this->office([
            'trial_ends_at' => now()->subDays(60),
            'plan' => 'pro',
            'plan_ends_at' => Carbon::parse('2027-01-15 10:00:00', 'UTC'),
        ]);

        // Same plan: 2 more months are added to the existing end date.
        $this->artisan('office:activate', [
            'office' => 'awraq-accounting',
            '--plan' => 'pro',
            '--months' => '2',
        ])->expectsOutput(__('app.commands.office_activated', [
            'plan' => 'Pro',
            'office' => 'Awraq Accounting',
            'date' => '15 March 2027',
        ]))->assertSuccessful();

        $this->assertSame('2027-03-15 10:00:00', $office->fresh()->plan_ends_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('pro', $office->fresh()->plan);

        // Switching plans starts a fresh period from now.
        $this->artisan('office:activate', [
            'office' => 'awraq-accounting',
            '--plan' => 'firm',
            '--months' => '1',
        ])->expectsOutput(__('app.commands.office_activated', [
            'plan' => 'Firm',
            'office' => 'Awraq Accounting',
            'date' => '28 January 2027',
        ]))->assertSuccessful();

        $fresh = $office->fresh();

        $this->assertSame('firm', $fresh->plan);
        $this->assertSame('2027-01-28 10:00:00', $fresh->plan_ends_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('firm', $fresh->settings['plan_activated_plan'] ?? null);

        $this->assertSame(
            2,
            ActivityLog::withoutGlobalScopes()
                ->where('office_id', $office->id)
                ->where('event', ActivityEvent::PlanActivated)
                ->count(),
        );
    }

    public function test_a_previously_expired_paid_plan_can_be_renewed(): void
    {
        $this->travelTo(Carbon::parse('2026-12-28 10:00:00', 'UTC'));

        [$office] = $this->office([
            'trial_ends_at' => now()->subDays(90),
            'plan' => 'pro',
            'plan_ends_at' => now()->subDay(),
        ]);

        $this->assertTrue($office->isReadOnly());
        $this->assertTrue($office->hasExpiredPlan());

        $this->artisan('office:activate', [
            'office' => 'awraq-accounting',
            '--plan' => 'pro',
        ])->assertSuccessful();

        $fresh = $office->fresh();

        $this->assertFalse($fresh->isReadOnly());
        $this->assertFalse($fresh->hasExpiredPlan());
        $this->assertSame('pro', $fresh->currentPlanKey());
        $this->assertSame('2027-01-28 10:00:00', $fresh->plan_ends_at->utc()->format('Y-m-d H:i:s'));
    }

    public function test_invalid_input_fails_without_changing_the_office(): void
    {
        $this->travelTo(Carbon::parse('2026-12-28 10:00:00', 'UTC'));

        [$office] = $this->office([
            'trial_ends_at' => now()->addDays(7),
            'plan' => null,
            'plan_ends_at' => null,
        ]);

        $this->artisan('office:activate', ['office' => 'missing-office'])
            ->expectsOutput(__('app.commands.office_not_found', ['office' => 'missing-office']))
            ->assertFailed();

        $this->artisan('office:activate', ['office' => 'someone@example.test'])
            ->expectsOutput(__('app.commands.office_not_found', ['office' => 'someone@example.test']))
            ->assertFailed();

        $this->artisan('office:activate', ['office' => 'awraq-accounting', '--plan' => 'enterprise'])
            ->expectsOutput(__('app.commands.activate_invalid_plan', ['plan' => 'enterprise', 'plans' => 'starter, pro, firm']))
            ->assertFailed();

        foreach (['0', '37', 'abc', '-1', '1.5'] as $months) {
            $this->artisan('office:activate', [
                'office' => 'awraq-accounting',
                '--plan' => 'pro',
                '--months' => $months,
            ])->expectsOutput(__('app.commands.activate_invalid_months', ['min' => 1, 'max' => 36]))
                ->assertFailed();
        }

        foreach (['2026-12-27', '2026-02-30', '2026-13-01', '31-03-2027', 'not-a-date'] as $until) {
            $this->artisan('office:activate', [
                'office' => 'awraq-accounting',
                '--plan' => 'pro',
                '--until' => $until,
            ])->expectsOutput(__('app.commands.activate_invalid_until'))
                ->assertFailed();
        }

        $fresh = $office->fresh();

        $this->assertNull($fresh->plan);
        $this->assertNull($fresh->plan_ends_at);
        $this->assertTrue($fresh->isOnTrial());
        $this->assertSame(0, ActivityLog::withoutGlobalScopes()->where('event', ActivityEvent::PlanActivated)->count());
    }

    public function test_activate_plan_action_rejects_unknown_plans_and_supports_open_ended_plans(): void
    {
        $this->travelTo(Carbon::parse('2026-12-28 10:00:00', 'UTC'));

        [$office] = $this->office(['trial_ends_at' => now()->addDays(3)]);

        try {
            app(ActivatePlan::class)->handle($office, 'gold');
            $this->fail('An unknown plan should be rejected.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('gold', $exception->getMessage());
        }

        $this->assertNull($office->fresh()->plan);

        $activated = app(ActivatePlan::class)->handle($office->fresh(), 'starter', null);

        $this->assertSame('starter', $activated->plan);
        $this->assertNull($activated->plan_ends_at);
        $this->assertTrue($activated->isOnPlan());
        $this->assertSame('starter', $activated->currentPlanKey());
        $this->assertFalse($activated->isReadOnly());

        $log = ActivityLog::withoutGlobalScopes()
            ->where('office_id', $office->id)
            ->where('event', ActivityEvent::PlanActivated)
            ->sole();

        $this->assertArrayNotHasKey('plan_ends_at', $log->properties);

        // Open-ended plan: paying months later sets an end date from now.
        $this->artisan('office:activate', [
            'office' => 'awraq-accounting',
            '--plan' => 'starter',
            '--months' => '1',
        ])->assertSuccessful();

        $this->assertSame('2027-01-28 10:00:00', $office->fresh()->plan_ends_at->utc()->format('Y-m-d H:i:s'));
    }
}
