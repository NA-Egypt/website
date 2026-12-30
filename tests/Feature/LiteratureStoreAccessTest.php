<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Day;
use App\Models\Group;
use App\Models\InventoryItem;
use App\Models\InventorySlip;
use App\Models\InventoryTransaction;
use App\Models\LiteratureRequest;
use App\Models\Neighborhood;
use App\Models\ServiceBody;
use App\Models\ServiceCommittee;
use App\Models\StocktakingItem;
use App\Models\StocktakingSession;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter;
use Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * What each role can do in literature and store, recorded on 31 December 2026
 * before permissions replace role names there. It describes what the site does,
 * not what it should do: a failure means someone gained or lost access.
 *
 * Every request carries valid input, so "can" means the action really happened.
 */
class LiteratureStoreAccessTest extends TestCase
{
    use RefreshDatabase;

    protected const NO_ROLE = 'no role';

    /** The permissions of each role on the live site on 31 December 2026. */
    protected const ROLES = [
        'super admin' => ['acknowledge inventory slips', 'approve literature requests', 'approve sb agenda', 'create calendar events', 'create sb agenda', 'delete sb agenda', 'edit literature requests', 'edit sb agenda', 'manage calendar events', 'manage literature requests', 'manage store', 'manage whatsapp', 'reply whatsapp messages', 'view api analytics', 'view inventory slips', 'view lit inventory', 'view lit ledger', 'view whatsapp chats'],
        'gsr' => ['gsr'],
        'Committees' => ['can_manage_calendar', 'Committees', 'create calendar events', 'manage own forms'],
        'ServiceBody' => ['create calendar events', 'edit literature requests', 'FAC', 'manage literature requests', 'manage own forms', 'RCM', 'Sec'],
        'Phoneline' => ['Phoneline', 'reply whatsapp messages', 'view whatsapp chats'],
        'rsc' => ['approve sb agenda', 'can_manage_calendar', 'create calendar events', 'create sb agenda', 'delete sb agenda', 'edit sb agenda', 'manage calendar events', 'manage own forms', 'rsc', 'view inventory slips', 'view lit ledger'],
        'Form Builder' => ['manage own forms'],
        'Store Manager' => ['edit literature requests', 'manage literature requests', 'manage store', 'view inventory slips', 'view lit ledger'],
        'Lit User' => ['acknowledge inventory slips', 'create calendar events', 'edit literature requests', 'manage literature requests', 'view inventory slips', 'view lit inventory', 'view lit ledger'],
        'Treasurer' => ['approve literature requests', 'edit literature requests', 'manage literature requests'],
        'Workgroups' => [],
        self::NO_ROLE => [],
    ];

    protected const EVERYONE = ['super admin', 'gsr', 'Committees', 'ServiceBody', 'Phoneline', 'rsc', 'Form Builder', 'Store Manager', 'Lit User', 'Treasurer', 'Workgroups', self::NO_ROLE];

