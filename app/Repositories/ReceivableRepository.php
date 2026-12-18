<?php

namespace App\Repositories;

use App\Models\Receivable;
use App\Models\Transaction;
use Illuminate\Database\Eloquent\Collection;

class ReceivableRepository
{
    public function createReceivableTransaction(array $data): Receivable
    {
        return Receivable::create($data);
    }

    public function createForSource($source, array $data): Receivable
    {
        return $source->receivables()->create($data);
    }

    public function updateReceivableTransaction(Receivable $receivable, array $data): Receivable
    {
        $receivable->fill($data);
        $receivable->save();

        return $receivable;
    }

    public function getReceivableById(int $receivableId): ?Receivable
    {
        return Receivable::with(['customer', 'receivableItems.masterItem', 'receivablePayment'])
            ->find($receivableId);
    }

    public function getReceivableByIdForUpdate(int $receivableId): ?Receivable
    {
        return Receivable::whereKey($receivableId)
            ->lockForUpdate()
            ->first();
    }

    public function getReceivableByTransactionId(int $transactionId): ?Receivable
    {
        return Receivable::where('source_id', $transactionId)
            ->where('source_type', (new Transaction)->getMorphClass())
            ->first();
    }

    public function getAll(?string $status = null, ?int $customerId = null): Collection
    {
        $query = Receivable::with(['customer', 'source', 'receivableItems.masterItem', 'receivablePayment'])
            ->orderByDesc('invoice_date');

        if ($status) {
            $query->where('status', strtoupper($status));
        }

        if ($customerId) {
            $query->where('customer_id', $customerId);
        }

        return $query->get();
    }

    public function getByCustomerId(int $customerId): Collection
    {
        return Receivable::with(['customer', 'receivableItems.masterItem', 'receivablePayment'])
            ->where('customer_id', $customerId)
            ->orderByDesc('invoice_date')
            ->get();
    }

    public function getOutstanding(?int $customerId = null, ?string $status = null): Collection
    {
        $status = $status ? strtoupper($status) : null;

        $query = Receivable::with(['customer', 'source', 'receivableItems.masterItem', 'receivablePayment'])
            ->where('remaining_amount', '>', 0)
            ->whereNotIn('status', ['VOID', 'CANCELLED'])
            ->whereDoesntHave('source', function ($query) {
                $query->where('status', 'VOID');
            })
            ->orderByDesc('invoice_date');

        if ($status && in_array($status, ['UNPAID', 'PARTIAL'], true)) {
            $query->where('status', $status);
        } else {
            $query->whereIn('status', ['UNPAID', 'PARTIAL']);
        }

        if ($customerId) {
            $query->where('customer_id', $customerId);
        }

        return $query->get();
    }

    public function getSummary(): array
    {
        return [
            'total_receivable'  => (int) Receivable::sum('total_amount'),
            'total_paid'        => (int) Receivable::sum('paid_amount'),
            'total_outstanding' => (int) Receivable::sum('remaining_amount'),
            'count_total'       => Receivable::count(),
            'count_unpaid'      => Receivable::where('status', 'UNPAID')->count(),
            'count_partial'     => Receivable::where('status', 'PARTIAL')->count(),
            'count_paid'        => Receivable::where('status', 'PAID')->count(),
        ];
    }

    public function getLastInvoiceNumber(): ?Receivable
    {
        return Receivable::orderBy('invoice_number', 'desc')
            ->lockForUpdate()
            ->first();
    }
}
