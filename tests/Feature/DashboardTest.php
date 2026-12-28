<?php

namespace Tests\Feature;

use App\Enums\ItemType;
use App\Enums\RequestStatus;
use App\Models\Client;
use App\Models\DocumentRequest;
use App\Models\Office;
use App\Models\RequestItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get('/app')->assertRedirect(route('login'));
    }

    public function test_users_without_an_office_are_logged_out_and_redirected_to_login(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/app');

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_members_can_open_the_dashboard(): void
    {
        $office = Office::factory()->create();
        $member = User::factory()->memberOf($office)->create(['locale' => 'en']);

        $this->actingAs($member)->get('/app')->assertOk();
    }

    public function test_dashboard_shows_stats_for_the_current_office_only(): void
    {
        $this->travelTo(Carbon::create(2026, 12, 26, 10, 0, 0, 'Asia/Riyadh'));

        $office = Office::factory()->create(['timezone' => 'Asia/Riyadh']);
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);

        $client = Client::factory()->create([
            'office_id' => $office->id,
            'name' => 'Nakhla Trading Co',
        ]);

        // Active, still waiting for the client.
        $awaiting = DocumentRequest::factory()->active()->create([
            'office_id' => $office->id,
            'client_id' => $client->id,
            'title' => 'VAT return documents',
            'due_date' => now()->addDays(5)->toDateString(),
        ]);
        RequestItem::factory()->create([
            'request_id' => $awaiting->id,
            'required' => true,
            'type' => ItemType::File,
        ]);

        // Active, all required items answered.
        $answered = DocumentRequest::factory()->active()->create([
            'office_id' => $office->id,
            'client_id' => $client->id,
            'title' => 'Payroll file',
            'due_date' => now()->addDays(3)->toDateString(),
        ]);
        RequestItem::factory()->create([
            'request_id' => $answered->id,
            'required' => true,
            'type' => ItemType::Text,
            'response_value' => 'CR-12345',
            'answered_at' => now(),
        ]);

        // Active and overdue, still waiting.
        $overdue = DocumentRequest::factory()->active()->create([
            'office_id' => $office->id,
            'client_id' => $client->id,
            'title' => 'Audit documents',
            'due_date' => now()->subDay()->toDateString(),
        ]);
        RequestItem::factory()->create([
            'request_id' => $overdue->id,
            'required' => true,
            'type' => ItemType::File,
        ]);

        // Completed this month.
        DocumentRequest::factory()->completed()->create([
            'office_id' => $office->id,
            'client_id' => $client->id,
            'title' => 'Zakat file',
            'completed_at' => now(),
        ]);

        // Completed last month: should not be counted this month (and is the
        // oldest request, so it falls outside the five most recent rows).
        $oldCompleted = DocumentRequest::factory()->completed()->create([
            'office_id' => $office->id,
            'client_id' => $client->id,
            'title' => 'Old completed request',
            'completed_at' => now()->subMonth(),
        ]);
        $oldCompleted->forceFill(['created_at' => now()->subMonth()])->save();

        // Draft request: should not count as active.
        DocumentRequest::factory()->create([
            'office_id' => $office->id,
            'client_id' => $client->id,
            'title' => 'Draft request',
            'status' => RequestStatus::Draft,
        ]);

        // Another office's data must never leak into this dashboard.
        $otherOffice = Office::factory()->create();
        $otherClient = Client::factory()->create(['office_id' => $otherOffice->id]);
        DocumentRequest::factory()->active()->create([
            'office_id' => $otherOffice->id,
            'client_id' => $otherClient->id,
            'title' => 'Other office secret request',
            'due_date' => now()->subDay()->toDateString(),
        ]);

        $response = $this->actingAs($owner)->get('/app');

        $response->assertOk();
        $response->assertSee('<html lang="en" dir="ltr">', false);
        $response->assertSee('VAT return documents');
        $response->assertSee('Nakhla Trading Co');
        $response->assertSee('Audit documents');
        $response->assertSee('Zakat file');
        $response->assertDontSee('Other office secret request');

        $response->assertViewHas('stats', function (array $stats): bool {
            return $stats['active'] === 3
                && $stats['awaiting'] === 2
                && $stats['completed_this_month'] === 1
                && $stats['overdue'] === 1;
        });
    }

    public function test_onboarding_checklist_tracks_progress(): void
    {
        $office = Office::factory()->create();
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);

        $this->actingAs($owner)->get('/app')
            ->assertOk()
            ->assertViewHas('onboardingDone', 1)
            ->assertViewHas('onboarding', function (array $steps): bool {
                return collect($steps)->firstWhere('key', 'office')['done'] === true
                    && collect($steps)->firstWhere('key', 'client')['done'] === false
                    && collect($steps)->firstWhere('key', 'request')['done'] === false
                    && collect($steps)->firstWhere('key', 'send')['done'] === false;
            });

        $client = Client::factory()->create(['office_id' => $office->id]);

        $this->actingAs($owner)->get('/app')->assertViewHas('onboardingDone', 2);

        $request = DocumentRequest::factory()->create([
            'office_id' => $office->id,
            'client_id' => $client->id,
            'status' => RequestStatus::Draft,
        ]);

        $this->actingAs($owner)->get('/app')->assertViewHas('onboardingDone', 3);

        $request->update(['status' => RequestStatus::Active]);

        $this->actingAs($owner)->get('/app')
            ->assertOk()
            ->assertViewHas('onboardingDone', 4)
            ->assertDontSee(__('app.onboarding.title', locale: 'en'));
    }

    public function test_empty_dashboard_shows_the_empty_state(): void
    {
        $office = Office::factory()->create();
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);

        $response = $this->actingAs($owner)->get('/app');

        $response->assertOk();
        $response->assertSee(__('app.dashboard.no_requests_title', locale: 'en'));
        $response->assertSee(__('app.dashboard.no_requests_body', locale: 'en'));
        $response->assertSee(__('app.onboarding.title', locale: 'en'));
    }

    public function test_expired_trial_shows_the_read_only_notice(): void
    {
        $office = Office::factory()->expiredTrial()->create();
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);

        $response = $this->actingAs($owner)->get('/app');

        $response->assertOk();
        $response->assertSee(__('app.billing.read_only_title', locale: 'en'));
        $response->assertSee(__('app.billing.read_only_notice', locale: 'en'));
    }

    public function test_active_trial_shows_the_trial_banner(): void
    {
        $office = Office::factory()->create();
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);

        $response = $this->actingAs($owner)->get('/app');

        $response->assertOk();
        $response->assertSee(__('app.billing.trial_days_left', ['days' => 14], locale: 'en'));
    }
}
