<?php

namespace Tests\Feature;

use App\Models\MasterItem;
use App\Models\StockItem;
use Database\Seeders\AssetOwnerSeeder;
use Database\Seeders\AssetSeeder;
use Database\Seeders\CategoryItemSeeder;
use Database\Seeders\MasterItemSeeder;
use Database\Seeders\StockItemSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class StockItemTest extends TestCase
{

    public function testCreateNewStockSuccess()
    {
        $this->seed([
            UserSeeder::class,
            CategoryItemSeeder::class,
            MasterItemSeeder::class]);

        $masterItem = MasterItem::query()->first();

        $this->post('/api/stockitems/' .($masterItem->id), [
            'stock' => 300,
        ],
        [
            'Authorization' => 'test'
        ])->assertStatus(status: 201)
        ->assertJson([
            'data' => [
                'stock' => 300,
            ]
        ]);
    }

    public function testInputStockMinus(){
        $this->testCreateNewStockSuccess();
        $masterItem = MasterItem::query()->first();

        $payload = [
            'stock' => -1
        ];

        $this->postJson(
            '/api/stockitems/' .($masterItem->id),
            $payload,
            ['Authorization' => 'test']
        )
        ->assertStatus(400)
        ->assertJson([
            'errors' => [
                'stock' => [
                    'The stock field must be at least 1.'
                ]
            ]
        ]);
    }

    public function testUpdateStockSuccess()
    {
        $this->testCreateNewStockSuccess();
        $masterItem = MasterItem::query()->first();
        $stockInput = StockItem::where('item_id', $masterItem->id)->first();

        $this->put('/api/stockitems/' .$stockInput->id,
        [
            'stock'     => '560',
            'item_id'   => $masterItem->id,
        ],
        [
            'Authorization' => 'test'
        ])->assertStatus(status: 200)
        ->assertJson([
           'data' => [
            'stock' => '560',
            // 'item_id' => $masterItem->id,
            ]
        ]);
    }

    public function testGetCurrentStock()
    {
        $this->testCreateNewStockSuccess();

        $masterItem = MasterItem::query()->first();
        $response = $this->get('api/stockitems/current',
        [
            'Authorization' => 'test'
        ])->assertStatus(status: 200)
        ->Json();

        Log::info(json_encode($response, JSON_PRETTY_PRINT));
    }

    public function testGetCurrentNoParameterStock()
    {
        $this->testCreateNewStockSuccess();

        // $masterItem = MasterItem::query()->first();
        $response = $this->get('api/stockitems/current/',
        [
            'Authorization' => 'test'
        ])->assertStatus(status: 200)
        ->Json();

        Log::info(json_encode($response, JSON_PRETTY_PRINT));
    }

    public function testGetDetailStock()
    {
        $this->testCreateNewStockSuccess();
        $masterItem = MasterItem::query()->first();

        $response = $this->get('api/stockitems/detail/'.$masterItem->id,
        [
            'Authorization' => 'test'
        ])->assertStatus(status: 200)
        ->Json();

        Log::info(json_encode($response, JSON_PRETTY_PRINT));
    }

    public function testGetDetailStockNotFound() {
        $this->testCreateNewStockSuccess();
        $stock = StockItem::query()->orderByDesc('id')->first();

        $this->get('api/stockitems/detail/'.$stock->id+100,
        [
            'Authorization' => 'test'
        ])->assertStatus(status: 404)
        ->assertJson([
            'error' => 'DETAIL_STOCK_NOT_FOUND',
        ]);
    }

    public function testGetDisplayStock() {

        $this->seed([UserSeeder::class, CategoryItemSeeder::class,  AssetOwnerSeeder::class,
                            MasterItemSeeder::class, StockItemSeeder::class, AssetSeeder::class]);


        $response = $this->get('api/stockitems/displayStock',
        [
            'Authorization' => 'test'
        ])->assertStatus(status: 200)
        ->assertJson([
            'data' => [
                'running_stock'   => 400,
                'yesterday_stock' => 0,
                'empty_gas'       => 800,
                'gas_owned'       => 1200,
            ],
        ])
        ->Json();

        Log::info(json_encode($response, JSON_PRETTY_PRINT));
    }

    public function testGetDisplayStockDoesNotDependOnItemName() {
        $this->seed([UserSeeder::class, CategoryItemSeeder::class,  AssetOwnerSeeder::class,
                            MasterItemSeeder::class, StockItemSeeder::class, AssetSeeder::class]);

        MasterItem::where('gas_role', 'FILLED')->update(['item_name' => 'GAS ISI RENAMED']);
        MasterItem::where('gas_role', 'EMPTY')->update(['item_name' => 'GAS KOSONG RENAMED']);

        $this->get('api/stockitems/displayStock',
        [
            'Authorization' => 'test'
        ])->assertStatus(status: 200)
        ->assertJson([
            'data' => [
                'running_stock'   => 400,
                'yesterday_stock' => 0,
                'empty_gas'       => 800,
                'gas_owned'       => 1200,
            ],
        ]);
    }

    public function testCreateNewStockWritesPurchaseMovement() {
        $this->seed([UserSeeder::class, CategoryItemSeeder::class, MasterItemSeeder::class]);
        $masterItem = MasterItem::query()->first();

        $this->post('/api/stockitems/' . $masterItem->id, [
            'stock' => 25,
        ], [
            'Authorization' => 'test'
        ])->assertStatus(201);

        $stock = StockItem::query()->latest('id')->first();

        $this->assertSame('PURCHASE', $stock->movement_type->value);
        $this->assertNull($stock->transaction_id);
        $this->assertNull($stock->reason);
        $this->assertSame(0, (int) $stock->prev_stock_id);
        $this->assertSame(25, (int) $stock->stock);
    }

    public function testUpdateStockRejectsImmutableMovements() {
        $this->seed([UserSeeder::class, CategoryItemSeeder::class, MasterItemSeeder::class]);
        $masterItem = MasterItem::query()->first();

        foreach (['SALE', 'SALE_REVERSAL', 'ADJUSTMENT'] as $movement) {
            $stock = StockItem::create([
                'item_id'       => $masterItem->id,
                'stock'         => -1,
                'cogs'          => 5000,
                'selling_price' => 10000,
                'prev_stock_id' => 0,
                'movement_type' => $movement,
            ]);

            $this->putJson('/api/stockitems/' . $stock->id, [
                'stock'   => 10,
                'item_id' => $masterItem->id,
            ], [
                'Authorization' => 'test'
            ])->assertStatus(422)
            ->assertJsonStructure(['message', 'errors']);
        }
    }

    public function testAdjustmentSuccessWritesAdjustmentMovement() {
        $this->testCreateNewStockSuccess();
        $masterItem = MasterItem::query()->first();
        $openingStock = StockItem::query()->latest('id')->first();

        $this->postJson('/api/stockitems/' . $masterItem->id . '/adjustments', [
            'quantity' => -7,
            'reason'   => 'Koreksi stok rusak',
        ], [
            'Authorization' => 'test'
        ])->assertStatus(201)
        ->assertJson([
            'data' => [
                'stock' => -7,
            ],
        ]);

        $stock = StockItem::query()->latest('id')->first();

        $this->assertSame('ADJUSTMENT', $stock->movement_type->value);
        $this->assertSame('Koreksi stok rusak', $stock->reason);
        $this->assertNull($stock->transaction_id);
        $this->assertSame(-7, (int) $stock->stock);
        $this->assertSame($openingStock->id, (int) $stock->prev_stock_id);
    }

    public function testAdjustmentCannotMakeStockNegative() {
        $this->testCreateNewStockSuccess();
        $masterItem = MasterItem::query()->first();
        $stockCountBefore = StockItem::query()->count();

        $this->postJson('/api/stockitems/' . $masterItem->id . '/adjustments', [
            'quantity' => -301,
            'reason'   => 'Koreksi stok rusak',
        ], [
            'Authorization' => 'test'
        ])->assertStatus(422)
        ->assertJson([
            'errors' => [
                'quantity' => [
                    'Stok tidak mencukupi untuk pengurangan sejumlah 301. Sisa stok saat ini: 300',
                ],
            ],
        ]);

        $this->assertSame($stockCountBefore, StockItem::query()->count());
        $this->assertSame(300, (int) StockItem::query()->where('item_id', $masterItem->id)->sum('stock'));
    }

    public function testAdjustmentCanReduceStockToZero() {
        $this->testCreateNewStockSuccess();
        $masterItem = MasterItem::query()->first();

        $this->postJson('/api/stockitems/' . $masterItem->id . '/adjustments', [
            'quantity' => -300,
            'reason'   => 'Stok opname kosong',
        ], [
            'Authorization' => 'test'
        ])->assertStatus(201)
        ->assertJson([
            'data' => [
                'stock' => -300,
            ],
        ]);

        $this->assertSame(0, (int) StockItem::query()->where('item_id', $masterItem->id)->sum('stock'));
    }

    public function testAdjustmentValidationAndMissingItem() {
        $this->seed([UserSeeder::class, CategoryItemSeeder::class, MasterItemSeeder::class]);
        $masterItem = MasterItem::query()->first();

        $this->postJson('/api/stockitems/' . $masterItem->id . '/adjustments', [
            'quantity' => 0,
            'reason'   => 'Nol',
        ], [
            'Authorization' => 'test'
        ])->assertStatus(400)
        ->assertJsonStructure(['errors' => ['quantity']]);

        $this->postJson('/api/stockitems/' . $masterItem->id . '/adjustments', [
            'quantity' => 1,
        ], [
            'Authorization' => 'test'
        ])->assertStatus(400)
        ->assertJsonStructure(['errors' => ['reason']]);

        $this->postJson('/api/stockitems/' . $masterItem->id . '/adjustments', [
            'quantity' => 1,
            'reason'   => 'ab',
        ], [
            'Authorization' => 'test'
        ])->assertStatus(400)
        ->assertJsonStructure(['errors' => ['reason']]);

        $this->postJson('/api/stockitems/' . $masterItem->id . '/adjustments', [
            'quantity' => 1,
            'reason'   => str_repeat('a', 101),
        ], [
            'Authorization' => 'test'
        ])->assertStatus(400)
        ->assertJsonStructure(['errors' => ['reason']]);

        $this->postJson('/api/stockitems/' . ($masterItem->id + 99999) . '/adjustments', [
            'quantity' => 1,
            'reason'   => 'Item tidak ada',
        ], [
            'Authorization' => 'test'
        ])->assertStatus(404)
        ->assertJson(['error' => 'MASTER_ITEM_NOT_FOUND']);
    }

    public function testGetDetailStockReturnsFullMovementHistory() {
        $this->testCreateNewStockSuccess();
        $masterItem = MasterItem::query()->first();

        $this->postJson('/api/stockitems/' . $masterItem->id . '/adjustments', [
            'quantity' => -7,
            'reason'   => 'Koreksi stok rusak',
        ], [
            'Authorization' => 'test'
        ])->assertStatus(201);

        $this->postJson('/api/stockitems/' . $masterItem->id . '/adjustments', [
            'quantity' => 5,
            'reason'   => 'Tambah hasil opname',
        ], [
            'Authorization' => 'test'
        ])->assertStatus(201);

        $this->postJson('/api/stockitems/' . $masterItem->id . '/adjustments', [
            'quantity' => 2,
            'reason'   => 'Koreksi selisih',
        ], [
            'Authorization' => 'test'
        ])->assertStatus(201);

        $this->getJson('/api/stockitems/detail/' . $masterItem->id, [
            'Authorization' => 'test'
        ])->assertStatus(200)
        ->assertJsonCount(4, 'data')
        ->assertJsonPath('data.0.stock', 2)
        ->assertJsonPath('data.0.stock_before', 298)
        ->assertJsonPath('data.0.stock_after', 300)
        ->assertJsonPath('data.0.movement_type', 'ADJUSTMENT')
        ->assertJsonPath('data.0.reason', 'Koreksi selisih')
        ->assertJsonPath('data.0.created_by_name', 'test0')
        ->assertJsonPath('data.1.stock', 5)
        ->assertJsonPath('data.1.stock_before', 293)
        ->assertJsonPath('data.1.stock_after', 298)
        ->assertJsonPath('data.2.stock', -7)
        ->assertJsonPath('data.2.stock_before', 300)
        ->assertJsonPath('data.2.stock_after', 293)
        ->assertJsonPath('data.3.stock', 300)
        ->assertJsonPath('data.3.stock_before', 0)
        ->assertJsonPath('data.3.stock_after', 300);
    }

}
