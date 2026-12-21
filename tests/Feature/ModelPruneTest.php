<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ModelPruneTest extends TestCase
{
    use RefreshDatabase;

    public function test_nightly_prune_completes_clears_old_api_logs_and_keeps_the_audit_trail(): void
    {
        $apiLog = fn ($createdAt) => DB::table('api_logs')->insert([
            'method' => 'GET', 'endpoint' => '/api/v1/home', 'status_code' => 200, 'created_at' => $createdAt,
        ]);
        $apiLog(now()->subDays(45));
        $apiLog(now()->subDays(5));

        DB::table('transactions')->insert([
            'model' => 'Group', 'operation' => 'update', 'details' => '{}',
            'created_at' => now()->subYear(), 'updated_at' => now()->subYear(),
        ]);

        $auditRows = DB::table('transactions')->count();

        $this->artisan('model:prune')->assertSuccessful();

        $this->assertSame(1, DB::table('api_logs')->count(), 'API logs older than 30 days are pruned');
        $this->assertSame($auditRows, DB::table('transactions')->count(), 'the audit trail is kept');
    }
}