    /** Who can do each action. "own" and "other" say whose record it is. */
    protected const CAN = [
        'store.stocktaking.index' => ['super admin', 'Store Manager'],
        'store.stocktaking.start' => ['super admin', 'Store Manager'],
        'store.stocktaking.count' => ['super admin', 'Store Manager'],
        'store.stocktaking.update_count' => ['super admin', 'Store Manager'],
        'store.stocktaking.show' => ['super admin', 'Store Manager'],
        'store.stocktaking.adjust' => ['super admin', 'Store Manager'],
        'store.stocktaking.pdf' => ['super admin', 'Store Manager'],
        'store.stocktaking.csv' => ['super admin', 'Store Manager'],
        'store.index' => ['super admin', 'Store Manager'],
        'store.live_state' => ['super admin', 'Store Manager'],
        'store.reports' => ['super admin', 'Store Manager'],
        'store.reports.pdf' => ['super admin', 'Store Manager'],
        'store.reports.csv' => ['super admin', 'Store Manager'],
        'store.store' => ['super admin', 'Store Manager'],
        'store.bulk_receive' => ['super admin', 'Store Manager'],
        'store.bulk_transfer' => ['super admin', 'Store Manager'],
        'store.bulk_return' => ['super admin', 'Store Manager'],
        'store.bulk_delete' => ['super admin', 'Store Manager'],
        'store.bulk_inline_update | stock' => ['super admin', 'Store Manager'],
        'store.bulk_inline_update | price' => ['super admin'],
        'store.batch_movement' => ['super admin', 'Store Manager'],
        'store.inline_update | stock' => ['super admin', 'Store Manager'],
        'store.inline_update | price' => ['super admin'],
        'store.update' => ['super admin', 'Store Manager'],
        'store.destroy' => ['super admin', 'Store Manager'],
        'store.restore' => ['super admin', 'Store Manager'],
        'store.receive' => ['super admin', 'Store Manager'],
        'store.transfer' => ['super admin', 'Store Manager'],
        'store.return' => ['super admin', 'Store Manager'],
        'store.damage' => ['super admin', 'Store Manager'],
        'store.cancel_wrong_receive' => ['super admin', 'Store Manager'],
        'inventory.live_state' => ['super admin', 'rsc', 'Store Manager', 'Lit User'],
        'lit.index' => ['super admin', 'Lit User'],
        'lit.damage' => ['super admin', 'Lit User'],
        'lit.reconciliation' => ['super admin', 'Committees', 'Lit User'],
        'lit.reconciliation.return' => ['super admin', 'Committees', 'Lit User'],
        'lit.ledger' => ['super admin', 'rsc', 'Store Manager', 'Lit User'],
        'lit.ledger.pdf' => ['super admin', 'rsc', 'Store Manager', 'Lit User'],
        'lit.ledger.csv' => ['super admin', 'rsc', 'Store Manager', 'Lit User'],
        'slips.index' => ['super admin', 'rsc', 'Store Manager', 'Lit User'],
        'slips.show' => ['super admin', 'rsc', 'Store Manager', 'Lit User'],
        'slips.acknowledge' => ['super admin', 'Lit User'],
        'slips.pdf' => ['super admin', 'rsc', 'Store Manager', 'Lit User'],
        'literature-requests.cart' => ['super admin', 'gsr', 'ServiceBody', 'Treasurer'],
        'literature-requests.cart.update' => ['super admin', 'gsr', 'ServiceBody', 'Treasurer'],
        'literature-requests.submit' => ['super admin', 'gsr', 'ServiceBody', 'Treasurer'],
        'literature-requests.treasurer' => ['super admin', 'ServiceBody', 'Treasurer'],
        'literature-requests.approve-send | own' => ['super admin', 'ServiceBody', 'Treasurer'],
        'literature-requests.approve-send | other' => ['super admin'],
        'literature-requests.group.toggle-status | own' => ['super admin', 'ServiceBody', 'Treasurer'],
        'literature-requests.group.toggle-status | other' => ['super admin'],
        'literature-requests.committee' => ['super admin', 'Store Manager', 'Lit User'],
        'literature-requests.committee.edit' => ['super admin', 'Store Manager', 'Lit User'],
        'literature-requests.committee.update' => ['super admin', 'Store Manager', 'Lit User'],
        'literature-requests.archive' => ['super admin', 'gsr', 'ServiceBody', 'Store Manager', 'Lit User', 'Treasurer'],
        'literature-requests.pdf | own cart' => ['super admin', 'gsr', 'ServiceBody', 'Store Manager', 'Lit User', 'Treasurer'],
        'literature-requests.pdf | other cart' => ['super admin', 'Store Manager', 'Lit User'],
        'literature-requests.pdf | own invoice' => ['super admin', 'ServiceBody', 'Store Manager', 'Lit User', 'Treasurer'],
        'literature-requests.pdf | other invoice' => ['super admin', 'Store Manager', 'Lit User'],
        'committee-literature.index' => ['super admin', 'Committees', 'Lit User'],
        'committee-literature.create' => ['super admin', 'Committees', 'Lit User'],
        'committee-literature.store' => ['super admin', 'Committees', 'Lit User'],
        'committee-literature.show | own' => ['super admin', 'Committees', 'Lit User'],
        'committee-literature.show | other' => ['super admin', 'Lit User'],
        'committee-literature.issue-slip' => ['super admin', 'Lit User'],
        'committee-literature.acknowledge | own' => ['super admin', 'Committees', 'Lit User'],
        'committee-literature.acknowledge | other' => ['super admin', 'Lit User'],
        'committee-literature.return | own' => self::EVERYONE,
        'committee-literature.return | other' => self::EVERYONE,
        'committee-literature.process-return | own' => self::EVERYONE,
        'committee-literature.process-return | other' => self::EVERYONE,
        'committee-literature.slip-pdf | own' => ['super admin', 'Committees', 'Lit User'],
        'committee-literature.slip-pdf | other' => ['super admin', 'Lit User'],
    ];

