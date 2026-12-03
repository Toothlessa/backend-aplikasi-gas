<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\MasterItem;
use App\Models\Receivable;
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
}

