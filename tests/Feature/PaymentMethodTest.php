<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\MasterItem;
use App\Models\PaymentMethod;
use App\Models\ReceivablePayment;
use App\Models\User;
use Database\Seeders\CategoryItemSeeder;
use Database\Seeders\CustomerSeeder;
use Database\Seeders\MasterItemSeeder;
use Database\Seeders\StockItemSeeder;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PaymentMethodTest extends TestCase
{
    private function adminHeader(): array
    {
        return ['Authorization' => 'tes'];
    }

    private function createOperator(): User
    {
        return User::create([
            'username' => 'operator-payment',
            'password' => Hash::make('rahasia'),
            'email' => 'operator-payment@example.com',
            'token' => 'operator-payment-token',
            'role' => 'operator',
            'expiresIn' => 1,
            'token_expires_at' => now()->addDay(),
        ]);
    }

    public function test_list_default_payment_methods(): void
    {
        $this->getJson('/api/payment-methods', $this->adminHeader())
            ->assertStatus(200)
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.code', 'CASH')
            ->assertJsonPath('data.1.code', 'QRIS');
    }

    public function test_operator_can_list_but_cannot_mutate(): void
    {
        $operator = $this->createOperator();
        $header = ['Authorization' => $operator->token];

        $this->getJson('/api/payment-methods', $header)->assertStatus(200);

        $this->postJson('/api/payment-methods', [
            'code' => 'TRANSFER',
            'name' => 'Transfer Bank',
        ], $header)->assertStatus(403);

        $cash = PaymentMethod::where('code', 'CASH')->firstOrFail();

        $this->putJson("/api/payment-methods/{$cash->id}", [
            'code' => 'CASH',
            'name' => 'Tunai',
        ], $header)->assertStatus(403);

        $this->patchJson("/api/payment-methods/{$cash->id}/deactivate", [], $header)
            ->assertStatus(403);
    }

    public function test_admin_can_create_update_and_deactivate_payment_method(): void
    {
        $create = $this->postJson('/api/payment-methods', [
            'code' => ' bank ',
            'name' => 'Transfer Bank',
            'sort_order' => 30,
        ], $this->adminHeader())
            ->assertStatus(201)
            ->assertJsonPath('data.code', 'BANK')
            ->assertJsonPath('data.is_active', true);

        $id = $create->json('data.id');

        $this->putJson("/api/payment-methods/{$id}", [
            'code' => 'BANK',
            'name' => 'Transfer Bank Baru',
            'is_active' => true,
            'sort_order' => 35,
        ], $this->adminHeader())
            ->assertStatus(200)
            ->assertJsonPath('data.name', 'Transfer Bank Baru')
            ->assertJsonPath('data.sort_order', 35);

        $this->patchJson("/api/payment-methods/{$id}/deactivate", [], $this->adminHeader())
            ->assertStatus(200)
            ->assertJsonPath('data.is_active', false);

        $this->getJson('/api/payment-methods?active_only=1', $this->adminHeader())
            ->assertStatus(200)
            ->assertJsonMissing(['code' => 'BANK']);
    }

    public function test_duplicate_code_rejected(): void
    {
        $this->postJson('/api/payment-methods', [
            'code' => 'cash',
            'name' => 'Duplikat',
        ], $this->adminHeader())
            ->assertStatus(422)
            ->assertJsonValidationErrors('code');
    }

    public function test_transaction_uses_payment_method_master_snapshot(): void
    {
        $this->seed([
            CategoryItemSeeder::class,
            MasterItemSeeder::class,
            StockItemSeeder::class,
            CustomerSeeder::class,
        ]);

        $masterItem = MasterItem::query()->firstOrFail();
        $customer = Customer::query()->firstOrFail();
        $qris = PaymentMethod::where('code', 'QRIS')->firstOrFail();

        $this->postJson('/api/transactions', [
            'item_id' => $masterItem->id,
            'customer_id' => $customer->id,
            'quantity' => 1,
            'description' => 'Transaksi QRIS',
            'amount' => 19000,
            'payment_method' => 'CASH',
            'payment_method_id' => $qris->id,
            'paid_amount' => 19000,
        ], $this->adminHeader())
            ->assertStatus(201)
            ->assertJsonPath('data.receivable.receivable_payments.0.payment_method', 'QRIS')
            ->assertJsonPath('data.receivable.receivable_payments.0.payment_method_id', $qris->id);
    }

    public function test_inactive_payment_method_cannot_be_used(): void
    {
        $this->seed([
            CategoryItemSeeder::class,
            MasterItemSeeder::class,
            StockItemSeeder::class,
            CustomerSeeder::class,
        ]);

        $masterItem = MasterItem::query()->firstOrFail();
        $customer = Customer::query()->firstOrFail();
        $qris = PaymentMethod::where('code', 'QRIS')->firstOrFail();
        $qris->update(['is_active' => false]);

        $this->postJson('/api/transactions', [
            'item_id' => $masterItem->id,
            'customer_id' => $customer->id,
            'quantity' => 1,
            'amount' => 19000,
            'payment_method' => 'CASH',
            'payment_method_id' => $qris->id,
            'paid_amount' => 19000,
        ], $this->adminHeader())
            ->assertStatus(422)
            ->assertJsonValidationErrors('payment_method_id');
    }

    public function test_manual_payment_uses_master_snapshot(): void
    {
        $this->seed([
            CategoryItemSeeder::class,
            MasterItemSeeder::class,
            StockItemSeeder::class,
            CustomerSeeder::class,
        ]);

        $masterItem = MasterItem::query()->firstOrFail();
        $customer = Customer::query()->firstOrFail();
        $qris = PaymentMethod::where('code', 'QRIS')->firstOrFail();

        $create = $this->postJson('/api/transactions', [
            'item_id' => $masterItem->id,
            'customer_id' => $customer->id,
            'quantity' => 1,
            'amount' => 19000,
            'payment_method' => 'PARTIAL',
            'payment_method_id' => $qris->id,
            'paid_amount' => 5000,
        ], $this->adminHeader())->assertStatus(201);

        $receivableId = $create->json('data.receivable.id');

        $this->postJson("/api/receivables/{$receivableId}/payments", [
            'amount' => 5000,
            'payment_method' => 'CASH',
            'payment_method_id' => $qris->id,
        ], $this->adminHeader())
            ->assertStatus(200)
            ->assertJsonPath('data.paid_amount', 10000)
            ->assertJsonPath('data.status', 'PARTIAL');

        $payment = ReceivablePayment::query()->latest('id')->firstOrFail();

        $this->assertSame($qris->id, $payment->payment_method_id);
        $this->assertSame('QRIS', $payment->payment_method);
    }
}
