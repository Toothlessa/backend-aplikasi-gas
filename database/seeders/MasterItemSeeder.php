<?php

namespace Database\Seeders;

use App\Models\CategoryItem;
use App\Models\MasterItem;
use Illuminate\Database\Seeder;

class MasterItemSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $category = CategoryItem::query()->first();

        MasterItem::create([
            'item_name' => 'GAS LPG 3KG ISI',
            'item_type' => 'ITEM',
            'gas_role' => 'FILLED',
            'item_code' => 'BP001',
            'category_id' => $category->id,
            'cost_of_goods_sold' => 5000,
            'selling_price' => 10000,
        ]);

        MasterItem::create([
            'item_name' => 'GAS LPG 3KG KOSONG',
            'item_type' => 'ASSET',
            'gas_role' => 'EMPTY',
            'item_code' => 'BP002',
            'category_id' => $category->id,
            'cost_of_goods_sold' => 5000,
            'selling_price' => 10000,
        ]);
    }
}
