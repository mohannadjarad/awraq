<?php

namespace Tests\Feature;

use App\Actions\Requests\ReopenRequest;
use App\Enums\ActivityEvent;
use App\Enums\ItemType;
use App\Livewire\Portal\Checklist;
use App\Mail\OfficeActivityMail;
use App\Models\ActivityLog;
use App\Models\Client;
use App\Models\DocumentFile;
use App\Models\DocumentRequest;
use App\Models\Office;
use App\Models\PortalLink;
use App\Models\RequestItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class PortalResponsesTest extends TestCase
{
    use RefreshDatabase;

    private const PDF = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(config('portal.disk', 'local'));
        Storage::fake('public');
        Mail::fake();
    }

    /**
     * @param  array<string, mixed>  $requestOverrides
     * @return array{0: Office, 1: User, 2: DocumentRequest, 3: PortalLink}
     */
    private function makePortal(array $requestOverrides = [], string $officeName = 'Awraq Accounting'): array
    {
        $office = Office::factory()->create([
            'name' => $officeName,
            'default_locale' => 'ar',
        ]);
        $owner = User::factory()->ownerOf($office)->create(['locale' => 'en']);
        $client = Client::factory()->create([
            'office_id' => $office->id,
            'name' => 'Nakhla Trading',
            'email' => 'client@nakhla.test',
        ]);

        $documentRequest = DocumentRequest::factory()->active()->create(array_merge([
            'office_id' => $office->id,
            'client_id' => $client->id,
            'title' => 'Tax documents',
            'locale' => 'en',
        ], $requestOverrides));

        $link = PortalLink::factory()->create([
            'request_id' => $documentRequest->id,
            'expires_at' => now()->addDays(20),
        ]);

        return [$office, $owner, $documentRequest, $link];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function item(DocumentRequest $request, ItemType $type, array $attributes = []): RequestItem
    {
        return RequestItem::factory()->ofType($type)->create(array_merge([
            'request_id' => $request->id,
            'title' => ucfirst($type->value).' item',
            'required' => true,
        ], $attributes));
    }

    private function pdf(string $name = 'cr.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, self::PDF);
    }

    private function logsFor(DocumentRequest $request, ActivityEvent $event)
    {
        return ActivityLog::withoutGlobalScope('office')
            ->where('request_id', $request->id)
            ->where('event', $event->value)
            ->orderBy('id')
            ->get();
    }

    public function test_all_answer_types_are_saved_immediately_and_reloaded_from_the_database(): void
    {
        [$office, $owner, $documentRequest, $link] = $this->makePortal();
        $token = $link->plainToken();

        $text = $this->item($documentRequest, ItemType::Text, ['title' => 'Tax number', 'sort_order' => 0]);
        $textarea = $this->item($documentRequest, ItemType::Textarea, ['title' => 'Activity notes', 'sort_order' => 1]);
        $date = $this->item($documentRequest, ItemType::Date, ['title' => 'Incorporation date', 'sort_order' => 2]);
        $number = $this->item($documentRequest, ItemType::Number, ['title' => 'Capital', 'sort_order' => 3]);
        $select = $this->item($documentRequest, ItemType::Select, [
            'title' => 'Return type',
            'options' => ['VAT', 'Zakat', 'Mixed'],
            'sort_order' => 4,
        ]);
        $checkbox = $this->item($documentRequest, ItemType::Checkbox, ['title' => 'Confirmation', 'sort_order' => 5]);

        $component = Livewire::test(Checklist::class, ['token' => $token, 'locale' => 'en']);

        $component->assertHasNoErrors();
        $component->assertSee(__('app.portal.items_progress', ['done' => 0, 'total' => 6], 'en'));
        $component->assertSee(__('app.portal.needs_attention', locale: 'en'));
        $component->assertSee(__('app.portal.submit_help', locale: 'en'));

        // Every non-file type saves as soon as the client changes it (blur / change).
        $component->set('answers.'.$text->id, '  300012345600003  ');
        $component->assertSet('saved.'.$text->id, true);
        $component->assertSee(__('app.portal.saved', locale: 'en'));
        $this->assertSame('300012345600003', $text->fresh()->response_value);
        $this->assertNotNull($text->fresh()->answered_at);

        $component->set('answers.'.$textarea->id, "Line one\nLine two");
        $component->set('answers.'.$date->id, '2024-03-15');
        $component->set('answers.'.$number->id, '150000.50');
        $component->set('answers.'.$select->id, 'Zakat');
        $component->set('answers.'.$checkbox->id, true);

        $component->assertHasNoErrors();
        $this->assertSame("Line one\nLine two", $textarea->fresh()->response_value);
        $this->assertSame('2024-03-15', $date->fresh()->response_value);
        $this->assertSame('150000.50', $number->fresh()->response_value);
        $this->assertSame('Zakat', $select->fresh()->response_value);
        $this->assertSame('1', $checkbox->fresh()->response_value);

        foreach ([$text, $textarea, $date, $number, $select, $checkbox] as $item) {
            $this->assertNotNull($item->fresh()->answered_at, 'Missing answered_at for '.$item->title);
        }

        $component->assertSee(__('app.portal.items_progress', ['done' => 6, 'total' => 6], 'en'));
        $component->assertSee(__('app.portal.done', locale: 'en'));

        // One audit entry per answered item and one office email per newly answered item.
        $logs = $this->logsFor($documentRequest, ActivityEvent::ItemAnswered);
        $this->assertCount(6, $logs);

        foreach ($logs as $log) {
            $this->assertSame($office->id, $log->office_id);
            $this->assertSame('client', $log->actor_type);
            $this->assertNull($log->actor_id);
            $this->assertArrayHasKey('item_id', $log->properties);
            $this->assertArrayHasKey('title', $log->properties);
            $this->assertArrayHasKey('type', $log->properties);
            $this->assertStringNotContainsString($token, json_encode($log->properties));
        }

        $this->assertSame(
            ['checkbox', 'date', 'number', 'select', 'text', 'textarea'],
            $logs->pluck('properties.type')->sort()->values()->all(),
        );

        Mail::assertQueued(OfficeActivityMail::class, 6);
        Mail::assertQueued(OfficeActivityMail::class, function (OfficeActivityMail $mail) use ($owner) {
            return $mail->activity === 'answered' && $mail->hasTo($owner->email);
        });

        // A brand new component (new visit) is pre-filled from the database.
        $fresh = Livewire::test(Checklist::class, ['token' => $token, 'locale' => 'en']);
        $fresh->assertSet('answers.'.$text->id, '300012345600003');
        $fresh->assertSet('answers.'.$textarea->id, "Line one\nLine two");
        $fresh->assertSet('answers.'.$date->id, '2024-03-15');
        $fresh->assertSet('answers.'.$number->id, '150000.50');
        $fresh->assertSet('answers.'.$select->id, 'Zakat');
        $fresh->assertSet('answers.'.$checkbox->id, true);
        $fresh->assertSee(__('app.portal.items_progress', ['done' => 6, 'total' => 6], 'en'));

        // Editing an existing answer is saved and logged, but does not email the office again.
        $fresh->set('answers.'.$text->id, '300099999900003');
        $fresh->assertHasNoErrors();
        $this->assertSame('300099999900003', $text->fresh()->response_value);
        $this->assertCount(7, $this->logsFor($documentRequest, ActivityEvent::ItemAnswered));
        Mail::assertQueued(OfficeActivityMail::class, 6);
    }

    public function test_invalid_answers_are_rejected_with_localized_messages_without_overwriting_stored_values(): void
    {
        [$office, $owner, $documentRequest, $link] = $this->makePortal();

        $number = $this->item($documentRequest, ItemType::Number, ['title' => 'Capital', 'sort_order' => 0]);
        $date = $this->item($documentRequest, ItemType::Date, ['title' => 'Incorporation date', 'sort_order' => 1]);
        $select = $this->item($documentRequest, ItemType::Select, [
            'title' => 'Return type',
            'options' => ['VAT', 'Zakat'],
            'sort_order' => 2,
        ]);
        $text = $this->item($documentRequest, ItemType::Text, ['title' => 'Tax number', 'sort_order' => 3]);
        $textarea = $this->item($documentRequest, ItemType::Textarea, ['title' => 'Notes', 'sort_order' => 4]);
        $optional = $this->item($documentRequest, ItemType::Text, ['title' => 'Extra notes', 'required' => false, 'sort_order' => 5]);

        $component = Livewire::test(Checklist::class, ['token' => $link->plainToken(), 'locale' => 'en']);

        $component->set('answers.'.$number->id, 'not a number');
        $component->assertHasErrors(['answer.'.$number->id => __('app.portal.errors.not_number', locale: 'en')]);
        $component->assertSet('saved.'.$number->id, null);
        $this->assertNull($number->fresh()->response_value);

        $component->set('answers.'.$date->id, '2026-02-30');
        $component->assertHasErrors(['answer.'.$date->id => __('app.portal.errors.not_date', locale: 'en')]);
        $component->set('answers.'.$date->id, '27/12/2026');
        $component->assertHasErrors(['answer.'.$date->id => __('app.portal.errors.not_date', locale: 'en')]);
        $this->assertNull($date->fresh()->response_value);

        $component->set('answers.'.$select->id, 'Customs');
        $component->assertHasErrors(['answer.'.$select->id => __('app.portal.errors.not_option', locale: 'en')]);
        $this->assertNull($select->fresh()->response_value);

        $component->set('answers.'.$text->id, str_repeat('a', 256));
        $component->assertHasErrors(['answer.'.$text->id => __('app.portal.errors.too_long', locale: 'en')]);
        $this->assertNull($text->fresh()->response_value);

        $component->set('answers.'.$textarea->id, str_repeat('b', 5001));
        $component->assertHasErrors(['answer.'.$textarea->id => __('app.portal.errors.too_long', locale: 'en')]);
        $this->assertNull($textarea->fresh()->response_value);

        // Nothing invalid was persisted or announced to the office.
        $this->assertSame(0, $this->logsFor($documentRequest, ActivityEvent::ItemAnswered)->count());
        Mail::assertNothingQueued();

        // Valid values are accepted and clear the error on that item.
        $component->set('answers.'.$number->id, '42');
        $component->assertHasNoErrors(['answer.'.$number->id]);
        $this->assertSame('42', $number->fresh()->response_value);

        // An invalid edit never overwrites a previously stored valid value.
        $component->set('answers.'.$number->id, 'abc');
        $component->assertHasErrors(['answer.'.$number->id => __('app.portal.errors.not_number', locale: 'en')]);
        $this->assertSame('42', $number->fresh()->response_value);

        // Boundary lengths and valid date/select values are accepted.
        $component->set('answers.'.$date->id, '2026-12-27');
        $component->set('answers.'.$select->id, 'VAT');
        $component->set('answers.'.$text->id, str_repeat('c', 255));
        $component->set('answers.'.$textarea->id, str_repeat('b', 5000));

        $component->assertHasNoErrors([
            'answer.'.$date->id,
            'answer.'.$select->id,
            'answer.'.$text->id,
            'answer.'.$textarea->id,
        ]);

        $this->assertSame('2026-12-27', $date->fresh()->response_value);
        $this->assertSame('VAT', $select->fresh()->response_value);
        $this->assertSame(str_repeat('c', 255), $text->fresh()->response_value);
        $this->assertSame(str_repeat('b', 5000), $textarea->fresh()->response_value);

        // An optional item may stay empty.
        $component->set('answers.'.$optional->id, '');
        $component->assertHasNoErrors(['answer.'.$optional->id]);
        $this->assertNull($optional->fresh()->response_value);
        $component->assertSet('saved.'.$optional->id, true);
    }

    public function test_clearing_a_required_answer_persists_the_empty_state_and_reasks_for_input(): void
    {
        [$office, $owner, $documentRequest, $link] = $this->makePortal();
        $text = $this->item($documentRequest, ItemType::Text, ['title' => 'Tax number']);

        $component = Livewire::test(Checklist::class, ['token' => $link->plainToken(), 'locale' => 'en']);

        $component->set('answers.'.$text->id, 'ACME 300');
        $component->assertHasNoErrors();
        $this->assertSame('ACME 300', $text->fresh()->response_value);
        $this->assertNotNull($text->fresh()->answered_at);
        $component->assertSee(__('app.portal.items_progress', ['done' => 1, 'total' => 1], 'en'));
        Mail::assertQueued(OfficeActivityMail::class, 1);

        $component->set('answers.'.$text->id, '');
        $component->assertHasErrors(['answer.'.$text->id => __('app.portal.errors.required', locale: 'en')]);
        $this->assertNull($text->fresh()->response_value);
        $this->assertNull($text->fresh()->answered_at);
        $component->assertSet('saved.'.$text->id, null);
        $component->assertSee(__('app.portal.items_progress', ['done' => 0, 'total' => 1], 'en'));
        $component->assertSee(__('app.portal.errors.required', locale: 'en'));

        // Clearing is an edit, not a new answer: the office is not emailed again.
        Mail::assertQueued(OfficeActivityMail::class, 1);
        $this->assertCount(2, $this->logsFor($documentRequest, ActivityEvent::ItemAnswered));

        // Answering again notifies the office once more.
        $component->set('answers.'.$text->id, 'ACME 301');
        $component->assertHasNoErrors(['answer.'.$text->id]);
        $this->assertSame('ACME 301', $text->fresh()->response_value);
        $this->assertNotNull($text->fresh()->answered_at);
        Mail::assertQueued(OfficeActivityMail::class, 2);
        $this->assertCount(3, $this->logsFor($documentRequest, ActivityEvent::ItemAnswered));
        $component->assertSee(__('app.portal.saved', locale: 'en'));
    }

    public function test_required_checkbox_can_be_toggled_and_cleared(): void
    {
        [$office, $owner, $documentRequest, $link] = $this->makePortal();
        $checkbox = $this->item($documentRequest, ItemType::Checkbox, ['title' => 'Confirmation']);

        $component = Livewire::test(Checklist::class, ['token' => $link->plainToken(), 'locale' => 'en']);
        $component->assertSet('answers.'.$checkbox->id, false);
        $component->assertSee(__('app.portal.items_progress', ['done' => 0, 'total' => 1], 'en'));

        $component->set('answers.'.$checkbox->id, true);
        $component->assertHasNoErrors();
        $this->assertSame('1', $checkbox->fresh()->response_value);
        $this->assertNotNull($checkbox->fresh()->answered_at);
        $component->assertSee(__('app.portal.items_progress', ['done' => 1, 'total' => 1], 'en'));
        Mail::assertQueued(OfficeActivityMail::class, 1);

        $component->set('answers.'.$checkbox->id, false);
        $component->assertHasErrors(['answer.'.$checkbox->id => __('app.portal.errors.required', locale: 'en')]);
        $this->assertNull($checkbox->fresh()->response_value);
        $this->assertNull($checkbox->fresh()->answered_at);
        $component->assertSee(__('app.portal.items_progress', ['done' => 0, 'total' => 1], 'en'));
        $this->assertCount(2, $this->logsFor($documentRequest, ActivityEvent::ItemAnswered));
        Mail::assertQueued(OfficeActivityMail::class, 1);

        $component->set('answers.'.$checkbox->id, true);
        $component->assertHasNoErrors();
        $this->assertSame('1', $checkbox->fresh()->response_value);
        Mail::assertQueued(OfficeActivityMail::class, 2);
    }

    public function test_submit_is_blocked_until_required_items_are_complete_then_completes_and_notifies_the_office(): void
    {
        [$office, $owner, $documentRequest, $link] = $this->makePortal();
        $token = $link->plainToken();

        $text = $this->item($documentRequest, ItemType::Text, ['title' => 'Tax number', 'sort_order' => 0]);
        $optional = $this->item($documentRequest, ItemType::Text, ['title' => 'Extra notes', 'required' => false, 'sort_order' => 1]);
        $file = $this->item($documentRequest, ItemType::File, ['title' => 'Commercial registration', 'sort_order' => 2]);

        $component = Livewire::test(Checklist::class, ['token' => $token, 'locale' => 'en']);

        // Nothing required is answered yet: submitting is refused and nothing changes.
        $component->call('submit');
        $component->assertHasErrors(['submit' => __('app.portal.submit_missing', locale: 'en')]);
        $this->assertTrue($documentRequest->fresh()->isActive());
        $this->assertSame(0, $this->logsFor($documentRequest, ActivityEvent::RequestSubmitted)->count());
        Mail::assertNothingQueued();

        // Answer the text item and upload the file; the optional item stays empty.
        $component->set('answers.'.$text->id, '300012345600003');
        $component->set('uploads.'.$file->id, [$this->pdf('cr.pdf')]);
        $component->assertHasNoErrors(['answer.'.$text->id, 'upload.'.$file->id]);
        $component->assertSee(__('app.portal.items_progress', ['done' => 2, 'total' => 2], 'en'));

        $component->call('submit');
        $component->assertHasNoErrors();
        $component->assertRedirect(route('portal.show', ['token' => $token, 'lang' => 'en']));

        $fresh = $documentRequest->fresh();
        $this->assertTrue($fresh->isCompleted());
        $this->assertNotNull($fresh->completed_at);
        $this->assertSame(1, DocumentFile::withoutGlobalScope('office')->where('request_id', $documentRequest->id)->count());
        $this->assertNull($optional->fresh()->response_value);

        $submitted = $this->logsFor($documentRequest, ActivityEvent::RequestSubmitted)->sole();
        $this->assertSame($office->id, $submitted->office_id);
        $this->assertSame('client', $submitted->actor_type);
        $this->assertNull($submitted->actor_id);

        $completed = $this->logsFor($documentRequest, ActivityEvent::RequestCompleted)->sole();
        $this->assertSame($office->id, $completed->office_id);
        $this->assertSame('system', $completed->actor_type);
        $this->assertNull($completed->actor_id);

        // Office notifications: answered + uploaded + submitted.
        Mail::assertQueued(OfficeActivityMail::class, 3);
        Mail::assertQueued(OfficeActivityMail::class, function (OfficeActivityMail $mail) use ($owner) {
            return $mail->activity === 'submitted'
                && $mail->hasTo($owner->email)
                && $mail->request->client?->name === 'Nakhla Trading';
        });

        // The portal now shows the confirmation screen with a read-only summary.
        $page = $this->get(route('portal.show', ['token' => $token, 'lang' => 'en']));
        $page->assertOk();
        $page->assertSee(__('app.portal.submitted_title', locale: 'en'));
        $page->assertSee(__('app.portal.submitted_body', ['office' => 'Awraq Accounting'], 'en'));
        $page->assertSee('300012345600003');
        $page->assertSee('cr.pdf');
        $page->assertSee('Tax number');
        $page->assertDontSee(__('app.portal.choose_files', locale: 'en'));
        $page->assertDontSee(__('app.portal.submit_help', locale: 'en'));
    }

    public function test_submit_rejects_invalid_required_answers_and_succeeds_after_fixing_them(): void
    {
        [$office, $owner, $documentRequest, $link] = $this->makePortal();
        $number = $this->item($documentRequest, ItemType::Number, ['title' => 'Capital', 'sort_order' => 0]);
        $text = $this->item($documentRequest, ItemType::Text, ['title' => 'Tax number', 'sort_order' => 1]);

        $component = Livewire::test(Checklist::class, ['token' => $link->plainToken(), 'locale' => 'en']);

        // The client typed a grouped number that is not a valid numeric value.
        $component->set('answers.'.$number->id, '12,500');
        $component->assertHasErrors(['answer.'.$number->id => __('app.portal.errors.not_number', locale: 'en')]);
        $component->set('answers.'.$text->id, '300012345600003');

        $component->call('submit');
        $component->assertHasErrors([
            'submit' => __('app.portal.submit_missing', locale: 'en'),
            'answer.'.$number->id => __('app.portal.errors.not_number', locale: 'en'),
        ]);
        $this->assertTrue($documentRequest->fresh()->isActive());
        $this->assertSame(0, $this->logsFor($documentRequest, ActivityEvent::RequestSubmitted)->count());
        Mail::assertQueued(OfficeActivityMail::class, 1);

        // Fixing the value clears the error and lets the submission go through.
        $component->set('answers.'.$number->id, '12500.75');
        $component->assertHasNoErrors(['answer.'.$number->id]);
        $this->assertSame('12500.75', $number->fresh()->response_value);

        $component->call('submit');
        $component->assertRedirect(route('portal.show', ['token' => $link->plainToken(), 'lang' => 'en']));
        $this->assertTrue($documentRequest->fresh()->isCompleted());
        $this->assertSame(1, $this->logsFor($documentRequest, ActivityEvent::RequestSubmitted)->count());
    }

    public function test_completed_and_revoked_requests_reject_further_changes_and_duplicate_submissions(): void
    {
        [$office, $owner, $documentRequest, $link] = $this->makePortal();
        $token = $link->plainToken();
        $text = $this->item($documentRequest, ItemType::Text, ['title' => 'Tax number']);

        $component = Livewire::test(Checklist::class, ['token' => $token, 'locale' => 'en']);
        $component->set('answers.'.$text->id, '300012345600003');
        $component->call('submit')->assertRedirect(route('portal.show', ['token' => $token, 'lang' => 'en']));

        // Re-mounting on the completed request shows the confirmation, not the checklist.
        $completed = Livewire::test(Checklist::class, ['token' => $token, 'locale' => 'en']);
        $completed->assertSee(__('app.portal.submitted_title', locale: 'en'));
        $completed->assertDontSee(__('app.portal.choose_files', locale: 'en'));

        // Trying to answer or submit again is refused without side effects.
        $completed->set('answers.'.$text->id, 'tampered');
        $completed->assertHasErrors(['answer.'.$text->id => __('app.portal.errors.request_not_active', locale: 'en')]);
        $this->assertSame('300012345600003', $text->fresh()->response_value);

        $completed->call('submit');
        $completed->assertHasErrors(['submit' => __('app.portal.errors.request_not_active', locale: 'en')]);

        $this->assertSame(1, $this->logsFor($documentRequest, ActivityEvent::RequestSubmitted)->count());
        $this->assertSame(1, $this->logsFor($documentRequest, ActivityEvent::RequestCompleted)->count());
        Mail::assertQueued(OfficeActivityMail::class, 2);

        // A second request whose link is revoked while the checklist is still open.
        [, , $secondRequest, $secondLink] = $this->makePortal([], 'Second Office');
        $secondText = $this->item($secondRequest, ItemType::Text, ['title' => 'Tax number']);
        $open = Livewire::test(Checklist::class, ['token' => $secondLink->plainToken(), 'locale' => 'en']);

        $secondLink->forceFill(['revoked_at' => now()])->save();

        $open->set('answers.'.$secondText->id, 'late answer');
        $open->assertHasErrors(['answer.'.$secondText->id => __('app.portal.errors.request_not_active', locale: 'en')]);
        $this->assertNull($secondText->fresh()->response_value);

        $open->call('submit');
        $open->assertHasErrors(['submit' => __('app.portal.errors.request_not_active', locale: 'en')]);
        $this->assertTrue($secondRequest->fresh()->isActive());
        $this->assertSame(0, ActivityLog::withoutGlobalScope('office')->where('request_id', $secondRequest->id)->count());

        // A fresh component cannot be mounted with the revoked token at all.
        Livewire::test(Checklist::class, ['token' => $secondLink->plainToken(), 'locale' => 'en'])
            ->assertStatus(404);
    }

    public function test_a_request_with_only_optional_items_can_be_submitted_right_away_and_reopening_keeps_answers(): void
    {
        [$office, $owner, $documentRequest, $link] = $this->makePortal();
        $token = $link->plainToken();

        $optional = $this->item($documentRequest, ItemType::Text, ['title' => 'Extra notes', 'required' => false]);
        $component = Livewire::test(Checklist::class, ['token' => $token, 'locale' => 'en']);
        $component->set('answers.'.$optional->id, 'Nothing else to add');
        $component->call('submit')->assertRedirect(route('portal.show', ['token' => $token, 'lang' => 'en']));
        $this->assertTrue($documentRequest->fresh()->isCompleted());

        // The office reopens the request and asks for one more document.
        app(ReopenRequest::class)->handle($documentRequest->fresh(), $owner);
        $reopened = $documentRequest->fresh();
        $this->assertTrue($reopened->isActive());
        $this->assertTrue($reopened->wasReopened());

        $newItem = $this->item($reopened, ItemType::Text, [
            'title' => 'Updated tax certificate',
            'required' => true,
            'sort_order' => 1,
        ]);

        $afterReopen = Livewire::test(Checklist::class, ['token' => $token, 'locale' => 'en']);
        $afterReopen->assertSee(__('app.portal.reopened_note', locale: 'en'));
        $afterReopen->assertSet('answers.'.$optional->id, 'Nothing else to add');
        $afterReopen->assertSet('answers.'.$newItem->id, '');
        $afterReopen->assertSee(__('app.portal.items_progress', ['done' => 0, 'total' => 1], 'en'));

        // The previous optional answer is kept; the new required item blocks submission.
        $afterReopen->call('submit');
        $afterReopen->assertHasErrors(['submit' => __('app.portal.submit_missing', locale: 'en')]);
        $this->assertTrue($reopened->fresh()->isActive());

        $afterReopen->set('answers.'.$newItem->id, 'CR-2026-001');
        $afterReopen->call('submit')->assertRedirect(route('portal.show', ['token' => $token, 'lang' => 'en']));

        $this->assertTrue($reopened->fresh()->isCompleted());
        $this->assertSame('Nothing else to add', $optional->fresh()->response_value);
        $this->assertSame('CR-2026-001', $newItem->fresh()->response_value);
    }

    public function test_answers_and_submissions_are_scoped_to_the_token_request(): void
    {
        [$officeA, $ownerA, $requestA, $linkA] = $this->makePortal();
        [$officeB, $ownerB, $requestB, $linkB] = $this->makePortal([], 'Other Office LLC');

        $itemA = $this->item($requestA, ItemType::Text, ['title' => 'Tax number A']);
        $itemB = $this->item($requestB, ItemType::Text, ['title' => 'Tax number B']);

        $component = Livewire::test(Checklist::class, ['token' => $linkA->plainToken(), 'locale' => 'en']);

        // Only the token's own items are hydrated and rendered.
        $component->assertSet('answers.'.$itemA->id, '');
        $component->assertSet('answers.'.$itemB->id, null);
        $component->assertSee('Tax number A');
        $component->assertDontSee('Tax number B');

        // An item id belonging to another request is rejected by the token scope.
        $component->set('answers.'.$itemB->id, 'injected');
        $component->assertHasErrors(['answer.'.$itemB->id => __('app.portal.errors.invalid_item', locale: 'en')]);
        $this->assertNull($itemB->fresh()->response_value);
        $this->assertSame(0, ActivityLog::withoutGlobalScope('office')->where('request_id', $requestB->id)->count());

        // Submitting A never completes B, and B's link keeps working independently.
        $component->call('submit');
        $component->assertHasErrors(['submit' => __('app.portal.submit_missing', locale: 'en')]);
        $this->assertTrue($requestA->fresh()->isActive());
        $this->assertTrue($requestB->fresh()->isActive());

        $component->set('answers.'.$itemA->id, 'A-123');
        $component->call('submit')->assertRedirect(route('portal.show', ['token' => $linkA->plainToken(), 'lang' => 'en']));

        $this->assertTrue($requestA->fresh()->isCompleted());
        $this->assertTrue($requestB->fresh()->isActive());
        $this->assertSame(0, ActivityLog::withoutGlobalScope('office')->where('request_id', $requestB->id)->count());
        $this->assertSame('A-123', $itemA->fresh()->response_value);
        $this->assertNull($itemB->fresh()->response_value);

        Mail::assertQueued(OfficeActivityMail::class, function (OfficeActivityMail $mail) use ($ownerA, $ownerB) {
            return $mail->activity === 'submitted'
                && $mail->hasTo($ownerA->email)
                && ! $mail->hasTo($ownerB->email);
        });
    }

    public function test_signed_in_member_of_another_office_can_answer_upload_and_submit_without_scope_leaks(): void
    {
        [$office, $owner, $documentRequest, $link] = $this->makePortal();
        $token = $link->plainToken();

        $text = $this->item($documentRequest, ItemType::Text, ['title' => 'Tax number', 'sort_order' => 0]);
        $file = $this->item($documentRequest, ItemType::File, ['title' => 'Commercial registration', 'sort_order' => 1]);

        $otherOffice = Office::factory()->create(['name' => 'Other Office LLC', 'default_locale' => 'en']);
        $otherOwner = User::factory()->ownerOf($otherOffice)->create(['locale' => 'en']);

        $this->actingAs($otherOwner);

        $component = Livewire::test(Checklist::class, ['token' => $token, 'locale' => 'en']);
        $component->assertSee('Tax number');
        $component->assertDontSee('Other Office LLC');

        $component->set('answers.'.$text->id, '300012345600003');
        $component->assertHasNoErrors();
        $this->assertSame('300012345600003', $text->fresh()->response_value);

        $component->set('uploads.'.$file->id, [$this->pdf('cr.pdf')]);
        $component->assertHasNoErrors();

        $stored = DocumentFile::withoutGlobalScope('office')->where('request_id', $documentRequest->id)->sole();
        $this->assertSame($office->id, $stored->office_id);
        Storage::disk(config('portal.disk', 'local'))->assertExists($stored->path);

        $component->call('submit')->assertRedirect(route('portal.show', ['token' => $token, 'lang' => 'en']));

        // Everything was recorded against the portal's own office, never the signed-in user's office.
        $this->assertTrue(DocumentRequest::withoutGlobalScope('office')->find($documentRequest->id)->isCompleted());
        $this->assertSame(0, ActivityLog::withoutGlobalScope('office')->where('office_id', $otherOffice->id)->count());

        $submitted = $this->logsFor($documentRequest, ActivityEvent::RequestSubmitted)->sole();
        $this->assertSame($office->id, $submitted->office_id);
        $this->assertSame('client', $submitted->actor_type);
        $this->assertNull($submitted->actor_id);

        $this->assertSame(1, $this->logsFor($documentRequest, ActivityEvent::RequestCompleted)->count());
        $this->assertCount(4, ActivityLog::withoutGlobalScope('office')->where('request_id', $documentRequest->id)->get());

        Mail::assertQueued(OfficeActivityMail::class, function (OfficeActivityMail $mail) use ($owner) {
            return $mail->activity === 'submitted'
                && $mail->hasTo($owner->email)
                && $mail->request->office?->name === 'Awraq Accounting'
                && $mail->request->client?->name === 'Nakhla Trading';
        });
    }
}
