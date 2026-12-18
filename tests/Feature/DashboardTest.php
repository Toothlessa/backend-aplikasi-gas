<?php

namespace Tests\Feature;

use App\Enums\StatusTitipTabung;
use App\Models\Customer;
use App\Models\MasterItem;
use App\Models\TitipTabung;
use App\Models\User;
use Database\Seeders\CategoryItemSeeder;
use Database\Seeders\CustomerSeeder;
use Database\Seeders\MasterItemSeeder;
use Database\Seeders\StockItemSeeder;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    protected MasterItem $masterItem;

    protected Customer $customer;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([
            CategoryItemSeeder::class,
            MasterItemSeeder::class,
            StockItemSeeder::class,
            CustomerSeeder::class,
        ]);

        $this->masterItem = MasterItem::query()->firstOrFail();
        $this->customer = Customer::query()->firstOrFail();
        $this->user = User::where('token', 'tes')->firstOrFail();
    }

    private function authHeader(): array
    {
        return ['Authorization' => 'tes'];
    }

    private function createTransaction(string $paymentMethod, int $paidAmount): void
    {
        $this->postJson('/api/transactions', [
            'item_id' => $this->masterItem->id,
            'customer_id' => $this->customer->id,
            'quantity' => 1,
            'description' => 'Transaksi dashboard',
            'amount' => 19000,
            'payment_method' => $paymentMethod,
            'paid_amount' => $paidAmount,
        ], $this->authHeader())->assertStatus(201);
    }

    public function test_outstanding_payments_summary_and_filter(): void
    {
        $this->createTransaction('PARTIAL', 0);
        $this->createTransaction('PARTIAL', 5000);
        $this->createTransaction('CASH', 19000);

        $this->getJson('/api/dashboard/outstanding-payments', $this->authHeader())
            ->assertStatus(200)
            ->assertJsonPath('summary.count', 2)
            ->assertJsonPath('summary.count_unpaid', 1)
            ->assertJsonPath('summary.count_partial', 1)
            ->assertJsonPath('summary.total_outstanding', 33000)
            ->assertJsonPath('summary.total_amount', 38000)
            ->assertJsonPath('summary.total_paid', 5000)
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.source_type', 'transaction');

        $this->getJson('/api/dashboard/outstanding-payments?status=UNPAID', $this->authHeader())
            ->assertStatus(200)
            ->assertJsonPath('summary.count', 1)
            ->assertJsonPath('summary.count_unpaid', 1)
            ->assertJsonPath('data.0.status', 'UNPAID');
    }

    public function test_pending_titip_kirim_only_includes_active_with_remaining(): void
    {
        $base = [
            'customer_id' => $this->customer->id,
            'item_id' => $this->masterItem->id,
            'tanggal_titip' => now()->subDays(2)->toDateString(),
            'biaya' => 10000,
            'user_id' => $this->user->id,
        ];

        TitipTabung::create($base + [
            'jumlah' => 10,
            'jumlah_diambil' => 0,
            'status' => StatusTitipTabung::DITITIPKAN->value,
        ]);

        TitipTabung::create($base + [
            'jumlah' => 10,
            'jumlah_diambil' => 4,
            'status' => StatusTitipTabung::SEBAGIAN->value,
        ]);

        TitipTabung::create($base + [
            'jumlah' => 5,
            'jumlah_diambil' => 5,
            'status' => StatusTitipTabung::SELESAI->value,
        ]);

        TitipTabung::create($base + [
            'jumlah' => 5,
            'jumlah_diambil' => 0,
            'status' => StatusTitipTabung::DIBATALKAN->value,
        ]);

        $this->getJson('/api/dashboard/pending-titip-kirim', $this->authHeader())
            ->assertStatus(200)
            ->assertJsonPath('summary.total_active', 2)
            ->assertJsonPath('summary.total_remaining', 16)
            ->assertJsonPath('summary.pengiriman_active', 0)
            ->assertJsonPath('summary.pengiriman_remaining', 0)
            ->assertJsonCount(2, 'data');
    }

    public function test_dashboard_requires_authentication(): void
    {
        $this->getJson('/api/dashboard/outstanding-payments')->assertStatus(401);
        $this->getJson('/api/dashboard/pending-titip-kirim')->assertStatus(401);
    }
}
