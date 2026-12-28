<?php

namespace Tests\Feature;

use App\Enums\ActivityEvent;
use App\Enums\ItemType;
use App\Enums\RequestStatus;
use App\Mail\RequestInvitationMail;
use App\Models\ActivityLog;
use App\Models\Client;
use App\Models\DocumentFile;
use App\Models\DocumentRequest;
use App\Models\Office;
use App\Models\RequestItem;
use App\Models\Template;
use App\Models\TemplateItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RequestManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('portal.disk', 'local'));
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get(route('app.requests.index'))->assertRedirect(route('login'));
        $this->get(route('app.requests.create'))->assertRedirect(route('login'));
        $this->post(route('app.requests.store'), ['title' => 'Guest'])->assertRedirect(route('login'));

        $this->assertDatabaseCount('requests', 0);
    }

    public function test_owner_sees_requests_with_filters_search_and_progress(): void
    {
        $office = Office::factory()->create(['timezone' => 'Asia/Riyadh']);
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);
        $nakhla = Client::factory()->create(['office_id' => $office->id, 'name' => 'Nakhla Trading Co']);
        $salam = Client::factory()->create(['office_id' => $office->id, 'name' => 'Salam Medical Center']);

        $draft = DocumentRequest::factory()->create([
            'office_id' => $office->id,
            'client_id' => $nakhla->id,
            'title' => 'VAT draft return',
            'status' => RequestStatus::Draft,
            'due_date' => null,
        ]);

        $active = DocumentRequest::factory()->active()->create([
            'office_id' => $office->id,
            'client_id' => $nakhla->id,
            'title' => 'VAT active return',
            'due_date' => now()->addDays(10)->toDateString(),
        ]);
        RequestItem::factory()->create([
            'request_id' => $active->id,
            'title' => 'Sales invoices',
            'required' => true,
            'type' => ItemType::Text,
            'response_value' => 'Submitted',
            'answered_at' => now(),
        ]);
        RequestItem::factory()->create([
            'request_id' => $active->id,
            'title' => 'Purchase invoices',
            'required' => true,
            'type' => ItemType::File,
        ]);
        RequestItem::factory()->optional()->create([
            'request_id' => $active->id,
            'title' => 'Extra notes',
            'type' => ItemType::Text,
        ]);

        $overdue = DocumentRequest::factory()->active()->create([
            'office_id' => $office->id,
            'client_id' => $salam->id,
            'title' => 'Overdue payroll file',
            'due_date' => now()->subDays(2)->toDateString(),
        ]);

        $soon = DocumentRequest::factory()->active()->create([
            'office_id' => $office->id,
            'client_id' => $salam->id,
            'title' => 'Soon zakat file',
            'due_date' => now()->addDays(3)->toDateString(),
        ]);

        $completed = DocumentRequest::factory()->completed()->create([
            'office_id' => $office->id,
            'client_id' => $salam->id,
            'title' => 'Completed audit file',
        ]);

        $response = $this->actingAs($owner)->get(route('app.requests.index'));

        $response->assertOk();
        $response->assertSee('VAT draft return');
        $response->assertSee('VAT active return');
        $response->assertSee('Overdue payroll file');
        $response->assertSee('Soon zakat file');
        $response->assertSee('Completed audit file');
        $response->assertSee(__('app.requests.progress', ['done' => 1, 'total' => 2], 'en'));

        $listed = $response->viewData('requests')->getCollection()->keyBy('id');
        $this->assertSame(50, $listed[$active->id]->progressPercent());
        $this->assertSame(0, $listed[$draft->id]->progressPercent());

        // Status filter.
        $activeOnly = $this->actingAs($owner)->get(route('app.requests.index', ['status' => 'active']));
        $activeOnly->assertOk();
        $activeOnly->assertSee('VAT active return');
        $activeOnly->assertSee('Overdue payroll file');
        $activeOnly->assertDontSee('VAT draft return');
        $activeOnly->assertDontSee('Completed audit file');
        $this->assertSame(
            [$active->id, $overdue->id, $soon->id],
            $activeOnly->viewData('requests')->getCollection()->pluck('id')->sort()->values()->all(),
        );

        // Client filter.
        $clientOnly = $this->actingAs($owner)->get(route('app.requests.index', ['client' => $nakhla->id]));
        $clientOnly->assertOk();
        $clientOnly->assertSee('VAT draft return');
        $clientOnly->assertSee('VAT active return');
        $clientOnly->assertDontSee('Overdue payroll file');
        $this->assertSame(
            [$draft->id, $active->id],
            $clientOnly->viewData('requests')->getCollection()->pluck('id')->sort()->values()->all(),
        );

        // Due filters.
        $overdueOnly = $this->actingAs($owner)->get(route('app.requests.index', ['due' => 'overdue']));
        $overdueOnly->assertOk();
        $overdueOnly->assertSee('Overdue payroll file');
        $overdueOnly->assertDontSee('Soon zakat file');
        $overdueOnly->assertDontSee('VAT active return');
        $this->assertSame([$overdue->id], $overdueOnly->viewData('requests')->getCollection()->pluck('id')->all());

        $soonOnly = $this->actingAs($owner)->get(route('app.requests.index', ['due' => 'soon']));
        $soonOnly->assertOk();
        $soonOnly->assertSee('Soon zakat file');
        $soonOnly->assertDontSee('Overdue payroll file');
        $soonOnly->assertDontSee('VAT active return');
        $this->assertSame([$soon->id], $soonOnly->viewData('requests')->getCollection()->pluck('id')->all());

        $noDue = $this->actingAs($owner)->get(route('app.requests.index', ['due' => 'none']));
        $noDue->assertOk();
        $noDue->assertSee('VAT draft return');
        $noDue->assertDontSee('Soon zakat file');
        $this->assertSame([$draft->id], $noDue->viewData('requests')->getCollection()->pluck('id')->all());

        // Search by title and by client name.
        $byTitle = $this->actingAs($owner)->get(route('app.requests.index', ['q' => 'zakat']));
        $byTitle->assertOk();
        $byTitle->assertSee('Soon zakat file');
        $byTitle->assertDontSee('Overdue payroll file');

        $byClient = $this->actingAs($owner)->get(route('app.requests.index', ['q' => 'Salam Medical']));
        $byClient->assertOk();
        $byClient->assertSee('Overdue payroll file');
        $byClient->assertDontSee('VAT active return');

        $empty = $this->actingAs($owner)->get(route('app.requests.index', ['q' => 'no-such-request']));
        $empty->assertOk();
        $empty->assertSee(__('app.requests.empty_title', locale: 'en'));
        $empty->assertSee(__('app.requests.clear_filters', locale: 'en'));

        // Completed request shows a full progress bar only when its required items are answered.
        $this->assertSame(0, $completed->progressPercent());
    }

    public function test_requests_index_renders_in_arabic_rtl(): void
    {
        $office = Office::factory()->create();
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'ar']);
        Client::factory()->create(['office_id' => $office->id, 'name' => 'Nakhla Trading Co']);

        $response = $this->actingAs($owner)->get(route('app.requests.index'));

        $response->assertOk();
        $response->assertSee('dir="rtl"', false);
        $response->assertSee(__('app.requests.title', locale: 'ar'));
        $response->assertSee(__('app.requests.add', locale: 'ar'));
    }

    public function test_owner_can_create_a_request_from_a_template_with_snapshot_in_request_locale(): void
    {
        $office = Office::factory()->create(['default_locale' => 'ar']);
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'ar']);
        $client = Client::factory()->create(['office_id' => $office->id, 'name' => 'Nakhla Trading Co', 'locale' => 'ar']);

        $template = Template::factory()->ownedBy($office->id, 'sa')->create([
            'name_ar' => 'قالب ضريبة القيمة المضافة',
            'name_en' => 'VAT template',
        ]);
        TemplateItem::factory()->create([
            'template_id' => $template->id,
            'title_ar' => 'فواتير المبيعات',
            'title_en' => 'Sales invoices',
            'description_ar' => 'كل الفواتير',
            'description_en' => 'All invoices',
            'type' => ItemType::File,
            'required' => true,
            'accepted_types' => ['pdf'],
            'max_files' => 4,
            'sort_order' => 0,
        ]);
        TemplateItem::factory()->create([
            'template_id' => $template->id,
            'title_ar' => 'نوع الإقرار',
            'title_en' => 'Return type',
            'type' => ItemType::Select,
            'required' => false,
            'options' => ['شهري', 'ربع سنوي'],
            'sort_order' => 1,
        ]);

        $createPage = $this->actingAs($owner)->get(route('app.requests.create', ['template' => $template->id, 'client' => $client->id]));
        $createPage->assertOk();
        $createPage->assertSee('Nakhla Trading Co');
        $createPage->assertSee('قالب ضريبة القيمة المضافة');

        $preview = $createPage->viewData('templatePreview');
        $this->assertSame('فواتير المبيعات', $preview[$template->id]['items'][0]['title']);
        $this->assertSame('نوع الإقرار', $preview[$template->id]['items'][1]['title']);
        $this->assertTrue($preview[$template->id]['items'][0]['required']);
        $this->assertFalse($preview[$template->id]['items'][1]['required']);

        $response = $this->actingAs($owner)->post(route('app.requests.store'), [
            'client_id' => $client->id,
            'template_id' => $template->id,
            'title' => 'إقرار القيمة المضافة — الربع الرابع',
            'message' => 'يرجى إرسال المستندات قبل نهاية الشهر.',
            'due_date' => now()->addDays(10)->toDateString(),
            'locale' => 'en',
        ]);

        $documentRequest = DocumentRequest::withoutGlobalScopes()->firstOrFail();

        $response->assertRedirect(route('app.requests.show', $documentRequest));
        $response->assertSessionHas('success', __('app.requests.created', locale: 'ar'));

        $this->assertSame($office->id, $documentRequest->office_id);
        $this->assertSame($client->id, $documentRequest->client_id);
        $this->assertSame($template->id, $documentRequest->template_id);
        $this->assertSame(RequestStatus::Draft, $documentRequest->status);
        $this->assertSame('en', $documentRequest->locale);
        $this->assertSame('إقرار القيمة المضافة — الربع الرابع', $documentRequest->title);

        $items = $documentRequest->items()->get();
        $this->assertCount(2, $items);
        $this->assertSame('Sales invoices', $items[0]->title);
        $this->assertSame('All invoices', $items[0]->description);
        $this->assertSame(ItemType::File, $items[0]->type);
        $this->assertTrue($items[0]->required);
        $this->assertSame(['pdf'], $items[0]->accepted_types);
        $this->assertSame(4, $items[0]->max_files);
        $this->assertSame('Return type', $items[1]->title);
        $this->assertSame(['شهري', 'ربع سنوي'], $items[1]->options);
        $this->assertFalse($items[1]->required);

        $this->assertDatabaseHas('activity_logs', [
            'office_id' => $office->id,
            'request_id' => $documentRequest->id,
            'actor_type' => 'user',
            'actor_id' => $owner->id,
            'event' => ActivityEvent::RequestCreated->value,
        ]);

        $show = $this->actingAs($owner)->get(route('app.requests.show', $documentRequest));
        $show->assertOk();
        $show->assertSee('إقرار القيمة المضافة — الربع الرابع');
        $show->assertSee('Sales invoices');
        $show->assertSee(__('app.requests.status_help', locale: 'ar'));
        $show->assertSee(__('app.requests.add_item', locale: 'ar'));
    }

    public function test_owner_can_create_a_request_from_scratch_add_items_and_send_it(): void
    {
        Mail::fake();

        $office = Office::factory()->create();
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);
        $client = Client::factory()->create([
            'office_id' => $office->id,
            'name' => 'Nakhla Trading Co',
            'email' => 'client@nakhla.test',
        ]);

        $response = $this->actingAs($owner)->post(route('app.requests.store'), [
            'client_id' => $client->id,
            'template_id' => '',
            'title' => 'Scratch request',
            'message' => '',
            'due_date' => '',
            'locale' => 'en',
        ]);

        $documentRequest = DocumentRequest::withoutGlobalScopes()->firstOrFail();

        $response->assertRedirect(route('app.requests.show', $documentRequest));
        $this->assertSame(RequestStatus::Draft, $documentRequest->status);
        $this->assertNull($documentRequest->template_id);
        $this->assertSame(0, $documentRequest->items()->count());

        // Sending without items is blocked.
        $sendWithoutItems = $this->actingAs($owner)->post(route('app.requests.send', $documentRequest));
        $sendWithoutItems->assertSessionHas('error', __('app.requests.need_items', locale: 'en'));
        $this->assertSame(RequestStatus::Draft, $documentRequest->fresh()->status);

        // Add an item through the request page form.
        $addItem = $this->actingAs($owner)->post(route('app.requests.items.store', $documentRequest), [
            'title' => 'Bank statements',
            'description' => 'Last 3 months',
            'type' => 'file',
            'required' => '1',
        ]);
        $addItem->assertRedirect(route('app.requests.show', $documentRequest));
        $addItem->assertSessionHas('success', __('app.requests.item_added', locale: 'en'));

        $item = $documentRequest->items()->firstOrFail();
        $this->assertSame('Bank statements', $item->title);
        $this->assertSame('Last 3 months', $item->description);
        $this->assertSame(ItemType::File, $item->type);
        $this->assertTrue($item->required);
        $this->assertSame((int) config('portal.max_files_per_item', 10), $item->max_files);
        $this->assertDatabaseHas('activity_logs', [
            'request_id' => $documentRequest->id,
            'event' => ActivityEvent::ItemAdded->value,
        ]);

        // Add an optional checkbox item (unchecked required flag).
        $this->actingAs($owner)->post(route('app.requests.items.store', $documentRequest), [
            'title' => 'Confirm ownership',
            'type' => 'checkbox',
        ])->assertRedirect(route('app.requests.show', $documentRequest));

        $checkboxItem = $documentRequest->items()->get()[1];
        $this->assertSame(ItemType::Checkbox, $checkboxItem->type);
        $this->assertFalse($checkboxItem->required);
        $this->assertSame(1, $checkboxItem->sort_order);

        // Now send the draft.
        $send = $this->actingAs($owner)->post(route('app.requests.send', $documentRequest));

        $send->assertRedirect(route('app.requests.show', $documentRequest));
        $send->assertSessionHas('success', __('app.requests.sent', locale: 'en'));

        $documentRequest->refresh();
        $this->assertSame(RequestStatus::Active, $documentRequest->status);
        $this->assertSame(1, $documentRequest->portalLinks()->count());
        $this->assertSame(3, $documentRequest->reminders()->count());

        Mail::assertQueued(RequestInvitationMail::class, function (RequestInvitationMail $mail) use ($client) {
            return $mail->hasTo($client->email);
        });
    }

    public function test_creating_from_template_with_send_now_activates_the_request_immediately(): void
    {
        Mail::fake();

        $office = Office::factory()->create();
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);
        $client = Client::factory()->create([
            'office_id' => $office->id,
            'email' => 'client@example.test',
        ]);
        $template = Template::factory()->create(['name_en' => 'System template', 'name_ar' => 'قالب نظامي']);
        TemplateItem::factory()->create([
            'template_id' => $template->id,
            'title_en' => 'Commercial registration',
            'title_ar' => 'السجل التجاري',
            'type' => ItemType::File,
        ]);

        $response = $this->actingAs($owner)->post(route('app.requests.store'), [
            'client_id' => $client->id,
            'template_id' => $template->id,
            'title' => 'CR request',
            'locale' => 'en',
            'send_now' => '1',
        ]);

        $documentRequest = DocumentRequest::withoutGlobalScopes()->firstOrFail();

        $response->assertRedirect(route('app.requests.show', $documentRequest));
        $response->assertSessionHas('success', __('app.requests.created_and_sent', locale: 'en'));

        $this->assertSame(RequestStatus::Active, $documentRequest->status);
        $this->assertSame(1, $documentRequest->portalLinks()->whereNull('revoked_at')->count());
        $this->assertSame(3, $documentRequest->reminders()->where('status', 'pending')->count());
        Mail::assertQueued(RequestInvitationMail::class, 1);
    }

    public function test_create_from_scratch_with_send_now_keeps_the_draft_when_there_are_no_items(): void
    {
        Mail::fake();

        $office = Office::factory()->create();
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);
        $client = Client::factory()->create(['office_id' => $office->id]);

        $response = $this->actingAs($owner)->post(route('app.requests.store'), [
            'client_id' => $client->id,
            'template_id' => '',
            'title' => 'Empty scratch request',
            'locale' => 'en',
            'send_now' => '1',
        ]);

        $documentRequest = DocumentRequest::withoutGlobalScopes()->firstOrFail();

        $response->assertRedirect(route('app.requests.show', $documentRequest));
        $response->assertSessionHas('error', __('app.requests.need_items', locale: 'en'));
        $this->assertSame(RequestStatus::Draft, $documentRequest->status);
        $this->assertSame(0, $documentRequest->portalLinks()->count());
        Mail::assertNothingQueued();
    }

    public function test_owner_can_edit_request_details_and_the_change_is_audited(): void
    {
        $office = Office::factory()->create();
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);
        $client = Client::factory()->create(['office_id' => $office->id]);
        $documentRequest = DocumentRequest::factory()->active()->create([
            'office_id' => $office->id,
            'client_id' => $client->id,
            'title' => 'Old title',
            'message' => 'Old message',
            'locale' => 'ar',
        ]);

        $edit = $this->actingAs($owner)->get(route('app.requests.edit', $documentRequest));
        $edit->assertOk();
        $edit->assertSee('Old title');

        $response = $this->actingAs($owner)->put(route('app.requests.update', $documentRequest), [
            'title' => 'New title',
            'message' => 'New message',
            'due_date' => now()->addDays(5)->toDateString(),
            'locale' => 'en',
        ]);

        $response->assertRedirect(route('app.requests.show', $documentRequest));
        $response->assertSessionHas('success', __('app.requests.updated', locale: 'en'));

        $documentRequest->refresh();
        $this->assertSame('New title', $documentRequest->title);
        $this->assertSame('New message', $documentRequest->message);
        $this->assertSame('en', $documentRequest->locale);
        $this->assertSame(now()->addDays(5)->toDateString(), $documentRequest->due_date->toDateString());

        $log = ActivityLog::withoutGlobalScope('office')
            ->where('request_id', $documentRequest->id)
            ->where('event', ActivityEvent::RequestUpdated->value)
            ->firstOrFail();

        $this->assertSame($owner->id, $log->actor_id);
        $this->assertContains('title', $log->properties['changed']);
        $this->assertContains('message', $log->properties['changed']);
        $this->assertContains('locale', $log->properties['changed']);
        $this->assertContains('due_date', $log->properties['changed']);

        // Completed requests can no longer be edited.
        $completed = DocumentRequest::factory()->completed()->create([
            'office_id' => $office->id,
            'client_id' => $client->id,
            'title' => 'Completed title',
        ]);

        $this->actingAs($owner)->get(route('app.requests.edit', $completed))
            ->assertRedirect(route('app.requests.show', $completed))
            ->assertSessionHas('error', __('app.requests.not_editable', locale: 'en'));

        $this->actingAs($owner)->put(route('app.requests.update', $completed), [
            'title' => 'Changed',
            'locale' => 'en',
        ])->assertRedirect(route('app.requests.show', $completed))
            ->assertSessionHas('error', __('app.requests.not_editable', locale: 'en'));

        $this->assertSame('Completed title', $completed->fresh()->title);
    }

    public function test_items_can_only_be_removed_when_they_have_no_answer_or_files(): void
    {
        $office = Office::factory()->create();
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);
        $client = Client::factory()->create(['office_id' => $office->id]);

        $documentRequest = DocumentRequest::factory()->active()->create([
            'office_id' => $office->id,
            'client_id' => $client->id,
        ]);

        $emptyItem = RequestItem::factory()->create([
            'request_id' => $documentRequest->id,
            'title' => 'Unanswered item',
            'type' => ItemType::Text,
        ]);
        $answeredItem = RequestItem::factory()->create([
            'request_id' => $documentRequest->id,
            'title' => 'Answered item',
            'type' => ItemType::Text,
            'response_value' => 'Yes',
            'answered_at' => now(),
        ]);
        $fileItem = RequestItem::factory()->create([
            'request_id' => $documentRequest->id,
            'title' => 'File item',
            'type' => ItemType::File,
        ]);
        DocumentFile::factory()->create([
            'office_id' => $office->id,
            'request_id' => $documentRequest->id,
            'request_item_id' => $fileItem->id,
        ]);

        $removeEmpty = $this->actingAs($owner)->delete(route('app.requests.items.destroy', [$documentRequest, $emptyItem]));
        $removeEmpty->assertRedirect(route('app.requests.show', $documentRequest));
        $removeEmpty->assertSessionHas('success', __('app.requests.item_deleted', locale: 'en'));
        $this->assertDatabaseMissing('request_items', ['id' => $emptyItem->id]);
        $this->assertDatabaseHas('activity_logs', [
            'request_id' => $documentRequest->id,
            'event' => ActivityEvent::ItemRemoved->value,
        ]);

        $this->actingAs($owner)->delete(route('app.requests.items.destroy', [$documentRequest, $answeredItem]))
            ->assertRedirect(route('app.requests.show', $documentRequest))
            ->assertSessionHas('error', __('app.requests.item_delete_blocked', locale: 'en'));
        $this->assertDatabaseHas('request_items', ['id' => $answeredItem->id]);

        $this->actingAs($owner)->delete(route('app.requests.items.destroy', [$documentRequest, $fileItem]))
            ->assertRedirect(route('app.requests.show', $documentRequest))
            ->assertSessionHas('error', __('app.requests.item_delete_blocked', locale: 'en'));
        $this->assertDatabaseHas('request_items', ['id' => $fileItem->id]);

        // An item that belongs to another request in the same office cannot be removed through this URL.
        $otherRequest = DocumentRequest::factory()->active()->create([
            'office_id' => $office->id,
            'client_id' => $client->id,
        ]);
        $foreignItem = RequestItem::factory()->create([
            'request_id' => $otherRequest->id,
            'title' => 'Other request item',
            'type' => ItemType::Text,
        ]);

        $this->actingAs($owner)->delete(route('app.requests.items.destroy', [$documentRequest, $foreignItem]))
            ->assertNotFound();
        $this->assertDatabaseHas('request_items', ['id' => $foreignItem->id]);

        // Completed requests reject new items.
        $completed = DocumentRequest::factory()->completed()->create([
            'office_id' => $office->id,
            'client_id' => $client->id,
        ]);

        $this->actingAs($owner)->post(route('app.requests.items.store', $completed), [
            'title' => 'Late item',
            'type' => 'text',
        ])->assertRedirect(route('app.requests.show', $completed))
            ->assertSessionHas('error', __('app.requests.not_editable', locale: 'en'));

        $this->assertSame(0, $completed->items()->count());
    }

    public function test_requests_are_isolated_between_offices(): void
    {
        $officeA = Office::factory()->create();
        $ownerA = User::factory()->ownerOf($officeA)->create(['locale' => 'en']);
        $clientA = Client::factory()->create(['office_id' => $officeA->id]);

        $officeB = Office::factory()->create();
        $ownerB = User::factory()->ownerOf($officeB)->create(['locale' => 'en']);
        $clientB = Client::factory()->create(['office_id' => $officeB->id, 'email' => 'b@example.test']);

        $templateB = Template::factory()->ownedBy($officeB->id, 'sa')->create();
        $requestB = DocumentRequest::factory()->active()->create([
            'office_id' => $officeB->id,
            'client_id' => $clientB->id,
            'title' => 'Secret office B request',
        ]);
        $itemB = RequestItem::factory()->create([
            'request_id' => $requestB->id,
            'title' => 'Secret item',
        ]);
        $fileB = DocumentFile::factory()->create([
            'office_id' => $officeB->id,
            'request_id' => $requestB->id,
            'request_item_id' => $itemB->id,
        ]);

        $this->actingAs($ownerA)->get(route('app.requests.index'))
            ->assertOk()
            ->assertDontSee('Secret office B request');

        $this->actingAs($ownerA)->get(route('app.requests.create'))
            ->assertOk()
            ->assertDontSee($templateB->name_ar);

        $this->actingAs($ownerA)->get(route('app.requests.show', $requestB))->assertNotFound();
        $this->actingAs($ownerA)->get(route('app.requests.edit', $requestB))->assertNotFound();

        $this->actingAs($ownerA)->put(route('app.requests.update', $requestB), [
            'title' => 'Hijacked',
            'locale' => 'en',
        ])->assertNotFound();

        $this->actingAs($ownerA)->delete(route('app.requests.destroy', $requestB))->assertNotFound();
        $this->actingAs($ownerA)->post(route('app.requests.send', $requestB))->assertNotFound();
        $this->actingAs($ownerA)->post(route('app.requests.complete', $requestB))->assertNotFound();
        $this->actingAs($ownerA)->post(route('app.requests.reopen', $requestB))->assertNotFound();
        $this->actingAs($ownerA)->post(route('app.requests.archive', $requestB))->assertNotFound();
        $this->actingAs($ownerA)->post(route('app.requests.cancel', $requestB))->assertNotFound();
        $this->actingAs($ownerA)->post(route('app.requests.regenerate', $requestB))->assertNotFound();
        $this->actingAs($ownerA)->post(route('app.requests.remind', $requestB))->assertNotFound();
        $this->actingAs($ownerA)->get(route('app.requests.zip', $requestB))->assertNotFound();
        $this->actingAs($ownerA)->get(route('app.requests.files.download', [$requestB, $fileB]))->assertNotFound();
        $this->actingAs($ownerA)->get(route('app.requests.files.preview', [$requestB, $fileB]))->assertNotFound();

        $this->actingAs($ownerA)->post(route('app.requests.items.store', $requestB), [
            'title' => 'Injected item',
            'type' => 'text',
        ])->assertNotFound();

        $this->actingAs($ownerA)->delete(route('app.requests.items.destroy', [$requestB, $itemB]))
            ->assertNotFound();

        // A client from office B cannot be attached to a request created by office A.
        $this->actingAs($ownerA)->post(route('app.requests.store'), [
            'client_id' => $clientB->id,
            'title' => 'Cross-office client',
            'locale' => 'en',
        ])->assertSessionHasErrors('client_id');

        // A template owned by office B cannot be used by office A.
        $this->actingAs($ownerA)->post(route('app.requests.store'), [
            'client_id' => $clientA->id,
            'template_id' => $templateB->id,
            'title' => 'Cross-office template',
            'locale' => 'en',
        ])->assertSessionHasErrors('template_id');

        // Nothing about office B's request was changed.
        $requestB->refresh();
        $this->assertSame('Secret office B request', $requestB->title);
        $this->assertSame(RequestStatus::Active, $requestB->status);
        $this->assertSame(1, $requestB->items()->count());
        $this->assertDatabaseMissing('activity_logs', [
            'office_id' => $officeA->id,
            'request_id' => $requestB->id,
        ]);
    }

    public function test_read_only_office_can_view_and_download_but_cannot_mutate_requests(): void
    {
        $office = Office::factory()->expiredTrial()->create();
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);
        $client = Client::factory()->create(['office_id' => $office->id]);
        $draft = DocumentRequest::factory()->create([
            'office_id' => $office->id,
            'client_id' => $client->id,
            'title' => 'Draft while read-only',
        ]);
        $item = RequestItem::factory()->create([
            'request_id' => $draft->id,
            'title' => 'Item',
            'type' => ItemType::File,
        ]);
        $active = DocumentRequest::factory()->active()->create([
            'office_id' => $office->id,
            'client_id' => $client->id,
            'title' => 'Active while read-only',
        ]);

        $this->actingAs($owner)->get(route('app.requests.index'))
            ->assertOk()
            ->assertSee('Draft while read-only')
            ->assertSee(__('app.requests.read_only', locale: 'en'));

        $this->actingAs($owner)->get(route('app.requests.create'))
            ->assertOk()
            ->assertSee(__('app.requests.read_only', locale: 'en'));

        $this->actingAs($owner)->get(route('app.requests.show', $draft))
            ->assertOk()
            ->assertSee(__('app.requests.read_only', locale: 'en'))
            ->assertDontSee(__('app.requests.send_request', locale: 'en'));

        $this->actingAs($owner)->post(route('app.requests.store'), [
            'client_id' => $client->id,
            'title' => 'Should not exist',
            'locale' => 'en',
        ])->assertRedirect(route('app.requests.index'))
            ->assertSessionHas('error', __('app.requests.read_only', locale: 'en'));

        $this->assertDatabaseMissing('requests', ['title' => 'Should not exist']);

        $this->actingAs($owner)->put(route('app.requests.update', $draft), [
            'title' => 'Edited while read-only',
            'locale' => 'en',
        ])->assertRedirect(route('app.requests.show', $draft))
            ->assertSessionHas('error', __('app.requests.read_only', locale: 'en'));

        $this->actingAs($owner)->post(route('app.requests.send', $draft))
            ->assertSessionHas('error', __('app.requests.read_only', locale: 'en'));

        $this->actingAs($owner)->post(route('app.requests.complete', $active))
            ->assertSessionHas('error', __('app.requests.read_only', locale: 'en'));

        $this->actingAs($owner)->post(route('app.requests.archive', $active))
            ->assertSessionHas('error', __('app.requests.read_only', locale: 'en'));

        $this->actingAs($owner)->post(route('app.requests.cancel', $active))
            ->assertSessionHas('error', __('app.requests.read_only', locale: 'en'));

        $this->actingAs($owner)->post(route('app.requests.remind', $active))
            ->assertSessionHas('error', __('app.requests.read_only', locale: 'en'));

        $this->actingAs($owner)->post(route('app.requests.regenerate', $active))
            ->assertSessionHas('error', __('app.requests.read_only', locale: 'en'));

        $this->actingAs($owner)->post(route('app.requests.items.store', $draft), [
            'title' => 'New item while read-only',
            'type' => 'text',
        ])->assertRedirect(route('app.requests.show', $draft))
            ->assertSessionHas('error', __('app.requests.read_only', locale: 'en'));

        $this->actingAs($owner)->delete(route('app.requests.items.destroy', [$draft, $item]))
            ->assertRedirect(route('app.requests.show', $draft))
            ->assertSessionHas('error', __('app.requests.read_only', locale: 'en'));

        $this->actingAs($owner)->delete(route('app.requests.destroy', $draft))
            ->assertRedirect(route('app.requests.show', $draft))
            ->assertSessionHas('error', __('app.requests.read_only', locale: 'en'));

        $this->assertSame(RequestStatus::Draft, $draft->fresh()->status);
        $this->assertSame('Draft while read-only', $draft->fresh()->title);
        $this->assertSame(1, $draft->items()->count());
        $this->assertSame(RequestStatus::Active, $active->fresh()->status);
    }

    public function test_office_members_can_manage_requests_like_the_owner(): void
    {
        $office = Office::factory()->create();
        $member = User::factory()->memberOf($office)->create(['locale' => 'en']);
        $client = Client::factory()->create(['office_id' => $office->id]);
        $template = Template::factory()->create(['name_en' => 'System template']);
        TemplateItem::factory()->create([
            'template_id' => $template->id,
            'title_en' => 'Item',
            'title_ar' => 'بند',
            'type' => ItemType::Text,
        ]);

        $this->actingAs($member)->post(route('app.requests.store'), [
            'client_id' => $client->id,
            'template_id' => $template->id,
            'title' => 'Member created request',
            'locale' => 'en',
            'send_now' => '1',
        ])->assertRedirect();

        $documentRequest = DocumentRequest::withoutGlobalScopes()->firstOrFail();

        $this->assertSame($office->id, $documentRequest->office_id);
        $this->assertSame(RequestStatus::Active, $documentRequest->status);

        $this->actingAs($member)->get(route('app.requests.show', $documentRequest))->assertOk();
        $this->actingAs($member)->post(route('app.requests.complete', $documentRequest))
            ->assertRedirect(route('app.requests.show', $documentRequest));

        $this->assertSame(RequestStatus::Completed, $documentRequest->fresh()->status);
        $this->assertDatabaseHas('activity_logs', [
            'request_id' => $documentRequest->id,
            'actor_id' => $member->id,
            'event' => ActivityEvent::RequestCompleted->value,
        ]);
    }
}
