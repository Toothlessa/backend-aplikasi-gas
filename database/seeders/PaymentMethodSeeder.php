<?php

namespace Database\Seeders;

use App\Models\PaymentMethod;
use Illuminate\Database\Seeder;

class PaymentMethodSeeder extends Seeder
{
    public function run(): void
    {
        PaymentMethod::updateOrCreate(
            ['code' => 'CASH'],
            [
                'name' => 'Tunai / Cash',
                'is_active' => true,
                'sort_order' => 10,
            ]
        );

        PaymentMethod::updateOrCreate(
            ['code' => 'QRIS'],
            [
                'name' => 'QRIS',
                'is_active' => true,
                'sort_order' => 20,
            ]
        );
    }
}