    /**
     * Pages with no role check: they look for a group or committee that is the
     * person's own, and send everyone else back with a message.
     */
    protected const DEPENDS_ON_A_LINK = [
        'literature-requests.cart',
        'literature-requests.cart.update',
        'literature-requests.submit',
        'committee-literature.index',
        'committee-literature.create',
        'committee-literature.store',
    ];

    /** What one permission opens by itself, for someone with no role. */
    protected const PERMISSION_OPENS = [
        'manage store' => 'all of the store except inline price changes',
        'view lit inventory' => ['lit.index', 'lit.damage', 'lit.reconciliation', 'lit.reconciliation.return'],
        'view lit ledger' => ['inventory.live_state', 'lit.ledger', 'lit.ledger.pdf', 'lit.ledger.csv'],
        'view inventory slips' => ['slips.index', 'slips.show', 'slips.pdf'],
        'acknowledge inventory slips' => ['slips.acknowledge'],
        'manage literature requests' => [],
        'edit literature requests' => [],
        'approve literature requests' => [],
    ];

    /** The literature and store links each role sees in the side menu. */
    protected const MENU = [
        'super admin' => ['store.stocktaking.index', 'store.index', 'store.reports', 'lit.reconciliation', 'lit.ledger', 'slips.index', 'literature-requests.treasurer', 'literature-requests.committee', 'literature-requests.archive', 'committee-literature.index'],
        'gsr' => ['literature-requests.cart', 'literature-requests.archive'],
        'Committees' => ['committee-literature.index'],
        'ServiceBody' => ['literature-requests.treasurer', 'literature-requests.archive'],
        'Phoneline' => [],
        'rsc' => ['lit.ledger', 'slips.index'],
        'Form Builder' => [],
        'Store Manager' => ['store.stocktaking.index', 'store.index', 'store.reports', 'lit.ledger', 'slips.index'],
        'Lit User' => ['lit.index', 'lit.reconciliation', 'lit.ledger', 'slips.index', 'literature-requests.committee', 'literature-requests.archive'],
        'Treasurer' => ['literature-requests.treasurer', 'literature-requests.archive'],
        'Workgroups' => [],
        self::NO_ROLE => [],
    ];

    /** @var array<string, int> */
    protected array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([LocaleSessionRedirect::class, LaravelLocalizationRedirectFilter::class]);
        Notification::fake();
        Carbon::setTestNow('2026-07-10 12:00:00'); // Before the day group carts lock.

        $day = new Day;
        $day->name = 'Saturday';
        $day->save();
        $city = City::create(['ar_name' => 'القاهرة', 'en_name' => 'Cairo']);
        $area = Neighborhood::create(['ar_name' => 'حي', 'en_name' => 'Area', 'city_id' => $city->id]);

