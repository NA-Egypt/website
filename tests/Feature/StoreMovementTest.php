<?php

namespace Tests\Feature;

use App\Models\InventoryItem;
use App\Models\InventorySlip;
use App\Models\InventoryTransaction;
use App\Models\User;
use App\Services\InventoryLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter;
use Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Bulk and batch stock movements, and the rule that a movement either
 * fully happens (stock, log and slip) or not at all.
 */
class StoreMovementTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            LocaleSessionRedirect::class,
            LaravelLocalizationRedirectFilter::class,
        ]);

        $manageStore = Permission::firstOrCreate(['name' => 'manage store', 'guard_name' => 'web']);
        $viewLit = Permission::firstOrCreate(['name' => 'view lit inventory', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'Store Manager', 'guard_name' => 'web'])->givePermissionTo($manageStore);
        Role::firstOrCreate(['name' => 'Lit User', 'guard_name' => 'web'])->givePermissionTo($viewLit);

        $this->manager = User::factory()->create();
        $this->manager->assignRole('Store Manager');
    }

    private function item(int $store = 0, int $lit = 0, string $name = 'Booklet'): InventoryItem
    {
        return InventoryItem::create([
            'name' => $name,
            'selling_price' => 10.00,
            'store_quantity' => $store,
            'lit_quantity' => $lit,
        ]);
    }

    private function quantities(InventoryItem $item): array
    {
        $item = $item->fresh();

        return [$item->store_quantity, $item->lit_quantity, $item->damaged_quantity];
    }

    public function test_bulk_receive_skips_zero_rows(): void
    {
        $a = $this->item(5);
        $b = $this->item(5);

        $this->actingAs($this->manager)->postJson(route('store.bulk_receive'), [
            'quantities' => [$a->id => 3, $b->id => 0],
            'notes' => 'Printer',
        ])->assertOk()->assertJson(['success' => true])->assertJsonStructure(['live_state']);

        $this->assertSame([8, 0, 0], $this->quantities($a));
        $this->assertSame([5, 0, 0], $this->quantities($b));
        $this->assertSame(1, InventoryTransaction::where('type', 'receive')->count());
    }

    public function test_bulk_receive_with_nothing_selected_is_rejected(): void
    {
        $a = $this->item(5);

        $this->actingAs($this->manager)->postJson(route('store.bulk_receive'), [
            'quantities' => [$a->id => 0],
        ])->assertStatus(422)->assertJson(['success' => false, 'message' => __('messages.no_items_selected')]);
    }

    public function test_bulk_transfer_moves_stock_and_issues_one_slip(): void
    {
        $a = $this->item(10);
        $b = $this->item(4);

        $this->actingAs($this->manager)->postJson(route('store.bulk_transfer'), [
            'quantities' => [$a->id => 6, $b->id => 4],
        ])->assertOk();

        $this->assertSame([4, 6, 0], $this->quantities($a));
        $this->assertSame([0, 4, 0], $this->quantities($b));
        $this->assertSame(1, InventorySlip::where('type', 'transfer_to_lit')->count());
    }

    public function test_bulk_transfer_changes_nothing_if_any_item_is_short(): void
    {
        $a = $this->item(10);
        $b = $this->item(2);

        $this->actingAs($this->manager)->postJson(route('store.bulk_transfer'), [
            'quantities' => [$a->id => 6, $b->id => 3],
        ])->assertStatus(422)->assertJson(['message' => __('messages.insufficient_store_stock')]);

        $this->assertSame([10, 0, 0], $this->quantities($a));
        $this->assertSame([2, 0, 0], $this->quantities($b));
        $this->assertSame(0, InventoryTransaction::count());
        $this->assertSame(0, InventorySlip::count());
    }

    public function test_bulk_return_moves_stock_back_and_issues_a_return_slip(): void
    {
        $a = $this->item(0, 5);

        $this->actingAs($this->manager)->post(route('store.bulk_return'), [
            'quantities' => [$a->id => 5],
        ])->assertRedirect(route('store.index'));

        $this->assertSame([5, 0, 0], $this->quantities($a));
        $this->assertSame(1, InventorySlip::where('type', 'return_to_store')->count());
    }

    public function test_bulk_return_changes_nothing_if_any_item_is_short(): void
    {
        $a = $this->item(0, 5);
        $b = $this->item(0, 1);

        $this->actingAs($this->manager)->post(route('store.bulk_return'), [
            'quantities' => [$a->id => 5, $b->id => 2],
        ])->assertRedirect(route('store.index'))->assertSessionHas('error', __('messages.insufficient_lit_stock'));

        $this->assertSame([0, 5, 0], $this->quantities($a));
        $this->assertSame(0, InventoryTransaction::count());
    }

    public function test_batch_movement_applies_mixed_rows(): void
    {
        $a = $this->item(10, 5);

        $this->actingAs($this->manager)->postJson(route('store.batch_movement'), [
            'items' => [
                ['id' => $a->id, 'type' => 'receive', 'quantity' => 5],
                ['id' => $a->id, 'type' => 'transfer_to_lit', 'quantity' => 8],
                ['id' => $a->id, 'type' => 'return_from_lit', 'quantity' => 2],
                ['id' => $a->id, 'type' => 'damaged', 'quantity' => 1],
            ],
        ])->assertOk()->assertJson([
            'success' => true,
            'message' => __('messages.batch_movement_success', ['count' => 4]),
        ]);

        // store 10 +5 -8 +2 -1 = 8; lit 5 +8 -2 = 11; damaged 1
        $this->assertSame([8, 11, 1], $this->quantities($a));
        $this->assertSame(4, InventoryTransaction::where('notes', __('messages.batch_movement_transaction'))->count());
        $this->assertSame(1, InventorySlip::where('type', 'transfer_to_lit')->count());
        $this->assertSame(1, InventorySlip::where('type', 'return_to_store')->count());
    }

    public function test_batch_movement_names_the_short_item_and_changes_nothing(): void
    {
        $a = $this->item(10, 0, 'First');
        $b = $this->item(1, 0, 'Second');

        $response = $this->actingAs($this->manager)->postJson(route('store.batch_movement'), [
            'items' => [
                ['id' => $a->id, 'type' => 'transfer_to_lit', 'quantity' => 5],
                ['id' => $b->id, 'type' => 'damaged', 'quantity' => 2],
            ],
        ])->assertStatus(422);

        $this->assertSame(
            __('messages.insufficient_store_stock_item', ['name' => $b->fresh()->store_display_name]),
            $response->json('message')
        );
        $this->assertSame([10, 0, 0], $this->quantities($a));
        $this->assertSame(0, InventoryTransaction::count());
    }

    public function test_lit_user_cannot_damage_more_than_lit_stock(): void
    {
        $user = User::factory()->create();
        $user->assignRole('Lit User');
        $a = $this->item(5, 1);

        $this->actingAs($user)->postJson(route('lit.damage', $a), ['quantity' => 2, 'notes' => 'Torn'])
            ->assertStatus(422)->assertJson(['message' => __('messages.insufficient_lit_stock')]);

        $this->assertSame([5, 1, 0], $this->quantities($a));
    }

    public function test_a_failure_while_issuing_the_slip_leaves_stock_unchanged(): void
    {
        $a = $this->item(10);

        $this->mock(InventoryLedgerService::class)
            ->shouldReceive('createTransferSlip')->andThrow(new \RuntimeException('slip numbering failed'));

        $this->actingAs($this->manager)->postJson(route('store.transfer', $a), ['quantity' => 4])
            ->assertStatus(500);

        $this->assertSame([10, 0, 0], $this->quantities($a));
        $this->assertSame(0, InventoryTransaction::count());
    }
}
