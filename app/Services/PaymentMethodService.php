<?php

namespace App\Services;

use App\Models\PaymentMethod;
use App\Repositories\PaymentMethodRepository;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Exceptions\HttpResponseException;

class PaymentMethodService
{
    public function __construct(
        protected PaymentMethodRepository $repository
    ) {}

    public function list(bool $activeOnly = false): Collection
    {
        return $this->repository->getAll($activeOnly);
    }

    public function create(array $data): PaymentMethod
    {
        $code = $this->normalizeCode($data['code']);

        if ($this->repository->codeExists($code)) {
            $this->throwDuplicateCode();
        }

        return $this->repository->create([
            'code' => $code,
            'name' => $data['name'],
            'is_active' => $data['is_active'] ?? true,
            'sort_order' => $data['sort_order'] ?? 0,
        ]);
    }

    public function update(int $id, array $data): PaymentMethod
    {
        $paymentMethod = $this->findByIdOrFail($id);
        $code = $this->normalizeCode($data['code']);

        if ($this->repository->codeExists($code, $paymentMethod->id)) {
            $this->throwDuplicateCode();
        }

        return $this->repository->update($paymentMethod, [
            'code' => $code,
            'name' => $data['name'],
            'is_active' => $data['is_active'] ?? $paymentMethod->is_active,
            'sort_order' => $data['sort_order'] ?? $paymentMethod->sort_order,
        ]);
    }

    public function deactivate(int $id): PaymentMethod
    {
        $paymentMethod = $this->findByIdOrFail($id);

        if (! $paymentMethod->is_active) {
            return $paymentMethod;
        }

        return $this->repository->update($paymentMethod, [
            'is_active' => false,
        ]);
    }

    public function findByIdOrFail(int $id): PaymentMethod
    {
        $paymentMethod = $this->repository->findById($id);

        if (! $paymentMethod) {
            throw new HttpResponseException(response()->json([
                'error' => 'PAYMENT_METHOD_NOT_FOUND',
            ], 404));
        }

        return $paymentMethod;
    }

    public function findActiveByIdOrFail(int $id): PaymentMethod
    {
        $paymentMethod = $this->findByIdOrFail($id);

        if (! $paymentMethod->is_active) {
            throw new HttpResponseException(response()->json([
                'message' => 'Metode pembayaran tidak aktif.',
                'errors' => [
                    'payment_method_id' => ['Metode pembayaran yang dipilih tidak aktif.'],
                ],
            ], 422));
        }

        return $paymentMethod;
    }

    public function resolveInitialPaymentMethod(?int $paymentMethodId = null): PaymentMethod
    {
        if ($paymentMethodId) {
            return $this->findActiveByIdOrFail($paymentMethodId);
        }

        $cash = $this->repository->findActiveByCode('CASH');

        if ($cash) {
            return $cash;
        }

        $active = $this->repository->getAll(true);

        if ($active->isEmpty()) {
            throw new HttpResponseException(response()->json([
                'message' => 'Metode pembayaran aktif tidak tersedia.',
                'errors' => [
                    'payment_method_id' => ['Metode pembayaran aktif tidak tersedia.'],
                ],
            ], 422));
        }

        return $active->first();
    }

    private function normalizeCode(string $code): string
    {
        return strtoupper(trim($code));
    }

    private function throwDuplicateCode(): void
    {
        throw new HttpResponseException(response()->json([
            'error' => 'PAYMENT_METHOD_CODE_EXISTS',
        ], 400));
    }
}
