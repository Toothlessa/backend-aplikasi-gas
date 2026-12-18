<?php

namespace App\Services;

use App\Enums\StatusPengiriman;
use App\Models\Pengiriman;
use App\Models\Transaction;
use App\Models\User;
use App\Repositories\PengirimanRepository;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;

class PengirimanService
{
    public function __construct(
        protected PengirimanRepository $repository,
        protected ReceivableService $receivableService
    ) {}

    public function list(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->repository->paginate($filters, $perPage);
    }

    public function findById(int $id): Pengiriman
    {
        $pengiriman = $this->repository->findById($id);

        if (! $pengiriman) {
            throw new HttpResponseException(response()->json([
                'message' => 'Data pengiriman tidak ditemukan.',
                'error' => 'PENGIRIMAN_NOT_FOUND',
            ], 404));
        }

        return $pengiriman;
    }

    public function create(array $data, ?User $user): Pengiriman
    {
        return DB::transaction(function () use ($data, $user) {
            $pengiriman = $this->repository->create([
                'transaction_id' => null,
                'customer_id' => (int) $data['customer_id'],
                'item_id' => (int) $data['item_id'],
                'tanggal_kirim' => $data['tanggal_kirim'] ?? Carbon::today('Asia/Jakarta')->toDateString(),
                'jumlah' => (int) $data['jumlah'],
                'jumlah_terkirim' => 0,
                'status' => StatusPengiriman::PENDING,
                'catatan' => $data['catatan'] ?? null,
                'user_id' => $user?->id,
            ]);

            return $pengiriman->fresh(['customer', 'masterItem', 'user']);
        });
    }

    public function createFromTransaction(Transaction $transaction, array $data, ?User $user): Pengiriman
    {
        return $this->repository->create([
            'transaction_id' => $transaction->id,
            'customer_id' => (int) $transaction->customer_id,
            'item_id' => (int) $transaction->item_id,
            'tanggal_kirim' => $data['tanggal_kirim'] ?? Carbon::today('Asia/Jakarta')->toDateString(),
            'jumlah' => (int) $transaction->quantity,
            'jumlah_terkirim' => 0,
            'status' => StatusPengiriman::PENDING,
            'catatan' => $transaction->description,
            'user_id' => $user?->id,
        ]);
    }

    public function synchronizeFromTransaction(Transaction $transaction): void
    {
        $pengiriman = $this->repository->findByTransactionIdForUpdate((int) $transaction->id);

        if (! $pengiriman) {
            return;
        }

        $jumlahTerkirim = (int) $pengiriman->jumlah_terkirim;
        $newQuantity = (int) $transaction->quantity;

        if ($jumlahTerkirim > 0) {
            if ((int) $transaction->customer_id !== (int) $pengiriman->customer_id) {
                $this->throwBusinessError(
                    'Customer tidak dapat diubah karena sudah ada pemenuhan pengiriman.',
                    ['customer_id' => ['Customer tidak dapat diubah setelah ada pemenuhan aktif.']]
                );
            }

            if ((int) $transaction->item_id !== (int) $pengiriman->item_id) {
                $this->throwBusinessError(
                    'Item tidak dapat diubah karena sudah ada pemenuhan pengiriman.',
                    ['item_id' => ['Item tidak dapat diubah setelah ada pemenuhan aktif.']]
                );
            }

            if ($newQuantity < $jumlahTerkirim) {
                $this->throwBusinessError(
                    'Jumlah transaksi tidak boleh lebih kecil dari jumlah yang sudah terkirim.',
                    ['quantity' => ["Jumlah transaksi minimal {$jumlahTerkirim} sesuai jumlah yang sudah terkirim."]]
                );
            }
        }

        $status = $pengiriman->status === StatusPengiriman::DIBATALKAN
            ? StatusPengiriman::DIBATALKAN
            : StatusPengiriman::fromJumlah($jumlahTerkirim, $newQuantity);

        $this->repository->update($pengiriman, [
            'customer_id' => (int) $transaction->customer_id,
            'item_id' => (int) $transaction->item_id,
            'jumlah' => $newQuantity,
            'status' => $status,
        ]);
    }

