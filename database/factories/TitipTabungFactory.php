<?php

namespace Database\Factories;

use App\Enums\StatusTitipTabung;
use App\Models\Customer;
use App\Models\MasterItem;
use App\Models\TitipTabung;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TitipTabung>
 */
class TitipTabungFactory extends Factory
{
    protected $model = TitipTabung::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'customer_id' => Customer::query()->value('id') ?? 1,
            'item_id' => MasterItem::query()->value('id') ?? 1,
            'jumlah' => $this->faker->numberBetween(5, 20),
            'jumlah_diambil' => 0,
            'tanggal_titip' => now()->toDateString(),
            'status' => StatusTitipTabung::DITITIPKAN,
            'biaya' => $this->faker->randomElement([0, 5000, 10000, 15000]),
            'catatan' => $this->faker->optional()->sentence(),
            'user_id' => User::query()->value('id'),
        ];
    }

    public function dititipkan(): static
    {
        return $this->state(fn (array $attributes) => [
            'jumlah_diambil' => 0,
            'status' => StatusTitipTabung::DITITIPKAN,
        ]);
    }

    public function sebagian(int $jumlahDiambil = 2): static
    {
        return $this->state(function (array $attributes) use ($jumlahDiambil) {
            $jumlah = max($jumlahDiambil + 1, (int) ($attributes['jumlah'] ?? 10));

            return [
                'jumlah' => $jumlah,
                'jumlah_diambil' => $jumlahDiambil,
                'status' => StatusTitipTabung::SEBAGIAN,
            ];
        });
    }

    public function selesai(): static
    {
        return $this->state(function (array $attributes) {
            $jumlah = (int) ($attributes['jumlah'] ?? 10);

            return [
                'jumlah' => $jumlah,
                'jumlah_diambil' => $jumlah,
                'status' => StatusTitipTabung::SELESAI,
            ];
        });
    }

    public function dibatalkan(): static
    {
        return $this->state(fn (array $attributes) => [
            'jumlah_diambil' => 0,
            'status' => StatusTitipTabung::DIBATALKAN,
        ]);
    }
}
