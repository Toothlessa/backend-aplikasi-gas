<?php

namespace App\Services;

use App\Enums\StatusTitipTabung;
use App\Models\TitipTabung;
use App\Models\Transaction;
use App\Models\User;
use App\Repositories\TitipTabungRepository;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class TitipTabungService
{
    public function __construct(
        protected TitipTabungRepository $repository,
        protected ReceivableService $receivableService
    ) {}

    public function list(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->repository->paginate($filters, $perPage);
    }

    public function findById(int $id): TitipTabung
    {
        $titipTabung = $this->repository->findById($id);

        if (! $titipTabung) {
            throw new HttpResponseException(response()->json([
                'message' => 'Data titip tabung tidak ditemukan.',
                'error' => 'TITIP_TABUNG_NOT_FOUND',
            ], 404));
        }

        return $titipTabung;
    }

    public function create(array $data, ?User $user): TitipTabung
    {
        return DB::transaction(function () use ($data, $user) {
            $payload = [
                'customer_id' => (int) $data['customer_id'],
                'item_id' => (int) $data['item_id'],
                'jumlah' => (int) $data['jumlah'],
                'jumlah_diambil' => 0,
                'tanggal_titip' => $data['tanggal_titip'],
                'status' => StatusTitipTabung::DITITIPKAN,
                'biaya' => $data['biaya'] ?? 0,
                'catatan' => $data['catatan'] ?? null,
                'user_id' => $user?->id,
            ];

            $titipTabung = $this->repository->create($payload);

            return $titipTabung->fresh(['customer', 'masterItem', 'user']);
        });
    }

    public function createFromTransaction(Transaction $transaction, array $data, ?User $user): TitipTabung
    {
        $payload = [
            'transaction_id' => $transaction->id,
            'customer_id' => (int) $transaction->customer_id,
            'item_id' => (int) $transaction->item_id,
            'jumlah' => (int) $transaction->quantity,
            'jumlah_diambil' => 0,
            'tanggal_titip' => Carbon::today('Asia/Jakarta')->toDateString(),
            'status' => StatusTitipTabung::DITITIPKAN,
            'biaya' => $data['biaya'] ?? 0,
            'catatan' => $transaction->description,
            'user_id' => $user?->id,
        ];

        $titipTabung = $this->repository->create($payload);

        return $titipTabung->fresh(['customer', 'masterItem', 'user']);
    }

    public function synchronizeFromTransaction(Transaction $transaction): void
    {
        $titipTabung = $this->repository->findByTransactionIdForUpdate((int) $transaction->id);

        if (! $titipTabung) {
            return;
        }

        if ($titipTabung->status === StatusTitipTabung::DIBATALKAN) {
            return;
        }

        $jumlahDiambil = (int) $titipTabung->jumlah_diambil;
        $newJumlah = (int) $transaction->quantity;

        if ($jumlahDiambil > 0) {
            if ((int) $transaction->customer_id !== (int) $titipTabung->customer_id) {
                $this->throwBusinessError(
                    'Pelanggan transaksi tidak dapat diubah karena sudah ada pengambilan titip tabung.',
                    ['customer_id' => ['Pelanggan tidak dapat diubah setelah ada pengambilan titip tabung aktif.']]
                );
            }

            if ((int) $transaction->item_id !== (int) $titipTabung->item_id) {
                $this->throwBusinessError(
                    'Item transaksi tidak dapat diubah karena sudah ada pengambilan titip tabung.',
                    ['item_id' => ['Item tidak dapat diubah setelah ada pengambilan titip tabung aktif.']]
                );
            }

            if ($newJumlah < $jumlahDiambil) {
                $this->throwBusinessError(
                    'Jumlah transaksi tidak boleh kurang dari jumlah tabung yang sudah diambil.',
                    ['quantity' => ["Jumlah minimal {$jumlahDiambil} sesuai jumlah yang sudah diambil."]]
                );
            }
        }

        $this->repository->update($titipTabung, [
            'customer_id' => (int) $transaction->customer_id,
            'item_id' => (int) $transaction->item_id,
            'jumlah' => $newJumlah,
            'status' => StatusTitipTabung::fromJumlah($jumlahDiambil, $newJumlah),
            'catatan' => $transaction->description,
        ]);
    }

    public function update(int $id, array $data): TitipTabung
    {
        return DB::transaction(function () use ($id, $data) {
            $titipTabung = $this->findLockedByIdOrFail($id);

            if (! $titipTabung->status->canBeEdited()) {
                $this->throwBusinessError(
                    'Data titip tabung hanya dapat diubah saat berstatus dititipkan atau diambil sebagian.',
                    ['status' => ['Data titip tabung tidak dapat diubah pada status '.$titipTabung->status->label().'.']]
                );
            }

            $jumlahDiambil = (int) $titipTabung->jumlah_diambil;
            $newJumlah = (int) $data['jumlah'];

            if ($newJumlah < $jumlahDiambil) {
                $this->throwBusinessError(
                    'Jumlah tabung tidak boleh kurang dari jumlah yang sudah diambil.',
                    ['jumlah' => ["Jumlah tabung minimal {$jumlahDiambil} sesuai jumlah yang sudah diambil."]]
                );
            }

            if ($jumlahDiambil > 0) {
                if ((int) $data['customer_id'] !== (int) $titipTabung->customer_id) {
                    $this->throwBusinessError(
                        'Pelanggan tidak dapat diubah karena sudah ada pengambilan aktif.',
                        ['customer_id' => ['Pelanggan tidak dapat diubah setelah ada pengambilan aktif.']]
                    );
                }

                if ((int) $data['item_id'] !== (int) $titipTabung->item_id) {
                    $this->throwBusinessError(
                        'Jenis tabung tidak dapat diubah karena sudah ada pengambilan aktif.',
                        ['item_id' => ['Jenis tabung tidak dapat diubah setelah ada pengambilan aktif.']]
                    );
                }

                $earliestTanggalAmbil = $this->repository->getEarliestActiveTanggalAmbil($titipTabung->id);

                if ($earliestTanggalAmbil !== null) {
                    $newTanggalTitip = Carbon::parse($data['tanggal_titip'])->startOfDay();
                    $earliestAmbil = Carbon::parse($earliestTanggalAmbil)->startOfDay();

                    if ($newTanggalTitip->gt($earliestAmbil)) {
                        $this->throwBusinessError(
                            'Tanggal titip tidak boleh lebih besar dari tanggal pengambilan paling awal.',
                            ['tanggal_titip' => ['Tanggal titip tidak boleh melebihi tanggal pengambilan paling awal ('.$earliestAmbil->toDateString().').']]
                        );
                    }
                }
            }

            $biaya = array_key_exists('biaya', $data)
                ? ($data['biaya'] ?? 0)
                : $titipTabung->biaya;

            $payload = [
                'customer_id' => (int) $data['customer_id'],
                'item_id' => (int) $data['item_id'],
                'jumlah' => $newJumlah,
                'tanggal_titip' => $data['tanggal_titip'],
                'status' => StatusTitipTabung::fromJumlah($jumlahDiambil, $newJumlah),
                'biaya' => $biaya,
                'catatan' => array_key_exists('catatan', $data) ? $data['catatan'] : $titipTabung->catatan,
            ];

            $updated = $this->repository->update($titipTabung, $payload);

            return $updated->fresh(['customer', 'masterItem', 'user', 'pengambilan.user']);
        });
    }

    public function catatPengambilan(int $id, array $data, ?User $user): TitipTabung
    {
        return DB::transaction(function () use ($id, $data, $user) {
            $titipTabung = $this->findLockedByIdOrFail($id);

            if (! $titipTabung->status->canRecordPickup()) {
                $this->throwBusinessError(
                    'Pengambilan tidak dapat dicatat pada status '.$titipTabung->status->label().'.',
                    ['status' => ['Pengambilan hanya dapat dicatat saat status dititipkan atau sebagian.']]
                );
            }

            $jumlahAmbil = (int) $data['jumlah'];
            $sisa = $titipTabung->sisa;

            if ($jumlahAmbil < 1 || $jumlahAmbil > $sisa) {
                $this->throwBusinessError(
                    "Jumlah pengambilan tidak valid. Sisa tabung yang tersedia adalah {$sisa}.",
                    ['jumlah' => ["Jumlah pengambilan maksimal {$sisa} sesuai sisa tabung yang tersedia."]]
                );
            }

            $today = Carbon::today('Asia/Jakarta');
            $tanggalAmbil = isset($data['tanggal_ambil']) && $data['tanggal_ambil'] !== null
                ? Carbon::parse($data['tanggal_ambil'])->startOfDay()
                : $today->copy();
            $tanggalTitip = Carbon::parse($titipTabung->tanggal_titip)->startOfDay();

            if ($tanggalAmbil->lt($tanggalTitip)) {
                $this->throwBusinessError(
                    'Tanggal ambil tidak boleh sebelum tanggal titip.',
                    ['tanggal_ambil' => ['Tanggal ambil tidak boleh sebelum tanggal titip.']]
                );
            }

            if ($tanggalAmbil->gt($today)) {
                $this->throwBusinessError(
                    'Tanggal ambil tidak boleh di masa depan.',
                    ['tanggal_ambil' => ['Tanggal ambil tidak boleh di masa depan.']]
                );
            }

            $this->repository->createPengambilan([
                'titip_tabung_id' => $titipTabung->id,
                'jumlah' => $jumlahAmbil,
                'tanggal_ambil' => $tanggalAmbil->toDateString(),
                'catatan' => $data['catatan'] ?? null,
                'user_id' => $user?->id,
            ]);

            $totalDiambil = $this->repository->sumActivePengambilan($titipTabung->id);
            $newStatus = StatusTitipTabung::fromJumlah($totalDiambil, (int) $titipTabung->jumlah);

            $updated = $this->repository->update($titipTabung, [
                'jumlah_diambil' => $totalDiambil,
                'status' => $newStatus,
            ]);

            if (! empty($data['payment'])) {
                $this->receivableService->addPaymentForTransaction(
                    (int) $titipTabung->transaction_id,
                    array_merge($data['payment'], [
                        'payment_date' => $tanggalAmbil->toDateString(),
                    ]),
                    $user
                );
            }

            return $updated->fresh(['customer', 'masterItem', 'user', 'pengambilan.user', 'transaction.receivables']);
        });
    }

    public function voidPengambilan(int $id, int $pengambilanId, string $alasan, ?User $user): TitipTabung
    {
        return DB::transaction(function () use ($id, $pengambilanId, $alasan, $user) {
            $titipTabung = $this->findLockedByIdOrFail($id);
            $pengambilan = $this->repository->findPengambilanByIdForUpdate($titipTabung->id, $pengambilanId);

            if (! $pengambilan) {
                throw new HttpResponseException(response()->json([
                    'message' => 'Data pengambilan titip tabung tidak ditemukan.',
                    'error' => 'PENGAMBILAN_NOT_FOUND',
                ], 404));
            }

            if ($pengambilan->is_void) {
                $this->throwBusinessError(
                    'Pengambilan ini sudah pernah di-void sebelumnya.',
                    ['pengambilan' => ['Pengambilan yang sudah di-void tidak dapat di-void lagi.']]
                );
            }

            $this->repository->voidPengambilan($pengambilan, [
                'voided_at' => Carbon::now(),
                'void_reason' => $alasan,
                'voided_by' => $user?->id,
            ]);

            $totalDiambil = $this->repository->sumActivePengambilan($titipTabung->id);
            $newStatus = $titipTabung->status === StatusTitipTabung::DIBATALKAN
                ? StatusTitipTabung::DIBATALKAN
                : StatusTitipTabung::fromJumlah($totalDiambil, (int) $titipTabung->jumlah);

            $updated = $this->repository->update($titipTabung, [
                'jumlah_diambil' => $totalDiambil,
                'status' => $newStatus,
            ]);

            return $updated->fresh(['customer', 'masterItem', 'user', 'pengambilan.user']);
        });
    }

    public function batalkan(int $id): TitipTabung
    {
        return DB::transaction(function () use ($id) {
            $titipTabung = $this->findLockedByIdOrFail($id);

            if ($titipTabung->status === StatusTitipTabung::DIBATALKAN) {
                $this->throwBusinessError(
                    'Titip tabung sudah berstatus dibatalkan.',
                    ['status' => ['Titip tabung sudah berstatus dibatalkan.']]
                );
            }

            if ((int) $titipTabung->jumlah_diambil > 0) {
                $this->throwBusinessError(
                    'Titip tabung tidak dapat dibatalkan karena sudah ada pengambilan aktif.',
                    ['jumlah_diambil' => ['Pembatalan hanya diizinkan jika belum ada pengambilan aktif (jumlah_diambil = 0).']]
                );
            }

            $updated = $this->repository->update($titipTabung, [
                'status' => StatusTitipTabung::DIBATALKAN,
            ]);

            return $updated->fresh(['customer', 'masterItem', 'user', 'pengambilan.user']);
        });
    }

    public function delete(int $id): void
    {
        DB::transaction(function () use ($id) {
            $titipTabung = $this->findLockedByIdOrFail($id);

            if (! $titipTabung->status->canBeDeleted() || (int) $titipTabung->jumlah_diambil > 0) {
                $this->throwBusinessError(
                    'Data titip tabung tidak dapat dihapus karena masih memiliki pengambilan aktif atau status tidak valid.',
                    ['status' => ['Data hanya dapat dihapus jika tidak ada pengambilan aktif (status dititipkan atau dibatalkan).']]
                );
            }

            $this->repository->delete($titipTabung);
        });
    }

    public function ringkasan(): Collection
    {
        return $this->repository->getRingkasan();
    }

    public function voidForTransaction(int $transactionId): void
    {
        $titipTabung = $this->repository->findByTransactionIdForUpdate($transactionId);

        if (! $titipTabung || $titipTabung->status === StatusTitipTabung::VOID) {
            return;
        }

        $this->repository->update($titipTabung, [
            'status' => StatusTitipTabung::VOID,
        ]);
    }

    protected function findLockedByIdOrFail(int $id): TitipTabung
    {
        $titipTabung = $this->repository->findByIdForUpdate($id);

        if (! $titipTabung) {
            throw new HttpResponseException(response()->json([
                'message' => 'Data titip tabung tidak ditemukan.',
                'error' => 'TITIP_TABUNG_NOT_FOUND',
            ], 404));
        }

        return $titipTabung;
    }

    /**
     * @param  array<string, list<string>>  $errors
     */
    protected function throwBusinessError(string $message, array $errors): never
    {
        throw new HttpResponseException(response()->json([
            'message' => $message,
            'errors' => $errors,
        ], 422));
    }
}
