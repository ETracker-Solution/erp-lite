<?php

namespace Tests\Feature;

use App\Http\Middleware\PreventDuplicateSubmission;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * A pre-order's cake must be received before it is delivered, and once received it is kept for that order.
 *
 *   DB_CONNECTION=mysql DB_DATABASE=caketown_test php artisan test --filter=PreOrderStockReserveTest
 * Everything runs inside a transaction that is rolled back.
 */
class PreOrderStockReserveTest extends TestCase
{
    use DatabaseTransactions;

    private const CAKE = 9601;

    private User $user;
    private int $next = 97000;

    protected function setUp(): void
    {
        parent::setUp();

        if (config('database.default') !== 'mysql' || !str_ends_with((string) config('database.connections.mysql.database'), '_test')) {
            $this->markTestSkipped('Run against a MySQL *_test database (see class docblock).');
        }

        $this->withoutMiddleware(PreventDuplicateSubmission::class);
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        Cache::flush();

        DB::table('outlets')->insert(['id' => 9001, 'name' => 'Test Outlet', 'status' => 'active']);
        DB::table('stores')->insert([
            ['id' => 9101, 'name' => 'Factory FG', 'type' => 'FG', 'status' => 'active', 'doc_type' => 'factory', 'doc_id' => 1],
            ['id' => 9102, 'name' => 'Outlet FG', 'type' => 'FG', 'status' => 'active', 'doc_type' => 'outlet', 'doc_id' => 9001],
        ]);
        DB::table('employees')->insert(['id' => 9201, 'name' => 'Emp', 'email' => 'emp9201@test.local', 'phone' => '0', 'outlet_id' => 9001, 'user_of' => 'outlet', 'status' => 'active']);
        DB::table('users')->insert(['id' => 9301, 'name' => 'User', 'email' => 'u9301@test.local', 'password' => 'x', 'employee_id' => 9201, 'is_super' => 0]);
        DB::table('chart_of_inventories')->insert([
            ['id' => 9600, 'name' => 'Basic Cake', 'type' => 'group', 'rootAccountType' => 'FG', 'price' => 0, 'parent_id' => null, 'status' => 'active'],
            ['id' => self::CAKE, 'name' => 'Test Vanilla', 'type' => 'item', 'rootAccountType' => 'FG', 'price' => 100, 'parent_id' => 9600, 'status' => 'active'],
        ]);
        $this->user = User::findOrFail(9301);
    }

    /** @return array{pre:int, delivery:int, sale:int, invoice:string} */
    private function order(float $qty, string $preOrderStatus, string $deliveryDate = '2031-01-01'): array
    {
        $id = $this->next++;
        $invoice = 'TST-' . $id;
        $money = ['subtotal' => $qty * 100, 'grand_total' => $qty * 100];
        DB::table('sales')->insert($money + ['id' => $id, 'invoice_number' => $invoice, 'date' => '2030-12-31', 'status' => 'final', 'outlet_id' => 9001, 'receive_amount' => $qty * 100]);
        DB::table('sale_items')->insert(['id' => $id, 'sale_id' => $id, 'product_id' => self::CAKE, 'unit_price' => 100, 'quantity' => $qty]);
        DB::table('pre_orders')->insert($money + ['id' => $id, 'order_number' => $invoice, 'customer_number' => '', 'outlet_id' => 9001, 'delivery_point_id' => 9001, 'sale_id' => $id,
            'status' => $preOrderStatus, 'delivery_date' => $deliveryDate, 'factory_delivery_store_id' => 9101, 'outlet_receive_store_id' => $preOrderStatus === 'received' ? 9102 : null]);
        DB::table('pre_order_items')->insert(['pre_order_id' => $id, 'coi_id' => self::CAKE, 'unit_price' => 100, 'quantity' => $qty]);
        DB::table('others_outlet_sales')->insert($money + ['id' => $id, 'invoice_number' => $invoice, 'date' => '2030-12-31', 'status' => 'pending', 'outlet_id' => 9001, 'delivery_point_id' => 9001, 'receive_amount' => $qty * 100]);
        DB::table('others_outlet_sale_items')->insert(['others_outlet_sale_id' => $id, 'product_id' => self::CAKE, 'unit_price' => 100, 'quantity' => $qty]);

        return ['pre' => $id, 'delivery' => $id, 'sale' => $id, 'invoice' => $invoice];
    }

    private function addStock(float $qty): void
    {
        DB::table('inventory_transactions')->insert(['date' => '2030-12-31', 'type' => 1, 'quantity' => $qty, 'rate' => 50, 'amount' => $qty * 50, 'store_id' => 9102, 'coi_id' => self::CAKE, 'doc_type' => 'FGRD', 'doc_id' => 1]);
    }

    private function stock(): float
    {
        return (float) DB::table('inventory_transactions')->where(['store_id' => 9102, 'coi_id' => self::CAKE])->sum(DB::raw('quantity*type'));
    }

