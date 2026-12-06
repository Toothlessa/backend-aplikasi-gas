<?php

namespace Tests\Feature;

use App\Enums\StockMovementType;
use App\Models\CategoryItem;
use App\Models\Customer;
use App\Models\MasterItem;
use App\Models\PaymentMethod;
use App\Models\Pengiriman;
use App\Models\StockItem;
use App\Models\TitipTabung;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PengirimanTest extends TestCase
{
    private Customer $customer;
    private MasterItem $item;
    private PaymentMethod $cashMethod;
    private User $operator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->customer = Customer::create([
            'customer_name' => 'Warung Bu Siti',
            'customer_type' => 'UMKM',
            'nik' => '327100000001',
            'email' => 'siti@example.com',
            'address' => 'Jl. Bogor Barat',
            'phone' => '081234567890',
            'active_flag' => 'Y',
        ]);

        $category = CategoryItem::create([
            'name' => 'Gas LPG',
            'prefix' => 'GL',
            'active_flag' => 'Y',
        ]);

        $this->item = MasterItem::create([
            'item_name' => 'GAS LPG 3KG ISI',
            'item_code' => 'LPG3',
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
            'username' => 'kasir1',
            'password' => Hash::make('rahasia'),
            'token' => 'token-operator',
            'email' => 'kasir1@tes.com',
            'role' => 'operator',
            'expiresIn' => 1,
            'token_expires_at' => now()->addDay(),
        ]);
    }

    public function test_create_transaction_kirim_creates_pengiriman_and_deducts_stock_once(): void
    {
        $response = $this->withHeaders(['Authorization' => 'tes'])
            ->postJson('/api/transactions', [
                'customer_id' => $this->customer->id,
                'item_id' => $this->item->id,
                'quantity' => 10,
                'amount' => 20000,
                'payment_method' => 'PARTIAL',
                'payment_method_id' => $this->cashMethod->id,
                'paid_amount' => 100000,
                'fulfillment_type' => 'KIRIM',
                'description' => 'Antar sore',
            ]);

        $response->assertStatus(201);
        $trxId = $response->json('data.id');

        $this->assertDatabaseHas('transactions', [
            'id' => $trxId,
            'fulfillment_type' => 'KIRIM',
        ]);

        $this->assertDatabaseHas('pengiriman', [
            'transaction_id' => $trxId,
            'customer_id' => $this->customer->id,
            'item_id' => $this->item->id,
            'jumlah' => 10,
            'jumlah_terkirim' => 0,
            'status' => 'pending',
        ]);

        // Stok berkurang 10 (50 -> 40)
        $this->assertEquals(40, (int) StockItem::where('item_id', $this->item->id)->sum('stock'));

        // Piutang tercatat PARTIAL (sisa 100.000)
        $this->assertDatabaseHas('receivables', [
            'source_id' => $trxId,
            'status' => 'PARTIAL',
            'remaining_amount' => 100000,
        ]);
    }

    public function test_create_transaction_titip_creates_titip_tabung_linked_to_transaction(): void
    {
        $response = $this->withHeaders(['Authorization' => 'tes'])
            ->postJson('/api/transactions', [
                'customer_id' => $this->customer->id,
                'item_id' => $this->item->id,
                'quantity' => 5,
                'amount' => 19000,
                'payment_method' => 'CASH',
                'payment_method_id' => $this->cashMethod->id,
                'paid_amount' => 95000,
                'fulfillment_type' => 'TITIP',
            ]);

        $response->assertStatus(201);
        $trxId = $response->json('data.id');

        $this->assertDatabaseHas('titip_tabung', [
            'transaction_id' => $trxId,
            'customer_id' => $this->customer->id,
            'item_id' => $this->item->id,
            'jumlah' => 5,
            'jumlah_diambil' => 0,
        ]);
    }

    public function test_partial_pemenuhan_updates_status_without_touching_stock(): void
    {
        $trxResponse = $this->withHeaders(['Authorization' => 'tes'])
            ->postJson('/api/transactions', [
                'customer_id' => $this->customer->id,
                'item_id' => $this->item->id,
                'quantity' => 10,
                'amount' => 20000,
                'payment_method' => 'CASH',
                'paid_amount' => 200000,
                'fulfillment_type' => 'KIRIM',
            ]);

        $pengiriman = Pengiriman::where('transaction_id', $trxResponse->json('data.id'))->firstOrFail();

        // Kirim tahap 1: 4 tabung (operator boleh mencatat pemenuhan)
        $this->withHeaders(['Authorization' => 'token-operator'])
            ->postJson("/api/pengiriman/{$pengiriman->id}/pemenuhan", [
                'jumlah' => 4,
                'tanggal_pemenuhan' => now()->format('Y-m-d'),
                'catatan' => 'Kloter pagi',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.jumlah_terkirim', 4)
            ->assertJsonPath('data.status', 'sebagian');

        // Kirim tahap 2: 6 tabung -> selesai
        $this->withHeaders(['Authorization' => 'token-operator'])
            ->postJson("/api/pengiriman/{$pengiriman->id}/pemenuhan", [
                'jumlah' => 6,
                'tanggal_pemenuhan' => now()->format('Y-m-d'),
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.jumlah_terkirim', 10)
            ->assertJsonPath('data.status', 'selesai');

        // Stok tetap 40 (tidak berkurang dua kali)
        $this->assertEquals(40, (int) StockItem::where('item_id', $this->item->id)->sum('stock'));
    }

    public function test_void_pemenuhan_and_batalkan_require_admin_role(): void
    {
        $createRes = $this->withHeaders(['Authorization' => 'tes'])
            ->postJson('/api/pengiriman', [
                'customer_id' => $this->customer->id,
                'item_id' => $this->item->id,
                'jumlah' => 8,
                'tanggal_kirim' => now()->format('Y-m-d'),
            ])
            ->assertStatus(201);

        $pengirimanId = $createRes->json('data.id');

        $pemenuhanRes = $this->withHeaders(['Authorization' => 'tes'])
            ->postJson("/api/pengiriman/{$pengirimanId}/pemenuhan", [
                'jumlah' => 3,
                'tanggal_pemenuhan' => now()->format('Y-m-d'),
            ])
            ->assertStatus(201);

        $pemenuhanId = $pemenuhanRes->json('data.pemenuhan.0.id');

        // Operator ditolak void (403)
        $this->withHeaders(['Authorization' => 'token-operator'])
            ->postJson("/api/pengiriman/{$pengirimanId}/pemenuhan/{$pemenuhanId}/void", [
                'alasan' => 'Salah input',
            ])
            ->assertStatus(403);

        // Admin berhasil void -> jumlah_terkirim kembali 0
        $this->withHeaders(['Authorization' => 'tes'])
            ->postJson("/api/pengiriman/{$pengirimanId}/pemenuhan/{$pemenuhanId}/void", [
                'alasan' => 'Salah input jumlah',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.jumlah_terkirim', 0)
            ->assertJsonPath('data.status', 'pending');

        // Setelah jumlah_terkirim = 0, admin bisa batalkan pengiriman
        $this->withHeaders(['Authorization' => 'tes'])
            ->postJson("/api/pengiriman/{$pengirimanId}/batalkan")
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'dibatalkan');
    }

    public function test_dashboard_pending_titip_kirim_merges_both_types(): void
    {
        $user = User::where('username', 'hanna')->firstOrFail();

        TitipTabung::create([
            'customer_id' => $this->customer->id,
            'item_id' => $this->item->id,
            'tanggal_titip' => now()->format('Y-m-d'),
            'jumlah' => 6,
            'jumlah_diambil' => 2,
            'status' => 'sebagian',
            'biaya' => 0,
            'user_id' => $user->id,
        ]);

        Pengiriman::create([
            'customer_id' => $this->customer->id,
            'item_id' => $this->item->id,
            'tanggal_kirim' => now()->format('Y-m-d'),
            'jumlah' => 10,
            'jumlah_terkirim' => 3,
            'status' => 'sebagian',
            'user_id' => $user->id,
        ]);

        $response = $this->withHeaders(['Authorization' => 'tes'])
            ->getJson('/api/dashboard/pending-titip-kirim')
            ->assertStatus(200)
            ->assertJsonPath('summary.titip_active', 1)
            ->assertJsonPath('summary.titip_remaining', 4)
            ->assertJsonPath('summary.pengiriman_active', 1)
            ->assertJsonPath('summary.pengiriman_remaining', 7)
            ->assertJsonPath('summary.total_active', 2)
            ->assertJsonPath('summary.total_remaining', 11);

        $types = collect($response->json('data'))->pluck('type')->all();
        $this->assertContains('TITIP', $types);
        $this->assertContains('KIRIM', $types);
    }

    private function createKirimTransaction(int $quantity = 5, int $amount = 20000, int $paidAmount = 0): array
    {
        $response = $this->withHeaders(['Authorization' => 'tes'])
            ->postJson('/api/transactions', [
                'customer_id' => $this->customer->id,
                'item_id' => $this->item->id,
                'quantity' => $quantity,
                'amount' => $amount,
                'payment_method' => 'PARTIAL',
                'payment_method_id' => $this->cashMethod->id,
                'paid_amount' => $paidAmount,
                'fulfillment_type' => 'KIRIM',
            ])
            ->assertStatus(201);

        $trxId = $response->json('data.id');
        $pengiriman = Pengiriman::where('transaction_id', $trxId)->firstOrFail();

        return [$trxId, $pengiriman];
    }

    public function test_pemenuhan_dengan_pelunasan_penuh_melunasi_piutang_dan_menyelesaikan_pengiriman(): void
    {
        [$trxId, $pengiriman] = $this->createKirimTransaction(5, 20000, 0);

        $this->withHeaders(['Authorization' => 'token-operator'])
            ->postJson("/api/pengiriman/{$pengiriman->id}/pemenuhan", [
                'jumlah' => 5,
                'tanggal_pemenuhan' => now()->format('Y-m-d'),
                'payment' => [
                    'amount' => 100000,
                    'payment_method_id' => $this->cashMethod->id,
                ],
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.jumlah_terkirim', 5)
            ->assertJsonPath('data.status', 'selesai')
            ->assertJsonPath('data.receivable.status', 'PAID')
            ->assertJsonPath('data.receivable.paid_amount', 100000)
            ->assertJsonPath('data.receivable.remaining_amount', 0);

        $this->assertDatabaseHas('receivables', [
            'source_id' => $trxId,
            'status' => 'PAID',
            'paid_amount' => 100000,
            'remaining_amount' => 0,
        ]);

        $this->assertDatabaseHas('receivable_payments', [
            'amount' => 100000,
            'payment_method' => 'CASH',
        ]);
    }

    public function test_pembayaran_melebihi_sisa_piutang_pada_pemenuhan_gagal_422_dan_rollback(): void
    {
        [$trxId, $pengiriman] = $this->createKirimTransaction(5, 20000, 0);

        $this->withHeaders(['Authorization' => 'token-operator'])
            ->postJson("/api/pengiriman/{$pengiriman->id}/pemenuhan", [
                'jumlah' => 5,
                'tanggal_pemenuhan' => now()->format('Y-m-d'),
                'payment' => [
                    'amount' => 100001,
                    'payment_method' => 'CASH',
                ],
            ])
            ->assertStatus(422)
            ->assertJsonStructure(['message', 'errors' => ['payment.amount']]);

        $pengiriman->refresh();

        $this->assertSame(0, (int) $pengiriman->jumlah_terkirim);
        $this->assertSame('pending', $pengiriman->status->value);
        $this->assertDatabaseMissing('pengiriman_pemenuhan', [
            'pengiriman_id' => $pengiriman->id,
        ]);
        $this->assertDatabaseHas('receivables', [
            'source_id' => $trxId,
            'status' => 'UNPAID',
            'remaining_amount' => 100000,
        ]);
    }

    public function test_dashboard_pending_menampilkan_receivable_dan_outstanding_menampilkan_fulfillment(): void
    {
        [$trxId, $pengiriman] = $this->createKirimTransaction(3, 20000, 0);

        $pending = $this->withHeaders(['Authorization' => 'tes'])
            ->getJson('/api/dashboard/pending-titip-kirim')
            ->assertStatus(200);

        $kirim = collect($pending->json('data'))->firstWhere('type', 'KIRIM');

        $this->assertNotNull($kirim);
        $this->assertSame('UNPAID', $kirim['receivable']['status']);
        $this->assertSame(60000, $kirim['receivable']['remaining_amount']);

        $outstanding = $this->withHeaders(['Authorization' => 'tes'])
            ->getJson('/api/dashboard/outstanding-payments')
            ->assertStatus(200);

        $item = collect($outstanding->json('data'))->firstWhere('source_id', $trxId);

        $this->assertNotNull($item);
        $this->assertSame('KIRIM', $item['fulfillment']['type']);
        $this->assertSame($pengiriman->id, $item['fulfillment']['id']);
        $this->assertSame('pending', $item['fulfillment']['status']);
        $this->assertSame(3, $item['fulfillment']['jumlah']);
        $this->assertSame(3, $item['fulfillment']['sisa']);
    }
}