<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Route;
use Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter;
use Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect;
use Tests\TestCase;

class ServiceWorkerCachingTest extends TestCase
{
    use RefreshDatabase;

    /**
     * The worker keeps only answers with this mark, so a signed-in page must never carry it.
     */
    public function test_only_visitors_pages_are_marked_as_safe_to_keep(): void
    {
        $this->withoutMiddleware([LocaleSessionRedirect::class, LaravelLocalizationRedirectFilter::class]);

        foreach (['/', '/meetings', '/events', '/web-calendar-events?start=2027-01-01&end=2027-01-31'] as $uri) {
            $this->get($uri)->assertOk()->assertHeader('X-Guest-Page', '1');
        }

        $this->actingAs(User::factory()->create());
        foreach (['/', '/meetings', '/events', '/web-calendar-events?start=2027-01-01&end=2027-01-31'] as $uri) {
            $this->get($uri)->assertOk()->assertHeaderMissing('X-Guest-Page');
        }
    }

    /**
     * Runs tests/js/sw.test.mjs, which loads public/sw.js with fake caches and network.
     */
    public function test_service_worker_behaviour(): void
    {
        $this->requireNode();

        $result = Process::path(base_path())->run(['node', '--test', 'tests/js/sw.test.mjs']);

        $this->assertTrue($result->successful(), $result->output().$result->errorOutput());
    }

    /**
     * The worker saves only the addresses it lists. None of them may need a login,
     * and the public meeting pages must be among them.
     */
    public function test_only_public_routes_can_be_saved_on_the_device(): void
    {
        $this->requireNode();

        $routes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn (RoutingRoute $route) => in_array('GET', $route->methods(), true));

        $paths = $routes->map(function (RoutingRoute $route) {
            $uri = preg_replace(['/\{date\??\}/', '/\{[^}]+\}/'], ['2026-12-28', '1'], $route->uri());

            return ['uri' => '/'.ltrim($uri, '/'), 'private' => $this->needsLogin($route)];
        })->values();

        $script = <<<'JS'
            const vm = require('vm'), fs = require('fs');
            const context = { self: { addEventListener() {}, location: { origin: 'https://site.test' } }, URL };
            vm.runInNewContext(fs.readFileSync('public/sw.js', 'utf8') +
                ';self.saves = (p) => PUBLIC_PAGES.test(p) || isPublicData(new URL(p, "https://site.test"));', context);
            const paths = JSON.parse(fs.readFileSync(0, 'utf8'));
            console.log(JSON.stringify(paths.filter((p) => context.self.saves(p.uri))));
        JS;

        $result = Process::path(base_path())->input($paths->toJson())->run(['node', '-e', $script]);
        $this->assertTrue($result->successful(), $result->errorOutput());
        $saved = collect(json_decode($result->output(), true));

        $this->assertSame([], $saved->where('private', true)->pluck('uri')->all());

        foreach (['/', '/meetings', '/events', '/web-calendar-events', '/service-bodies/map', '/api/service-bodies/map-data', '/api/v1/jft'] as $uri) {
            $this->assertContains($uri, $saved->pluck('uri')->all());
        }
    }

    private function needsLogin(RoutingRoute $route): bool
    {
        return collect($route->gatherMiddleware())
            ->contains(fn ($name) => is_string($name) && preg_match('/^(auth|role|permission|role_or_permission)(:|$)/', $name));
    }

    private function requireNode(): void
    {
        if (! Process::run(['node', '--version'])->successful()) {
            $this->markTestSkipped('Node is needed to run the service worker.');
        }
    }
}
