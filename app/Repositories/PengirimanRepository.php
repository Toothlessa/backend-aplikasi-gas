<?php

namespace App\Repositories;

use App\Enums\StatusPengiriman;
use App\Models\Pengiriman;
use App\Models\PengirimanPemenuhan;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class PengirimanRepository
{
    public function paginate(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = Pengiriman::query()
            ->with(['customer', 'masterItem', 'user', 'transaction.receivables'])
            ->orderByDesc('tanggal_kirim')
            ->orderByDesc('id');

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['customer_id'])) {
            $query->where('customer_id', $filters['customer_id']);
        }

        if (! empty($filters['tanggal_dari'])) {
            $query->whereDate('tanggal_kirim', '>=', $filters['tanggal_dari']);
        }

        if (! empty($filters['tanggal_sampai'])) {
            $query->whereDate('tanggal_kirim', '<=', $filters['tanggal_sampai']);
        }

        if (! empty($filters['search'])) {
            $search = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $filters['search']);
            $query->whereHas('customer', function ($q) use ($search) {
                $q->where('customer_name', 'like', '%'.$search.'%');
            });
        }

        return $query->paginate($perPage);
    }

    public function findById(int $id): ?Pengiriman
    {
        return Pengiriman::with(['customer', 'masterItem', 'user', 'pemenuhan.user', 'transaction.receivables'])
            ->find($id);
    }

    public function findByIdForUpdate(int $id): ?Pengiriman
    {
        return Pengiriman::whereKey($id)->lockForUpdate()->first();
    }

    public function findByTransactionIdForUpdate(int $transactionId): ?Pengiriman
    {
        return Pengiriman::where('transaction_id', $transactionId)
            ->lockForUpdate()
            ->first();
    }

    public function create(array $data): Pengiriman
    {
        return Pengiriman::create($data);
    }

    public function update(Pengiriman $pengiriman, array $data): Pengiriman
    {
        $pengiriman->fill($data);
        $pengiriman->save();

        return $pengiriman;
    }

    public function createPemenuhan(array $data): PengirimanPemenuhan
    {
        return PengirimanPemenuhan::create($data);
    }

    public function findPemenuhanByIdForUpdate(int $pengirimanId, int $pemenuhanId): ?PengirimanPemenuhan
    {
        return PengirimanPemenuhan::where('pengiriman_id', $pengirimanId)
            ->whereKey($pemenuhanId)
            ->lockForUpdate()
            ->first();
    }

    public function voidPemenuhan(PengirimanPemenuhan $pemenuhan, array $data): PengirimanPemenuhan
    {
        $pemenuhan->fill($data);
        $pemenuhan->save();

        return $pemenuhan;
    }

    public function sumActivePemenuhan(int $pengirimanId): int
    {
        return (int) PengirimanPemenuhan::where('pengiriman_id', $pengirimanId)
            ->whereNull('voided_at')
            ->sum('jumlah');
    }

    public function getPending(): Collection
    {
        return Pengiriman::query()
            ->with(['customer', 'masterItem', 'transaction.receivables'])
            ->whereIn('status', [
                StatusPengiriman::PENDING->value,
                StatusPengiriman::SEBAGIAN->value,
            ])
            ->whereDoesntHave('transaction', function ($query) {
                $query->where('status', 'VOID');
            })
            ->whereColumn('jumlah_terkirim', '<', 'jumlah')
            ->orderBy('tanggal_kirim')
            ->orderBy('id')
            ->get();
    }
}
