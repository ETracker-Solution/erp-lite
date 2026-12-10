<?php

namespace Tests\Feature;

use App\Services\SalesCollectionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Dashboard sales / collection / due rules.
 *
 * Needs a MySQL schema-only database (project migrations do not run on sqlite):
 *   DB_CONNECTION=mysql DB_DATABASE=caketown_test php artisan test --filter=DashboardCollectionTest
 * Everything runs inside a transaction that is rolled back.
 */
class DashboardCollectionTest extends TestCase
{
    use DatabaseTransactions;

    private const TODAY = '2031-01-15';
    private const YESTERDAY = '2031-01-14';
    private const OUTLET_A = 9801;
    private const OUTLET_B = 9802;

    private int $nextSaleId = 98000;

    protected function setUp(): void
    {
        parent::setUp();

        if (config('database.default') !== 'mysql' || !str_ends_with((string) config('database.connections.mysql.database'), '_test')) {
            $this->markTestSkipped('Run against a MySQL *_test database (see class docblock).');
        }

        Carbon::setTestNow(self::TODAY . ' 15:00:00');
        DB::statement('SET FOREIGN_KEY_CHECKS=0');

        DB::table('outlets')->insert([
            ['id' => self::OUTLET_A, 'name' => 'Outlet A', 'address' => 'x', 'status' => 'active'],
            ['id' => self::OUTLET_B, 'name' => 'Outlet B', 'address' => 'x', 'status' => 'active'],
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @param array<int, array{0:string,1:float,2?:string}> $payments [method, amount, created_at] */
    private function sale(int $outlet, string $date, float $total, string $status, array $payments, ?int $deliveryPoint = null): int
    {
        $id = $this->nextSaleId++;
        $invoice = 'TST-' . $id;
        DB::table('sales')->insert([
            'id' => $id, 'invoice_number' => $invoice, 'subtotal' => $total, 'discount' => 0, 'grand_total' => $total,
            'receive_amount' => array_sum(array_column($payments, 1)), 'change_amount' => 0,
            'date' => $date, 'status' => $status, 'payment_status' => 'paid', 'outlet_id' => $outlet,
            'created_at' => $date . ' 10:00:00', 'updated_at' => $date . ' 10:00:00',
        ]);
        foreach ($payments as $p) {
            DB::table('payments')->insert([
                'sale_id' => $id, 'payment_method' => $p[0], 'amount' => $p[1],
                'created_at' => $p[2] ?? $date . ' 10:00:00', 'updated_at' => $p[2] ?? $date . ' 10:00:00',
            ]);
        }
        if ($deliveryPoint) {
            DB::table('others_outlet_sales')->insert([
                'invoice_number' => $invoice, 'subtotal' => $total, 'grand_total' => $total,
                'outlet_id' => $outlet, 'delivery_point_id' => $deliveryPoint, 'status' => 'delivered',
                'date' => $date, 'created_at' => $date . ' 10:00:00', 'updated_at' => $date . ' 10:00:00',
            ]);
        }
        return $id;
    }

    private function seedDay(): void
    {
        // Outlet A, today
        $this->sale(self::OUTLET_A, self::TODAY, 1000, 'final', [['cash', 1000]]);                    // fully paid
        $this->sale(self::OUTLET_A, self::TODAY, 800, 'final', [['bkash', 300]]);                     // 500 due
        $this->sale(self::OUTLET_A, self::TODAY, 600, 'final', [['cash', 100], ['due', 500]]);        // 'due' method is not money
        $this->sale(self::OUTLET_A, self::TODAY, 999, 'cancelled', [['cash', 999]]);                  // ignored everywhere
        // Outlet B, today
        $this->sale(self::OUTLET_B, self::TODAY, 400, 'final', [['cash', 400]]);
        // Yesterday's pre-order sold at A, balance collected today at delivery point B
        $this->sale(self::OUTLET_A, self::YESTERDAY, 1500, 'final', [
            ['cash', 500, self::YESTERDAY . ' 12:00:00'],
            ['cash', 1000, self::TODAY . ' 11:00:00'],
        ], self::OUTLET_B);
        // Yesterday's own-outlet invoice, balance paid today at A
        $this->sale(self::OUTLET_A, self::YESTERDAY, 300, 'final', [
            ['cash', 100, self::YESTERDAY . ' 12:00:00'],
            ['nagad', 200, self::TODAY . ' 09:00:00'],
        ]);
    }

    public function test_totals_follow_the_dashboard_rules(): void
    {
        $this->seedDay();
        $t = app(SalesCollectionService::class)->todayBreakdown(self::TODAY)['totals'];

        $this->assertEquals(2800.0, $t['sales']);             // 1000+800+600+400, cancelled excluded
        $this->assertSame(4, $t['invoices']);
        $this->assertEquals(1800.0, $t['today_collection']);  // 1000+300+100+400
        $this->assertEquals(1000.0, $t['due']);               // 500+500
        $this->assertSame(2, $t['due_invoices']);
        $this->assertEquals(1200.0, $t['previous_collection']); // 1000+200
        $this->assertEquals(3000.0, $t['total_collection']);
    }

    public function test_per_outlet_split_and_collecting_outlet(): void
    {
        $this->seedDay();
        $rows = app(SalesCollectionService::class)->todayBreakdown(self::TODAY)['byOutlet'];

        $a = $rows[self::OUTLET_A];
        $this->assertEquals(2400.0, $a['sales']);
        $this->assertEquals(1400.0, $a['today_collection']);
        $this->assertEquals(1000.0, $a['due']);
        $this->assertEquals($a['sales'], $a['today_collection'] + $a['due']);
        $this->assertEquals(200.0, $a['previous_collection']);   // only its own earlier invoice

        $b = $rows[self::OUTLET_B];
        $this->assertEquals(400.0, $b['sales']);
        $this->assertEquals(1000.0, $b['previous_collection']);  // collected as delivery point
        $this->assertEquals(1400.0, $b['total_collection']);
    }

    public function test_outlet_filter_matches_admin_row(): void
    {
        $this->seedDay();
        $svc = app(SalesCollectionService::class);
        $all = $svc->todayBreakdown(self::TODAY)['byOutlet'];

        foreach ([self::OUTLET_A, self::OUTLET_B] as $outlet) {
            $this->assertEquals($all[$outlet], $svc->todayBreakdown(self::TODAY, $outlet)['totals']);
        }
    }

    public function test_empty_day_is_all_zero(): void
    {
        $t = app(SalesCollectionService::class)->todayBreakdown(self::TODAY, self::OUTLET_A)['totals'];

        $this->assertEquals(0.0, $t['sales']);
        $this->assertEquals(0.0, $t['total_collection']);
        $this->assertEquals(0.0, $t['due']);
    }
}