        foreach (['own', 'other'] as $whose) {
            $this->ids["body.$whose"] = ServiceBody::create([
                'ar_name' => "منطقة $whose", 'en_name' => "Body $whose", 'day_id' => $day->id, 'description' => 'x', 'type' => 'rsc',
                'date' => '2026-06-01', 'start_time' => '10:00:00', 'end_time' => '12:00:00', 'location' => 'Cairo',
            ])->id;
        }

        foreach (self::ROLES as $name => $permissions) {
            $user = User::factory()->create([
                'service_body_id' => in_array($name, ['gsr', 'ServiceBody', 'Treasurer'], true) ? $this->ids['body.own'] : null,
            ]);
            if ($name !== self::NO_ROLE) {
                foreach ($permissions as $permission) {
                    Permission::findOrCreate($permission, 'web');
                }
                $user->assignRole(Role::findOrCreate($name, 'web')->givePermissionTo($permissions));
            }
            $this->ids["user.$name"] = $user->id;
        }
        // The live grants the new permissions will get.
        (require database_path('migrations/2026_12_31_110000_add_literature_permissions.php'))->up();
        $stranger = User::factory()->create()->id;

        $item = InventoryItem::create([
            'name' => 'كتاب', 'name_en' => 'Book', 'category' => InventoryItem::CATEGORIES[0],
            'cost_price' => 5, 'selling_price' => 10, 'store_quantity' => 100, 'lit_quantity' => 100,
        ]);
        $this->ids['item'] = $item->id;
        InventoryTransaction::create([
            'inventory_item_id' => $item->id, 'user_id' => $stranger, 'type' => 'receive', 'source_location' => 'store', 'quantity' => 5, 'status' => 'active',
        ]);

        foreach (['own', 'other'] as $whose) {
            $this->ids["group.$whose"] = Group::create([
                'ar_name' => "مجموعة $whose", 'en_name' => "Group $whose", 'ar_gsr_name' => 'x', 'en_gsr_name' => 'x', 'email' => "$whose@example.test", 'phone' => '1',
                'user_id' => $whose === 'own' ? $this->ids['user.gsr'] : $stranger, 'ar_address' => 'x', 'en_address' => 'x', 'location' => 'x', 'group_type' => 'open',
                'service_body_id' => $this->ids["body.$whose"], 'neighborhood_id' => $area->id,
            ])->id;
            $this->ids["committee.$whose"] = ServiceCommittee::create([
                'ar_name' => "لجنة $whose", 'en_name' => "Committee $whose", 'chairman_name' => 'x', 'chairman_phone' => '1', 'ar_address' => 'x', 'en_address' => 'x',
                'location' => 'x', 'user_id' => $whose === 'own' ? $this->ids['user.Committees'] : $stranger,
            ])->id;

            $request = fn (array $fields) => LiteratureRequest::create($fields + ['month' => now()->startOfMonth(), 'total_items_count' => 2, 'total_price' => 20]);
            $line = ['inventory_item_id' => $item->id, 'quantity' => 2, 'price' => 10, 'total' => 20];

            $cart = $request(['type' => 'group', 'status' => 'draft', 'group_id' => $this->ids["group.$whose"], 'service_body_id' => $this->ids["body.$whose"]]);
            $invoice = $request(['type' => 'servicebody', 'status' => 'draft', 'service_body_id' => $this->ids["body.$whose"]]);
            $order = $request(['type' => 'committee', 'status' => 'dispatched', 'service_committee_id' => $this->ids["committee.$whose"]]);
            $slip = InventorySlip::create([
                'slip_number' => "CI-$whose", 'type' => 'issue_to_committee', 'status' => 'transferred', 'issued_by' => $stranger,
                'literature_request_id' => $order->id, 'service_committee_id' => $this->ids["committee.$whose"], 'total_items_count' => 2,
            ]);
            foreach ([$cart, $invoice, $order, $slip] as $record) {
                $record->items()->create($record instanceof InventorySlip ? ['inventory_item_id' => $item->id, 'quantity' => 2, 'unit_price' => 0, 'total_price' => 0] : $line);
            }
            $this->ids += ["cart.$whose" => $cart->id, "invoice.$whose" => $invoice->id, "order.$whose" => $order->id, "committee-slip.$whose" => $slip->id];
        }

