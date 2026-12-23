<?php

namespace Tests\Feature;

use App\Services\WhatsApp\WhatsAppClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * WhatsApp users on privacy IDs have JIDs like 123456789012345@lid. Their
 * digits are not a phone number: stripping the suffix sent replies to a
 * non-existent account (INVALID_JID, ~9 a day in the live log).
 */
class WhatsAppRecipientTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['whatsapp.api_url' => 'http://gateway.test', 'whatsapp.dev_mode' => false]);
        Http::fake(['gateway.test/*' => Http::response(['code' => 'SUCCESS', 'results' => ['message_id' => 'x', 'is_on_whatsapp' => true]])]);
    }

    public function test_the_gateway_gets_the_right_recipient_for_each_kind_of_address(): void
    {
        $client = new WhatsAppClient;

        foreach ([
            '123456789012345@lid' => '123456789012345@lid',
            '123456789012345:7@lid' => '123456789012345@lid',
            '120363000000000001@g.us' => '120363000000000001@g.us',
            '201001234567@s.whatsapp.net' => '201001234567',
            '+20 100 123 4567' => '201001234567',
        ] as $input => $expected) {
            $this->assertSame($expected, $client->recipientParam($input), $input);
        }
    }

    public function test_messages_to_a_lid_user_keep_the_lid(): void
    {
        $client = new WhatsAppClient;

        $client->sendTextMessage('123456789012345@lid', 'hello');
        $client->sendImageMessage('123456789012345@lid', 'https://example.test/a.png');
        $client->checkUser('123456789012345@lid');
        $client->sendChatPresence('123456789012345@lid');
        $client->sendTextMessage('201001234567@s.whatsapp.net', 'hello');

        $phones = collect(Http::recorded())->map(fn ($pair) => $this->phoneOf($pair[0]))->filter()->values()->all();
        $this->assertSame([
            '123456789012345@lid',
            '123456789012345@lid',
            '123456789012345@lid',
            '123456789012345@lid',
            '201001234567',
        ], $phones);
    }

    public function test_requests_carry_the_gateway_password(): void
    {
        config(['whatsapp.api_key' => 'test-key']);

        (new WhatsAppClient)->listDevices();

        Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Basic '.base64_encode('naegypt:test-key')));
    }

    private function phoneOf(Request $request): ?string
    {
        return $request->data()['phone'] ?? null;
    }
}
