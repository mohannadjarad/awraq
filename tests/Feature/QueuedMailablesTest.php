<?php

namespace Tests\Feature;

use App\Mail\OfficeActivityMail;
use App\Mail\ReminderMail;
use App\Mail\RequestInvitationMail;
use App\Mail\TrialEndingMail;
use App\Models\Client;
use App\Models\DocumentRequest;
use App\Models\Office;
use App\Models\PortalLink;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\SendQueuedMailable;
use Tests\TestCase;

class QueuedMailablesTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_mailable_is_queued_after_commit_with_retries_and_backoff(): void
    {
        $office = Office::factory()->create(['trial_ends_at' => now()->addDays(2)]);
        User::factory()->ownerOf($office)->create(['locale' => 'en']);
        $client = Client::factory()->create(['office_id' => $office->id, 'email' => 'client@nakhla.test']);
        $request = DocumentRequest::factory()->active()->create([
            'office_id' => $office->id,
            'client_id' => $client->id,
        ]);
        $link = PortalLink::factory()->create(['request_id' => $request->id]);

        $mailables = [
            new RequestInvitationMail($request, $link),
            new ReminderMail($request, $link),
            new OfficeActivityMail($request, 'submitted'),
            new TrialEndingMail($office, 3),
        ];

        foreach ($mailables as $mailable) {
            $this->assertInstanceOf(ShouldQueue::class, $mailable);
            $this->assertInstanceOf(ShouldQueueAfterCommit::class, $mailable);

            $job = new SendQueuedMailable($mailable);

            $this->assertSame(3, $job->tries, $mailable::class.' should be attempted 3 times');
            $this->assertSame([60, 300, 900], $job->backoff(), $mailable::class.' should back off between attempts');
            $this->assertTrue($job->afterCommit, $mailable::class.' should be queued after the transaction commits');
        }
    }
}
