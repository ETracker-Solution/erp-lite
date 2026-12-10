<?php

namespace Tests\Feature;

use App\Http\Middleware\PreventDuplicateSubmission;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * FG delivery receive must only ever book the goods of the selected delivery, once.
 *
 * Needs a MySQL schema-only database (project migrations do not run on sqlite):
 *   DB_CONNECTION=mysql DB_DATABASE=caketown_test php artisan test --filter=FGDeliveryReceiveTest
 * Everything runs inside a transaction that is rolled back.
 */
class FGDeliveryReceiveTest extends TestCase
{
    use DatabaseTransactions;

    private User $outletUser;
    private int $deliveryA;
    private int $deliveryB;
    private int $zeroDelivery;

    protected function setUp(): void
    {
        parent::setUp();

        if (config('database.default') !== 'mysql' || !str_ends_with((string) config('database.connections.mysql.database'), '_test')) {
            $this->markTestSkipped('Run against a MySQL *_test database (see class docblock).');
        }

        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        $now = now();

        DB::table('outlets')->insert(['id' => 9001, 'name' => 'Test Outlet', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('stores')->insert([
            ['id' => 9101, 'name' => 'Factory FG', 'type' => 'FG', 'status' => 'active', 'doc_type' => 'factory', 'doc_id' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['id' => 9102, 'name' => 'Outlet FG', 'type' => 'FG', 'status' => 'active', 'doc_type' => 'outlet', 'doc_id' => 9001, 'created_at' => $now, 'updated_at' => $now],
        ]);
        DB::table('employees')->insert(['id' => 9201, 'name' => 'Outlet Emp', 'email' => 'emp9201@test.local', 'phone' => '0', 'outlet_id' => 9001, 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('users')->insert(['id' => 9301, 'name' => 'Outlet User', 'email' => 'u9301@test.local', 'password' => bcrypt('x'), 'employee_id' => 9201, 'is_super' => 0, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('requisitions')->insert(['id' => 9401, 'uid' => 'T9401', 'date' => $now->toDateString(), 'total_item' => 2, 'total_quantity' => 10, 'status' => 'approved', 'type' => 'FG', 'outlet_id' => 9001, 'created_at' => $now, 'updated_at' => $now]);

        $mkDelivery = function (int $id, string $uid, float $qty) use ($now) {
            DB::table('requisition_deliveries')->insert([
                'id' => $id, 'uid' => $uid, 'date' => $now->toDateString(), 'total_item' => 1, 'total_quantity' => $qty,
                'status' => 'completed', 'type' => 'FG', 'from_store_id' => 9101, 'to_store_id' => 9102,
                'requisition_id' => 9401, 'created_at' => $now, 'updated_at' => $now,
            ]);
            return $id;
        };
        $this->deliveryA = $mkDelivery(9501, 'T-A', 10);
        $this->deliveryB = $mkDelivery(9502, 'T-B', 5);
        $this->zeroDelivery = $mkDelivery(9503, 'T-ZERO', 0);

        DB::table('requisition_delivery_items')->insert([
            ['requisition_delivery_id' => 9501, 'requisition_id' => 9401, 'coi_id' => 9601, 'quantity' => 6, 'rate' => 0, 'created_at' => $now, 'updated_at' => $now],
            ['requisition_delivery_id' => 9501, 'requisition_id' => 9401, 'coi_id' => 9602, 'quantity' => 4, 'rate' => 0, 'created_at' => $now, 'updated_at' => $now],
            ['requisition_delivery_id' => 9502, 'requisition_id' => 9401, 'coi_id' => 9603, 'quantity' => 5, 'rate' => 0, 'created_at' => $now, 'updated_at' => $now],
            ['requisition_delivery_id' => 9503, 'requisition_id' => 9401, 'coi_id' => 9603, 'quantity' => 0, 'rate' => 0, 'created_at' => $now, 'updated_at' => $now],
        ]);

        $this->outletUser = User::findOrFail(9301);
        $this->withoutMiddleware(PreventDuplicateSubmission::class);
    }

    private function post_receive(int $deliveryId, array $products, array $override = [])
    {
        return $this->actingAs($this->outletUser)->post(route('fg-delivery-receives.store'), array_merge([
            'requisition_delivery_id' => $deliveryId,
            'from_store_id' => 1,          // deliberately wrong: server must use the delivery's stores
            'to_store_id' => 2,
            'date' => now()->toDateString(),
            'total_item' => count($products),
            'total_quantity' => array_sum(array_column($products, 'quantity')),
            'products' => $products,
        ], $override));
    }

    private function receivesFor(int $deliveryId): int
    {
        return DB::table('delivery_receives')->where('requisition_delivery_id', $deliveryId)->count();
    }

    public function test_items_of_another_delivery_are_rejected(): void
    {
        // The stale-form case: delivery B selected, but delivery A's lines posted.
        $this->post_receive($this->deliveryB, [
            ['coi_id' => 9601, 'quantity' => 6],
            ['coi_id' => 9602, 'quantity' => 4],
        ])->assertRedirect();

        $this->assertSame(0, $this->receivesFor($this->deliveryB));
        $this->assertSame(0, DB::table('inventory_transactions')->where('doc_type', 'FGRD')->whereIn('coi_id', [9601, 9602])->count());
        $this->assertSame('completed', DB::table('requisition_deliveries')->where('id', $this->deliveryB)->value('status'));
    }

    public function test_quantity_above_delivered_is_rejected(): void
    {
        $this->post_receive($this->deliveryB, [['coi_id' => 9603, 'quantity' => 50]])->assertRedirect();

        $this->assertSame(0, $this->receivesFor($this->deliveryB));
    }

    public function test_valid_receive_uses_delivery_stores_and_marks_received(): void
    {
        $this->post_receive($this->deliveryA, [
            ['coi_id' => 9601, 'quantity' => 6],
            ['coi_id' => 9602, 'quantity' => 3],   // partial receive is allowed
        ])->assertRedirect(route('fg-delivery-receives.index'));

        $receive = DB::table('delivery_receives')->where('requisition_delivery_id', $this->deliveryA)->first();
        $this->assertNotNull($receive);
        $this->assertSame(9101, (int) $receive->from_store_id);
        $this->assertSame(9102, (int) $receive->to_store_id);
        $this->assertEquals(9.0, (float) $receive->total_quantity);
        $this->assertSame(2, DB::table('delivery_receive_items')->where('delivery_receive_id', $receive->id)->count());
        $this->assertSame(4, DB::table('inventory_transactions')->where(['doc_type' => 'FGRD', 'doc_id' => $receive->id])->count());
        $this->assertSame('received', DB::table('requisition_deliveries')->where('id', $this->deliveryA)->value('status'));
    }

    public function test_second_receive_of_same_delivery_is_rejected(): void
    {
        $lines = [['coi_id' => 9603, 'quantity' => 5]];
        $this->post_receive($this->deliveryB, $lines);
        $this->post_receive($this->deliveryB, $lines, ['remark' => 'second try']);

        $this->assertSame(1, $this->receivesFor($this->deliveryB));
    }

    public function test_receive_is_rejected_when_status_reset_but_a_receive_exists(): void
    {
        $lines = [['coi_id' => 9603, 'quantity' => 5]];
        $this->post_receive($this->deliveryB, $lines);
        DB::table('requisition_deliveries')->where('id', $this->deliveryB)->update(['status' => 'completed']);

        $this->post_receive($this->deliveryB, $lines, ['remark' => 'again']);

        $this->assertSame(1, $this->receivesFor($this->deliveryB));
    }

    public function test_create_form_lists_only_pending_non_empty_deliveries(): void
    {
        $html = $this->actingAs($this->outletUser)->get(route('fg-delivery-receives.create'))->assertOk()->getContent();

        $this->assertStringContainsString('T-A', $html);
        $this->assertStringContainsString('T-B', $html);
        $this->assertStringNotContainsString('T-ZERO', $html);
    }
}