    public function catatPemenuhan(int $id, array $data, ?User $user): Pengiriman
    {
        return DB::transaction(function () use ($id, $data, $user) {
            $pengiriman = $this->findLockedByIdOrFail($id);

            if (! $pengiriman->status->canRecordFulfillment()) {
                $this->throwBusinessError(
                    'Pemenuhan tidak dapat dicatat pada status '.$pengiriman->status->label().'.',
                    ['status' => ['Pemenuhan hanya dapat dicatat saat status pending atau sebagian.']]
                );
            }

            $jumlah = (int) $data['jumlah'];
            $sisa = $pengiriman->sisa;

            if ($jumlah < 1 || $jumlah > $sisa) {
                $this->throwBusinessError(
                    "Jumlah pemenuhan tidak valid. Sisa pengiriman yang tersedia adalah {$sisa}.",
                    ['jumlah' => ["Jumlah pemenuhan maksimal {$sisa} sesuai sisa pengiriman."]]
                );
            }

            $today = Carbon::today('Asia/Jakarta');
            $tanggalPemenuhan = isset($data['tanggal_pemenuhan']) && $data['tanggal_pemenuhan'] !== null
                ? Carbon::parse($data['tanggal_pemenuhan'])->startOfDay()
                : $today->copy();
            $tanggalKirim = Carbon::parse($pengiriman->tanggal_kirim)->startOfDay();

            if ($tanggalPemenuhan->lt($tanggalKirim)) {
                $this->throwBusinessError(
                    'Tanggal pemenuhan tidak boleh sebelum tanggal kirim.',
                    ['tanggal_pemenuhan' => ['Tanggal pemenuhan tidak boleh sebelum tanggal kirim.']]
                );
            }

            if ($tanggalPemenuhan->gt($today)) {
                $this->throwBusinessError(
                    'Tanggal pemenuhan tidak boleh di masa depan.',
                    ['tanggal_pemenuhan' => ['Tanggal pemenuhan tidak boleh di masa depan.']]
                );
            }

            $this->repository->createPemenuhan([
                'pengiriman_id' => $pengiriman->id,
                'jumlah' => $jumlah,
                'tanggal_pemenuhan' => $tanggalPemenuhan->toDateString(),
                'catatan' => $data['catatan'] ?? null,
                'user_id' => $user?->id,
            ]);

            $totalTerkirim = $this->repository->sumActivePemenuhan($pengiriman->id);
            $status = StatusPengiriman::fromJumlah($totalTerkirim, (int) $pengiriman->jumlah);

            $updated = $this->repository->update($pengiriman, [
                'jumlah_terkirim' => $totalTerkirim,
                'status' => $status,
            ]);

            if (! empty($data['payment'])) {
                $this->receivableService->addPaymentForTransaction(
                    (int) $pengiriman->transaction_id,
                    array_merge($data['payment'], [
                        'payment_date' => $tanggalPemenuhan->toDateString(),
                    ]),
                    $user
                );
            }

            return $updated->fresh(['customer', 'masterItem', 'user', 'pemenuhan.user', 'transaction.receivables']);
        });
    }

    public function voidPemenuhan(int $id, int $pemenuhanId, string $alasan, ?User $user): Pengiriman
    {
        return DB::transaction(function () use ($id, $pemenuhanId, $alasan, $user) {
            $pengiriman = $this->findLockedByIdOrFail($id);
            $pemenuhan = $this->repository->findPemenuhanByIdForUpdate($pengiriman->id, $pemenuhanId);

            if (! $pemenuhan) {
                throw new HttpResponseException(response()->json([
                    'message' => 'Data pemenuhan pengiriman tidak ditemukan.',
                    'error' => 'PEMENUHAN_NOT_FOUND',
                ], 404));
            }

            if ($pemenuhan->is_void) {
                $this->throwBusinessError(
                    'Pemenuhan ini sudah pernah di-void sebelumnya.',
                    ['pemenuhan' => ['Pemenuhan yang sudah di-void tidak dapat di-void lagi.']]
                );
            }

            $this->repository->voidPemenuhan($pemenuhan, [
                'voided_at' => Carbon::now(),
                'void_reason' => $alasan,
                'voided_by' => $user?->id,
            ]);

            $totalTerkirim = $this->repository->sumActivePemenuhan($pengiriman->id);
            $status = $pengiriman->status === StatusPengiriman::DIBATALKAN
                ? StatusPengiriman::DIBATALKAN
                : StatusPengiriman::fromJumlah($totalTerkirim, (int) $pengiriman->jumlah);

            $updated = $this->repository->update($pengiriman, [
                'jumlah_terkirim' => $totalTerkirim,
                'status' => $status,
            ]);

            return $updated->fresh(['customer', 'masterItem', 'user', 'pemenuhan.user']);
        });
    }

    public function batalkan(int $id): Pengiriman
    {
        return DB::transaction(function () use ($id) {
            $pengiriman = $this->findLockedByIdOrFail($id);

            if (! $pengiriman->status->canBeCancelled()) {
                $this->throwBusinessError(
                    'Pengiriman tidak dapat dibatalkan pada status '.$pengiriman->status->label().'.',
                    ['status' => ['Pengiriman sudah selesai atau dibatalkan.']]
                );
            }

            if ((int) $pengiriman->jumlah_terkirim > 0 || $this->repository->sumActivePemenuhan($pengiriman->id) > 0) {
                $this->throwBusinessError(
                    'Pengiriman tidak dapat dibatalkan karena sudah ada pemenuhan aktif.',
                    ['jumlah_terkirim' => ['Pembatalan hanya diizinkan jika belum ada pemenuhan aktif.']]
                );
            }

            $updated = $this->repository->update($pengiriman, [
                'status' => StatusPengiriman::DIBATALKAN,
            ]);

            return $updated->fresh(['customer', 'masterItem', 'user', 'pemenuhan.user']);
        });
    }

    public function voidForTransaction(int $transactionId): void
    {
        $pengiriman = $this->repository->findByTransactionIdForUpdate($transactionId);

        if (! $pengiriman || $pengiriman->status === StatusPengiriman::VOID) {
            return;
        }

        $this->repository->update($pengiriman, [
            'status' => StatusPengiriman::VOID,
        ]);
    }

    protected function findLockedByIdOrFail(int $id): Pengiriman
    {
        $pengiriman = $this->repository->findByIdForUpdate($id);

        if (! $pengiriman) {
            throw new HttpResponseException(response()->json([
                'message' => 'Data pengiriman tidak ditemukan.',
                'error' => 'PENGIRIMAN_NOT_FOUND',
            ], 404));
        }

        return $pengiriman;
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
