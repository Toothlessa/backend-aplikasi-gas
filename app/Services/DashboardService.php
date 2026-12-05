<?php

namespace App\Services;

use App\Repositories\TitipTabungRepository;

class DashboardService
{
    public function __construct(
        protected ReceivableService $receivableService,
        protected TitipTabungRepository $titipTabungRepository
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
        $items = $this->titipTabungRepository->getPending();

        if ($customerId) {
            $items = $items->where('customer_id', $customerId)->values();
        }

        return [
            'summary' => [
                'total_active' => $items->count(),
                'total_remaining' => (int) $items->sum(fn ($item) => $item->sisa),
                'pengiriman_active' => 0,
                'pengiriman_remaining' => 0,
            ],
            'items' => $items,
        ];
    }
}
