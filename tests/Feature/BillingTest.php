<?php

namespace Tests\Feature;

use App\Enums\ItemType;
use App\Models\Client;
use App\Models\DocumentFile;
use App\Models\DocumentRequest;
use App\Models\Office;
use App\Models\RequestItem;
use App\Models\Template;
use App\Models\TemplateItem;
use App\Models\User;
use App\Support\PlanLimits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BillingTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_login_from_billing(): void
    {
        $this->get(route('app.billing.index'))->assertRedirect(route('login'));
    }

    public function test_office_members_can_open_billing_and_the_arabic_page_renders_rtl(): void
    {
        $office = Office::factory()->create([
            'country' => 'eg',
            'timezone' => 'Africa/Cairo',
            'default_locale' => 'ar',
        ]);
        $member = User::factory()->memberOf($office)->create(['locale' => 'ar']);

        $response = $this->actingAs($member)->get(route('app.billing.index'));

        $response->assertOk();
        $response->assertSee('dir="rtl"', false);
        $response->assertSee(__('app.billing.title', locale: 'ar'));
        $response->assertSee(__('app.billing.subtitle', locale: 'ar'));
        $response->assertSee(__('app.billing.status_trial', locale: 'ar'));
        $response->assertSee('الاحترافية');
        $response->assertSee('الأساسية');
        $response->assertSee('المكتب');
        $response->assertSee(__('app.billing.contact_title', locale: 'ar'));
        $response->assertViewHas('currency', 'EGP');
        $response->assertViewHas('plans', function (array $plans): bool {
            return $plans['starter']['price'] === 299
                && $plans['pro']['price'] === 599
                && $plans['firm']['price'] === 1199
                && $plans['pro']['is_current'] === true;
        });
    }

    public function test_trial_office_sees_plan_status_usage_and_manual_activation_instructions(): void
    {
        $this->travelTo(Carbon::parse('2026-12-28 10:00:00', 'UTC'));

        $office = Office::factory()->create([
            'name' => 'Awraq Accounting',
            'country' => 'sa',
            'timezone' => 'Asia/Riyadh',
            'trial_ends_at' => now()->addDays(10),
            'plan' => null,
            'plan_ends_at' => null,
        ]);
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);
        $client = Client::factory()->create(['office_id' => $office->id]);

        $requests = DocumentRequest::factory()->active()->count(3)->create([
            'office_id' => $office->id,
            'client_id' => $client->id,
        ]);
        DocumentRequest::factory()->completed()->create([
            'office_id' => $office->id,
            'client_id' => $client->id,
        ]);

        // 2 GB stored: usage is shown in GB, limits in the trial plan (Pro: 25 GB).
        DocumentFile::factory()->create([
            'office_id' => $office->id,
            'request_id' => $requests->first()->id,
            'size' => 2 * 1024 * 1024 * 1024,
        ]);

        $response = $this->actingAs($owner)->get(route('app.billing.index'));

        $response->assertOk();
        $response->assertSee(__('app.billing.title', locale: 'en'));
        $response->assertSee(__('app.billing.status_trial', locale: 'en'));
        $response->assertSee(__('app.billing.trial_badge', locale: 'en'));
        $response->assertSee(__('app.plans.pro', locale: 'en'));
        $response->assertSee(__('app.billing.trial_days_left', ['days' => 10], locale: 'en'));
        $response->assertSee(__('app.billing.trial_plan_note', ['plan' => 'Pro', 'days' => 14], locale: 'en'));

        // Usage: 1 of 5 users, 3 of 100 active requests (completed ones excluded), 2 GB of 25 GB.
        $response->assertSee(__('app.billing.usage_users', locale: 'en'));
        $response->assertSee(__('app.billing.usage_requests', locale: 'en'));
        $response->assertSee(__('app.billing.usage_storage', locale: 'en'));
        $response->assertSee(__('app.billing.of_limit', ['used' => '1', 'limit' => '5'], locale: 'en'));
        $response->assertSee(__('app.billing.of_limit', ['used' => '3', 'limit' => '100'], locale: 'en'));
        $response->assertSee(__('app.billing.of_limit', ['used' => '2 GB', 'limit' => '25 GB'], locale: 'en'));
        $response->assertSee(__('app.billing.unlimited_clients', locale: 'en'));
        $response->assertSee(__('app.billing.limits_note', locale: 'en'));

        // Plans are priced in the office market currency and the trial plan is marked current.
        $response->assertSee(__('app.billing.plans_subtitle', ['currency' => 'SAR'], locale: 'en'));
        $response->assertSee(__('app.billing.annual_note', locale: 'en'));
        $response->assertViewHas('currency', 'SAR');
        $response->assertViewHas('plans', function (array $plans): bool {
            return $plans['starter']['price'] === 69
                && $plans['pro']['price'] === 149
                && $plans['firm']['price'] === 299
                && $plans['starter']['is_current'] === false
                && $plans['pro']['is_current'] === true
                && $plans['firm']['is_current'] === false;
        });

        // Manual activation instructions and mailto links.
        $response->assertSee(__('app.billing.contact_title', locale: 'en'));
        $response->assertSee(__('app.billing.contact_body', locale: 'en'));
        $response->assertSee(__('app.billing.manual_note', locale: 'en'));
        $response->assertSee(__('app.billing.pdf_note', ['email' => 'hello@awraq.app'], locale: 'en'));
        $response->assertSee('mailto:hello@awraq.app?subject='.rawurlencode('Awraq subscription request — Awraq Accounting'), false);
        $response->assertSee('mailto:hello@awraq.app?subject='.rawurlencode('Awraq subscription request — Awraq Accounting — Starter'), false);
        $response->assertSee('mailto:hello@awraq.app?subject='.rawurlencode('Awraq subscription request — Awraq Accounting — Firm'), false);
        $response->assertDontSee('mailto:hello@awraq.app?subject='.rawurlencode('Awraq subscription request — Awraq Accounting — Pro'), false);
    }

    public function test_plan_prices_follow_the_office_market_currency(): void
    {
        $cases = [
            ['sa', 'Asia/Riyadh', 'SAR', 69, 149, 299],
            ['eg', 'Africa/Cairo', 'EGP', 299, 599, 1199],
            ['other', 'UTC', 'USD', 19, 39, 79],
        ];

        foreach ($cases as [$country, $timezone, $currency, $starter, $pro, $firm]) {
            $office = Office::factory()->create(['country' => $country, 'timezone' => $timezone]);
            $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);

            $response = $this->actingAs($owner)->get(route('app.billing.index'));

            $response->assertOk();
            $response->assertSee(__('app.billing.plans_subtitle', ['currency' => $currency], locale: 'en'));
            $response->assertViewHas('currency', $currency);
            $response->assertViewHas('plans', fn (array $plans): bool => $plans['starter']['price'] === $starter
                && $plans['pro']['price'] === $pro
                && $plans['firm']['price'] === $firm);
        }
    }

    public function test_paid_office_sees_its_active_subscription_and_end_date(): void
    {
        $this->travelTo(Carbon::parse('2026-12-28 10:00:00', 'UTC'));

        $office = Office::factory()->onPlan('starter')->create([
            'timezone' => 'Asia/Riyadh',
            'plan_ends_at' => Carbon::parse('2027-01-15 10:00:00', 'UTC'),
        ]);
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);

        $response = $this->actingAs($owner)->get(route('app.billing.index'));

        $response->assertOk();
        $response->assertSee(__('app.billing.status_active', locale: 'en'));
        $response->assertSee(__('app.billing.active_until', ['date' => '15 January 2027'], locale: 'en'));
        $response->assertDontSee(__('app.billing.status_trial', locale: 'en'));
        $response->assertDontSee(__('app.billing.read_only_title', locale: 'en'));
        $response->assertDontSee(__('app.billing.trial_badge', locale: 'en'));
        $response->assertViewHas('plans', function (array $plans): bool {
            return $plans['starter']['is_current'] === true
                && $plans['pro']['is_current'] === false
                && $plans['firm']['is_current'] === false;
        });

        // A plan without a fixed end date is still active.
        $office->update(['plan_ends_at' => null]);
        $this->actingAs($owner->fresh())->get(route('app.billing.index'))
            ->assertOk()
            ->assertSee(__('app.billing.status_active', locale: 'en'))
            ->assertSee(__('app.billing.no_end_date', locale: 'en'));
    }

    public function test_expired_trial_office_sees_read_only_status_and_can_still_open_billing(): void
    {
        $office = Office::factory()->expiredTrial()->create([
            'timezone' => 'Asia/Riyadh',
            'trial_ends_at' => Carbon::parse('2026-12-20 10:00:00', 'UTC'),
        ]);
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);

        // Read and export stay available for read-only offices.
        $this->actingAs($owner)->get(route('app.dashboard'))->assertOk();
        $this->actingAs($owner)->get(route('app.clients.index'))->assertOk();
        $this->actingAs($owner)->get(route('app.templates.index'))->assertOk();

        $response = $this->actingAs($owner)->get(route('app.billing.index'));

        $response->assertOk();
        $response->assertSee(__('app.billing.read_only_title', locale: 'en'));
        $response->assertSee(__('app.billing.read_only_body', locale: 'en'));
        $response->assertSee(__('app.billing.status_read_only', locale: 'en'));
        $response->assertSee(__('app.plans.none', locale: 'en'));
        $response->assertSee(__('app.billing.trial_ends', ['date' => '20 December 2026'], locale: 'en'));
        $response->assertDontSee(__('app.billing.status_active', locale: 'en'));
        $response->assertViewHas('plans', function (array $plans): bool {
            return collect($plans)->every(fn (array $plan): bool => $plan['is_current'] === false);
        });
        $response->assertViewHas('usage', function (array $usage): bool {
            return $usage['users']['limit'] === 0
                && $usage['active_requests']['limit'] === 0
                && $usage['storage_mb']['limit'] === 0
                && $usage['users']['percent'] === 0
                && $usage['users']['reached'] === false;
        });

        // The page still offers a way to subscribe.
        $response->assertSee(__('app.billing.contact_title', locale: 'en'));
    }

    public function test_expired_paid_plan_is_read_only_and_uses_subscription_ended_messaging(): void
    {
        $office = Office::factory()->expiredPlan('pro')->create([
            'name' => 'Lapsed Office',
            'timezone' => 'Asia/Riyadh',
            'plan_ends_at' => Carbon::parse('2026-12-20 12:00:00', 'UTC'),
        ]);
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);
        $client = Client::factory()->create(['office_id' => $office->id]);

        $this->assertTrue($office->isReadOnly());
        $this->assertTrue($office->hasExpiredPlan());

        $this->actingAs($owner)->get(route('app.billing.index'))
            ->assertOk()
            ->assertSee(__('app.billing.plan_ended_title', locale: 'en'))
            ->assertSee(__('app.billing.plan_ended_body', locale: 'en'))
            ->assertSee(__('app.billing.status_expired', locale: 'en'))
            ->assertSee(__('app.billing.ended_on', ['date' => '20 December 2026'], locale: 'en'))
            ->assertDontSee(__('app.billing.status_active', locale: 'en'));

        $this->actingAs($owner)->get(route('app.dashboard'))
            ->assertOk()
            ->assertSee(__('app.billing.plan_ended_title', locale: 'en'))
            ->assertSee(__('app.billing.plan_ended_notice', locale: 'en'))
            ->assertDontSee(__('app.billing.read_only_title', locale: 'en'));

        $this->actingAs($owner)->get(route('app.requests.index'))
            ->assertOk()
            ->assertSee(__('app.billing.plan_ended_title', locale: 'en'));

        // Read-only applies to writes just like an expired trial.
        $this->actingAs($owner)->post(route('app.requests.store'), [
            'client_id' => $client->id,
            'title' => 'Should not exist',
            'locale' => 'en',
        ])->assertRedirect(route('app.requests.index'))
            ->assertSessionHas('error', __('app.requests.read_only', locale: 'en'));

        $this->assertDatabaseMissing('requests', ['title' => 'Should not exist']);
    }

    public function test_plan_limits_helper_reports_usage_and_enforces_plan_caps(): void
    {
        $limits = app(PlanLimits::class);

        // Trial (Pro limits: 5 users, 100 active requests, 25 GB).
        $trial = Office::factory()->create();
        $trialOwner = User::factory()->ownerOf($trial)->create();

        $this->assertSame(5, $limits->limit($trial, PlanLimits::USERS));
        $this->assertSame(1, $limits->used($trial, PlanLimits::USERS));
        $this->assertSame(4, $limits->remaining($trial, PlanLimits::USERS));
        $this->assertSame(20, $limits->percent($trial, PlanLimits::USERS));
        $this->assertFalse($limits->reached($trial, PlanLimits::USERS));
        $this->assertTrue($limits->canAddUser($trial));
        $this->assertTrue($limits->canWrite($trial));
        $this->assertTrue($limits->canActivateRequest($trial));

        // Starter: 1 user, 25 active requests, 5 GB.
        $starter = Office::factory()->onPlan('starter')->create();
        $starterOwner = User::factory()->ownerOf($starter)->create();
        $client = Client::factory()->create(['office_id' => $starter->id]);

        $this->assertTrue($starter->isOnPlan());
        $this->assertFalse($starter->isOnTrial());
        $this->assertFalse($starter->hasExpiredPlan());
        $this->assertSame(1, $limits->limit($starter, PlanLimits::USERS));
        $this->assertTrue($limits->reached($starter, PlanLimits::USERS));
        $this->assertSame(0, $limits->remaining($starter, PlanLimits::USERS));
        $this->assertSame(100, $limits->percent($starter, PlanLimits::USERS));
        $this->assertFalse($limits->canAddUser($starter));

        // Users above a downgraded plan limit never produce a negative remainder.
        $team = User::factory()->memberOf($trial)->create();
        $this->assertTrue($limits->canAddUser($trial));
        $this->assertSame(2, $limits->used($trial, PlanLimits::USERS));
        $trial->update(['plan' => 'starter', 'trial_ends_at' => now()->subDay()]);
        $this->assertSame(0, $limits->remaining($trial, PlanLimits::USERS));
        $this->assertTrue($limits->reached($trial, PlanLimits::USERS));
        $this->assertFalse($limits->canAddUser($trial));

        // Active requests: completed ones do not count, the 25th active request fills Starter.
        $requests = DocumentRequest::factory()->active()->count(24)->create(['office_id' => $starter->id, 'client_id' => $client->id]);
        DocumentRequest::factory()->completed()->count(2)->create(['office_id' => $starter->id, 'client_id' => $client->id]);

        $this->assertSame(24, $limits->used($starter, PlanLimits::ACTIVE_REQUESTS));
        $this->assertSame(1, $limits->remaining($starter, PlanLimits::ACTIVE_REQUESTS));
        $this->assertSame(96, $limits->percent($starter, PlanLimits::ACTIVE_REQUESTS));
        $this->assertFalse($limits->reached($starter, PlanLimits::ACTIVE_REQUESTS));
        $this->assertTrue($limits->canActivateRequest($starter));

        DocumentRequest::factory()->active()->create(['office_id' => $starter->id, 'client_id' => $client->id]);

        $this->assertSame(25, $limits->used($starter, PlanLimits::ACTIVE_REQUESTS));
        $this->assertSame(0, $limits->remaining($starter, PlanLimits::ACTIVE_REQUESTS));
        $this->assertSame(100, $limits->percent($starter, PlanLimits::ACTIVE_REQUESTS));
        $this->assertTrue($limits->reached($starter, PlanLimits::ACTIVE_REQUESTS));
        $this->assertFalse($limits->canActivateRequest($starter));

        // Storage: 5 GB for Starter, checked at the byte level.
        $limitBytes = 5120 * 1048576;
        DocumentFile::factory()->create([
            'office_id' => $starter->id,
            'request_id' => $requests->first()->id,
            'size' => $limitBytes - 10,
        ]);

        $this->assertTrue($limits->withinStorage($starter, 10));
        $this->assertFalse($limits->withinStorage($starter, 11));
        $this->assertTrue($limits->reached($starter, PlanLimits::STORAGE_MB));
        $this->assertSame(100, $limits->percent($starter, PlanLimits::STORAGE_MB));
        $this->assertSame(5120, $limits->used($starter, PlanLimits::STORAGE_MB));

        // Expired trial: read-only, zero limits, nothing can be added.
        $expired = Office::factory()->expiredTrial()->create();
        $expiredOwner = User::factory()->ownerOf($expired)->create();

        $this->assertTrue($expired->isReadOnly());
        $this->assertFalse($expired->hasExpiredPlan());
        $this->assertFalse($limits->canWrite($expired));
        $this->assertFalse($limits->canAddUser($expired));
        $this->assertFalse($limits->canActivateRequest($expired));
        $this->assertSame(0, $limits->limit($expired, PlanLimits::USERS));
        $this->assertSame(0, $limits->limit($expired, PlanLimits::STORAGE_MB));
        $this->assertSame(0, $limits->percent($expired, PlanLimits::USERS));
        $this->assertFalse($limits->withinStorage($expired, 1));

        // An expired paid plan has the same read-only effect as an expired trial.
        $lapsed = Office::factory()->expiredPlan('pro')->create();

        $this->assertTrue($lapsed->isReadOnly());
        $this->assertTrue($lapsed->hasExpiredPlan());
        $this->assertFalse($lapsed->isOnTrial());
        $this->assertNull($lapsed->currentPlanKey());
        $this->assertSame(0, $limits->limit($lapsed, PlanLimits::ACTIVE_REQUESTS));
        $this->assertFalse($limits->canActivateRequest($lapsed));
        $this->assertFalse($limits->canWrite($lapsed));
        // The earlier trial office was downgraded to Starter with 2 users: the
        // remainder stays at zero instead of going negative.
        $this->assertSame(0, $limits->remaining($trial, PlanLimits::USERS));

        // Future plan end stays active; passing the end flips to read-only.
        $boundary = Office::factory()->create([
            'trial_ends_at' => now()->subDays(30),
            'plan' => 'pro',
            'plan_ends_at' => now()->addHour(),
        ]);

        $this->assertTrue($boundary->isOnPlan());
        $this->assertFalse($boundary->isReadOnly());
        $this->assertSame('pro', $boundary->currentPlanKey());

        $boundary->update(['plan_ends_at' => now()->subMinute()]);

        $this->assertTrue($boundary->isReadOnly());
        $this->assertTrue($boundary->hasExpiredPlan());
        $this->assertNull($boundary->currentPlanKey());
        $this->assertSame(0, $boundary->limits()['active_requests']);
    }

    public function test_read_only_office_cannot_mutate_clients_templates_or_settings_but_can_download_files(): void
    {
        $disk = config('portal.disk', 'local');
        Storage::fake($disk);

        $office = Office::factory()->expiredTrial()->create([
            'name' => 'Read Only Office',
            'timezone' => 'Asia/Riyadh',
        ]);
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);
        $client = Client::factory()->create([
            'office_id' => $office->id,
            'name' => 'Nakhla Trading',
            'email' => 'client@example.test',
        ]);
        $template = Template::factory()->ownedBy($office->id)->create([
            'name_ar' => 'قالب مخصص',
            'name_en' => 'Custom template',
        ]);
        $item = TemplateItem::factory()->create([
            'template_id' => $template->id,
            'title_ar' => 'بند',
            'title_en' => 'Item',
            'type' => ItemType::Text,
        ]);
        $systemTemplate = Template::factory()->create([
            'name_ar' => 'قالب نظامي',
            'name_en' => 'System template',
        ]);

        $request = DocumentRequest::factory()->active()->create([
            'office_id' => $office->id,
            'client_id' => $client->id,
            'title' => 'Active while read-only',
        ]);
        $requestItem = RequestItem::factory()->create([
            'request_id' => $request->id,
            'title' => 'Invoices',
            'type' => ItemType::File,
        ]);
        $path = 'offices/'.$office->id.'/requests/'.$request->id.'/items/'.$requestItem->id.'/invoice.pdf';
        Storage::disk($disk)->put($path, 'PDF-CONTENT');
        $file = DocumentFile::factory()->create([
            'office_id' => $office->id,
            'request_id' => $request->id,
            'request_item_id' => $requestItem->id,
            'original_name' => 'invoice.pdf',
            'path' => $path,
            'disk' => $disk,
            'size' => strlen('PDF-CONTENT'),
        ]);

        $readOnly = __('app.billing.read_only_action', locale: 'en');

        // Clients: create / edit forms and every write are blocked.
        $this->actingAs($owner)->get(route('app.clients.create'))
            ->assertRedirect(route('app.clients.index'))->assertSessionHas('error', $readOnly);
        $this->actingAs($owner)->get(route('app.clients.edit', $client))
            ->assertRedirect(route('app.clients.show', $client))->assertSessionHas('error', $readOnly);
        $this->actingAs($owner)->post(route('app.clients.store'), [
            'name' => 'New client',
            'email' => 'new@example.test',
        ])->assertRedirect(route('app.clients.index'))->assertSessionHas('error', $readOnly);
        $this->assertDatabaseMissing('clients', ['name' => 'New client']);
        $this->actingAs($owner)->put(route('app.clients.update', $client), [
            'name' => 'Renamed client',
            'email' => 'client@example.test',
        ])->assertRedirect(route('app.clients.show', $client))->assertSessionHas('error', $readOnly);
        $this->actingAs($owner)->delete(route('app.clients.destroy', $client))
            ->assertRedirect(route('app.clients.show', $client))->assertSessionHas('error', $readOnly);
        $this->assertSame('Nakhla Trading', $client->fresh()->name);

        // Templates and their items.
        $this->actingAs($owner)->get(route('app.templates.create'))
            ->assertRedirect(route('app.templates.index'))->assertSessionHas('error', $readOnly);
        $this->actingAs($owner)->post(route('app.templates.store'), [
            'name_ar' => 'قالب جديد',
            'market' => 'sa',
            'category' => 'general',
        ])->assertRedirect(route('app.templates.index'))->assertSessionHas('error', $readOnly);
        $this->actingAs($owner)->get(route('app.templates.edit', $template))
            ->assertRedirect(route('app.templates.show', $template))->assertSessionHas('error', $readOnly);
        $this->actingAs($owner)->put(route('app.templates.update', $template), [
            'name_ar' => 'قالب معدل',
            'market' => 'sa',
            'category' => 'general',
        ])->assertRedirect(route('app.templates.show', $template))->assertSessionHas('error', $readOnly);
        $this->actingAs($owner)->delete(route('app.templates.destroy', $template))
            ->assertRedirect(route('app.templates.index'))->assertSessionHas('error', $readOnly);
        $this->actingAs($owner)->post(route('app.templates.duplicate', $systemTemplate))
            ->assertRedirect(route('app.templates.show', $systemTemplate))->assertSessionHas('error', $readOnly);

        $this->actingAs($owner)->post(route('app.templates.items.store', $template), [
            'title_ar' => 'بند جديد',
            'type' => 'text',
        ])->assertRedirect(route('app.templates.show', $template))->assertSessionHas('error', $readOnly);
        $this->actingAs($owner)->put(route('app.templates.items.update', [$template, $item]), [
            'title_ar' => 'بند معدل',
            'type' => 'text',
        ])->assertRedirect(route('app.templates.show', $template))->assertSessionHas('error', $readOnly);
        $this->actingAs($owner)->post(route('app.templates.items.move', [$template, $item]), [
            'direction' => 'down',
        ])->assertRedirect(route('app.templates.show', $template))->assertSessionHas('error', $readOnly);
        $this->actingAs($owner)->delete(route('app.templates.items.destroy', [$template, $item]))
            ->assertRedirect(route('app.templates.show', $template))->assertSessionHas('error', $readOnly);

        $this->assertSame('قالب مخصص', $template->fresh()->name_ar);
        $this->assertSame(1, $template->items()->count());
        $this->assertSame(1, Template::withoutGlobalScopes()->where('office_id', $office->id)->count());

        // Office settings.
        $this->actingAs($owner)->get(route('app.settings.office'))
            ->assertOk()
            ->assertSee($readOnly);
        $this->actingAs($owner)->put(route('app.settings.office.update'), [
            'name' => 'Changed name',
            'country' => 'sa',
            'default_locale' => 'ar',
            'timezone' => 'Asia/Riyadh',
        ])->assertRedirect(route('app.settings.office'))->assertSessionHas('error', $readOnly);
        $this->assertSame('Read Only Office', $office->fresh()->name);

        // Reading and exporting still work.
        $this->actingAs($owner)->get(route('app.clients.index'))->assertOk()->assertSee('Nakhla Trading');
        $this->actingAs($owner)->get(route('app.clients.show', $client))->assertOk();
        $this->actingAs($owner)->get(route('app.templates.index'))->assertOk();
        $this->actingAs($owner)->get(route('app.templates.show', $template))->assertOk();
        $this->actingAs($owner)->get(route('app.requests.show', $request))->assertOk();

        $download = $this->actingAs($owner)->get(route('app.requests.files.download', [$request, $file]));
        $download->assertOk();
        $this->assertSame('PDF-CONTENT', $download->streamedContent());

        $this->actingAs($owner)->get(route('app.requests.zip', $request))->assertOk();
        $this->actingAs($owner)->get(route('app.billing.index'))->assertOk();
    }
}
