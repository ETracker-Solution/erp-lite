<?php

namespace Tests\Feature;

use App\Http\Middleware\PreventDuplicateSubmission;
use App\Models\Requisition;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Editing / deleting an FG requisition delivery that the outlet has not received yet.
 *
 *   DB_CONNECTION=mysql DB_DATABASE=caketown_test php artisan test --filter=FGDeliveryEditTest
 */
class FGDeliveryEditTest extends TestCase
{
    use DatabaseTransactions;

    private const FACTORY = 9601;
    private const OUTLET = 9611;
    private const CAKE = 9632;
    private const PASTRY = 9633;
    private const REQ = 96100;
    private const DELIVERY = 96300;

    private User $factoryUser;
    private int $cakeItem;
    private int $pastryItem;

    protected function setUp(): void
    {
        parent::setUp();

        if (config('database.default') !== 'mysql' || !str_ends_with((string) config('database.connections.mysql.database'), '_test')) {
            $this->markTestSkipped('Run against a MySQL *_test database (see class docblock).');
        }

        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        $today = now()->toDateString();
        DB::table('factories')->insert(['id' => self::FACTORY, 'uid' => 'F96', 'name' => 'Factory']);
        DB::table('outlets')->insert(['id' => self::OUTLET, 'name' => 'Outlet', 'address' => 'x', 'status' => 'active']);
        DB::table('stores')->insert([
            ['id' => 9621, 'name' => 'Factory FG', 'type' => 'FG', 'doc_type' => 'factory', 'doc_id' => self::FACTORY, 'status' => 'active'],
            ['id' => 9622, 'name' => 'Outlet FG', 'type' => 'FG', 'doc_type' => 'outlet', 'doc_id' => self::OUTLET, 'status' => 'active'],
        ]);
        $coi = fn ($id, $name) => ['id' => $id, 'name' => $name, 'type' => 'item', 'rootAccountType' => 'FG', 'price' => 100, 'status' => 'active'];
        DB::table('chart_of_inventories')->insert([$coi(self::CAKE, 'Edit Cake'), $coi(self::PASTRY, 'Edit Pastry')]);
        foreach ([self::CAKE, self::PASTRY] as $id) {
            DB::table('inventory_transactions')->insert(['store_id' => 9621, 'doc_type' => 'FGP', 'doc_id' => 96001, 'quantity' => 100,
                'rate' => 100, 'amount' => 10000, 'date' => $today, 'type' => 1, 'coi_id' => $id]);
        }

        DB::table('requisitions')->insert(['id' => self::REQ, 'uid' => 'R96', 'type' => 'FG', 'status' => 'approved', 'delivery_status' => 'full',
            'outlet_id' => self::OUTLET, 'to_factory_id' => self::FACTORY, 'from_store_id' => 9622, 'to_store_id' => 9621, 'total_quantity' => 15, 'date' => $today]);
        DB::table('requisition_items')->insert([
            ['requisition_id' => self::REQ, 'coi_id' => self::CAKE, 'quantity' => 10, 'rate' => 100],
            ['requisition_id' => self::REQ, 'coi_id' => self::PASTRY, 'quantity' => 5, 'rate' => 100],
        ]);
        [$this->cakeItem, $this->pastryItem] = $this->delivery(self::DELIVERY, 10, 5);

        $this->factoryUser = $this->makeUser(96901, 'factory', self::FACTORY);
        $this->withoutMiddleware(PreventDuplicateSubmission::class);
    }

    private function delivery(int $id, float $cake, float $pastry): array
    {
        DB::table('requisition_deliveries')->insert(['id' => $id, 'uid' => "D$id", 'type' => 'FG', 'status' => 'completed', 'requisition_id' => self::REQ,
            'from_store_id' => 9621, 'to_store_id' => 9622, 'total_quantity' => $cake + $pastry, 'date' => now()->toDateString()]);
        $line = fn ($coi, $qty) => DB::table('requisition_delivery_items')->insertGetId(['requisition_delivery_id' => $id,
            'requisition_id' => self::REQ, 'coi_id' => $coi, 'quantity' => $qty, 'rate' => 100]);

        return [$line(self::CAKE, $cake), $line(self::PASTRY, $pastry)];
    }

