<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\DocumentRequest;
use App\Models\Office;
use App\Support\WhatsApp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class WhatsAppTest extends TestCase
{
    use RefreshDatabase;

    private function portalUrl(string $lang = 'ar'): string
    {
        return route('portal.show', ['token' => Str::random(64), 'lang' => $lang]);
    }

    /**
     * @return array{0: array<string, mixed>, 1: string}
     */
    private function decodeMessage(string $url): array
    {
        $parts = parse_url($url);
        parse_str($parts['query'] ?? '', $query);

        return [$parts, (string) ($query['text'] ?? '')];
    }

    public function test_saudi_local_numbers_get_the_country_code_and_an_arabic_message_by_default(): void
    {
        $office = Office::factory()->create(['name' => 'مكتب النخلة', 'country' => 'sa']);
        $client = Client::factory()->create([
            'office_id' => $office->id,
            'name' => 'شركة نخلة للتجارة',
            'phone' => '055 123 4567',
        ]);
        $request = DocumentRequest::factory()->create([
            'office_id' => $office->id,
            'client_id' => $client->id,
            'locale' => 'ar',
        ]);
        $portalUrl = $this->portalUrl();

        $url = WhatsApp::reminderUrl($client, $request, $portalUrl);

        $this->assertNotNull($url);
        $this->assertStringNotContainsString(' ', $url);

        [$parts, $message] = $this->decodeMessage($url);

        $this->assertSame('https', $parts['scheme']);
        $this->assertSame('wa.me', $parts['host']);
        $this->assertSame('/966551234567', $parts['path']);

        $this->assertStringStartsWith('مرحباً شركة نخلة للتجارة،', $message);
        $this->assertStringContainsString('معك مكتب النخلة.', $message);
        $this->assertStringContainsString($portalUrl, $message);
        $this->assertStringContainsString('شكراً لك.', $message);
    }

    public function test_egypt_local_numbers_and_english_requests_produce_an_english_message(): void
    {
        $office = Office::factory()->egypt()->create(['name' => 'Cairo Accounts']);
        $client = Client::factory()->create([
            'office_id' => $office->id,
            'name' => 'Nile Co',
            'phone' => '01012345678',
        ]);
        $request = DocumentRequest::factory()->create([
            'office_id' => $office->id,
            'client_id' => $client->id,
            'locale' => 'en',
        ]);
        $portalUrl = $this->portalUrl('en');

        $url = WhatsApp::reminderUrl($client, $request, $portalUrl);

        [$parts, $message] = $this->decodeMessage((string) $url);

        $this->assertSame('/201012345678', $parts['path']);
        $this->assertStringStartsWith('Hello Nile Co,', $message);
        $this->assertStringContainsString('Cairo Accounts needs you to complete the requested documents here:', $message);
        $this->assertStringContainsString($portalUrl, $message);
        $this->assertStringContainsString('Thank you.', $message);
    }

    public function test_an_explicit_locale_overrides_the_request_locale(): void
    {
        $office = Office::factory()->create(['name' => 'Awraq Office', 'country' => 'sa']);
        $client = Client::factory()->create([
            'office_id' => $office->id,
            'name' => 'Nakhla',
            'phone' => '0551234567',
        ]);
        $request = DocumentRequest::factory()->create([
            'office_id' => $office->id,
            'client_id' => $client->id,
            'locale' => 'ar',
        ]);

        $url = WhatsApp::reminderUrl($client, $request, 'https://awraq.test/p/abc?lang=en', 'en');

        [, $message] = $this->decodeMessage((string) $url);

        $this->assertStringStartsWith('Hello Nakhla,', $message);
    }

    public function test_numbers_are_normalized_to_international_digits(): void
    {
        $saudi = Office::factory()->create(['country' => 'sa']);
        $egypt = Office::factory()->egypt()->create();
        $other = Office::factory()->create(['country' => 'other']);

        $cases = [
            [$saudi, '0551234567', '966551234567'],
            [$saudi, '+966 55 123 4567', '966551234567'],
            [$saudi, '00966551234567', '966551234567'],
            [$saudi, '551234567', '966551234567'],
            [$egypt, '01012345678', '201012345678'],
            [$egypt, '+20 101 234 5678', '201012345678'],
            [$other, '+44 7700 900123', '447700900123'],
            [$other, '0551234567', '0551234567'],
        ];

        foreach ($cases as [$office, $phone, $expected]) {
            $client = new Client(['office_id' => $office->id, 'phone' => $phone]);
            $client->setRelation('office', $office);

            $this->assertSame($expected, $client->whatsappNumber(), "Phone {$phone} in {$office->country}");
        }
    }

    public function test_no_usable_phone_number_means_no_whatsapp_link(): void
    {
        $office = Office::factory()->create(['country' => 'sa']);
        $request = DocumentRequest::factory()->create(['office_id' => $office->id, 'locale' => 'ar']);

        foreach ([null, '', '   ', '---'] as $phone) {
            $client = Client::factory()->make(['office_id' => $office->id, 'phone' => $phone]);
            $client->setRelation('office', $office);

            $this->assertNull($client->whatsappNumber());
            $this->assertNull(WhatsApp::reminderUrl($client, $request, 'https://awraq.test/p/abc'));
        }
    }
}
