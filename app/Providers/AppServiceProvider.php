<?php

namespace App\Providers;

use App\Models\CalendarEvent;
use App\Models\City;
use App\Models\CommitteeReport;
use App\Models\CustomForm;
use App\Models\DirectOnlineGroup;
use App\Models\Event;
use App\Models\Group;
use App\Models\InventoryItem;
use App\Models\Meeting;
use App\Models\Neighborhood;
use App\Models\ScMeeting;
use App\Models\ServiceBody;
use App\Models\ServiceBodyAgenda;
use App\Models\ServiceCommittee;
use App\Models\Topic;
use App\Models\User;
use App\Observers\GenericObserver;
use App\Support\ErrorDigest;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Event as EventBus;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Mcamara\LaravelLocalization\Traits\LoadsTranslatedCachedRoutes;

class AppServiceProvider extends ServiceProvider
{
    use LoadsTranslatedCachedRoutes;

    /**
     * Register any application services.
     */
    public function register(): void {}

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->detectLazyLoading();
        EventBus::listen(MessageLogged::class, fn (MessageLogged $event) => app(ErrorDigest::class)->record($event));
        $this->configureRateLimiting();

        Group::observe(GenericObserver::class);
        City::observe(GenericObserver::class);
        ServiceBody::observe(GenericObserver::class);
        Neighborhood::observe(GenericObserver::class);
        Meeting::observe(GenericObserver::class);
        User::observe(GenericObserver::class);
        Topic::observe(GenericObserver::class);
        ServiceCommittee::observe(GenericObserver::class);
        Event::observe(GenericObserver::class);
        CommitteeReport::observe(GenericObserver::class);
        ScMeeting::observe(GenericObserver::class);
        CalendarEvent::observe(GenericObserver::class);
        DirectOnlineGroup::observe(GenericObserver::class);
        CustomForm::observe(GenericObserver::class);
        InventoryItem::observe(GenericObserver::class);
        ServiceBodyAgenda::observe(GenericObserver::class);

        // A deactivated account's app tokens stop working at once.
        Sanctum::authenticateAccessTokensUsing(fn (PersonalAccessToken $token, bool $isValid): bool => $isValid
            && ! ($token->tokenable instanceof User && $token->tokenable->isDeactivated()));

        // Define the 'is-super-admin' gate
        Gate::define('is-super-admin', function (User $user) {
            return $user->hasRole('super admin');
        });

        // Implicitly grant "Super Admin" role all permissions
        Gate::before(function ($user, $ability) {
            return $user->hasRole('super admin') ? true : null;
        });

        Paginator::useBootstrapFive();
        RouteServiceProvider::loadCachedRoutesUsing(fn () => $this->loadCachedRoutes());

        if (app()->environment('production')) {
            URL::forceScheme('https');
        }

        Livewire::setUpdateRoute(function ($handle) {
            Route::match(['get', 'post'], '/ar/livewire/update', $handle)->middleware('web');
            Route::match(['get', 'post'], '/en/livewire/update', $handle)->middleware('web');

            return Route::match(['get', 'post'], '/livewire/update', $handle)
                ->middleware('web')
                ->name('livewire.update');
        });
    }

    /**
     * API rate limits. Peak real usage is about 65 requests/minute per IP.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(180)
            ->by($request->user()?->getAuthIdentifier() ?: $request->ip()));

        RateLimiter::for('api-auth', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));

        RateLimiter::for('api-public-submit', fn (Request $request) => Limit::perMinute(20)->by($request->ip()));
    }

    /**
     * Catch N+1 queries: a relation loaded one row at a time inside a loop.
     * Tests fail on them; elsewhere they are logged once per relation per
     * request (with the URL) and the relation still loads, so pages keep working.
     */
    private function detectLazyLoading(): void
    {
        Model::preventLazyLoading();

        if ($this->app->environment('testing')) {
            return;
        }

        $seen = [];
        Model::handleLazyLoadingViolationUsing(function (Model $model, string $relation) use (&$seen) {
            $key = $model::class.'::'.$relation;
            if (isset($seen[$key])) {
                return;
            }
            $seen[$key] = true;

            Log::warning("N+1 query: lazy loading [{$relation}] on [".$model::class.'].', [
                'url' => $this->app->runningInConsole() ? 'console' : request()->fullUrl(),
            ]);
        });
    }
}
