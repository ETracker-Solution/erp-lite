<?php

namespace Tests\Feature;

use App\Http\Middleware\PreventDuplicateSubmission;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * FG production entry: suggested quantity follows the same open requisitions as the Today
 * Requisition page, and a production saved meanwhile for the same items is flagged before saving.
 *
 *   DB_CONNECTION=mysql DB_DATABASE=caketown_test php artisan test --filter=ProductionSuggestionTest
 */
class ProductionSuggestionTest extends TestCase
{
    use DatabaseTransactions;

    private const FACTORY = 9901;
    private const OTHER_FACTORY = 9902;
    private const OUTLET = 9911;
    private const STORE = 9921;
    private const OUTLET_STORE = 9922;
    private const GROUP = 9931;
    private const CAKE = 9932;
    private const PASTRY = 9933;
    private const BATCH = 9941;

    private User $user;
    private int $seq = 99100;

    protected function setUp(): void
    {
        parent::setUp();

        if (config('database.default') !== 'mysql' || !str_ends_with((string) config('database.connections.mysql.database'), '_test')) {
            $this->markTestSkipped('Run against a MySQL *_test database (see class docblock).');
        }

        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        $now = now();
        DB::table('factories')->insert([
            ['id' => self::FACTORY, 'uid' => 'F99', 'name' => 'Sim Factory'],
            ['id' => self::OTHER_FACTORY, 'uid' => 'F98', 'name' => 'Other Factory'],
        ]);
        DB::table('outlets')->insert(['id' => self::OUTLET, 'name' => 'Sim Outlet', 'address' => 'x', 'status' => 'active']);
        DB::table('stores')->insert([
            ['id' => self::STORE, 'name' => 'Sim FG', 'type' => 'FG', 'doc_type' => 'factory', 'doc_id' => self::FACTORY, 'status' => 'active'],
            ['id' => self::OUTLET_STORE, 'name' => 'Outlet FG', 'type' => 'FG', 'doc_type' => 'outlet', 'doc_id' => self::OUTLET, 'status' => 'active'],
        ]);
        DB::table('chart_of_inventories')->insert([
            ['id' => self::GROUP, 'name' => 'Sim Group', 'type' => 'group', 'rootAccountType' => 'FG', 'price' => 0, 'status' => 'active', 'parent_id' => null],
            ['id' => self::CAKE, 'name' => 'Sim Cake', 'type' => 'item', 'rootAccountType' => 'FG', 'price' => 100, 'status' => 'active', 'parent_id' => self::GROUP],
            ['id' => self::PASTRY, 'name' => 'Sim Pastry', 'type' => 'item', 'rootAccountType' => 'FG', 'price' => 50, 'status' => 'active', 'parent_id' => self::GROUP],
        ]);
        DB::table('batches')->insert(['id' => self::BATCH, 'batch_no' => 'SIM-B', 'date' => $now->toDateString(), 'is_production' => 0]);
        DB::table('employees')->insert(['id' => 99901, 'name' => 'FE', 'email' => 'fe99@test.local', 'phone' => '0',
            'factory_id' => self::FACTORY, 'user_of' => 'factory', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('users')->insert(['id' => 99901, 'name' => 'Factory User', 'email' => 'fu99@test.local', 'password' => 'x',
            'employee_id' => 99901, 'created_at' => $now, 'updated_at' => $now]);
        $this->user = User::findOrFail(99901);

        $this->withoutMiddleware(PreventDuplicateSubmission::class);
    }

    /** Approved FG requisition; $delivered (optional) is delivered against it. */
    private function requisition(float $qty, ?float $delivered = null, string $deliveryStatus = 'pending', int $factory = self::FACTORY): int
    {
        $id = $this->seq++;
        DB::table('requisitions')->insert(['id' => $id, 'uid' => "R$id", 'type' => 'FG', 'status' => 'approved',
            'delivery_status' => $deliveryStatus, 'outlet_id' => self::OUTLET, 'to_factory_id' => $factory,
            'from_store_id' => self::OUTLET_STORE, 'to_store_id' => self::STORE, 'total_quantity' => $qty, 'date' => now()->toDateString()]);
        DB::table('requisition_items')->insert(['requisition_id' => $id, 'coi_id' => self::CAKE, 'quantity' => $qty, 'rate' => 100]);
        if ($delivered !== null) {
            $dId = $this->seq++;
            DB::table('requisition_deliveries')->insert(['id' => $dId, 'uid' => "D$dId", 'type' => 'FG', 'status' => 'received',
                'requisition_id' => $id, 'from_store_id' => self::STORE, 'to_store_id' => self::OUTLET_STORE,
                'total_quantity' => $delivered, 'date' => now()->toDateString()]);
            DB::table('requisition_delivery_items')->insert(['requisition_delivery_id' => $dId, 'requisition_id' => $id,
                'coi_id' => self::CAKE, 'quantity' => $delivered, 'rate' => 100]);
        }
        return $id;
    }

    private function suggestion(): array
    {
        $json = $this->actingAs($this->user)->getJson('/fetch-items-by-group-id/' . self::GROUP)->assertOk()->json();
        $cake = collect($json['products'])->firstWhere('id', self::CAKE);

        return [(float) $cake['quantity'], (int) ($json['as_of_production_id'] ?? -1)];
    }

    private function produce(array $products, array $extra = [])
    {
        return $this->actingAs($this->user)->post(route('productions.store'), array_merge([
            'store_id' => self::STORE,
            'factory_id' => self::FACTORY,
            'batch_id' => self::BATCH,
            'date' => now()->toDateString(),
            'products' => $products,
        ], $extra));
    }

    private function productionCount(): int
    {
        return DB::table('productions')->where('store_id', self::STORE)->count();
    }

    public function test_suggestion_ignores_fully_delivered_partial_and_other_factory_requisitions(): void
    {
        $this->requisition(10);                              // open: 10 left
        $this->requisition(8, 6, 'partial');                 // open: 2 left
        $this->requisition(5, 5, 'partial');                 // fully delivered but saved as partial
        $this->requisition(7, null, 'pending', self::OTHER_FACTORY);

        [$qty] = $this->suggestion();

        $this->assertEquals(12.0, $qty);
    }

    public function test_production_lowers_the_suggestion(): void
    {
        $this->requisition(10);
        [$before, $asOf] = $this->suggestion();

        $this->produce([['coi_id' => self::CAKE, 'quantity' => 10, 'rate' => 100]], ['as_of_production_id' => $asOf])
            ->assertRedirect(route('productions.index'));

        [$after] = $this->suggestion();
        $this->assertEquals(10.0, $before);
        $this->assertEquals(0.0, $after);
    }

    public function test_production_saved_meanwhile_for_same_item_is_flagged_and_can_be_confirmed(): void
    {
        $this->requisition(10);
        [, $asOfTabA] = $this->suggestion();
        [, $asOfTabB] = $this->suggestion();

        // Tab B saves first
        $this->produce([['coi_id' => self::CAKE, 'quantity' => 10, 'rate' => 100]], ['as_of_production_id' => $asOfTabB]);
        $this->assertSame(1, $this->productionCount());
        $uid = DB::table('productions')->where('store_id', self::STORE)->value('uid');

        // Tab A, same snapshot: warned, nothing saved, rows kept for review
        $this->produce([['coi_id' => self::CAKE, 'quantity' => 10, 'rate' => 100]], ['as_of_production_id' => $asOfTabA])
            ->assertRedirect()
            ->assertSessionHas('concurrent_productions');
        $this->assertSame(1, $this->productionCount());

        $this->actingAs($this->user)->get(route('productions.create'))
            ->assertOk()
            ->assertSee($uid)
            ->assertSee('Sim Cake')
            ->assertSee('Produced meanwhile');

        // The pre-submit check reports the same production
        $check = $this->actingAs($this->user)->getJson(route('productions.concurrent-check', [
            'store_id' => self::STORE, 'since_id' => $asOfTabA, 'coi_ids' => [self::CAKE],
        ]))->assertOk()->json('productions');
        $this->assertCount(1, $check);
        $this->assertSame($uid, $check[0]['uid']);
        $this->assertSame('Factory User', $check[0]['by']);

        // User reviewed and confirms
        $this->produce([['coi_id' => self::CAKE, 'quantity' => 4, 'rate' => 100]], ['as_of_production_id' => $asOfTabA, 'confirm_concurrent' => 1])
            ->assertRedirect(route('productions.index'));
        $this->assertSame(2, $this->productionCount());
    }

    public function test_other_items_or_no_snapshot_are_not_blocked(): void
    {
        $this->requisition(10);
        [, $asOf] = $this->suggestion();
        $this->produce([['coi_id' => self::CAKE, 'quantity' => 10, 'rate' => 100]], ['as_of_production_id' => $asOf]);

        // Different item since the snapshot: saves
        $this->produce([['coi_id' => self::PASTRY, 'quantity' => 5, 'rate' => 50]], ['as_of_production_id' => $asOf])
            ->assertRedirect(route('productions.index'));
        // Manual entry without a suggestion snapshot (old behaviour): saves
        $this->produce([['coi_id' => self::CAKE, 'quantity' => 3, 'rate' => 100]])
            ->assertRedirect(route('productions.index'));

        $this->assertSame(3, $this->productionCount());
    }
}
