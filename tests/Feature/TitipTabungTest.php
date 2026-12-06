<?php

namespace Tests\Feature;

use App\Enums\StatusTitipTabung;
use App\Models\Customer;
use App\Models\MasterItem;
use App\Models\PaymentMethod;
use App\Models\StockItem;
use App\Models\TitipTabung;
use App\Models\User;
use Database\Seeders\CategoryItemSeeder;
use Database\Seeders\CustomerSeeder;
use Database\Seeders\MasterItemSeeder;
use Database\Seeders\StockItemSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TitipTabungTest extends TestCase
{
    protected Customer $customer;

    protected MasterItem $masterItem;

    protected User $user;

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

        $this->user = User::query()->where('token', 'test')->first();
        $this->customer = Customer::query()->first();
        $this->masterItem = MasterItem::query()->first();
    }

    protected function tearDown(): void
    {
        DB::delete('delete from titip_tabung_pengambilan');
        DB::delete('delete from titip_tabung');
        parent::tearDown();
    }

    private function authHeader(): array
    {
        return ['Authorization' => 'test'];
    }

    private function validPayload(array $override = []): array
    {
        return array_merge([
            'customer_id' => $this->customer->id,
            'item_id' => $this->masterItem->id,
            'jumlah' => 40,
            'tanggal_titip' => now()->subDays(3)->toDateString(),
            'biaya' => 15000,
            'catatan' => 'Titip tabung gas 40',
        ], $override);
    }

    public function test_membuat_titip_tabung_valid_berhasil(): void
    {
        $tanggalTitip = now()->subDays(2)->toDateString();

        $response = $this->postJson('/api/titip-tabung', $this->validPayload([
            'tanggal_titip' => $tanggalTitip,
        ]), $this->authHeader());

        $response->assertStatus(201)
            ->assertJson([
                'data' => [
                    'customer_id' => $this->customer->id,
                    'item_id' => $this->masterItem->id,
                    'jumlah' => 40,
                    'jumlah_diambil' => 0,
                    'sisa' => 40,
                    'tanggal_titip' => $tanggalTitip,
                    'status' => StatusTitipTabung::DITITIPKAN->value,
                    'status_label' => 'Dititipkan',
                    'biaya' => 15000,
                ],
            ]);
    }

    public function test_ambil_parsial_berurutan_hingga_selesai_dan_tidak_mengubah_stok(): void
    {
        $stokAwal = (int) StockItem::where('item_id', $this->masterItem->id)->sum('stock');

        $createRes = $this->postJson('/api/titip-tabung', $this->validPayload(), $this->authHeader())
            ->assertStatus(201);

        $titipId = $createRes->json('data.id');

        // Ambil 5
        $this->postJson("/api/titip-tabung/{$titipId}/pengambilan", [
            'jumlah' => 5,
            'catatan' => 'Ambil tahap 1',
        ], $this->authHeader())
            ->assertStatus(201)
            ->assertJsonPath('data.jumlah_diambil', 5)
            ->assertJsonPath('data.sisa', 35)
            ->assertJsonPath('data.status', 'sebagian');

        // Ambil 20 -> total 25, sisa 15
        $this->postJson("/api/titip-tabung/{$titipId}/pengambilan", [
            'jumlah' => 20,
            'catatan' => 'Ambil tahap 2',
        ], $this->authHeader())
            ->assertStatus(201)
            ->assertJsonPath('data.jumlah_diambil', 25)
            ->assertJsonPath('data.sisa', 15)
            ->assertJsonPath('data.status', 'sebagian');

        // Ambil 15 -> total 40, sisa 0, status selesai
        $this->postJson("/api/titip-tabung/{$titipId}/pengambilan", [
            'jumlah' => 15,
            'catatan' => 'Ambil pelunasan',
        ], $this->authHeader())
            ->assertStatus(201)
            ->assertJsonPath('data.jumlah_diambil', 40)
            ->assertJsonPath('data.sisa', 0)
            ->assertJsonPath('data.status', 'selesai');

        // Pastikan stok tidak tersentuh sama sekali
        $stokAkhir = (int) StockItem::where('item_id', $this->masterItem->id)->sum('stock');
        $this->assertSame($stokAwal, $stokAkhir);
    }

    public function test_ambil_melebihi_sisa_jumlah_nol_atau_negatif_ditolak_422(): void
    {
        $titip = TitipTabung::factory()->dititipkan()->create([
            'customer_id' => $this->customer->id,
            'item_id' => $this->masterItem->id,
            'jumlah' => 10,
            'tanggal_titip' => now()->subDays(2)->toDateString(),
            'user_id' => $this->user->id,
        ]);

        // Jumlah 0
        $this->postJson("/api/titip-tabung/{$titip->id}/pengambilan", ['jumlah' => 0], $this->authHeader())
            ->assertStatus(422)
            ->assertJsonStructure(['message', 'errors' => ['jumlah']]);

        // Jumlah negatif
        $this->postJson("/api/titip-tabung/{$titip->id}/pengambilan", ['jumlah' => -5], $this->authHeader())
            ->assertStatus(422)
            ->assertJsonStructure(['message', 'errors' => ['jumlah']]);

        // Melebihi sisa
        $this->postJson("/api/titip-tabung/{$titip->id}/pengambilan", ['jumlah' => 11], $this->authHeader())
            ->assertStatus(422)
            ->assertJsonStructure(['message', 'errors' => ['jumlah']]);
    }

    public function test_ambil_pada_status_selesai_atau_dibatalkan_ditolak_422(): void
    {
        $selesai = TitipTabung::factory()->selesai()->create([
            'customer_id' => $this->customer->id,
            'item_id' => $this->masterItem->id,
            'jumlah' => 10,
            'user_id' => $this->user->id,
        ]);

        $this->postJson("/api/titip-tabung/{$selesai->id}/pengambilan", ['jumlah' => 1], $this->authHeader())
            ->assertStatus(422)
            ->assertJsonStructure(['message', 'errors' => ['status']]);

        $dibatalkan = TitipTabung::factory()->dibatalkan()->create([
            'customer_id' => $this->customer->id,
            'item_id' => $this->masterItem->id,
            'jumlah' => 10,
            'user_id' => $this->user->id,
        ]);

        $this->postJson("/api/titip-tabung/{$dibatalkan->id}/pengambilan", ['jumlah' => 1], $this->authHeader())
            ->assertStatus(422)
            ->assertJsonStructure(['message', 'errors' => ['status']]);
    }

    public function test_tanggal_ambil_sebelum_tanggal_titip_atau_masa_depan_ditolak_dan_default_hari_ini(): void
    {
        $todayJakarta = now('Asia/Jakarta');
        $tanggalTitip = $todayJakarta->copy()->subDays(5)->toDateString();

        $titip = TitipTabung::factory()->dititipkan()->create([
            'customer_id' => $this->customer->id,
            'item_id' => $this->masterItem->id,
            'jumlah' => 10,
            'tanggal_titip' => $tanggalTitip,
            'user_id' => $this->user->id,
        ]);

        // Sebelum tanggal_titip
        $this->postJson("/api/titip-tabung/{$titip->id}/pengambilan", [
            'jumlah' => 2,
            'tanggal_ambil' => $todayJakarta->copy()->subDays(6)->toDateString(),
        ], $this->authHeader())
            ->assertStatus(422)
            ->assertJsonStructure(['message', 'errors' => ['tanggal_ambil']]);

        // Masa depan
        $this->postJson("/api/titip-tabung/{$titip->id}/pengambilan", [
            'jumlah' => 2,
            'tanggal_ambil' => $todayJakarta->copy()->addDay()->toDateString(),
        ], $this->authHeader())
            ->assertStatus(422)
            ->assertJsonStructure(['message', 'errors' => ['tanggal_ambil']]);

        // Default hari ini (Asia/Jakarta)
        $res = $this->postJson("/api/titip-tabung/{$titip->id}/pengambilan", [
            'jumlah' => 2,
        ], $this->authHeader())->assertStatus(201);

        $this->assertSame($todayJakarta->toDateString(), $res->json('data.pengambilan.0.tanggal_ambil'));
    }

    public function test_void_mengembalikan_sisa_dan_menurunkan_status_serta_menolak_void_ganda_dan_tanpa_alasan(): void
    {
        $createRes = $this->postJson('/api/titip-tabung', $this->validPayload(['jumlah' => 10]), $this->authHeader())
            ->assertStatus(201);
        $titipId = $createRes->json('data.id');

        // Ambil 4 lalu 6 -> selesai
        $this->postJson("/api/titip-tabung/{$titipId}/pengambilan", ['jumlah' => 4], $this->authHeader())
            ->assertStatus(201);

        $ambil2Res = $this->postJson("/api/titip-tabung/{$titipId}/pengambilan", ['jumlah' => 6], $this->authHeader())
            ->assertStatus(201)
            ->assertJsonPath('data.status', 'selesai');

        $pengambilan2Id = $ambil2Res->json('data.pengambilan.0.id');

        // Void tanpa alasan ditolak 422
        $this->postJson("/api/titip-tabung/{$titipId}/pengambilan/{$pengambilan2Id}/void", [], $this->authHeader())
            ->assertStatus(422)
            ->assertJsonStructure(['message', 'errors' => ['alasan']]);

        // Void valid -> sisa kembali jadi 6, status turun selesai -> sebagian
        $this->postJson("/api/titip-tabung/{$titipId}/pengambilan/{$pengambilan2Id}/void", [
            'alasan' => 'Salah input jumlah',
        ], $this->authHeader())
            ->assertStatus(200)
            ->assertJsonPath('data.jumlah_diambil', 4)
            ->assertJsonPath('data.sisa', 6)
            ->assertJsonPath('data.status', 'sebagian');

        // Void ganda ditolak 422
        $this->postJson("/api/titip-tabung/{$titipId}/pengambilan/{$pengambilan2Id}/void", [
            'alasan' => 'Coba void ulang',
        ], $this->authHeader())
            ->assertStatus(422)
            ->assertJsonStructure(['message', 'errors' => ['pengambilan']]);
    }

    public function test_detail_memuat_riwayat_pengambilan_termasuk_yang_divoid_terbaru_dulu(): void
    {
        $createRes = $this->postJson('/api/titip-tabung', $this->validPayload(['jumlah' => 10]), $this->authHeader())
            ->assertStatus(201);
        $titipId = $createRes->json('data.id');

        $p1 = $this->postJson("/api/titip-tabung/{$titipId}/pengambilan", [
            'jumlah' => 3,
            'tanggal_ambil' => now()->subDay()->toDateString(),
            'catatan' => 'Pertama',
        ], $this->authHeader())->assertStatus(201);

        $p1Id = $p1->json('data.pengambilan.0.id');

        $this->postJson("/api/titip-tabung/{$titipId}/pengambilan/{$p1Id}/void", [
            'alasan' => 'Batal ambil pertama',
        ], $this->authHeader())->assertStatus(200);

        $this->postJson("/api/titip-tabung/{$titipId}/pengambilan", [
            'jumlah' => 5,
            'tanggal_ambil' => now()->toDateString(),
            'catatan' => 'Kedua',
        ], $this->authHeader())->assertStatus(201);

        $detail = $this->getJson("/api/titip-tabung/{$titipId}", $this->authHeader())
            ->assertStatus(200)
            ->assertJsonCount(2, 'data.pengambilan')
            ->assertJsonPath('data.pengambilan.0.catatan', 'Kedua')
            ->assertJsonPath('data.pengambilan.0.is_void', false)
            ->assertJsonPath('data.pengambilan.1.catatan', 'Pertama')
            ->assertJsonPath('data.pengambilan.1.is_void', true)
            ->assertJsonPath('data.pengambilan.1.void_reason', 'Batal ambil pertama')
            ->assertJsonStructure([
                'data' => [
                    'jumlah_diambil',
                    'sisa',
                    'status',
                    'status_label',
                    'pengambilan' => [
                        '*' => ['id', 'jumlah', 'tanggal_ambil', 'catatan', 'user', 'voided_at', 'void_reason', 'is_void'],
                    ],
                ],
            ]);

        $this->assertNotNull($detail->json('data.pengambilan.1.voided_at'));
    }

    public function test_batalkan_hanya_jika_belum_ada_pengambilan_aktif(): void
    {
        $createRes = $this->postJson('/api/titip-tabung', $this->validPayload(['jumlah' => 10]), $this->authHeader())
            ->assertStatus(201);
        $titipId = $createRes->json('data.id');

        // Berhasil jika jumlah_diambil = 0
        $this->postJson("/api/titip-tabung/{$titipId}/batalkan", [], $this->authHeader())
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'dibatalkan');

        // Buat lagi dan lakukan pengambilan
        $createRes2 = $this->postJson('/api/titip-tabung', $this->validPayload(['jumlah' => 10]), $this->authHeader())
            ->assertStatus(201);
        $titipId2 = $createRes2->json('data.id');

        $this->postJson("/api/titip-tabung/{$titipId2}/pengambilan", ['jumlah' => 2], $this->authHeader())
            ->assertStatus(201);

        // Ditolak 422 karena sudah ada pengambilan aktif
        $this->postJson("/api/titip-tabung/{$titipId2}/batalkan", [], $this->authHeader())
            ->assertStatus(422)
            ->assertJsonStructure(['message', 'errors' => ['jumlah_diambil']]);
    }

    public function test_update_aturan_jumlah_customer_item_dan_status(): void
    {
        $customerLain = Customer::create([
            'customer_name' => 'Pelanggan Lain',
            'customer_type' => 'RT',
            'nik' => '3201010101010099',
            'email' => 'lain@example.com',
            'address' => 'Jl. Melati',
            'phone' => '081234567891',
        ]);
        $itemLain = MasterItem::query()->skip(1)->first();

        $createRes = $this->postJson('/api/titip-tabung', $this->validPayload(['jumlah' => 10]), $this->authHeader())
            ->assertStatus(201);
        $titipId = $createRes->json('data.id');

        // Ambil 4 -> status sebagian
        $this->postJson("/api/titip-tabung/{$titipId}/pengambilan", ['jumlah' => 4], $this->authHeader())
            ->assertStatus(201);

        // Jumlah di bawah jumlah_diambil ditolak 422
        $this->putJson("/api/titip-tabung/{$titipId}", $this->validPayload(['jumlah' => 3]), $this->authHeader())
            ->assertStatus(422)
            ->assertJsonStructure(['message', 'errors' => ['jumlah']]);

        // Customer diubah saat sudah ada pengambilan aktif ditolak 422
        $this->putJson("/api/titip-tabung/{$titipId}", $this->validPayload([
            'customer_id' => $customerLain->id,
            'jumlah' => 10,
        ]), $this->authHeader())
            ->assertStatus(422)
            ->assertJsonStructure(['message', 'errors' => ['customer_id']]);

        // Item diubah saat sudah ada pengambilan aktif ditolak 422
        if ($itemLain) {
            $this->putJson("/api/titip-tabung/{$titipId}", $this->validPayload([
                'item_id' => $itemLain->id,
                'jumlah' => 10,
            ]), $this->authHeader())
                ->assertStatus(422)
                ->assertJsonStructure(['message', 'errors' => ['item_id']]);
        }

        // Update jumlah >= jumlah_diambil saat status sebagian berhasil (10 -> 8)
        $this->putJson("/api/titip-tabung/{$titipId}", $this->validPayload(['jumlah' => 8]), $this->authHeader())
            ->assertStatus(200)
            ->assertJsonPath('data.jumlah', 8)
            ->assertJsonPath('data.sisa', 4)
            ->assertJsonPath('data.status', 'sebagian');

        // Ambil sisa 4 -> status selesai, edit ditolak 422
        $this->postJson("/api/titip-tabung/{$titipId}/pengambilan", ['jumlah' => 4], $this->authHeader())
            ->assertStatus(201);

        $this->putJson("/api/titip-tabung/{$titipId}", $this->validPayload(['jumlah' => 12]), $this->authHeader())
            ->assertStatus(422)
            ->assertJsonStructure(['message', 'errors' => ['status']]);
    }

    public function test_update_tanggal_titip_melewati_tanggal_pengambilan_aktif_ditolak_422(): void
    {
        $tanggalTitipAwal = now('Asia/Jakarta')->subDays(5)->toDateString();
        $tanggalAmbil = now('Asia/Jakarta')->subDays(2)->toDateString();

        $createRes = $this->postJson('/api/titip-tabung', $this->validPayload([
            'jumlah' => 10,
            'tanggal_titip' => $tanggalTitipAwal,
        ]), $this->authHeader())->assertStatus(201);

        $titipId = $createRes->json('data.id');

        $this->postJson("/api/titip-tabung/{$titipId}/pengambilan", [
            'jumlah' => 4,
            'tanggal_ambil' => $tanggalAmbil,
        ], $this->authHeader())->assertStatus(201);

        // Majukan tanggal_titip melewati tanggal pengambilan paling awal -> ditolak 422
        $this->putJson("/api/titip-tabung/{$titipId}", $this->validPayload([
            'jumlah' => 10,
            'tanggal_titip' => now('Asia/Jakarta')->subDay()->toDateString(),
        ]), $this->authHeader())
            ->assertStatus(422)
            ->assertJsonStructure(['message', 'errors' => ['tanggal_titip']]);
    }

    public function test_update_biaya_null_menjadi_nol_dan_tidak_dikirim_tetap(): void
    {
        $createRes = $this->postJson('/api/titip-tabung', $this->validPayload([
            'biaya' => 25000,
        ]), $this->authHeader())->assertStatus(201);

        $titipId = $createRes->json('data.id');

        // Field biaya tidak dikirim sama sekali -> biaya lama (25000) dipertahankan
        $payloadTanpaBiaya = $this->validPayload();
        unset($payloadTanpaBiaya['biaya']);

        $this->putJson("/api/titip-tabung/{$titipId}", $payloadTanpaBiaya, $this->authHeader())
            ->assertStatus(200)
            ->assertJsonPath('data.biaya', 25000);

        // Field biaya dikirim null -> dikosongkan menjadi 0
        $this->putJson("/api/titip-tabung/{$titipId}", $this->validPayload([
            'biaya' => null,
        ]), $this->authHeader())
            ->assertStatus(200)
            ->assertJsonPath('data.biaya', 0);
    }

    public function test_hapus_ditolak_jika_ada_pengambilan_aktif_dan_berhasil_untuk_dititipkan_atau_dibatalkan(): void
    {
        $titip = TitipTabung::factory()->dititipkan()->create([
            'customer_id' => $this->customer->id,
            'item_id' => $this->masterItem->id,
            'user_id' => $this->user->id,
        ]);

        $this->deleteJson("/api/titip-tabung/{$titip->id}", [], $this->authHeader())
            ->assertStatus(200);
        $this->assertSoftDeleted('titip_tabung', ['id' => $titip->id]);

        $dibatalkan = TitipTabung::factory()->dibatalkan()->create([
            'customer_id' => $this->customer->id,
            'item_id' => $this->masterItem->id,
            'user_id' => $this->user->id,
        ]);

        $this->deleteJson("/api/titip-tabung/{$dibatalkan->id}", [], $this->authHeader())
            ->assertStatus(200);
        $this->assertSoftDeleted('titip_tabung', ['id' => $dibatalkan->id]);

        $sebagian = TitipTabung::factory()->sebagian(3)->create([
            'customer_id' => $this->customer->id,
            'item_id' => $this->masterItem->id,
            'jumlah' => 10,
            'user_id' => $this->user->id,
        ]);

        $this->deleteJson("/api/titip-tabung/{$sebagian->id}", [], $this->authHeader())
            ->assertStatus(422)
            ->assertJsonStructure(['message', 'errors' => ['status']]);
    }

    public function test_ringkasan_menghitung_total_jumlah_total_sisa_dan_total_transaksi(): void
    {
        $itemLain = MasterItem::query()->skip(1)->first() ?? $this->masterItem;

        TitipTabung::factory()->dititipkan()->create([
            'customer_id' => $this->customer->id,
            'item_id' => $this->masterItem->id,
            'jumlah' => 10,
            'user_id' => $this->user->id,
        ]);

        TitipTabung::factory()->sebagian(4)->create([
            'customer_id' => $this->customer->id,
            'item_id' => $this->masterItem->id,
            'jumlah' => 15,
            'user_id' => $this->user->id,
        ]);

        // Status selesai dan dibatalkan TIDAK boleh dihitung
        TitipTabung::factory()->selesai()->create([
            'customer_id' => $this->customer->id,
            'item_id' => $this->masterItem->id,
            'jumlah' => 20,
            'user_id' => $this->user->id,
        ]);

        TitipTabung::factory()->dibatalkan()->create([
            'customer_id' => $this->customer->id,
            'item_id' => $itemLain->id,
            'jumlah' => 8,
            'user_id' => $this->user->id,
        ]);

        $this->getJson('/api/titip-tabung/ringkasan', $this->authHeader())
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.item_id', $this->masterItem->id)
            ->assertJsonPath('data.0.total_jumlah', 25)
            ->assertJsonPath('data.0.total_sisa', 21)
            ->assertJsonPath('data.0.total_transaksi', 2);
    }

    public function test_list_dengan_pagination_filter_status_tanggal_dan_search(): void
    {
        $customerLain = Customer::create([
            'customer_name' => 'Budi Santoso',
            'customer_type' => 'RT',
            'nik' => '3201010101010002',
            'email' => 'budi@example.com',
            'address' => 'Jl. Mawar',
            'phone' => '081234567890',
        ]);

        TitipTabung::factory()->dititipkan()->create([
            'customer_id' => $this->customer->id,
            'item_id' => $this->masterItem->id,
            'tanggal_titip' => '2026-12-01',
            'user_id' => $this->user->id,
        ]);

        TitipTabung::factory()->sebagian(3)->create([
            'customer_id' => $customerLain->id,
            'item_id' => $this->masterItem->id,
            'jumlah' => 10,
            'tanggal_titip' => '2026-12-05',
            'user_id' => $this->user->id,
        ]);

        $this->getJson('/api/titip-tabung?per_page=1', $this->authHeader())
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonStructure([
                'data' => [
                    '*' => ['jumlah', 'jumlah_diambil', 'sisa', 'status', 'status_label'],
                ],
                'links',
                'meta',
            ]);

        $this->getJson('/api/titip-tabung?status=sebagian', $this->authHeader())
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'sebagian');

        $this->getJson('/api/titip-tabung?tanggal_dari=2026-12-03&tanggal_sampai=2026-12-10', $this->authHeader())
            ->assertStatus(200)
            ->assertJsonCount(1, 'data');

        $this->getJson('/api/titip-tabung?search=Budi', $this->authHeader())
            ->assertStatus(200)
            ->assertJsonCount(1, 'data');

        // per_page=1000 dibatasi maksimal 100
        $this->getJson('/api/titip-tabung?per_page=1000', $this->authHeader())
            ->assertStatus(200)
            ->assertJsonPath('meta.per_page', 100);

        // Filter status tidak valid ditolak 422
        $this->getJson('/api/titip-tabung?status=status_ngawur', $this->authHeader())
            ->assertStatus(422)
            ->assertJsonStructure(['message', 'errors' => ['status']]);

        // Filter tanggal_sampai sebelum tanggal_dari ditolak 422
        $this->getJson('/api/titip-tabung?tanggal_dari=2026-12-10&tanggal_sampai=2026-12-01', $this->authHeader())
            ->assertStatus(422)
            ->assertJsonStructure(['message', 'errors' => ['tanggal_sampai']]);

        // Pencarian "%" tidak boleh mengembalikan semua data (karakter LIKE di-escape)
        $this->getJson('/api/titip-tabung?search='.urlencode('%'), $this->authHeader())
            ->assertStatus(200)
            ->assertJsonCount(0, 'data');
    }

    public function test_endpoint_tanpa_autentikasi_mengembalikan_401(): void
    {
        $this->getJson('/api/titip-tabung')->assertStatus(401);
        $this->postJson('/api/titip-tabung', $this->validPayload())->assertStatus(401);
        $this->getJson('/api/titip-tabung/ringkasan')->assertStatus(401);
        $this->getJson('/api/titip-tabung/1')->assertStatus(401);
        $this->putJson('/api/titip-tabung/1', $this->validPayload())->assertStatus(401);
        $this->deleteJson('/api/titip-tabung/1')->assertStatus(401);
        $this->postJson('/api/titip-tabung/1/pengambilan', ['jumlah' => 1])->assertStatus(401);
        $this->postJson('/api/titip-tabung/1/pengambilan/1/void', ['alasan' => 'Test'])->assertStatus(401);
        $this->postJson('/api/titip-tabung/1/batalkan')->assertStatus(401);
    }

    private function createTitipTransaction(int $quantity = 4, int $amount = 20000, int $paidAmount = 0): array
    {
        $response = $this->postJson('/api/transactions', [
            'customer_id' => $this->customer->id,
            'item_id' => $this->masterItem->id,
            'quantity' => $quantity,
            'amount' => $amount,
            'payment_method' => 'PARTIAL',
            'paid_amount' => $paidAmount,
            'fulfillment_type' => 'TITIP',
        ], $this->authHeader())
            ->assertStatus(201);

        $trxId = $response->json('data.id');
        $titip = TitipTabung::where('transaction_id', $trxId)->firstOrFail();

        return [$trxId, $titip];
    }

    public function test_pengambilan_dengan_pelunasan_penuh_melunasi_piutang_dan_menyelesaikan_titip(): void
    {
        [$trxId, $titip] = $this->createTitipTransaction(4, 20000, 0);
        $cashMethod = PaymentMethod::where('code', 'CASH')->firstOrFail();

        $this->postJson("/api/titip-tabung/{$titip->id}/pengambilan", [
            'jumlah' => 4,
            'tanggal_ambil' => now()->format('Y-m-d'),
            'payment' => [
                'amount' => 80000,
                'payment_method_id' => $cashMethod->id,
            ],
        ], $this->authHeader())
            ->assertStatus(201)
            ->assertJsonPath('data.jumlah_diambil', 4)
            ->assertJsonPath('data.status', 'selesai')
            ->assertJsonPath('data.receivable.status', 'PAID')
            ->assertJsonPath('data.receivable.paid_amount', 80000)
            ->assertJsonPath('data.receivable.remaining_amount', 0);

        $this->assertDatabaseHas('receivables', [
            'source_id' => $trxId,
            'status' => 'PAID',
            'paid_amount' => 80000,
            'remaining_amount' => 0,
        ]);

        $this->assertDatabaseHas('receivable_payments', [
            'amount' => 80000,
            'payment_method' => 'CASH',
        ]);
    }

    public function test_pembayaran_melebihi_sisa_piutang_pada_pengambilan_gagal_422_dan_rollback(): void
    {
        [$trxId, $titip] = $this->createTitipTransaction(4, 20000, 0);

        $this->postJson("/api/titip-tabung/{$titip->id}/pengambilan", [
            'jumlah' => 4,
            'tanggal_ambil' => now()->format('Y-m-d'),
            'payment' => [
                'amount' => 80001,
                'payment_method' => 'CASH',
            ],
        ], $this->authHeader())
            ->assertStatus(422)
            ->assertJsonStructure(['message', 'errors' => ['payment.amount']]);

        $titip->refresh();

        $this->assertSame(0, (int) $titip->jumlah_diambil);
        $this->assertSame('dititipkan', $titip->status->value);
        $this->assertDatabaseMissing('titip_tabung_pengambilan', [
            'titip_tabung_id' => $titip->id,
        ]);
        $this->assertDatabaseHas('receivables', [
            'source_id' => $trxId,
            'status' => 'UNPAID',
            'remaining_amount' => 80000,
        ]);
    }

    public function test_dashboard_pending_menampilkan_receivable_dan_outstanding_menampilkan_fulfillment_titip(): void
    {
        [$trxId, $titip] = $this->createTitipTransaction(3, 20000, 0);

        $pending = $this->getJson('/api/dashboard/pending-titip-kirim', $this->authHeader())
            ->assertStatus(200);

        $item = collect($pending->json('data'))->firstWhere('type', 'TITIP');

        $this->assertNotNull($item);
        $this->assertSame('UNPAID', $item['receivable']['status']);
        $this->assertSame(60000, $item['receivable']['remaining_amount']);

        $outstanding = $this->getJson('/api/dashboard/outstanding-payments', $this->authHeader())
            ->assertStatus(200);

        $receivable = collect($outstanding->json('data'))->firstWhere('source_id', $trxId);

        $this->assertNotNull($receivable);
        $this->assertSame('TITIP', $receivable['fulfillment']['type']);
        $this->assertSame($titip->id, $receivable['fulfillment']['id']);
        $this->assertSame('dititipkan', $receivable['fulfillment']['status']);
        $this->assertSame(3, $receivable['fulfillment']['jumlah']);
        $this->assertSame(3, $receivable['fulfillment']['sisa']);
    }
}
