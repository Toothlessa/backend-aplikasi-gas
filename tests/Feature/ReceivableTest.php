<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\MasterItem;
use App\Models\Receivable;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Database\Seeders\CategoryItemSeeder;
use Database\Seeders\CustomerSeeder;
use Database\Seeders\MasterItemSeeder;
use Database\Seeders\StockItemSeeder;
use Database\Seeders\UserSeeder;
use Tests\TestCase;

class ReceivableTest extends TestCase
{
    protected MasterItem $masterItem;
    protected Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([
            UserSeeder::class,
            CategoryItemSeeder::class,
            MasterItemSeeder::class,
            StockItemSeeder::class,
            CustomerSeeder::class,
        ]);

        $this->masterItem = MasterItem::query()->first();
        $this->customer   = Customer::query()->first();
    }

    private function authHeader(): array
    {
        return ['Authorization' => 'test'];
    }

    private function createOperator(string $token = 'operator-token'): User
    {
        return User::create([
            'username'         => 'operator-' . $token,
            'password'         => Hash::make('secret'),
            'token'            => $token,
            'email'            => $token . '@example.com',
            'role'             => 'operator',
            'expiresIn'        => 1,
            'token_expires_at' => now()->addDay(),
        ]);
    }

    private function manualPayload(array $overrides = []): array
    {
        return array_merge([
            'customer_id'  => $this->customer->id,
            'invoice_date' => now()->toDateString(),
            'total_amount' => 100000,
            'paid_amount'  => 0,
            'notes'        => 'Saldo awal piutang manual',
        ], $overrides);
    }

    private function createPartialTransaction(): Receivable
    {
        $payload = [
            'item_id'        => $this->masterItem->id,
            'customer_id'    => $this->customer->id,
            'quantity'       => 2,
            'description'    => 'Beli gas hutang',
            'amount'         => 20000,
            'payment_method' => 'PARTIAL',
            'paid_amount'    => 15000,
        ];

        $response = $this->post('/api/transactions', $payload, $this->authHeader())
            ->assertStatus(201);

        $receivableId = $response->json('data.receivable.id');

        return Receivable::find($receivableId);
    }

    public function testGetAllReceivables()
    {
        $this->createPartialTransaction();

        $this->get('/api/receivables', $this->authHeader())
            ->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'id',
                        'invoice_number',
                        'status',
                        'total_amount',
                        'paid_amount',
                        'remaining_amount',
                        'customer' => [
                            'id',
                            'customer_name',
                            'nik',
                        ],
                        'items',
                        'payments',
                    ]
                ]
            ]);
    }

    public function testGetReceivableById()
    {
        $receivable = $this->createPartialTransaction();

        $this->get('/api/receivables/' . $receivable->id, $this->authHeader())
            ->assertStatus(200)
            ->assertJson([
                'data' => [
                    'id'               => $receivable->id,
                    'invoice_number'   => $receivable->invoice_number,
                    'status'           => 'PARTIAL',
                    'total_amount'     => 40000,
                    'paid_amount'      => 15000,
                    'remaining_amount' => 25000,
                ]
            ]);
    }

    public function testGetReceivablesByCustomer()
    {
        $this->createPartialTransaction();

        $this->get('/api/receivables/customer/' . $this->customer->id, $this->authHeader())
            ->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'id',
                        'invoice_number',
                        'status',
                        'total_amount',
                        'paid_amount',
                        'remaining_amount',
                    ]
                ]
            ]);
    }

    public function testGetOutstandingReceivables()
    {
        $this->createPartialTransaction();

        $this->get('/api/receivables/outstanding', $this->authHeader())
            ->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'id',
                        'invoice_number',
                        'status',
                        'remaining_amount',
                    ]
                ]
            ]);
    }

    public function testGetReceivableSummary()
    {
        $this->createPartialTransaction();

        $this->get('/api/receivables/summary', $this->authHeader())
            ->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    'total_receivable',
                    'total_paid',
                    'total_outstanding',
                    'count_total',
                    'count_unpaid',
                    'count_partial',
                    'count_paid',
                ]
            ]);
    }

    public function testAddPaymentSuccess()
    {
        $receivable = $this->createPartialTransaction();

        $paymentPayload = [
            'amount'         => 10000,
            'payment_method' => 'CASH',
            'description'    => 'Cicilan pertama',
        ];

        $this->post('/api/receivables/' . $receivable->id . '/payments', $paymentPayload, $this->authHeader())
            ->assertStatus(200)
            ->assertJson([
                'data' => [
                    'id'               => $receivable->id,
                    'total_amount'     => 40000,
                    'paid_amount'      => 25000,
                    'remaining_amount' => 15000,
                    'status'           => 'PARTIAL',
                ]
            ]);
    }

    public function testAddPaymentFullPaid()
    {
        $receivable = $this->createPartialTransaction();

        $paymentPayload = [
            'amount'         => 25000, // sisa pas 25000
            'payment_method' => 'TRANSFER',
            'description'    => 'Pelunasan sisa hutang',
        ];

        $this->post('/api/receivables/' . $receivable->id . '/payments', $paymentPayload, $this->authHeader())
            ->assertStatus(200)
            ->assertJson([
                'data' => [
                    'id'               => $receivable->id,
                    'total_amount'     => 40000,
                    'paid_amount'      => 40000,
                    'remaining_amount' => 0,
                    'status'           => 'PAID',
                ]
            ]);
    }

    public function testAddPaymentExceedsRemaining()
    {
        $receivable = $this->createPartialTransaction();

        $paymentPayload = [
            'amount'         => 999999,
            'payment_method' => 'CASH',
        ];

        $this->post('/api/receivables/' . $receivable->id . '/payments', $paymentPayload, $this->authHeader())
            ->assertStatus(400)
            ->assertJson([
                'error' => 'AMOUNT_EXCEEDS_REMAINING_BALANCE'
            ]);
    }

    public function testAddPaymentWhenAlreadyPaid()
    {
        $receivable = $this->createPartialTransaction();

        // Lunasi dulu
        $this->post('/api/receivables/' . $receivable->id . '/payments', [
            'amount'         => 25000,
            'payment_method' => 'CASH',
        ], $this->authHeader())->assertStatus(200);

        // Coba bayar lagi
        $this->post('/api/receivables/' . $receivable->id . '/payments', [
            'amount'         => 5000,
            'payment_method' => 'CASH',
        ], $this->authHeader())
            ->assertStatus(400)
            ->assertJson([
                'error' => 'RECEIVABLE_ALREADY_PAID'
            ]);
    }

    public function testCreateManualReceivableAsAdmin()
    {
        $response = $this->post('/api/receivables', $this->manualPayload(), $this->authHeader())
            ->assertStatus(201)
            ->assertJson([
                'data' => [
                    'status'           => 'UNPAID',
                    'total_amount'     => 100000,
                    'paid_amount'      => 0,
                    'remaining_amount' => 100000,
                    'source_type'      => 'receivable',
                ],
            ]);

        $id = $response->json('data.id');
        $receivable = Receivable::find($id);

        $this->assertNotNull($receivable);
        $this->assertSame('receivable', $receivable->source_type);
        $this->assertSame($id, $receivable->source_id);
        $this->assertSame('Saldo awal piutang manual', $receivable->description);
        $this->assertNotNull($receivable->due_date);
        $this->assertSame(
            \Carbon\Carbon::parse($receivable->invoice_date)->addDays(30)->toDateString(),
            \Carbon\Carbon::parse($receivable->due_date)->toDateString()
        );
    }

    public function testCreateManualReceivableWithInitialPaymentCreatesPaymentRecord()
    {
        $response = $this->post('/api/receivables', $this->manualPayload([
            'total_amount' => 100000,
            'paid_amount'  => 40000,
        ]), $this->authHeader())
            ->assertStatus(201)
            ->assertJson([
                'data' => [
                    'status'           => 'PARTIAL',
                    'total_amount'     => 100000,
                    'paid_amount'      => 40000,
                    'remaining_amount' => 60000,
                ],
            ]);

        $id = $response->json('data.id');

        $this->assertDatabaseHas('receivable_payments', [
            'receivable_id'  => $id,
            'amount'         => 40000,
            'payment_method' => 'CASH',
        ]);
    }

    public function testCreateManualReceivableWithItemsDoesNotTouchStock()
    {
        $stockBefore = (int) \App\Models\StockItem::query()->sum('stock');

        $this->post('/api/receivables', $this->manualPayload([
            'items' => [
                [
                    'item_id' => $this->masterItem->id,
                    'qty'     => 2,
                    'price'   => 25000,
                ],
            ],
        ]), $this->authHeader())->assertStatus(201);

        $this->assertDatabaseHas('receivable_items', [
            'item_id' => $this->masterItem->id,
            'qty'     => 2,
            'price'   => 25000,
            'subtotal' => 50000,
        ]);

        $this->assertSame($stockBefore, (int) \App\Models\StockItem::query()->sum('stock'));
    }

    public function testCreateManualReceivableRejectsNonAdmin()
    {
        $operator = $this->createOperator('manual-operator');

        $this->post('/api/receivables', $this->manualPayload(), [
            'Authorization' => $operator->token,
        ])->assertStatus(403);
    }

    public function testCreateManualReceivableRejectsPaidAmountAboveTotal()
    {
        $this->post('/api/receivables', $this->manualPayload([
            'total_amount' => 100000,
            'paid_amount'  => 150000,
        ]), $this->authHeader())->assertStatus(422);
    }

    public function testCreateManualReceivableRequiresNotes()
    {
        $payload = $this->manualPayload();
        unset($payload['notes']);

        $this->post('/api/receivables', $payload, $this->authHeader())
            ->assertStatus(422);
    }

    public function testVoidManualReceivableOnlyVoidsReceivable()
    {
        $response = $this->post('/api/receivables', $this->manualPayload(), $this->authHeader())
            ->assertStatus(201);
        $id = $response->json('data.id');

        $this->post('/api/receivables/' . $id . '/void', ['reason' => 'Koreksi'], $this->authHeader())
            ->assertStatus(200)
            ->assertJson([
                'data' => [
                    'id'     => $id,
                    'status' => 'VOID',
                ],
            ]);

        $receivable = Receivable::find($id);
        $this->assertSame('VOID', $receivable->status);
        $this->assertSame(0, (int) $receivable->remaining_amount);
        $this->assertSame('receivable', $receivable->source_type);
        $this->assertSame($id, $receivable->source_id);
        $this->assertDatabaseCount('transactions', 0);
    }
}

