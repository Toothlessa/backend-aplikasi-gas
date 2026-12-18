<?php

namespace Tests;

use App\Models\CategoryItem;
use App\Models\Customer;
use App\Models\MasterItem;
use App\Models\User;
use Database\Seeders\PaymentMethodSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    protected function assertSafeTestDatabase(string $databaseName): void
    {
        if (! str_ends_with($databaseName, '_test')) {
            throw new RuntimeException(
                "database \"{$databaseName}\" bukan database test (harus berakhiran _test); test dihentikan agar data tidak terhapus."
            );
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSafeTestDatabase((string) DB::connection()->getDatabaseName());
        Cache::flush();
        DB::delete("delete from pengiriman_pemenuhan");
        DB::delete("delete from pengiriman");
        DB::delete("delete from titip_tabung_pengambilan");
        DB::delete("delete from titip_tabung");
        DB::delete("delete from titip_tabung_pengambilan");
        DB::delete("delete from titip_tabung");
        DB::delete("delete from users");
        DB::delete("delete from receivable_payments");
        DB::delete("delete from receivable_items");
        DB::delete("delete from receivables");
        DB::delete("delete from transactions");
        DB::delete("delete from debts");
        DB::delete("delete from customers");
        DB::delete("delete from stock_items");
        DB::delete("delete from assets");
        DB::delete("delete from master_items");
        DB::delete("delete from category_items");
        DB::delete("delete from asset_owners");
        DB::delete("delete from payment_methods");

        $this->seed(PaymentMethodSeeder::class);

        User::updateOrCreate([
            'username' => 'hanna',
            'password' => Hash::make('rahasia'),
            'token' => 'tes',
            'email' => 'hana@tes.com',
            'role' => 'admin',
            'expiresIn' => 1,
            'token_expires_at' => now()->addDay(),
        ]);

//         Customer::updateOrCreate([
//             'customer_name' => 'Umum',
//             'customer_type' => 'RT',
//             'nik' => '000',
//             'email' => 'umum@test.com',
//             'address' => 'jl.test',
//             'phone' =>'+62123456789',
//             'active_flag' => 'Y',
//         ]);
//
//         CategoryItem::updateOrCreate([
//             'name' => 'Bahan Pokok',
//             'prefix' => 'BP',
//             'active_flag' => 'Y',
//         ]);
//
//         MasterItem::updateOrCreate([
//            'item_name' => 'Gas LPG 3KG',
//            'item_type' => 'ITEM',
//            'category_id' => CategoryItem::query()->where('name', 'Bahan Pokok')->first()->id,
//            'cost_of_goods_sold' => 16000,
//            'selling_price' => 19000,
//            'active_flag' => 'Y',
//         ]);
    }
}
