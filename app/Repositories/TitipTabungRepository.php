<?php

namespace App\Repositories;

use App\Enums\StatusTitipTabung;
use App\Models\TitipTabung;
use App\Models\TitipTabungPengambilan;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class TitipTabungRepository
{
    public function paginate(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = TitipTabung::query()
            ->with(['customer', 'masterItem', 'user', 'transaction.receivables'])
            ->orderByDesc('tanggal_titip')
            ->orderByDesc('id');

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['tanggal_dari'])) {
            $query->whereDate('tanggal_titip', '>=', $filters['tanggal_dari']);
        }

        if (! empty($filters['tanggal_sampai'])) {
            $query->whereDate('tanggal_titip', '<=', $filters['tanggal_sampai']);
        }

        if (! empty($filters['search'])) {
            $search = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $filters['search']);
            $query->whereHas('customer', function ($q) use ($search) {
                $q->where('customer_name', 'like', '%'.$search.'%');
            });
        }

        return $query->paginate($perPage);
    }

    public function findById(int $id): ?TitipTabung
    {
        return TitipTabung::with(['customer', 'masterItem', 'user', 'pengambilan.user', 'transaction.receivables'])->find($id);
    }

    public function findByIdForUpdate(int $id): ?TitipTabung
    {
        return TitipTabung::whereKey($id)->lockForUpdate()->first();
    }

    public function findByTransactionIdForUpdate(int $transactionId): ?TitipTabung
    {
        return TitipTabung::where('transaction_id', $transactionId)
            ->lockForUpdate()
            ->first();
    }

    public function create(array $data): TitipTabung
    {
        return TitipTabung::create($data);
    }

    public function update(TitipTabung $titipTabung, array $data): TitipTabung
    {
        $titipTabung->fill($data);
        $titipTabung->save();

        return $titipTabung;
    }

    public function delete(TitipTabung $titipTabung): bool
    {
        return (bool) $titipTabung->delete();
    }

    public function createPengambilan(array $data): TitipTabungPengambilan
    {
        return TitipTabungPengambilan::create($data);
    }

    public function findPengambilanByIdForUpdate(int $titipTabungId, int $pengambilanId): ?TitipTabungPengambilan
    {
        return TitipTabungPengambilan::where('titip_tabung_id', $titipTabungId)
            ->whereKey($pengambilanId)
            ->lockForUpdate()
            ->first();
    }

    public function voidPengambilan(TitipTabungPengambilan $pengambilan, array $data): TitipTabungPengambilan
    {
        $pengambilan->fill($data);
        $pengambilan->save();

        return $pengambilan;
    }

    public function sumActivePengambilan(int $titipTabungId): int
    {
        return (int) TitipTabungPengambilan::where('titip_tabung_id', $titipTabungId)
            ->whereNull('voided_at')
            ->sum('jumlah');
    }

    public function getEarliestActiveTanggalAmbil(int $titipTabungId): ?string
    {
        $minDate = TitipTabungPengambilan::where('titip_tabung_id', $titipTabungId)
            ->whereNull('voided_at')
            ->min('tanggal_ambil');

        return $minDate ? (string) $minDate : null;
    }

    public function getPending(): Collection
    {
        return TitipTabung::query()
            ->with(['customer', 'masterItem', 'transaction.receivables'])
            ->whereIn('status', [
                StatusTitipTabung::DITITIPKAN->value,
                StatusTitipTabung::SEBAGIAN->value,
            ])
            ->whereDoesntHave('transaction', function ($query) {
                $query->where('status', 'VOID');
            })
            ->whereColumn('jumlah_diambil', '<', 'jumlah')
            ->orderBy('tanggal_titip')
            ->orderBy('id')
            ->get();
    }

    public function getRingkasan(): Collection
    {
        return DB::table('titip_tabung as tt')
            ->join('master_items as mi', 'mi.id', '=', 'tt.item_id')
            ->leftJoin('transactions as trx', 'trx.id', '=', 'tt.transaction_id')
            ->whereNull('tt.deleted_at')
            ->whereIn('tt.status', [
                StatusTitipTabung::DITITIPKAN->value,
                StatusTitipTabung::SEBAGIAN->value,
            ])
            ->where(function ($query) {
                $query->whereNull('trx.id')
                    ->orWhere('trx.status', '!=', 'VOID');
            })
            ->select([
                'tt.item_id',
                'mi.item_name',
                'mi.item_code',
                DB::raw('SUM(tt.jumlah) as total_jumlah'),
                DB::raw('SUM(tt.jumlah - tt.jumlah_diambil) as total_sisa'),
                DB::raw('COUNT(tt.id) as total_transaksi'),
            ])
            ->groupBy('tt.item_id', 'mi.item_name', 'mi.item_code')
            ->orderBy('mi.item_name')
            ->get();
    }
}