        $this->ids['sent'] = LiteratureRequest::create([
            'type' => 'servicebody', 'status' => 'sent_to_committee', 'service_body_id' => $this->ids['body.other'],
            'month' => now()->subMonthNoOverflow()->startOfMonth(), 'total_items_count' => 0, 'total_price' => 0,
        ])->id;
        $this->ids['slip'] = InventorySlip::create(['slip_number' => 'TR-1', 'type' => 'transfer_to_lit', 'status' => 'transferred', 'issued_by' => $stranger])->id;
        $this->ids['count'] = StocktakingSession::create(['user_id' => $stranger, 'status' => 'completed', 'started_at' => now()])->id;
        $this->ids['count-line'] = StocktakingItem::create(['stocktaking_session_id' => $this->ids['count'], 'inventory_item_id' => $item->id, 'system_store_qty' => 100, 'system_lit_qty' => 100])->id;
        $deleted = $item->replicate();
        $deleted->save();
        $deleted->delete();
        $this->ids['deleted-item'] = $deleted->id;
    }

    /**
     * Each action with valid input: [route, record it is about, input].
     * "own" and "other" say whose record it is, seen from the people above.
     *
     * @return array{0: string, 1: int|null, 2: array<string, mixed>}
     */
    protected function action(string $action): array
    {
        [$route, $case] = array_pad(explode(' | ', $action), 2, 'own');
        $id = $this->ids;
        $whose = str_contains($case, 'other') ? 'other' : 'own';
        $quantities = ['quantities' => [$id['item'] => 1]];

        return match ($route) {
            'committee-literature.index', 'committee-literature.create' => [$route, null, ['committee_id' => $id["committee.$whose"]]],
            'committee-literature.store' => [$route, null, ['committee_id' => $id["committee.$whose"]] + $quantities],
            'committee-literature.show', 'committee-literature.return' => [$route, $id["order.$whose"], []],
            'committee-literature.issue-slip', 'committee-literature.process-return' => [$route, $id["order.$whose"], $quantities],
            'committee-literature.acknowledge', 'committee-literature.slip-pdf' => [$route, $id["committee-slip.$whose"], []],
            'literature-requests.cart' => [$route, null, ['group_id' => $id["group.$whose"]]],
            'literature-requests.cart.update', 'literature-requests.submit' => [$route, null, ['group_id' => $id["group.$whose"]] + $quantities],
            'literature-requests.committee.edit' => [$route, $id['sent'], []],
            'literature-requests.committee.update' => [$route, $id['sent'], $quantities],
            'literature-requests.group.toggle-status' => [$route, $id["cart.$whose"], []],
            'literature-requests.approve-send' => [$route, $id["invoice.$whose"], []],
            'literature-requests.pdf' => [$route, $id[(str_contains($case, 'cart') ? 'cart' : 'invoice').".$whose"], []],
            'slips.show', 'slips.pdf', 'slips.acknowledge' => [$route, $id['slip'], []],
            'lit.damage', 'store.damage' => [$route, $id['item'], ['quantity' => 1, 'notes' => 'x']],
            'lit.reconciliation.return' => [$route, null, ['returns' => [$id['item'] => 1]]],
            'store.receive', 'store.transfer', 'store.return' => [$route, $id['item'], ['quantity' => 1]],
            'store.bulk_receive', 'store.bulk_transfer', 'store.bulk_return' => [$route, null, $quantities],
            'store.batch_movement' => [$route, null, ['items' => [['id' => $id['item'], 'type' => 'receive', 'quantity' => 1]]]],
            'store.bulk_delete' => [$route, null, ['ids' => [$id['item']]]],
            'store.destroy', 'store.cancel_wrong_receive' => [$route, $id['item'], []],
            'store.restore' => [$route, $id['deleted-item'], []],
            'store.store', 'store.update' => [$route, $route === 'store.update' ? $id['item'] : null, ['name' => 'New', 'selling_price' => 99, 'category' => InventoryItem::CATEGORIES[0]]],
            'store.inline_update' => [$route, $id['item'], $case === 'price' ? ['selling_price' => 99] : ['receive_qty' => 1]],
            'store.bulk_inline_update' => [$route, null, ['items' => [['id' => $id['item']] + ($case === 'price' ? ['selling_price' => 99] : ['receive_qty' => 1])]]],
            'store.stocktaking.show', 'store.stocktaking.count', 'store.stocktaking.csv', 'store.stocktaking.pdf', 'store.stocktaking.adjust' => [$route, $id['count'], []],
            'store.stocktaking.update_count' => [$route, $id['count'], ['counts' => [$id['count-line'] => ['counted_store_qty' => 99]]]],
            default => [$route, null, []],
        };
    }

    /** "yes", "no" (refused), or "empty": sent back because no group or committee is theirs. */
    protected function attempt(User $user, string $action): string
    {
        [$name, $record, $input] = $this->action($action);
        $route = Route::getRoutes()->getByName($name);
        $this->assertNotNull($route, $name);
        $method = $route->methods()[0];
        $url = route($name, $record === null ? [] : [$route->parameterNames()[0] => $record]);

        DB::beginTransaction();
        if (in_array($name, ['store.stocktaking.count', 'store.stocktaking.update_count'], true)) {
            StocktakingSession::whereKey($this->ids['count'])->update(['status' => 'in_progress']);
        }
        $this->app['session.store']->flush();
        $this->app['auth']->forgetGuards();
        $response = $this->actingAs($user->fresh())->from('/came-from')->call($method, $url, $input);
        $session = $this->app['session.store'];
        $result = match (true) {
            $response->getStatusCode() === 403 => 'no',
            $response->isRedirect() && $session->has('errors') => 'bad input: '.json_encode($session->get('errors')->all(), JSON_UNESCAPED_UNICODE),
            $response->isRedirect() && $session->has('error') => in_array($session->get('error'), $this->nothingOfTheirs(), true) ? 'empty' : 'stopped: '.$session->get('error'),
            $response->isSuccessful(), $response->isRedirect() && ($method !== 'GET') && $session->has('success') => 'yes',
            default => 'unexpected: '.$response->getStatusCode().' '.$response->headers->get('Location').' '.$response->exception?->getMessage(),
        };
        DB::rollBack();

        return $result;
    }

    /** @return list<string> */
    protected function nothingOfTheirs(): array
    {
        return [
            __('messages.flash.literature_requests.group_required'),
            __('messages.flash.literature_requests.no_group_associated'),
            __('messages.flash.literature_requests.group_not_found'),
            __('messages.flash.committee_literature.committee_required'),
            __('messages.flash.committee_literature.no_committee_selected'),
            __('messages.flash.committee_literature.committee_not_found'),
        ];
    }

    /** @return list<array<mixed>> what the silent comparison wrote down */
    protected function differences(): array
    {
        return array_map(fn ($record) => $record->context, Log::channel('access')->getLogger()->getHandlers()[0]->getRecords());
    }

    protected function person(string $role): User
    {
        return User::findOrFail($this->ids["user.$role"]);
    }

    /** @return array<string, array{string}> */
    public static function actions(): array
    {
        return array_combine(array_keys(self::CAN), array_map(fn (string $action) => [$action], array_keys(self::CAN)));
    }

    #[DataProvider('actions')]
    public function test_who_can(string $action): void
    {
        $otherwise = in_array($action, self::DEPENDS_ON_A_LINK, true) ? 'empty' : 'no';
        $expected = $actual = [];
        foreach (array_keys(self::ROLES) as $role) {
            $expected[$role] = in_array($role, self::CAN[$action], true) ? 'yes' : $otherwise;
            $actual[$role] = $this->attempt($this->person($role), $action);
        }

        $this->assertSame($expected, $actual);
        $this->assertSame([], $this->differences(), 'A permission would answer differently.');
    }

    /** @return array<string, array{string}> */
    public static function permissions(): array
    {
        return array_combine(array_keys(static::PERMISSION_OPENS), array_map(fn (string $name) => [$name], array_keys(static::PERMISSION_OPENS)));
    }

    #[DataProvider('permissions')]
    public function test_what_one_permission_opens(string $permission): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo(Permission::findOrCreate($permission, 'web'));
        $opens = static::PERMISSION_OPENS[$permission];
        $expected = $actual = [];
        foreach (self::CAN as $action => $roles) {
            $isOpened = is_array($opens) ? in_array($action, $opens, true) : str_starts_with($action, 'store.') && ! str_ends_with($action, 'price');
            $expected[$action] = match (true) {
                $isOpened, $roles === self::EVERYONE => 'yes',
                in_array($action, self::DEPENDS_ON_A_LINK, true) => 'empty',
                default => 'no',
            };
            $actual[$action] = $this->attempt($user, $action);
        }

        $this->assertSame($expected, $actual);
    }

    public function test_every_page_in_this_area_is_covered(): void
    {
        $pages = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (preg_match('/\\\\(Lit|CommitteeLiterature|InventorySlip|Store|Stocktaking)\w*Controller@/', $route->getActionName())) {
                $pages[] = $route->getName();
            }
        }
        $covered = array_map(fn (string $action) => explode(' | ', $action)[0], array_keys(self::CAN));

        $this->assertEqualsCanonicalizing(array_values(array_unique($pages)), array_values(array_unique($covered)));
    }

    public function test_guests_can_do_nothing(): void
    {
        foreach (array_keys(self::CAN) as $action) {
            [$name, $record, $input] = $this->action($action);
            $route = Route::getRoutes()->getByName($name);
            $this->assertNotNull($route, $name);
            $response = $this->call($route->methods()[0], route($name, $record === null ? [] : [$route->parameterNames()[0] => $record]), $input);

            $this->assertTrue($response->isRedirect(url('/')), $action.': '.$response->getStatusCode().' '.$response->headers->get('Location'));
            $this->assertGuest();
        }
        $this->assertSame(100, InventoryItem::findOrFail($this->ids['item'])->store_quantity);
    }

    public function test_the_menu_links_each_role_sees(): void
    {
        $pages = array_unique(array_merge(...array_values(self::MENU)));
        foreach (self::MENU as $role => $expected) {
            $this->app['auth']->forgetGuards();
            $this->actingAs($this->person($role));
            $menu = Blade::render('<x-side-bar/>');
            $seen = array_filter($pages, fn (string $page) => str_contains($menu, 'href="'.route($page).'"'));

            $this->assertEqualsCanonicalizing($expected, array_values($seen), $role);
        }
    }

    public function test_a_linked_group_or_committee_is_enough_without_any_role(): void
    {
        $person = $this->person(self::NO_ROLE);
        $this->assertSame('empty', $this->attempt($person, 'literature-requests.cart'));
        $this->assertSame('empty', $this->attempt($person, 'committee-literature.index'));

        Group::whereKey($this->ids['group.own'])->update(['user_id' => $person->id]);
        ServiceCommittee::whereKey($this->ids['committee.own'])->update(['user_id' => $person->id]);

        $yes = ['literature-requests.cart', 'literature-requests.cart.update', 'literature-requests.submit', 'committee-literature.index', 'committee-literature.create',
            'committee-literature.store', 'committee-literature.show | own', 'committee-literature.acknowledge | own', 'committee-literature.slip-pdf | own'];
        foreach ($yes as $action) {
            $this->assertSame('yes', $this->attempt($person, $action), $action);
        }
        $this->assertSame('no', $this->attempt($person, 'committee-literature.show | other'));
        $this->assertSame('no', $this->attempt($person, 'literature-requests.archive'));
        $this->assertSame('no', $this->attempt($person, 'literature-requests.pdf | own cart'));
    }

    public function test_only_a_super_admin_can_open_another_service_bodys_cart(): void
    {
        foreach (['super admin' => 'other', 'gsr' => 'own', 'ServiceBody' => 'own', 'Treasurer' => 'own'] as $role => $opens) {
            $cart = $this->actingAs($this->person($role))->get(route('literature-requests.cart', ['group_id' => $this->ids['group.other']]));

            $this->assertSame($this->ids["group.$opens"], $cart->viewData('group')->id, $role);
        }
    }

    public function test_the_treasurer_page_is_limited_to_their_service_body_when_they_have_one(): void
    {
        $opens = fn (User $user) => $this->actingAs($user)
            ->get(route('literature-requests.treasurer', ['service_body_id' => $this->ids['body.other']]))->viewData('serviceBody')->id;

        $this->assertSame($this->ids['body.other'], $opens($this->person('super admin')));
        foreach (['Treasurer', 'ServiceBody'] as $role) {
            $person = $this->person($role);
            $this->assertSame($this->ids['body.own'], $opens($person), $role);

            // Without a service body they can look at any, but not act on it.
            $person->update(['service_body_id' => null]);
            $this->assertSame($this->ids['body.other'], $opens($person), $role);
            $this->assertSame('no', $this->attempt($person, 'literature-requests.approve-send | other'));
        }
    }

    public function test_whose_requests_the_archive_shows(): void
    {
        $id = $this->ids;
        $all = LiteratureRequest::pluck('id')->all();
        $expected = [
            'super admin' => $all, 'Lit User' => $all, 'Store Manager' => $all,
            'ServiceBody' => [$id['cart.own'], $id['invoice.own']], 'Treasurer' => [$id['cart.own'], $id['invoice.own']],
            'gsr' => [$id['cart.own']],
        ];
        foreach ($expected as $role => $requests) {
            $archive = $this->actingAs($this->person($role))->get(route('literature-requests.archive'))->viewData('archiveData');
            $shown = collect($archive)->flatten(1)->pluck('requests')->flatten()->pluck('id')->all();

            $this->assertEqualsCanonicalizing($requests, $shown, $role);
        }
    }

    public function test_after_the_cutoff_day_only_the_gsr_is_locked_out_of_the_cart(): void
    {
        Carbon::setTestNow('2026-07-23 12:00:00');

        $this->assertSame('stopped: '.__('messages.locked_after_19th'), $this->attempt($this->person('gsr'), 'literature-requests.cart.update'));
        foreach (['super admin', 'ServiceBody', 'Treasurer'] as $role) {
            $this->assertSame('yes', $this->attempt($this->person($role), 'literature-requests.cart.update'), $role);
        }
    }

    /** The price is refused inline to a Store Manager, but the full edit form saves it. */
    public function test_a_store_manager_can_change_a_price_only_on_the_edit_form(): void
    {
        [$route, $item, $input] = $this->action('store.update');
        $this->assertSame('no', $this->attempt($this->person('Store Manager'), 'store.inline_update | price'));

        $this->actingAs($this->person('Store Manager'))->put(route($route, $item), $input);

        $this->assertEquals(99, InventoryItem::findOrFail($item)->selling_price);
    }

    /**
     * A known gap, recorded so that closing it is a deliberate change: every
     * other committee page checks whose order it is, but returns do not.
     */
    public function test_known_gap_anyone_signed_in_can_return_any_committees_literature(): void
    {
        [$route, $order, $input] = $this->action('committee-literature.process-return | other');

        $this->actingAs($this->person(self::NO_ROLE))->post(route($route, $order), $input)->assertSessionHas('success');

        $this->assertSame(101, InventoryItem::findOrFail($this->ids['item'])->lit_quantity);
        $this->assertSame(1, InventorySlip::where('type', 'return_from_committee')->count());
    }
}
