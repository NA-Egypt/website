<?php

namespace Tests\Feature;

use App\Models\StocktakingSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter;
use Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class StocktakingPdfExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_stocktaking_report_exports_as_pdf(): void
    {
        $this->withoutMiddleware([LocaleSessionRedirect::class, LaravelLocalizationRedirectFilter::class]);

        Permission::findOrCreate('manage store', 'web');
        $user = User::factory()->create();
        $user->givePermissionTo('manage store');

        $session = StocktakingSession::create([
            'user_id' => $user->id,
            'status' => 'completed',
            'started_at' => now()->subHour(),
            'completed_at' => now(),
        ]);

        $response = $this->actingAs($user)->get(route('store.stocktaking.pdf', $session));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }
}
