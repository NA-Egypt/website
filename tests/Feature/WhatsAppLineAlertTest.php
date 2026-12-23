<?php

namespace Tests\Feature;

use App\Console\Commands\CheckWhatsAppLines;
use App\Mail\OpsAlertMail;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\TestCase;

class WhatsAppLineAlertTest extends TestCase
{
    /** @var array<string, string>|null Line states the fake gateway returns; null = gateway error. */
    private ?array $gateway = [];

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'ops.alert_email' => 'ops@example.test',
            'whatsapp.api_url' => 'http://gateway.test',
            'whatsapp.device_id' => '198',
        ]);
        Cache::forget(CheckWhatsAppLines::CACHE_KEY);
        Mail::fake();
        Http::fake(['gateway.test/*' => fn () => $this->gateway === null
            ? Http::response('down', 502)
            : Http::response(['results' => collect($this->gateway)
                ->map(fn ($state, $id) => ['id' => (string) $id, 'state' => $state])->values()->all()])]);
    }

    /** @param array<string, string>|null $states */
    private function check(?array $states, int $times = 1): void
    {
        $this->gateway = $states;
        for ($i = 0; $i < $times; $i++) {
            $this->artisan('ops:whatsapp-lines')->assertSuccessful();
        }
    }

    public function test_an_outage_is_emailed_once_and_so_is_the_recovery(): void
    {
        $this->check(['198' => 'logged_in', '888' => 'logged_in']);
        $this->check(['198' => 'logged_in', '888' => 'disconnected']);
        Mail::assertNothingSent();

        $this->check(['198' => 'logged_in', '888' => 'disconnected'], 5);
        Mail::assertSentCount(1);
        Mail::assertSent(OpsAlertMail::class, fn (OpsAlertMail $m) => $m->hasTo('ops@example.test')
            && $m->alertSubject === '1 WhatsApp line(s) DOWN'
            && str_contains($m->body, 'Line 888: disconnected from WhatsApp')
            && ! str_contains($m->body, 'Line 198'));

        $this->check(['198' => 'logged_in', '888' => 'logged_in'], 3);
        Mail::assertSentCount(2);
        Mail::assertSent(OpsAlertMail::class, fn (OpsAlertMail $m) => $m->alertSubject === '1 WhatsApp line(s) back'
            && str_contains($m->body, 'Line 888: connected again'));
    }

    public function test_brief_drops_and_never_paired_slots_are_not_reported(): void
    {
        $this->check(['198' => 'logged_in', 'default' => 'disconnected'], 3);
        $this->check(['198' => 'disconnected', 'default' => 'disconnected']);
        $this->check(['198' => 'logged_in', 'default' => 'disconnected'], 3);
        $this->check(['198' => 'disconnected', 'default' => 'disconnected']);

        Mail::assertNothingSent();
    }

    public function test_the_default_line_is_watched_even_if_never_seen_connected(): void
    {
        $this->check(['198' => 'disconnected'], 3);

        Mail::assertSentCount(1);
    }

    public function test_an_unreachable_gateway_is_one_email_covering_every_line(): void
    {
        $this->check(['198' => 'logged_in', '888' => 'logged_in']);
        $this->check(null, 4);

        Mail::assertSentCount(1);
        Mail::assertSent(OpsAlertMail::class, fn (OpsAlertMail $m) => $m->alertSubject === '2 WhatsApp line(s) DOWN'
            && str_contains($m->body, 'Line 198: the WhatsApp gateway is not answering')
            && str_contains($m->body, 'Line 888: the WhatsApp gateway is not answering'));
    }

    public function test_a_deleted_line_is_reported_once_then_forgotten(): void
    {
        $this->check(['198' => 'logged_in', '888' => 'logged_in']);
        $this->check(['198' => 'logged_in'], 4);

        Mail::assertSentCount(1);
        Mail::assertSent(OpsAlertMail::class, fn (OpsAlertMail $m) => str_contains($m->body, 'Line 888: it was removed'));
        $this->assertSame(['198'], array_map('strval', array_keys(Cache::get(CheckWhatsAppLines::CACHE_KEY))));
    }

    public function test_a_failed_email_is_tried_again(): void
    {
        $this->check(['198' => 'logged_in']);
        $this->check(['198' => 'disconnected']);

        $real = Mail::getFacadeRoot();
        Mail::shouldReceive('to')->once()->andThrow(new RuntimeException('SMTP down'));
        try {
            $this->artisan('ops:whatsapp-lines')->run();
            $this->fail('The mail error should surface in the log.');
        } catch (RuntimeException $e) {
            $this->assertSame('SMTP down', $e->getMessage());
        }

        Mail::swap($real);
        $this->check(['198' => 'disconnected'], 2);
        Mail::assertSentCount(1);
    }

    public function test_the_check_only_reads_from_the_gateway(): void
    {
        $this->check(['198' => 'disconnected'], 3);

        $requests = collect(Http::recorded())->map(fn ($pair) => $pair[0])
            ->map(fn (Request $r) => $r->method().' '.$r->url())->unique()->values()->all();
        $this->assertSame(['GET http://gateway.test/devices'], $requests);
    }

    public function test_it_is_off_without_an_address_and_scheduled_every_five_minutes(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($e) => str_contains((string) $e->command, 'ops:whatsapp-lines'));
        $this->assertSame('*/5 * * * *', $event?->expression);

        config(['ops.alert_email' => null]);
        $this->check(['198' => 'disconnected'], 3);
        Mail::assertNothingSent();
        Http::assertNothingSent();
    }
}
