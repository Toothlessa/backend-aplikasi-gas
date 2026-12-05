<?php

namespace App\Services;

use App\Models\Pengiriman;
use App\Repositories\PengirimanRepository;
use App\Repositories\TitipTabungRepository;

class DashboardService
{
    public function __construct(
        protected ReceivableService $receivableService,
        protected TitipTabungRepository $titipTabungRepository,
        protected PengirimanRepository $pengirimanRepository
    ) {}

    public function getOutstandingPayments(?string $status = null, ?int $customerId = null): array
    {
        $receivables = $this->receivableService->getOutstanding($customerId, $status);

        return [
            'summary' => [
                'total_outstanding' => (int) $receivables->sum('remaining_amount'),
                'total_amount' => (int) $receivables->sum('total_amount'),
                'total_paid' => (int) $receivables->sum('paid_amount'),
                'count' => $receivables->count(),
                'count_unpaid' => $receivables->where('status', 'UNPAID')->count(),
                'count_partial' => $receivables->where('status', 'PARTIAL')->count(),
            ],
            'items' => $receivables,
        ];
    }

    public function getPendingTitipKirim(?int $customerId = null): array
    {
        $titipItems = $this->titipTabungRepository->getPending();
        $pengirimanItems = $this->pengirimanRepository->getPending();

        if ($customerId) {
            $titipItems = $titipItems->where('customer_id', $customerId)->values();
            $pengirimanItems = $pengirimanItems->where('customer_id', $customerId)->values();
        }

        $merged = $titipItems->concat($pengirimanItems)
            ->sortBy(function ($item) {
                $date = $item instanceof Pengiriman ? $item->tanggal_kirim : $item->tanggal_titip;

                return ($date?->format('Y-m-d') ?? '9999-12-31').'-'.str_pad((string) $item->id, 10, '0', STR_PAD_LEFT);
            })
            ->values();

        $titipRemaining = (int) $titipItems->sum(fn ($item) => $item->sisa);
        $pengirimanRemaining = (int) $pengirimanItems->sum(fn ($item) => $item->sisa);

        return [
            'summary' => [
                'titip_active' => $titipItems->count(),
                'titip_remaining' => $titipRemaining,
                'pengiriman_active' => $pengirimanItems->count(),
                'pengiriman_remaining' => $pengirimanRemaining,
                'total_active' => $merged->count(),
                'total_remaining' => $titipRemaining + $pengirimanRemaining,
            ],
            'items' => $merged,
        ];
    }
}