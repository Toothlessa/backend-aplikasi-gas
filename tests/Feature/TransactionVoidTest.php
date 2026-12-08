<?php

namespace Tests\Feature;

use App\Enums\StockMovementType;
use App\Models\CategoryItem;
use App\Models\Customer;
use App\Models\MasterItem;
use App\Models\PaymentMethod;
use App\Models\Pengiriman;
use App\Models\Receivable;
use App\Models\ReceivablePayment;
use App\Models\StockItem;
use App\Models\TitipTabung;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class TransactionVoidTest extends TestCase
{
    private Customer $customer;

    private MasterItem $item;

    private PaymentMethod $cashMethod;

    private User $operator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->customer = Customer::create([
            'customer_name' => 'Warung Void',
            'customer_type' => 'UMKM',
            'nik' => '327100000099',
            'email' => 'void@example.com',
            'address' => 'Jl. Void',
            'phone' => '081200000099',
            'active_flag' => 'Y',
        ]);

        $category = CategoryItem::create([
            'name' => 'Gas Void',
            'prefix' => 'GV',
            'active_flag' => 'Y',
        ]);

        $this->item = MasterItem::create([
            'item_name' => 'GAS VOID 3KG',
            'item_code' => 'GVOID3',
            'item_type' => 'ITEM',
            'gas_role' => 'FILLED',
            'category_id' => $category->id,
            'cost_of_goods_sold' => 16000,
            'selling_price' => 20000,
            'active_flag' => 'Y',
        ]);

        StockItem::create([
            'item_id' => $this->item->id,
            'stock' => 50,
            'cogs' => 16000,
            'selling_price' => 20000,
            'prev_stock_id' => 0,
            'movement_type' => StockMovementType::PURCHASE->value,
        ]);

        $this->cashMethod = PaymentMethod::where('code', 'CASH')->firstOrFail();

        $this->operator = User::create([
            'username' => 'void-operator',
            'password' => Hash::make('rahasia'),
            'token' => 'token-void-operator',
            'email' => 'void-operator@tes.com',
            'role' => 'operator',
            'expiresIn' => 1,
            'token_expires_at' => now()->addDay(),
        ]);
    }

    private function authHeader(): array
    {
        return ['Authorization' => 'tes'];
    }

    public function test_void_kirim_partial_membatalkan_turunan_tanpa_mengubah_stok(): void
    {
        $create = $this->withHeaders($this->authHeader())
            ->postJson('/api/transactions', [
                'customer_id' => $this->customer->id,
                'item_id' => $this->item->id,
                'quantity' => 10,
                'amount' => 20000,
                'payment_method' => 'PARTIAL',
                'payment_method_id' => $this->cashMethod->id,
                'paid_amount' => 50000,
                'fulfillment_type' => 'KIRIM',
            ])
            ->assertStatus(201);

        $trxId = $create->json('data.id');
        $pengiriman = Pengiriman::where('transaction_id', $trxId)->firstOrFail();
        $paymentCount = ReceivablePayment::count();
        $stockBefore = (int) StockItem::where('item_id', $this->item->id)->sum('stock');

        $this->withHeaders($this->authHeader())
            ->postJson("/api/pengiriman/{$pengiriman->id}/pemenuhan", [
                'jumlah' => 4,
                'tanggal_pemenuhan' => now()->format('Y-m-d'),
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.status', 'sebagian');

        $this->withHeaders($this->authHeader())
            ->postJson("/api/transactions/{$trxId}/void", ['reason' => 'Salah input'])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'VOID')
            ->assertJsonPath('data.fulfillment.status', 'VOID')
            ->assertJsonPath('data.fulfillment.sisa', 0);

        $this->assertDatabaseHas('transactions', [
            'id' => $trxId,
            'status' => 'VOID',
            'voided_by' => User::where('token', 'tes')->value('id'),
        ]);
        $this->assertNotNull(Transaction::find($trxId)->voided_at);

        // jumlah dan histori pemenuhan dipertahankan, sisa menjadi 0
        $this->assertDatabaseHas('pengiriman', [
            'id' => $pengiriman->id,
            'status' => 'VOID',
            'jumlah' => 10,
            'jumlah_terkirim' => 4,
        ]);
        $this->assertSame(0, Pengiriman::find($pengiriman->id)->sisa);

        // piutang VOID, sisa 0, pembayaran lama tetap ada
        $this->assertDatabaseHas('receivables', [
            'source_id' => $trxId,
            'status' => 'VOID',
            'paid_amount' => 50000,
            'remaining_amount' => 0,
        ]);
        $this->assertSame($paymentCount, ReceivablePayment::count());

        // stok tidak berubah otomatis
        $this->assertSame($stockBefore, (int) StockItem::where('item_id', $this->item->id)->sum('stock'));

        // tidak muncul lagi di pending maupun outstanding
        $this->withHeaders($this->authHeader())
            ->getJson('/api/dashboard/pending-titip-kirim')
            ->assertStatus(200)
            ->assertJsonPath('summary.pengiriman_active', 0)
            ->assertJsonPath('summary.pengiriman_remaining', 0)
            ->assertJsonCount(0, 'data');

        $this->withHeaders($this->authHeader())
            ->getJson('/api/dashboard/outstanding-payments')
            ->assertStatus(200)
            ->assertJsonPath('summary.total_outstanding', 0)
            ->assertJsonCount(0, 'data');

        // void ganda ditolak
        $this->withHeaders($this->authHeader())
            ->postJson("/api/transactions/{$trxId}/void")
            ->assertStatus(422);
    }

    public function test_void_titip_partial_dan_update_void_ditolak(): void
    {
        $create = $this->withHeaders($this->authHeader())
            ->postJson('/api/transactions', [
                'customer_id' => $this->customer->id,
                'item_id' => $this->item->id,
                'quantity' => 5,
                'amount' => 19000,
                'payment_method' => 'PARTIAL',
                'payment_method_id' => $this->cashMethod->id,
                'paid_amount' => 10000,
                'fulfillment_type' => 'TITIP',
            ])
            ->assertStatus(201);

        $trxId = $create->json('data.id');
        $titip = TitipTabung::where('transaction_id', $trxId)->firstOrFail();

        $this->withHeaders($this->authHeader())
            ->postJson("/api/titip-tabung/{$titip->id}/pengambilan", [
                'jumlah' => 2,
                'tanggal_ambil' => now()->format('Y-m-d'),
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.status', 'sebagian');

        $this->withHeaders($this->authHeader())
            ->postJson("/api/transactions/{$trxId}/void")
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'VOID')
            ->assertJsonPath('data.fulfillment.status', 'VOID')
            ->assertJsonPath('data.fulfillment.sisa', 0);

        $this->assertDatabaseHas('titip_tabung', [
            'id' => $titip->id,
            'status' => 'VOID',
            'jumlah' => 5,
            'jumlah_diambil' => 2,
        ]);
        $this->assertSame(0, TitipTabung::find($titip->id)->sisa);
        $this->assertDatabaseHas('receivables', [
            'source_id' => $trxId,
            'status' => 'VOID',
            'remaining_amount' => 0,
        ]);

        $this->withHeaders($this->authHeader())
            ->patchJson("/api/transactions/{$trxId}", [
                'customer_id' => $this->customer->id,
                'item_id' => $this->item->id,
                'quantity' => 6,
                'amount' => 19000,
                'payment_method' => 'CASH',
                'paid_amount' => 114000,
            ])
            ->assertStatus(422);
    }

    public function test_void_transaksi_hanya_boleh_admin(): void
    {
        $create = $this->withHeaders($this->authHeader())
            ->postJson('/api/transactions', [
                'customer_id' => $this->customer->id,
                'item_id' => $this->item->id,
                'quantity' => 1,
                'amount' => 19000,
                'payment_method' => 'CASH',
                'paid_amount' => 19000,
            ])
            ->assertStatus(201);

        $trxId = $create->json('data.id');

        $this->withHeaders(['Authorization' => 'token-void-operator'])
            ->postJson("/api/transactions/{$trxId}/void")
            ->assertStatus(403);

        $this->assertSame('ACTIVE', Transaction::find($trxId)->status);
    }

    public function test_void_dari_receivable_membatalkan_transaksi_induk_dan_pengiriman(): void
    {
        $create = $this->withHeaders($this->authHeader())
            ->postJson('/api/transactions', [
                'customer_id' => $this->customer->id,
                'item_id' => $this->item->id,
                'quantity' => 8,
                'amount' => 20000,
                'payment_method' => 'PARTIAL',
                'payment_method_id' => $this->cashMethod->id,
                'paid_amount' => 40000,
                'fulfillment_type' => 'KIRIM',
            ])
            ->assertStatus(201);

        $trxId = $create->json('data.id');
        $receivable = Receivable::where('source_id', $trxId)->firstOrFail();
        $pengiriman = Pengiriman::where('transaction_id', $trxId)->firstOrFail();

        $this->withHeaders(['Authorization' => 'token-void-operator'])
            ->postJson("/api/receivables/{$receivable->id}/void")
            ->assertStatus(403);

        $this->withHeaders($this->authHeader())
            ->postJson("/api/receivables/{$receivable->id}/void", ['reason' => 'Piutang salah input'])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'VOID')
            ->assertJsonPath('data.remaining_amount', 0);

        $this->assertDatabaseHas('transactions', [
            'id' => $trxId,
            'status' => 'VOID',
            'voided_by' => User::where('token', 'tes')->value('id'),
        ]);
        $this->assertNotNull(Transaction::find($trxId)->voided_at);

        $this->assertDatabaseHas('pengiriman', [
            'id' => $pengiriman->id,
            'status' => 'VOID',
            'jumlah' => 8,
            'jumlah_terkirim' => 0,
        ]);

        $this->assertDatabaseHas('receivables', [
            'id' => $receivable->id,
            'status' => 'VOID',
            'paid_amount' => 40000,
            'remaining_amount' => 0,
        ]);

        $this->withHeaders($this->authHeader())
            ->getJson('/api/dashboard/outstanding-payments')
            ->assertStatus(200)
            ->assertJsonCount(0, 'data');

        $this->withHeaders($this->authHeader())
            ->getJson('/api/dashboard/pending-titip-kirim')
            ->assertStatus(200)
            ->assertJsonCount(0, 'data');
    }
}
