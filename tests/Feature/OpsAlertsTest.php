<?php

namespace Tests\Feature;

use App\Mail\OpsAlertMail;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\TestCase;

class OpsAlertsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ops.alert_email' => 'ops@example.test']);
        Mail::fake();
    }

    public function test_digest_groups_repeated_errors_and_starts_over_after_sending(): void
    {
        Log::error('Payment 1001 failed');
        Log::error('Payment 2002 failed');           // same error, different number
        Log::critical('Disk full');
        Log::warning('Only a warning');               // below error: ignored
        Log::error('Boom', ['exception' => new RuntimeException('Boom')]);

        $this->artisan('ops:error-digest')->assertSuccessful();

        Mail::assertSent(OpsAlertMail::class, function (OpsAlertMail $mail) {
            return $mail->hasTo('ops@example.test')
                && $mail->alertSubject === '4 error(s) in the last hour'
                && str_contains($mail->body, '4 error(s) of 3 kind(s)')
                && str_contains($mail->body, 'ERROR x2')
                && str_contains($mail->body, 'Payment 1001 failed')
                && str_contains($mail->body, 'CRITICAL x1')
                && str_contains($mail->body, 'at tests/Feature/OpsAlertsTest.php:')
                && ! str_contains($mail->body, 'Only a warning');
        });

        // Collected errors were emailed once; the next digest has nothing to send.
        $this->artisan('ops:error-digest')->assertSuccessful();
        Mail::assertSentCount(1);
    }

    public function test_nothing_is_collected_or_sent_without_an_alert_address(): void
    {
        config(['ops.alert_email' => null]);
        Log::error('Something broke');
        $this->artisan('ops:error-digest')->assertSuccessful();

        config(['ops.alert_email' => 'ops@example.test']);
        $this->artisan('ops:error-digest')->assertSuccessful();

        Mail::assertNothingSent();
    }

    public function test_failed_jobs_report_lists_recent_failures_only(): void
    {
        $insert = fn (string $uuid, string $job, $failedAt) => DB::table('failed_jobs')->insert([
            'uuid' => $uuid,
            'connection' => 'redis',
            'queue' => 'default',
            'payload' => json_encode(['displayName' => $job]),
            'exception' => "RuntimeException: WhatsApp API down\n#0 trace line",
            'failed_at' => $failedAt,
        ]);
        $insert('recent-uuid', 'App\\Jobs\\SendWhatsAppBroadcast', now()->subHours(2));
        $insert('old-uuid', 'App\\Jobs\\OldJob', now()->subDays(3));

        $this->artisan('ops:failed-jobs')->assertSuccessful();

        Mail::assertSent(OpsAlertMail::class, function (OpsAlertMail $mail) {
            return $mail->alertSubject === '1 failed queue job(s)'
                && str_contains($mail->body, 'App\\Jobs\\SendWhatsAppBroadcast')
                && str_contains($mail->body, 'uuid: recent-uuid')
                && str_contains($mail->body, 'RuntimeException: WhatsApp API down')
                && ! str_contains($mail->body, '#0 trace line')
                && ! str_contains($mail->body, 'old-uuid');
        });
    }

    public function test_failed_jobs_report_sends_nothing_when_no_jobs_failed(): void
    {
        $this->artisan('ops:failed-jobs')->assertSuccessful();

        Mail::assertNothingSent();
    }

    public function test_both_reports_are_scheduled(): void
    {
        $commands = collect(app(Schedule::class)->events())->map(fn ($event) => $event->command)->implode("\n");

        $this->assertStringContainsString('ops:error-digest', $commands);
        $this->assertStringContainsString('ops:failed-jobs', $commands);
    }
}