    private function makeUser(int $id, string $of, ?int $factory = null, ?int $outlet = null): User
    {
        $now = now();
        DB::table('employees')->insert(['id' => $id, 'name' => "E$id", 'email' => "e$id@test.local", 'phone' => '0', 'factory_id' => $factory,
            'outlet_id' => $outlet, 'user_of' => $of, 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('users')->insert(['id' => $id, 'name' => "U$id", 'email' => "u$id@test.local", 'password' => 'x',
            'employee_id' => $id, 'created_at' => $now, 'updated_at' => $now]);

        return User::findOrFail($id);
    }

    private function edit(float $cake, float $pastry, string $status, array $extra = [], ?User $user = null)
    {
        return $this->actingAs($user ?? $this->factoryUser)->put(route('fg-requisition-deliveries.update', encrypt(self::DELIVERY)), array_merge([
            'items' => [$this->cakeItem => $cake, $this->pastryItem => $pastry],
            'delivery_status' => $status,
        ], $extra));
    }

    private function cakeQty(): float
    {
        return (float) DB::table('requisition_delivery_items')->where('id', $this->cakeItem)->value('quantity');
    }

    private function deliveryStatus(): string
    {
        return DB::table('requisitions')->where('id', self::REQ)->value('delivery_status');
    }

    private function openRequisitions(): array
    {
        return collect(Requisition::todayFGAvailableRequisitions(self::FACTORY))->pluck('id')->all();
    }

    public function test_only_own_factory_and_head_office_can_change_a_delivery(): void
    {
        $url = fn ($name) => route("fg-requisition-deliveries.$name", encrypt(self::DELIVERY));
        foreach ([$this->makeUser(96902, 'outlet', null, self::OUTLET), $this->makeUser(96903, 'factory', 9602)] as $user) {
            $this->actingAs($user)->get($url('edit'))->assertForbidden();
            $this->edit(7, 5, 'partial', [], $user)->assertForbidden();
            $this->actingAs($user)->delete($url('destroy'))->assertForbidden();
        }
        $this->assertSame(10.0, $this->cakeQty());
        $this->assertTrue(DB::table('requisition_deliveries')->where('id', self::DELIVERY)->exists());

        $this->actingAs($this->factoryUser)->get($url('edit'))->assertOk()->assertSee('Delivery Status');
        $this->edit(7, 5, 'partial', [], $this->makeUser(96904, 'ho'))->assertRedirect(route('fg-requisition-deliveries.index'));
        $this->assertSame(7.0, $this->cakeQty());
    }

    public function test_reduced_delivery_cannot_stay_full_and_partial_reopens_the_requisition(): void
    {
        $this->edit(4, 5, 'full');
        $this->assertSame(10.0, $this->cakeQty());
        $this->assertSame('full', $this->deliveryStatus());

        $this->edit(4, 5, 'partial')->assertRedirect(route('fg-requisition-deliveries.index'));
        $this->assertSame(4.0, $this->cakeQty());
        $this->assertSame('partial', $this->deliveryStatus());
        $this->assertContains(self::REQ, $this->openRequisitions());

        $this->edit(4, 5, 'close');
        $this->assertSame('close', $this->deliveryStatus());
        $this->assertNotContains(self::REQ, $this->openRequisitions());
    }

    public function test_more_than_requisition_needs_confirmation(): void
    {
        $this->edit(30, 5, 'full');
        $this->assertSame(10.0, $this->cakeQty());

        $this->edit(30, 5, 'full', ['confirm_over' => 1])->assertRedirect(route('fg-requisition-deliveries.index'));
        $this->assertSame(30.0, $this->cakeQty());

        // The excess already confirmed is not asked again when another item changes.
        $this->edit(30, 4, 'partial');
        $this->assertSame(4.0, (float) DB::table('requisition_delivery_items')->where('id', $this->pastryItem)->value('quantity'));
    }

    public function test_other_deliveries_of_the_requisition_are_counted(): void
    {
        DB::table('requisition_delivery_items')->where('id', $this->cakeItem)->update(['quantity' => 6]);
        $this->delivery(96301, 4, 0);

        $this->edit(6, 5, 'full')->assertRedirect(route('fg-requisition-deliveries.index'));   // 6 + 4 = 10, complete
        $this->edit(7, 5, 'full');                                                             // 7 + 4 = 11, needs confirmation
        $this->assertSame(6.0, $this->cakeQty());
    }

    public function test_delete_reopens_the_requisition(): void
    {
        $this->delivery(96301, 1, 0);
        $destroy = fn ($id) => $this->actingAs($this->factoryUser)->delete(route('fg-requisition-deliveries.destroy', encrypt($id)));

        $destroy(self::DELIVERY);
        $this->assertSame('partial', $this->deliveryStatus());
        $destroy(96301);
        $this->assertSame('pending', $this->deliveryStatus());
    }

    public function test_received_delivery_stays_locked(): void
    {
        DB::table('requisition_deliveries')->where('id', self::DELIVERY)->update(['status' => 'received']);

        $this->edit(4, 5, 'partial');
        $this->actingAs($this->factoryUser)->delete(route('fg-requisition-deliveries.destroy', encrypt(self::DELIVERY)));

        $this->assertSame(10.0, $this->cakeQty());
        $this->assertSame('full', $this->deliveryStatus());
        $this->assertTrue(DB::table('requisition_deliveries')->where('id', self::DELIVERY)->exists());
    }

    /** product name => quantity still needed on the Today Requisition page */
    private function todayNeed(): array
    {
        $this->actingAs($this->factoryUser);

        return collect(app(\App\Http\Controllers\RequisitionController::class)->getRequisitionData()['values'])
            ->mapWithKeys(fn ($row) => [$row['product_name'] => (float) $row['total']])->all();
    }

    public function test_excess_of_one_item_does_not_hide_a_shortage_of_another(): void
    {
        // Totals match (15 requested, 15 sent) but 5 pastries are missing.
        $this->edit(15, 0, 'partial', ['confirm_over' => 1])->assertRedirect(route('fg-requisition-deliveries.index'));

        $this->assertContains(self::REQ, $this->openRequisitions());
        $this->assertSame(['Edit Pastry' => 5.0], $this->todayNeed());

        $this->edit(15, 5, 'partial');
        $this->assertNotContains(self::REQ, $this->openRequisitions());
        $this->assertSame([], $this->todayNeed());
    }

    public function test_excess_on_one_requisition_does_not_hide_the_need_of_another(): void
    {
        $this->edit(15, 0, 'partial', ['confirm_over' => 1]);   // cake +5, pastry -5
        DB::table('requisitions')->insert(['id' => 96101, 'uid' => 'R97', 'type' => 'FG', 'status' => 'approved', 'delivery_status' => 'pending',
            'outlet_id' => self::OUTLET, 'to_factory_id' => self::FACTORY, 'from_store_id' => 9622, 'to_store_id' => 9621, 'total_quantity' => 8, 'date' => now()->toDateString()]);
        DB::table('requisition_items')->insert(['requisition_id' => 96101, 'coi_id' => self::CAKE, 'quantity' => 8, 'rate' => 100]);
        // No stock left, so the production form suggests the full need.
        DB::table('inventory_transactions')->where('store_id', 9621)->delete();

        $this->assertEquals(['Edit Cake' => 8.0, 'Edit Pastry' => 5.0], $this->todayNeed());

        foreach ([self::CAKE => 8, self::PASTRY => 5] as $coi => $need) {
            $this->assertEquals($need, $this->actingAs($this->factoryUser)->getJson("/fetch-item-info/$coi")->assertOk()->json('quantity'));
        }
    }
}
