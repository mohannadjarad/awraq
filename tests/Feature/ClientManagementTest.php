<?php

namespace Tests\Feature;

use App\Enums\ItemType;
use App\Enums\RequestStatus;
use App\Models\Client;
use App\Models\DocumentFile;
use App\Models\DocumentRequest;
use App\Models\Office;
use App\Models\RequestItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ClientManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('portal.disk', 'local'));
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get(route('app.clients.index'))->assertRedirect(route('login'));
        $this->get(route('app.clients.create'))->assertRedirect(route('login'));
        $this->post(route('app.clients.store'), ['name' => 'Guest Client'])->assertRedirect(route('login'));

        $this->assertDatabaseCount('clients', 0);
    }

    public function test_owner_can_view_clients_with_request_counts(): void
    {
        $office = Office::factory()->create();
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);

        $clientWithRequests = Client::factory()->create([
            'office_id' => $office->id,
            'name' => 'Nakhla Trading Co',
            'company' => 'Nakhla Group',
        ]);
        $clientWithoutRequests = Client::factory()->create([
            'office_id' => $office->id,
            'name' => 'Salam Medical Center',
        ]);

        DocumentRequest::factory()->create([
            'office_id' => $office->id,
            'client_id' => $clientWithRequests->id,
            'status' => RequestStatus::Draft,
        ]);
        DocumentRequest::factory()->active()->create([
            'office_id' => $office->id,
            'client_id' => $clientWithRequests->id,
        ]);
        DocumentRequest::factory()->completed()->create([
            'office_id' => $office->id,
            'client_id' => $clientWithRequests->id,
        ]);

        $response = $this->actingAs($owner)->get(route('app.clients.index'));

        $response->assertOk();
        $response->assertSee('Nakhla Trading Co');
        $response->assertSee('Nakhla Group');
        $response->assertSee('Salam Medical Center');

        $clients = $response->viewData('clients')->getCollection()->keyBy('id');

        $this->assertSame(3, $clients[$clientWithRequests->id]->requests_count);
        $this->assertSame(2, $clients[$clientWithRequests->id]->open_requests_count);
        $this->assertSame(0, $clients[$clientWithoutRequests->id]->requests_count);
        $this->assertSame(0, $clients[$clientWithoutRequests->id]->open_requests_count);
    }

    public function test_clients_can_be_searched_by_name_company_email_and_phone(): void
    {
        $office = Office::factory()->create();
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);

        Client::factory()->create([
            'office_id' => $office->id,
            'name' => 'Nakhla Trading Co',
            'company' => 'Nakhla Group',
            'email' => 'accounts@nakhla.test',
            'phone' => '0551112222',
        ]);
        Client::factory()->create([
            'office_id' => $office->id,
            'name' => 'Salam Medical Center',
            'company' => 'Salam Holding',
            'email' => 'finance@salam.test',
            'phone' => '0559998888',
        ]);

        $cases = [
            'Nakhla' => 'Nakhla Trading Co',
            'Holding' => 'Salam Medical Center',
            'finance@salam' => 'Salam Medical Center',
            '055111' => 'Nakhla Trading Co',
        ];

        foreach ($cases as $term => $expected) {
            $response = $this->actingAs($owner)->get(route('app.clients.index', ['q' => $term]));

            $response->assertOk();
            $response->assertSee($expected);

            foreach (['Nakhla Trading Co', 'Salam Medical Center'] as $name) {
                if ($name !== $expected) {
                    $response->assertDontSee($name);
                }
            }
        }

        $response = $this->actingAs($owner)->get(route('app.clients.index', ['q' => 'no-such-client']));

        $response->assertOk();
        $response->assertSee(__('app.common.no_results', locale: 'en'));
    }

    public function test_owner_can_create_a_client(): void
    {
        $office = Office::factory()->create(['default_locale' => 'ar']);
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);

        $response = $this->actingAs($owner)->post(route('app.clients.store'), [
            'name' => 'Nakhla Trading Co',
            'company' => 'Nakhla Group',
            'email' => 'accounts@nakhla.test',
            'phone' => '0551112222',
            'notes' => 'Prefers WhatsApp.',
            'locale' => 'en',
        ]);

        $response->assertRedirect(route('app.clients.index'));
        $response->assertSessionHasNoErrors();
        $response->assertSessionHas('success', __('app.clients.created', locale: 'en'));

        $this->assertDatabaseHas('clients', [
            'office_id' => $office->id,
            'name' => 'Nakhla Trading Co',
            'company' => 'Nakhla Group',
            'email' => 'accounts@nakhla.test',
            'phone' => '0551112222',
            'notes' => 'Prefers WhatsApp.',
            'locale' => 'en',
        ]);
    }

    public function test_client_can_be_created_with_only_one_contact_method(): void
    {
        $office = Office::factory()->create(['default_locale' => 'ar']);
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);

        $this->actingAs($owner)->post(route('app.clients.store'), [
            'name' => 'Email Only Client',
            'email' => 'only@email.test',
        ])->assertRedirect(route('app.clients.index'))->assertSessionHasNoErrors();

        $this->actingAs($owner)->post(route('app.clients.store'), [
            'name' => 'Phone Only Client',
            'phone' => '0501234567',
        ])->assertRedirect(route('app.clients.index'))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('clients', [
            'office_id' => $office->id,
            'name' => 'Email Only Client',
            'email' => 'only@email.test',
            'locale' => 'ar',
        ]);
        $this->assertDatabaseHas('clients', [
            'office_id' => $office->id,
            'name' => 'Phone Only Client',
            'phone' => '0501234567',
            'locale' => 'ar',
        ]);
    }

    public function test_client_creation_requires_a_name_and_at_least_one_contact_method(): void
    {
        $office = Office::factory()->create();
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);

        $response = $this->actingAs($owner)
            ->from(route('app.clients.create'))
            ->post(route('app.clients.store'), [
                'name' => '',
                'email' => '',
                'phone' => '',
            ]);

        $response->assertRedirect(route('app.clients.create'));
        $response->assertSessionHasErrors(['name', 'email', 'phone']);

        $this->assertDatabaseCount('clients', 0);
    }

    public function test_client_validation_rejects_invalid_email_and_locale(): void
    {
        $office = Office::factory()->create();
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);

        $response = $this->actingAs($owner)
            ->from(route('app.clients.create'))
            ->post(route('app.clients.store'), [
                'name' => 'Bad Data Client',
                'email' => 'not-an-email',
                'locale' => 'fr',
            ]);

        $response->assertSessionHasErrors(['email', 'locale']);
        $this->assertDatabaseCount('clients', 0);
    }

    public function test_owner_can_view_and_update_a_client(): void
    {
        $office = Office::factory()->create();
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);
        $client = Client::factory()->create([
            'office_id' => $office->id,
            'name' => 'Old Name',
            'company' => 'Old Company',
            'email' => 'old@client.test',
            'phone' => '0500000000',
            'locale' => 'ar',
        ]);

        $this->actingAs($owner)->get(route('app.clients.edit', $client))
            ->assertOk()
            ->assertSee('Old Name');

        $response = $this->actingAs($owner)->put(route('app.clients.update', $client), [
            'name' => 'New Name',
            'company' => 'New Company',
            'email' => 'new@client.test',
            'phone' => '0551234567',
            'notes' => 'Updated notes',
            'locale' => 'en',
        ]);

        $response->assertRedirect(route('app.clients.show', $client));
        $response->assertSessionHasNoErrors();
        $response->assertSessionHas('success', __('app.clients.updated', locale: 'en'));

        $client->refresh();

        $this->assertSame('New Name', $client->name);
        $this->assertSame('New Company', $client->company);
        $this->assertSame('new@client.test', $client->email);
        $this->assertSame('0551234567', $client->phone);
        $this->assertSame('Updated notes', $client->notes);
        $this->assertSame('en', $client->locale);
    }

    public function test_client_update_requires_a_contact_method(): void
    {
        $office = Office::factory()->create();
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);
        $client = Client::factory()->create(['office_id' => $office->id]);

        $response = $this->actingAs($owner)
            ->from(route('app.clients.edit', $client))
            ->put(route('app.clients.update', $client), [
                'name' => $client->name,
                'email' => '',
                'phone' => '',
            ]);

        $response->assertSessionHasErrors(['email', 'phone']);
        $this->assertNotNull($client->fresh()->email);
    }

    public function test_client_show_page_lists_contact_details_whatsapp_and_requests(): void
    {
        $office = Office::factory()->create(['country' => 'sa']);
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);
        $client = Client::factory()->create([
            'office_id' => $office->id,
            'name' => 'Nakhla Trading Co',
            'email' => 'accounts@nakhla.test',
            'phone' => '0551112222',
        ]);

        DocumentRequest::factory()->active()->create([
            'office_id' => $office->id,
            'client_id' => $client->id,
            'title' => 'VAT return documents — Q4',
        ]);

        $response = $this->actingAs($owner)->get(route('app.clients.show', $client));

        $response->assertOk();
        $response->assertSee('Nakhla Trading Co');
        $response->assertSee('accounts@nakhla.test');
        $response->assertSee('0551112222');
        $response->assertSee('https://wa.me/966551112222', false);
        $response->assertSee('VAT return documents — Q4');
        $response->assertSee(__('app.statuses.active', locale: 'en'));
    }

    public function test_client_with_open_requests_cannot_be_deleted(): void
    {
        $office = Office::factory()->create();
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);

        $draftClient = Client::factory()->create(['office_id' => $office->id]);
        DocumentRequest::factory()->create([
            'office_id' => $office->id,
            'client_id' => $draftClient->id,
            'status' => RequestStatus::Draft,
        ]);

        $activeClient = Client::factory()->create(['office_id' => $office->id]);
        DocumentRequest::factory()->active()->create([
            'office_id' => $office->id,
            'client_id' => $activeClient->id,
        ]);

        foreach ([$draftClient, $activeClient] as $client) {
            $response = $this->actingAs($owner)->delete(route('app.clients.destroy', $client));

            $response->assertRedirect(route('app.clients.show', $client));
            $response->assertSessionHas('error', __('app.clients.delete_blocked', locale: 'en'));
            $this->assertDatabaseHas('clients', ['id' => $client->id]);
        }

        $this->assertDatabaseCount('requests', 2);
    }

    public function test_client_with_only_closed_requests_can_be_deleted_with_requests_and_files(): void
    {
        $office = Office::factory()->create();
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);
        $client = Client::factory()->create(['office_id' => $office->id]);

        $completed = DocumentRequest::factory()->completed()->create([
            'office_id' => $office->id,
            'client_id' => $client->id,
        ]);
        $archived = DocumentRequest::factory()->create([
            'office_id' => $office->id,
            'client_id' => $client->id,
            'status' => RequestStatus::Archived,
        ]);
        $cancelled = DocumentRequest::factory()->create([
            'office_id' => $office->id,
            'client_id' => $client->id,
            'status' => RequestStatus::Cancelled,
        ]);

        $item = RequestItem::factory()->create([
            'request_id' => $completed->id,
            'type' => ItemType::File,
        ]);

        $disk = config('portal.disk', 'local');
        $path = "offices/{$office->id}/requests/{$completed->id}/items/{$item->id}/doc.pdf";
        Storage::disk($disk)->put($path, 'file contents');

        $file = DocumentFile::factory()->create([
            'office_id' => $office->id,
            'request_id' => $completed->id,
            'request_item_id' => $item->id,
            'path' => $path,
            'disk' => $disk,
        ]);

        $response = $this->actingAs($owner)->delete(route('app.clients.destroy', $client));

        $response->assertRedirect(route('app.clients.index'));
        $response->assertSessionHas('success', __('app.clients.deleted', locale: 'en'));

        $this->assertDatabaseMissing('clients', ['id' => $client->id]);
        $this->assertDatabaseMissing('requests', ['id' => $completed->id]);
        $this->assertDatabaseMissing('requests', ['id' => $archived->id]);
        $this->assertDatabaseMissing('requests', ['id' => $cancelled->id]);
        $this->assertDatabaseMissing('uploaded_files', ['id' => $file->id]);
        Storage::disk($disk)->assertMissing($path);
    }

    public function test_cross_office_clients_are_isolated(): void
    {
        $officeA = Office::factory()->create();
        $officeB = Office::factory()->create();
        $ownerA = User::factory()->ownerOf($officeA)->create(['locale' => 'en']);
        $ownerB = User::factory()->ownerOf($officeB)->create(['locale' => 'en']);

        $clientA = Client::factory()->create([
            'office_id' => $officeA->id,
            'name' => 'Alpha Client',
        ]);
        $clientB = Client::factory()->create([
            'office_id' => $officeB->id,
            'name' => 'Beta Client',
        ]);

        $this->actingAs($ownerA)->get(route('app.clients.index'))
            ->assertOk()
            ->assertSee('Alpha Client')
            ->assertDontSee('Beta Client');

        $this->actingAs($ownerA)->get(route('app.clients.index', ['q' => 'Beta']))
            ->assertOk()
            ->assertDontSee('Beta Client');

        $this->actingAs($ownerA)->get(route('app.clients.show', $clientB))->assertNotFound();
        $this->actingAs($ownerA)->get(route('app.clients.edit', $clientB))->assertNotFound();
        $this->actingAs($ownerA)->put(route('app.clients.update', $clientB), [
            'name' => 'Hacked',
            'email' => 'hacked@client.test',
        ])->assertNotFound();
        $this->actingAs($ownerA)->delete(route('app.clients.destroy', $clientB))->assertNotFound();

        $this->assertSame('Beta Client', $clientB->fresh()->name);

        // A forged office_id in the payload must never move the client to another office.
        $this->actingAs($ownerA)->post(route('app.clients.store'), [
            'name' => 'Forged Office Client',
            'email' => 'forged@client.test',
            'office_id' => $officeB->id,
        ])->assertRedirect(route('app.clients.index'));

        $this->assertDatabaseHas('clients', [
            'name' => 'Forged Office Client',
            'office_id' => $officeA->id,
        ]);
        $this->assertDatabaseMissing('clients', [
            'name' => 'Forged Office Client',
            'office_id' => $officeB->id,
        ]);

        // The other office still sees only its own client.
        $this->actingAs($ownerB)->get(route('app.clients.index'))
            ->assertOk()
            ->assertSee('Beta Client')
            ->assertDontSee('Alpha Client')
            ->assertDontSee('Forged Office Client');
    }

    public function test_client_pages_render_in_arabic_with_rtl_direction(): void
    {
        $office = Office::factory()->create(['country' => 'sa', 'default_locale' => 'ar']);
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'ar']);
        $client = Client::factory()->create([
            'office_id' => $office->id,
            'name' => 'شركة نخلة التجارية',
            'email' => 'accounts@nakhla.test',
        ]);

        foreach ([
            route('app.clients.index'),
            route('app.clients.create'),
            route('app.clients.show', $client),
            route('app.clients.edit', $client),
        ] as $url) {
            $response = $this->actingAs($owner)->get($url);

            $response->assertOk();
            $response->assertSee('dir="rtl"', false);
            $response->assertSee('lang="ar"', false);
        }

        $this->actingAs($owner)->get(route('app.clients.index'))
            ->assertSee('شركة نخلة التجارية')
            ->assertSee(__('app.clients.add', locale: 'ar'));

        $this->actingAs($owner)->get(route('app.clients.show', $client))
            ->assertSee('شركة نخلة التجارية')
            ->assertSee('accounts@nakhla.test')
            ->assertSee(__('app.clients.no_requests_title', locale: 'ar'));
    }

    public function test_members_of_the_same_office_can_manage_clients(): void
    {
        $office = Office::factory()->create();
        $member = User::factory()->memberOf($office)->create(['locale' => 'en']);

        $this->actingAs($member)->get(route('app.clients.index'))->assertOk();
        $this->actingAs($member)->post(route('app.clients.store'), [
            'name' => 'Member Client',
            'email' => 'member@client.test',
        ])->assertRedirect(route('app.clients.index'));

        $client = Client::query()->where('name', 'Member Client')->firstOrFail();

        $this->actingAs($member)->get(route('app.clients.show', $client))->assertOk();
        $this->actingAs($member)->put(route('app.clients.update', $client), [
            'name' => 'Member Client Updated',
            'email' => 'member@client.test',
        ])->assertRedirect(route('app.clients.show', $client));
        $this->actingAs($member)->delete(route('app.clients.destroy', $client))
            ->assertRedirect(route('app.clients.index'));
    }
}
