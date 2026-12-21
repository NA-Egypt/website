<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Day;
use App\Models\Group;
use App\Models\InventoryItem;
use App\Models\LiteratureRequest;
use App\Models\LiteratureRequestItem;
use App\Models\Neighborhood;
use App\Models\ServiceBody;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter;
use Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LiteratureRequestTest extends TestCase
{
    use RefreshDatabase;

    protected $gsrUser;

    protected $treasurerUser;

    protected $litUser;

    protected $group;

    protected $serviceBody;

    protected $item1;

    protected $item2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            LocaleSessionRedirect::class,
            LaravelLocalizationRedirectFilter::class,
        ]);

        // Create Spatie Roles
        $gsrRole = Role::firstOrCreate(['name' => 'gsr', 'guard_name' => 'web']);
        $treasurerRole = Role::firstOrCreate(['name' => 'Treasurer', 'guard_name' => 'web']);
        $litRole = Role::firstOrCreate(['name' => 'Lit User', 'guard_name' => 'web']);
        $superAdminRole = Role::firstOrCreate(['name' => 'super admin', 'guard_name' => 'web']);

        // Create service body and group
        $day = new Day;
        $day->name = 'Saturday';
        $day->save();
        $this->serviceBody = ServiceBody::create([
            'ar_name' => 'منطقة/منتدى',
            'en_name' => 'Service Body One',
            'day_id' => $day->id,
            'description' => 'Desc',
            'type' => 'rsc',
            'date' => '2026-06-01',
            'start_time' => '10:00:00',
            'end_time' => '12:00:00',
            'location' => 'Cairo',
        ]);

        // Create city & neighborhood
        $city = City::create(['ar_name' => 'القاهرة', 'en_name' => 'Cairo']);
        $neighborhood = Neighborhood::create([
            'ar_name' => 'حي الاختبار',
            'en_name' => 'Test Neighborhood',
            'city_id' => $city->id,
        ]);

        // Create Users first so we can link them
        $this->gsrUser = User::factory()->create([
            'name' => 'GSR User',
            'email' => 'gsr@test.com',
            'service_body_id' => $this->serviceBody->id,
        ]);
        $this->gsrUser->assignRole($gsrRole);

        $this->group = Group::create([
            'ar_name' => 'مجموعة الأمل',
            'en_name' => 'Hope Group',
            'ar_gsr_name' => 'GSR',
            'en_gsr_name' => 'GSR',
            'email' => 'group@naegypt.org',
            'phone' => '12345678',
            'user_id' => $this->gsrUser->id,
            'ar_address' => 'العنوان',
            'en_address' => 'Address',
            'location' => 'https://maps.google.com',
            'group_type' => 'open',
            'service_body_id' => $this->serviceBody->id,
            'neighborhood_id' => $neighborhood->id,
        ]);

        $this->treasurerUser = User::factory()->create([
            'name' => 'Treasurer User',
            'email' => 'treasurer@test.com',
            'service_body_id' => $this->serviceBody->id,
        ]);
        $this->treasurerUser->assignRole($treasurerRole);

        $this->litUser = User::factory()->create([
            'name' => 'Lit User',
            'email' => 'lit@test.com',
        ]);
        $this->litUser->assignRole($litRole);

        // Create inventory items
        $this->item1 = InventoryItem::create([
            'name' => 'Item 1',
            'selling_price' => 10.00,
            'store_quantity' => 100,
            'category' => 'Arabic Books',
        ]);

        $this->item2 = InventoryItem::create([
            'name' => 'Item 2',
            'selling_price' => 20.00,
            'store_quantity' => 50,
            'category' => 'Arabic IP',
        ]);
    }

    public function test_gsr_can_add_items_to_cart_before_19th()
    {
        Carbon::setTestNow('2026-07-10'); // Before 19th

        $response = $this->actingAs($this->gsrUser)->post(route('literature-requests.cart.update'), [
            'quantities' => [
                $this->item1->id => 5,
                $this->item2->id => 2,
            ],
        ]);

        $response->assertRedirect(route('literature-requests.cart', ['group_id' => $this->group->id]));

        $this->assertDatabaseHas('literature_requests', [
            'group_id' => $this->group->id,
            'service_body_id' => $this->serviceBody->id,
            'status' => 'draft',
            'total_items_count' => 7,
            'total_price' => 90.00,
        ]);
    }

    public function test_gsr_cannot_add_items_to_cart_after_19th()
    {
        Carbon::setTestNow('2026-07-24'); // After 22nd

        $response = $this->actingAs($this->gsrUser)->post(route('literature-requests.cart.update'), [
            'quantities' => [
                $this->item1->id => 5,
            ],
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('error');
    }

    public function test_gsr_can_submit_request_and_override_before_19th()
    {
        Carbon::setTestNow('2026-07-10'); // Before 19th

        // 1. Add to cart
        $this->actingAs($this->gsrUser)->post(route('literature-requests.cart.update'), [
            'quantities' => [
                $this->item1->id => 5,
            ],
        ]);

        // 2. Submit
        $response = $this->actingAs($this->gsrUser)->post(route('literature-requests.submit'));
        $response->assertRedirect(route('literature-requests.cart', ['group_id' => $this->group->id]));

        $this->assertDatabaseHas('literature_requests', [
            'group_id' => $this->group->id,
            'status' => 'submitted',
            'total_items_count' => 5,
        ]);

        // 3. Override (add new quantities and submit again)
        $this->actingAs($this->gsrUser)->post(route('literature-requests.cart.update'), [
            'quantities' => [
                $this->item1->id => 8,
            ],
        ]);

        $this->assertDatabaseHas('literature_requests', [
            'group_id' => $this->group->id,
            'status' => 'draft',
            'total_items_count' => 8,
        ]);

        $this->actingAs($this->gsrUser)->post(route('literature-requests.submit'));

        $this->assertDatabaseHas('literature_requests', [
            'group_id' => $this->group->id,
            'status' => 'submitted',
            'total_items_count' => 8,
        ]);
    }

    public function test_accumulation_happens_on_or_after_19th()
    {
        Carbon::setTestNow('2026-07-10'); // Before 19th

        // Submit group request
        $this->actingAs($this->gsrUser)->post(route('literature-requests.cart.update'), [
            'quantities' => [
                $this->item1->id => 10,
            ],
        ]);
        $this->actingAs($this->gsrUser)->post(route('literature-requests.submit'));

        // Visit treasurer dashboard on 23rd (after 22nd)
        Carbon::setTestNow('2026-07-23');

        $response = $this->actingAs($this->treasurerUser)->get(route('literature-requests.treasurer'));
        $response->assertStatus(200);

        // Accumulated request should be created
        $this->assertDatabaseHas('literature_requests', [
            'service_body_id' => $this->serviceBody->id,
            'type' => 'servicebody',
            'status' => 'draft',
            'total_items_count' => 10,
            'total_price' => 100.00,
        ]);
    }

    public function test_treasurer_can_approve_and_send_to_literature_committee()
    {
        Carbon::setTestNow('2026-07-20');

        // Create accumulated request
        $accumulated = LiteratureRequest::create([
            'service_body_id' => $this->serviceBody->id,
            'month' => Carbon::now()->startOfMonth(),
            'type' => 'servicebody',
            'status' => 'draft',
            'total_items_count' => 10,
            'total_price' => 100.00,
        ]);

        $response = $this->actingAs($this->treasurerUser)->post(route('literature-requests.approve-send', $accumulated->id));
        $response->assertRedirect();

        $this->assertDatabaseHas('literature_requests', [
            'id' => $accumulated->id,
            'status' => 'sent_to_committee',
        ]);
    }

    public function test_lit_committee_can_edit_and_return_to_service_body()
    {
        Carbon::setTestNow('2026-07-20');

        // Create accumulated request sent to committee
        $accumulated = LiteratureRequest::create([
            'service_body_id' => $this->serviceBody->id,
            'month' => Carbon::now()->startOfMonth(),
            'type' => 'servicebody',
            'status' => 'sent_to_committee',
            'total_items_count' => 10,
            'total_price' => 100.00,
        ]);

        LiteratureRequestItem::create([
            'literature_request_id' => $accumulated->id,
            'inventory_item_id' => $this->item1->id,
            'quantity' => 10,
            'price' => $this->item1->selling_price,
            'total' => 100.00,
        ]);

        // Edit request
        $response = $this->actingAs($this->litUser)->post(route('literature-requests.committee.update', $accumulated->id), [
            'quantities' => [
                $this->item1->id => 6, // Reduced quantity
            ],
        ]);

        $response->assertRedirect(route('literature-requests.committee'));

        $this->assertDatabaseHas('literature_requests', [
            'id' => $accumulated->id,
            'status' => 'returned_by_committee',
            'total_items_count' => 6,
            'total_price' => 60.00,
        ]);
    }

    public function test_lit_committee_sales_deduct_from_lit_quantity_and_reflect_in_live_state()
    {
        Carbon::setTestNow('2026-07-20');

        // Give item1 50 units in Literature stock
        $this->item1->update(['lit_quantity' => 50]);

        $accumulated = LiteratureRequest::create([
            'service_body_id' => $this->serviceBody->id,
            'month' => Carbon::now()->startOfMonth(),
            'type' => 'servicebody',
            'status' => 'sent_to_committee',
            'total_items_count' => 12,
            'total_price' => 120.00,
        ]);

        LiteratureRequestItem::create([
            'literature_request_id' => $accumulated->id,
            'inventory_item_id' => $this->item1->id,
            'quantity' => 12,
            'price' => $this->item1->selling_price,
            'total' => 120.00,
        ]);

        // Literature committee fulfills 10 units
        $this->actingAs($this->litUser)->post(route('literature-requests.committee.update', $accumulated->id), [
            'quantities' => [
                $this->item1->id => 10,
            ],
        ])->assertRedirect(route('literature-requests.committee'));

        // Verify lit_quantity decreased from 50 to 40
        $this->assertEquals(40, $this->item1->fresh()->lit_quantity);

        // Verify lit_sale transaction logged
        $this->assertDatabaseHas('inventory_transactions', [
            'inventory_item_id' => $this->item1->id,
            'type' => 'lit_sale',
            'quantity' => 10,
        ]);

        // If Literature Committee re-edits the fulfilled invoice from 10 down to 7, 3 units are restored (40 -> 43)
        $this->actingAs($this->litUser)->post(route('literature-requests.committee.update', $accumulated->id), [
            'quantities' => [
                $this->item1->id => 7,
            ],
        ])->assertRedirect(route('literature-requests.committee'));

        $this->assertEquals(43, $this->item1->fresh()->lit_quantity);

        // Verify live_state endpoint reflects the new lit_quantity immediately
        $liveResp = $this->actingAs($this->litUser)->getJson(route('inventory.live_state'));
        $liveResp->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('live_state.totals.total_lit_stock', 43);
    }

    public function test_archive_can_be_filtered_by_group_with_proper_restrictions()
    {
        Carbon::setTestNow('2026-07-20');

        // Create literature request for our group
        $req1 = LiteratureRequest::create([
            'group_id' => $this->group->id,
            'service_body_id' => $this->serviceBody->id,
            'month' => Carbon::now()->startOfMonth(),
            'type' => 'group',
            'status' => 'submitted',
        ]);

        // Create literature request for another group in another service body
        $otherServiceBody = ServiceBody::create([
            'ar_name' => 'هيئة أخرى',
            'en_name' => 'Other Service Body',
            'day_id' => $this->serviceBody->day_id,
            'description' => 'Other',
            'type' => 'rsc',
            'date' => '2026-06-01',
            'start_time' => '10:00:00',
            'end_time' => '12:00:00',
            'location' => 'Cairo',
        ]);
        $otherUser = User::factory()->create([
            'email' => 'other_gsr@test.com',
        ]);
        $otherGroup = Group::create([
            'ar_name' => 'مجموعة أخرى',
            'en_name' => 'Other Group',
            'ar_gsr_name' => 'GSR2',
            'en_gsr_name' => 'GSR2',
            'email' => 'other@naegypt.org',
            'phone' => '87654321',
            'user_id' => $otherUser->id,
            'ar_address' => 'العنوان 2',
            'en_address' => 'Address 2',
            'location' => 'https://maps.google.com',
            'group_type' => 'open',
            'service_body_id' => $otherServiceBody->id,
            'neighborhood_id' => $this->group->neighborhood_id,
        ]);
        $req2 = LiteratureRequest::create([
            'group_id' => $otherGroup->id,
            'service_body_id' => $otherServiceBody->id,
            'month' => Carbon::now()->startOfMonth(),
            'type' => 'group',
            'status' => 'submitted',
        ]);

        $groupName = $this->group->{app()->getLocale().'_name'};
        $otherGroupName = $otherGroup->{app()->getLocale().'_name'};

        // 1. Super admin can filter and see group 1 archive
        $admin = User::factory()->create();
        $admin->assignRole('super admin');
        $response = $this->actingAs($admin)->get(route('literature-requests.archive', ['group_id' => $this->group->id]));
        $response->assertStatus(200);
        $response->assertSee($groupName);
        $response->assertDontSee($otherGroupName);

        // 2. Treasurer of serviceBody can filter and see group 1 archive
        $response = $this->actingAs($this->treasurerUser)->get(route('literature-requests.archive', ['group_id' => $this->group->id]));
        $response->assertStatus(200);
        $response->assertSee($groupName);
        $response->assertDontSee($otherGroupName);

        // 3. Treasurer cannot see group 2 archive (not in their service body)
        $response = $this->actingAs($this->treasurerUser)->get(route('literature-requests.archive', ['group_id' => $otherGroup->id]));
        $response->assertStatus(200);
        $response->assertDontSee($otherGroupName);

        // 4. GSR is restricted to their own group regardless of filter
        $response = $this->actingAs($this->gsrUser)->get(route('literature-requests.archive', ['group_id' => $otherGroup->id]));
        $response->assertStatus(200);
        $response->assertSee($groupName);
        $response->assertDontSee($otherGroupName);

        // 5. Generic Committees role receives 403 Forbidden
        Role::firstOrCreate(['name' => 'Committees', 'guard_name' => 'web']);
        $committeeUser = User::factory()->create();
        $committeeUser->assignRole('Committees');
        $response = $this->actingAs($committeeUser)->get(route('literature-requests.archive'));
        $response->assertStatus(403);
    }

    public function test_super_admin_can_request_on_behalf_of_specific_group()
    {
        Carbon::setTestNow('2026-07-10'); // Before 19th

        $admin = User::factory()->create();
        $admin->assignRole('super admin');

        $otherUser = User::factory()->create([
            'email' => 'other_admin_gsr@test.com',
        ]);
        $otherGroup = Group::create([
            'ar_name' => 'مجموعة أخرى ب',
            'en_name' => 'Other Group B',
            'ar_gsr_name' => 'GSRB',
            'en_gsr_name' => 'GSRB',
            'email' => 'otherb@naegypt.org',
            'phone' => '87654322',
            'user_id' => $otherUser->id,
            'ar_address' => 'العنوان ب',
            'en_address' => 'Address B',
            'location' => 'https://maps.google.com',
            'group_type' => 'open',
            'service_body_id' => $this->serviceBody->id,
            'neighborhood_id' => $this->group->neighborhood_id,
        ]);

        // 1. Admin updates cart on behalf of otherGroup
        $response = $this->actingAs($admin)->post(route('literature-requests.cart.update'), [
            'group_id' => $otherGroup->id,
            'quantities' => [
                $this->item1->id => 12,
            ],
        ]);

        $response->assertRedirect(route('literature-requests.cart', ['group_id' => $otherGroup->id]));

        $this->assertDatabaseHas('literature_requests', [
            'group_id' => $otherGroup->id,
            'status' => 'draft',
            'total_items_count' => 12,
        ]);

        // 2. Admin submits request on behalf of otherGroup
        $response = $this->actingAs($admin)->post(route('literature-requests.submit'), [
            'group_id' => $otherGroup->id,
        ]);

        $response->assertRedirect(route('literature-requests.cart', ['group_id' => $otherGroup->id]));

        $this->assertDatabaseHas('literature_requests', [
            'group_id' => $otherGroup->id,
            'status' => 'submitted',
            'total_items_count' => 12,
        ]);
    }

    public function test_treasurer_can_view_cart_and_add_items_for_group_in_their_service_body()
    {
        Carbon::setTestNow('2026-07-10');

        $response = $this->actingAs($this->treasurerUser)->get(route('literature-requests.cart', [
            'group_id' => $this->group->id,
        ]));
        $response->assertStatus(200);
        $response->assertSee($this->group->ar_name);

        // Treasurer updates cart on behalf of group
        $response = $this->actingAs($this->treasurerUser)->post(route('literature-requests.cart.update'), [
            'group_id' => $this->group->id,
            'action' => 'draft',
            'quantities' => [
                $this->item1->id => 6,
            ],
        ]);

        $response->assertRedirect(route('literature-requests.cart', ['group_id' => $this->group->id]));
        $this->assertDatabaseHas('literature_requests', [
            'group_id' => $this->group->id,
            'status' => 'draft',
            'total_items_count' => 6,
        ]);
    }

    public function test_treasurer_cannot_manage_group_from_different_service_body()
    {
        Carbon::setTestNow('2026-07-10');

        $otherSb = ServiceBody::create([
            'ar_name' => 'هيئة أخرى',
            'en_name' => 'Other Service Body',
            'day_id' => $this->serviceBody->day_id,
            'description' => 'Desc',
            'type' => 'area',
            'date' => '2026-06-01',
            'start_time' => '10:00:00',
            'end_time' => '12:00:00',
            'location' => 'Alexandria',
        ]);

        $foreignUser = User::factory()->create([
            'email' => 'foreign_gsr@test.com',
        ]);

        $foreignGroup = Group::create([
            'ar_name' => 'مجموعة خارجية',
            'en_name' => 'Foreign Group',
            'ar_gsr_name' => 'GSR',
            'en_gsr_name' => 'GSR',
            'email' => 'foreign@naegypt.org',
            'phone' => '99999999',
            'user_id' => $foreignUser->id,
            'ar_address' => 'العنوان',
            'en_address' => 'Address',
            'location' => 'https://maps.google.com',
            'group_type' => 'open',
            'service_body_id' => $otherSb->id,
            'neighborhood_id' => $this->group->neighborhood_id,
        ]);

        // Attempt to access cart with foreign group_id -> defaults to own service body group instead
        $response = $this->actingAs($this->treasurerUser)->get(route('literature-requests.cart', [
            'group_id' => $foreignGroup->id,
        ]));
        $response->assertStatus(200);
        // It should load a group from treasurer's own service body, NOT the foreign group
        $response->assertDontSee($foreignGroup->ar_name);
    }

    public function test_treasurer_can_add_or_edit_group_request_after_19th_if_accumulated_invoice_not_sent()
    {
        Carbon::setTestNow('2026-07-24'); // Past 22nd!

        // Treasurer updates cart on behalf of group using save_and_submit
        $response = $this->actingAs($this->treasurerUser)->post(route('literature-requests.cart.update'), [
            'group_id' => $this->group->id,
            'action' => 'submit',
            'quantities' => [
                $this->item1->id => 15,
            ],
        ]);

        $response->assertRedirect(route('literature-requests.cart', ['group_id' => $this->group->id]));
        $this->assertDatabaseHas('literature_requests', [
            'group_id' => $this->group->id,
            'status' => 'submitted',
            'total_items_count' => 15,
        ]);
    }

    public function test_treasurer_cannot_edit_group_request_after_accumulated_invoice_sent_to_committee()
    {
        Carbon::setTestNow('2026-07-24');

        // Accumulated request already sent to committee
        LiteratureRequest::create([
            'service_body_id' => $this->serviceBody->id,
            'month' => Carbon::now()->startOfMonth(),
            'type' => 'servicebody',
            'status' => 'sent_to_committee',
            'total_items_count' => 10,
            'total_price' => 100.00,
        ]);

        $response = $this->actingAs($this->treasurerUser)->post(route('literature-requests.cart.update'), [
            'group_id' => $this->group->id,
            'quantities' => [
                $this->item1->id => 20,
            ],
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('error');
    }

    public function test_accumulated_draft_auto_syncs_when_group_request_is_submitted_or_updated()
    {
        Carbon::setTestNow('2026-07-20');

        // Create a draft accumulated invoice
        $accumulated = LiteratureRequest::create([
            'service_body_id' => $this->serviceBody->id,
            'month' => Carbon::now()->startOfMonth(),
            'type' => 'servicebody',
            'status' => 'draft',
            'total_items_count' => 0,
            'total_price' => 0.00,
        ]);

        // Treasurer saves & submits a group request with 5 item1 and 3 item2
        $this->actingAs($this->treasurerUser)->post(route('literature-requests.cart.update'), [
            'group_id' => $this->group->id,
            'action' => 'submit',
            'quantities' => [
                $this->item1->id => 5,
                $this->item2->id => 3,
            ],
        ]);

        // Accumulated draft must be automatically synchronized
        $accumulated->refresh();
        $this->assertEquals(8, $accumulated->total_items_count);
        $this->assertEquals(110.00, $accumulated->total_price); // 5*10 + 3*20
    }

    public function test_treasurer_can_toggle_group_request_status_from_dashboard()
    {
        Carbon::setTestNow('2026-07-15');

        // Create a draft group request
        $groupReq = LiteratureRequest::create([
            'group_id' => $this->group->id,
            'service_body_id' => $this->serviceBody->id,
            'month' => Carbon::now()->startOfMonth(),
            'type' => 'group',
            'status' => 'draft',
            'total_items_count' => 5,
            'total_price' => 50.00,
        ]);

        // Toggle to submitted
        $response = $this->actingAs($this->treasurerUser)->post(route('literature-requests.group.toggle-status', $groupReq->id));
        $response->assertRedirect();
        $this->assertDatabaseHas('literature_requests', [
            'id' => $groupReq->id,
            'status' => 'submitted',
        ]);

        // Toggle back to draft
        $response = $this->actingAs($this->treasurerUser)->post(route('literature-requests.group.toggle-status', $groupReq->id));
        $response->assertRedirect();
        $this->assertDatabaseHas('literature_requests', [
            'id' => $groupReq->id,
            'status' => 'draft',
        ]);
    }

    public function test_resending_a_fulfilled_invoice_does_not_deduct_stock_twice()
    {
        Carbon::setTestNow('2026-07-20');
        $this->item1->update(['lit_quantity' => 50]);

        $accumulated = LiteratureRequest::create([
            'service_body_id' => $this->serviceBody->id,
            'month' => Carbon::now()->startOfMonth(),
            'type' => 'servicebody',
            'status' => 'sent_to_committee',
            'total_items_count' => 10,
            'total_price' => 100.00,
        ]);
        LiteratureRequestItem::create([
            'literature_request_id' => $accumulated->id,
            'inventory_item_id' => $this->item1->id,
            'quantity' => 10,
            'price' => $this->item1->selling_price,
            'total' => 100.00,
        ]);

        $fulfil = fn (int $qty) => $this->actingAs($this->litUser)
            ->post(route('literature-requests.committee.update', $accumulated->id), ['quantities' => [$this->item1->id => $qty]])
            ->assertRedirect(route('literature-requests.committee'));

        // Committee fulfils 10, treasurer sends the returned invoice again, committee saves it unchanged.
        $fulfil(10);
        $this->assertEquals(40, $this->item1->fresh()->lit_quantity);

        $this->actingAs($this->treasurerUser)->post(route('literature-requests.approve-send', $accumulated->id))->assertRedirect();
        $this->assertSame('sent_to_committee', $accumulated->fresh()->status);

        $fulfil(10);
        $this->assertEquals(40, $this->item1->fresh()->lit_quantity, 'the same 10 units must not be sold twice');

        // A later change only moves the difference.
        $fulfil(12);
        $this->assertEquals(38, $this->item1->fresh()->lit_quantity);
        $fulfil(7);
        $this->assertEquals(43, $this->item1->fresh()->lit_quantity);
    }

    public function test_committee_cannot_fulfil_a_group_request_or_an_unsent_invoice()
    {
        Carbon::setTestNow('2026-07-20');
        $this->item1->update(['lit_quantity' => 50]);

        $groupRequest = LiteratureRequest::create([
            'group_id' => $this->group->id,
            'service_body_id' => $this->serviceBody->id,
            'month' => Carbon::now()->startOfMonth(),
            'type' => 'group',
            'status' => 'submitted',
            'total_items_count' => 0,
            'total_price' => 0,
        ]);
        $draftInvoice = LiteratureRequest::create([
            'service_body_id' => $this->serviceBody->id,
            'month' => Carbon::now()->startOfMonth(),
            'type' => 'servicebody',
            'status' => 'draft',
            'total_items_count' => 0,
            'total_price' => 0,
        ]);

        foreach ([$groupRequest, $draftInvoice] as $request) {
            $this->actingAs($this->litUser)
                ->post(route('literature-requests.committee.update', $request->id), ['quantities' => [$this->item1->id => 5]])
                ->assertNotFound();
            $this->assertSame($request->status, $request->fresh()->status);
        }

        $this->assertEquals(50, $this->item1->fresh()->lit_quantity);
    }
}