    private function deliver(array $order)
    {
        return $this->actingAs($this->user)->from('/sales-deliveries')->post(route('sales-deliveries.store'), [
            'sale_id' => $order['delivery'], 'store_id' => 9102, 'payment_methods' => [['method' => 'cash', 'amount' => 0]],
        ]);
    }

    private function receive(array $order)
    {
        return $this->actingAs($this->user)->putJson(route('pre-orders.status-update', $order['pre']), ['status' => 'received', 'outlet_store' => 9102]);
    }

    private function deliveryStatus(array $order): string
    {
        return DB::table('others_outlet_sales')->where('id', $order['delivery'])->value('status');
    }

    private function sellAtPos(float $qty)
    {
        return $this->actingAs($this->user)->postJson(route('pos.store'), [
            'pos_request_id' => (string) Str::uuid(), 'sub_total' => $qty * 100, 'discount' => 0,
            'products' => [['id' => self::CAKE, 'price' => 100, 'quantity' => $qty, 'discountType' => 'f', 'discountValue' => 0]],
            'payment_methods' => [['method' => 'cash', 'amount' => $qty * 100]],
        ]);
    }

    public function test_order_that_was_not_received_cannot_take_another_orders_cake(): void
    {
        $this->addStock(3);
        $waiting = $this->order(3, 'received');
        foreach (['delivered', 'ready_to_delivery'] as $status) {
            $notReceived = $this->order(1, $status);
            $this->deliver($notReceived);
            $this->assertSame('pending', $this->deliveryStatus($notReceived));
        }
        $this->assertSame(3.0, $this->stock());

        $this->deliver($waiting);
        $this->assertSame('delivered', $this->deliveryStatus($waiting));
        $this->assertSame(0.0, $this->stock());
    }

    public function test_receiving_then_delivering_works_and_neither_can_happen_twice(): void
    {
        $order = $this->order(2, 'delivered');
        $this->receive($order)->assertOk();
        $this->assertSame(2.0, $this->stock());
        $this->receive($order)->assertStatus(422);
        $this->assertSame(2.0, $this->stock());

        $this->deliver($order);
        $this->deliver($order);
        $this->assertSame('delivered', $this->deliveryStatus($order));
        $this->assertSame(0.0, $this->stock());
        $this->receive($order)->assertStatus(422);
    }

    public function test_order_cannot_be_received_before_the_factory_sends_it(): void
    {
        $this->receive($this->order(1, 'approved'))->assertStatus(422);
        $this->assertSame(0.0, $this->stock());
    }

    public function test_pos_can_only_sell_what_is_not_reserved(): void
    {
        $this->addStock(5);
        $order = $this->order(1, 'received');

        $this->assertEquals(4, getPosTransactionAbleStockMap(9102)[self::CAKE]);
        $this->sellAtPos(5)->assertStatus(422);
        $this->assertSame(5.0, $this->stock());
        $this->sellAtPos(4)->assertSuccessful();
        $this->assertSame(1.0, $this->stock());

        $this->deliver($order);
        $this->assertSame('delivered', $this->deliveryStatus($order));
    }

    public function test_reserve_ends_when_order_is_delivered_or_cancelled(): void
    {
        $this->addStock(5);
        $a = $this->order(1, 'received');
        $b = $this->order(2, 'received');
        $this->assertEquals(3, reservedPreOrderQuantities(9102)[self::CAKE]);

        $this->deliver($a);
        $this->assertEquals(2, reservedPreOrderQuantities(9102)[self::CAKE]);
        DB::table('pre_orders')->where('id', $b['pre'])->update(['status' => 'cancelled']);
        $this->assertTrue(reservedPreOrderQuantities(9102)->isEmpty());
        $this->assertTrue(reservedPreOrderQuantities(9101)->isEmpty());
    }

    public function test_short_stock_does_not_make_two_reserved_orders_block_each_other(): void
    {
        $this->addStock(3);
        $a = $this->order(3, 'received');
        $this->order(1.5, 'received');
        $this->deliver($a);
        $this->assertSame('delivered', $this->deliveryStatus($a));
    }

    public function test_forms_show_the_right_balance(): void
    {
        $this->addStock(5);
        $order = $this->order(2, 'received');
        $balance = fn (array $q) => $this->actingAs($this->user)
            ->getJson(route('fetch-item-by-id-for-sale', ['id' => self::CAKE, 'store_id' => 9102] + $q))->assertOk()->json('balance_qty');

        $this->assertEquals(3, $balance([]));
        $this->assertEquals(5, $balance(['from' => 'adjustment']));
        $this->assertEquals(5, $balance(['sale_id' => $order['delivery']]));
    }

    public function test_overdue_received_orders_are_listed(): void
    {
        $late = $this->order(1, 'received', now()->subDays(3)->toDateString());
        $future = $this->order(1, 'received', now()->addDays(3)->toDateString());
        $this->actingAs($this->user)->get(route('sales-deliveries.index'))
            ->assertOk()->assertSee($late['invoice'])->assertDontSee($future['invoice']);
    }
}
