<?php

namespace Tests\Feature;

use App\Http\Middleware\PreventDuplicateSubmission;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Delivery cash transfer / receive must move exactly the cash the delivery outlet took, once.
 *
 * Needs a MySQL schema-only database (project migrations do not run on sqlite):
 *   DB_CONNECTION=mysql DB_DATABASE=caketown_test php artisan test --filter=DeliveryCashTransferTest
 * Everything runs inside a transaction that is rolled back.
 */
class DeliveryCashTransferTest extends TestCase
{
    use DatabaseTransactions;

    private const SELLER = 9701;      // outlet that sold the invoice
    private const DELIVERY = 9702;    // outlet that delivered and took the cash
    private const OTHER = 9703;
    private const SELLER_CASH = 9711;
    private const DELIVERY_CASH = 9712;
    private const DELIVERY_BKASH = 9713;
    private const HO_BANK = 9714;

    private User $deliveryUser;
    private User $sellerUser;
    private User $admin;
    private int $saleSeq = 97000;

    protected function setUp(): void
    {
        parent::setUp();

        if (config('database.default') !== 'mysql' || !str_ends_with((string) config('database.connections.mysql.database'), '_test')) {
            $this->markTestSkipped('Run against a MySQL *_test database (see class docblock).');
        }

        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        $now = now();

        DB::table('outlets')->insert([
            ['id' => self::SELLER, 'name' => 'Seller', 'address' => 'x', 'status' => 'active'],
            ['id' => self::DELIVERY, 'name' => 'Delivery', 'address' => 'x', 'status' => 'active'],
            ['id' => self::OTHER, 'name' => 'Other', 'address' => 'x', 'status' => 'active'],
        ]);
        $coa = fn ($id, $name) => ['id' => $id, 'name' => $name, 'type' => 'ledger', 'account_type' => 'debit',
            'root_account_type' => 'as', 'is_bank_cash' => 'yes', 'status' => 'active'];
        DB::table('chart_of_accounts')->insert([
            $coa(self::SELLER_CASH, 'Seller Cash'), $coa(self::DELIVERY_CASH, 'Delivery Cash'),
            $coa(self::DELIVERY_BKASH, 'Delivery bKash'), $coa(self::HO_BANK, 'HO Bank'),
        ]);
        DB::table('outlet_accounts')->insert([
            ['outlet_id' => self::SELLER, 'coa_id' => self::SELLER_CASH],
            ['outlet_id' => self::DELIVERY, 'coa_id' => self::DELIVERY_CASH],
            ['outlet_id' => self::DELIVERY, 'coa_id' => self::DELIVERY_BKASH],
        ]);

        $mkUser = function (int $id, ?int $outlet, bool $super = false) use ($now) {
            DB::table('employees')->insert(['id' => $id, 'name' => "E$id", 'email' => "e$id@test.local", 'phone' => '0',
                'outlet_id' => $outlet, 'user_of' => 'outlet', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
            DB::table('users')->insert(['id' => $id, 'name' => "U$id", 'email' => "u$id@test.local", 'password' => bcrypt('x'),
                'employee_id' => $id, 'is_super' => $super ? 1 : 0, 'created_at' => $now, 'updated_at' => $now]);
            return User::findOrFail($id);
        };
        $this->deliveryUser = $mkUser(97901, self::DELIVERY);
        $this->sellerUser = $mkUser(97902, self::SELLER);
        $this->admin = $mkUser(97903, null, true);

        $this->withoutMiddleware(PreventDuplicateSubmission::class);
    }

    /**
     * An others-outlet invoice plus the POS payment entries posted when it was delivered.
     *
     * @param array<int, float> $deliveryPostings coa_id => amount posted at delivery
     */
    private function invoice(float $dpReceive, array $deliveryPostings, string $status = 'paid', ?int $deliveryPoint = null): int
    {
        $id = $this->saleSeq++;
        $invoice = 'DCT-' . $id;
        $deliveryPoint = $deliveryPoint ?? self::DELIVERY;

        DB::table('sales')->insert(['id' => $id, 'invoice_number' => $invoice, 'subtotal' => 1000, 'grand_total' => 1000,
            'receive_amount' => 1000 - $dpReceive, 'date' => now()->toDateString(), 'status' => 'final', 'outlet_id' => self::SELLER]);
        DB::table('others_outlet_sales')->insert(['id' => $id, 'invoice_number' => $invoice, 'subtotal' => 1000, 'grand_total' => 1000,
            'receive_amount' => 1000 - $dpReceive, 'delivery_point_receive_amount' => $dpReceive, 'payment_status' => $status,
            'status' => 'delivered', 'outlet_id' => self::SELLER, 'delivery_point_id' => $deliveryPoint, 'date' => now()->toDateString()]);
        foreach ($deliveryPostings as $coaId => $amount) {
            DB::table('account_transactions')->insert(['date' => now()->toDateString(), 'transaction_type' => 1, 'type' => 'debit',
                'amount' => $amount, 'transaction_id' => 0, 'chart_of_account_id' => $coaId, 'doc_id' => $id, 'doc_type' => 'POS']);
        }
        return $id;
    }

    private function transfer(User $user, int $saleId, array $override = [])
    {
        return $this->actingAs($user)->post(route('delivery-cash-transfers.store'), array_merge([
            'sale_id' => $saleId,
            'date' => now()->toDateString(),
            'amount' => 999999,                          // ignored by the server
            'credit_account_id' => self::SELLER_CASH,    // ignored by the server
            'debit_account_id' => self::HO_BANK,
        ], $override));
    }

    private function transfersFor(int $saleId)
    {
        return DB::table('delivery_cash_transfers')->where('other_outlet_sale_id', $saleId)->orderBy('amount', 'desc')->get();
    }

    public function test_amount_and_from_account_come_from_posted_payments(): void
    {
        // Customer paid 500 with 1000 note: dp receive says 1000, cash actually kept is 500.
        $sale = $this->invoice(1000, [self::DELIVERY_CASH => 500]);

        $this->transfer($this->deliveryUser, $sale)->assertRedirect(route('delivery-cash-transfers.index'));

        $rows = $this->transfersFor($sale);
        $this->assertCount(1, $rows);
        $this->assertEquals(500.0, (float) $rows[0]->amount);
        $this->assertSame(self::DELIVERY_CASH, (int) $rows[0]->credit_account_id);
        $this->assertSame((string) self::DELIVERY, (string) $rows[0]->from_outlet);
        $this->assertSame((string) self::SELLER, (string) $rows[0]->to_outlet);
        $this->assertSame(97901, (int) $rows[0]->created_by);
    }

    public function test_split_payment_creates_one_transfer_per_account(): void
    {
        $sale = $this->invoice(800, [self::DELIVERY_CASH => 500, self::DELIVERY_BKASH => 300]);

        $this->transfer($this->deliveryUser, $sale);

        $rows = $this->transfersFor($sale);
        $this->assertCount(2, $rows);
        $this->assertSame(self::DELIVERY_CASH, (int) $rows[0]->credit_account_id);
        $this->assertEquals(500.0, (float) $rows[0]->amount);
        $this->assertSame(self::DELIVERY_BKASH, (int) $rows[1]->credit_account_id);
        $this->assertEquals(300.0, (float) $rows[1]->amount);
    }

    public function test_same_invoice_cannot_be_transferred_twice(): void
    {
        $sale = $this->invoice(500, [self::DELIVERY_CASH => 500]);

        $this->transfer($this->deliveryUser, $sale);
        $this->transfer($this->admin, $sale, ['narration' => 'second try']);

        $this->assertCount(1, $this->transfersFor($sale));
    }

    public function test_same_outlet_unpaid_and_foreign_invoices_are_rejected(): void
    {
        $sameOutlet = $this->invoice(500, [self::SELLER_CASH => 500], 'paid', self::SELLER);
        $unpaid = $this->invoice(500, [self::DELIVERY_CASH => 500], 'due');
        $notMine = $this->invoice(500, [self::DELIVERY_CASH => 500]);
        $noCash = $this->invoice(0, []);

        $this->transfer($this->admin, $sameOutlet);
        $this->transfer($this->deliveryUser, $unpaid);
        $this->transfer($this->sellerUser, $notMine);   // seller outlet did not deliver it
        $this->transfer($this->deliveryUser, $noCash);

        foreach ([$sameOutlet, $unpaid, $notMine, $noCash] as $sale) {
            $this->assertCount(0, $this->transfersFor($sale));
        }
    }

    public function test_transfer_to_the_delivery_outlets_own_account_is_rejected(): void
    {
        $sale = $this->invoice(500, [self::DELIVERY_CASH => 500]);

        $this->transfer($this->deliveryUser, $sale, ['debit_account_id' => self::DELIVERY_BKASH]);

        $this->assertCount(0, $this->transfersFor($sale));
    }

    public function test_admin_search_hides_same_outlet_and_transferred_invoices(): void
    {
        $open = $this->invoice(500, [self::DELIVERY_CASH => 500]);
        $sameOutlet = $this->invoice(500, [self::SELLER_CASH => 500], 'paid', self::SELLER);
        $done = $this->invoice(500, [self::DELIVERY_CASH => 500]);
        $this->transfer($this->deliveryUser, $done);

        $ids = collect($this->actingAs($this->admin)->getJson(route('delivery-cash-transfers.invoices', ['q' => 'DCT-']))
            ->assertOk()->json('results'))->pluck('id')->all();

        $this->assertContains($open, $ids);
        $this->assertNotContains($sameOutlet, $ids);
        $this->assertNotContains($done, $ids);
    }

    public function test_receive_posts_once_and_only_for_the_receiving_outlet(): void
    {
        $sale = $this->invoice(500, [self::DELIVERY_CASH => 500]);
        $this->transfer($this->deliveryUser, $sale);
        $transferId = (int) $this->transfersFor($sale)[0]->id;
        $url = route('delivery-cash-receives.update', encrypt($transferId));

        $this->actingAs($this->deliveryUser)->put($url);   // wrong outlet
        $this->assertSame(0, DB::table('account_transactions')->where(['doc_type' => 'DCT', 'doc_id' => $transferId])->count());

        $this->actingAs($this->sellerUser)->put($url);
        $this->actingAs($this->sellerUser)->put($url);     // double click

        $this->assertSame(2, DB::table('account_transactions')->where(['doc_type' => 'DCT', 'doc_id' => $transferId])->count());
        $this->assertSame('received', DB::table('delivery_cash_transfers')->where('id', $transferId)->value('status'));
    }

    public function test_received_transfer_cannot_be_deleted(): void
    {
        $sale = $this->invoice(500, [self::DELIVERY_CASH => 500]);
        $this->transfer($this->deliveryUser, $sale);
        $transferId = (int) $this->transfersFor($sale)[0]->id;
        $this->actingAs($this->sellerUser)->put(route('delivery-cash-receives.update', encrypt($transferId)));

        $this->actingAs($this->admin)->delete(route('delivery-cash-transfers.destroy', encrypt($transferId)));

        $this->assertSame(1, DB::table('delivery_cash_transfers')->where('id', $transferId)->count());
    }
}
