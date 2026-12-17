<?php

namespace App\Services;

use App\Models\Receivable;
use App\Models\Transaction;
use App\Repositories\ReceivableRepository;
use Carbon\Carbon;
use DB;
use Illuminate\Http\Exceptions\HttpResponseException;

class ReceivableService
{
    protected $receivableRepository;
    protected $receivableItemService;
    protected $receivablePaymentService;
    protected $paymentMethodService;

    public function __construct(ReceivableRepository $receivableRepository, 
                                ReceivableItemService $receivableItemService,
                                ReceivablePaymentService $receivablePaymentService,
                                PaymentMethodService $paymentMethodService)
    {
        $this->receivableRepository = $receivableRepository;
        $this->receivableItemService = $receivableItemService;
        $this->receivablePaymentService = $receivablePaymentService;
        $this->paymentMethodService = $paymentMethodService;
    }

    /*public function createReceivableTransaction($data)
    {
        return DB::transaction(function () use ($data){

            
            return $this->receivableRepository->createReceivableTransaction($data);
        });
        
    }*/

    public function createManualReceivable(array $data, $user = null)
    {
        return DB::transaction(function () use ($data, $user) {
            # Generate Invoice Number
            $invoiceNumber = $this->generateInvoiceNumber();

            # Resolve dates
            $invoiceDate = Carbon::parse($data['invoice_date']);
            $dueDate = ! empty($data['due_date'])
                ? Carbon::parse($data['due_date'])
                : $invoiceDate->copy()->addDays(30);

            # Calculate amounts and status
            $totalAmount = (int) $data['total_amount'];
            $paymentResult = $this->resolvePaymentStatus(
                $totalAmount,
                $data['paid_amount'] ?? 0
            );

            # Create receivable with temporary source_id (self referencing polymorphic)
            $receivable = $this->receivableRepository->createReceivableTransaction([
                'customer_id'    => $data['customer_id'],
                'invoice_number' => $invoiceNumber,
                'invoice_date'   => $invoiceDate,
                'due_date'       => $dueDate,
                'status'         => $paymentResult['status'],
                'description'    => $data['notes'],
                'total_amount'   => $totalAmount,
                'paid_amount'    => $paymentResult['paid_amount'],
                'source_type'    => (new Receivable)->getMorphClass(),
                'source_id'      => 0,
            ]);

            # Point source_id to the receivable itself
            $this->receivableRepository->updateReceivableTransaction($receivable, [
                'source_id' => $receivable->id,
            ]);

            # Optional item details (does not affect stock)
            foreach ($data['items'] ?? [] as $item) {
                $this->receivableItemService->createReceivableItem([
                    'receivable_id' => $receivable->id,
                    'item_id'       => $item['item_id'],
                    'qty'           => $item['qty'],
                    'price'         => $item['price'],
                ]);
            }

            # Record initial payment so history stays consistent with paid_amount
            if ($paymentResult['paid_amount'] > 0) {
                $paymentMethod = $this->paymentMethodService->resolveInitialPaymentMethod(
                    ! empty($data['payment_method_id']) ? (int) $data['payment_method_id'] : null
                );

                $this->receivablePaymentService->createPayment([
                    'receivable_id'     => $receivable->id,
                    'payment_date'      => $invoiceDate,
                    'amount'            => $paymentResult['paid_amount'],
                    'payment_method'    => $paymentMethod->code,
                    'payment_method_id' => $paymentMethod->id,
                    'description'       => 'Pembayaran awal piutang manual ' . $invoiceNumber,
                    'created_by'        => $user?->id,
                ]);
            }

            return $receivable->fresh([
                'customer',
                'receivableItems.masterItem',
                'receivablePayment',
            ]);
        });
    }

    public function autoCreateReceivableFromTransaction($transaction, $data) {
        return DB::transaction(function () use ($transaction, $data) {            
            # Generate Invoice Number
            $invoice_number = $this->generateInvoiceNumber();
            
            # Set Invoice Date
            $invoice_date   = Carbon::now();
            $due_date       = Carbon::now()->addDays(30);

            # Calculate total amount receivable
            $total_amount = $data['price'] * $data['quantity'];

            # Resolve payment method snapshot
            $paymentMethod = $this->resolvePaymentMethod($data);

            # Set Paid Amount
            $paymentResult = $this->resolvePaymentStatus(
                $total_amount,
                $data['paid_amount'] ?? null
            );
            
            # Prepare Receivable Data
            $receivableData = [
                # Validate in this service
                "invoice_number"    => $invoice_number,
                "invoice_date"      => $invoice_date,
                "due_date"          => $due_date,
                "total_amount"      => $total_amount,
                # Validate in Transaction Service
                "customer_id"       => $data["customer_id"],
                "status"            => $paymentResult['status'],
                "description"       => $data["description"],
                "paid_amount"       => $paymentResult['paid_amount'],
                
                # remaining amount handled in models
                # source and source_id handled in morph models
            ];
            
            # automaticaly create source for receivable
            $receivable = $this->receivableRepository->createForSource($transaction, $receivableData);

            # prepare receivable item data
            $receivableItemData = [
                "receivable_id" => $receivable->id,
                "item_id"       => $data["item_id"],
                "quantity"      => $data["quantity"],
                "price"         => $data["price"],
            ];
            
            # create receivable item
            $this->receivableItemService->autoCreateReceivableItemFromTransaction($receivableItemData);

            # prepare receivable payment data
            $receivablePaymentData = [
                "receivable_id"     => $receivable->id,
                "amount"            => $paymentResult['paid_amount'],
                "payment_method"    => $paymentMethod['code'],
                "payment_method_id" => $paymentMethod['id'],
                "description"       => "Auto Create Payment " . $invoice_number . " payment method " . $paymentMethod['code'],
            ];
            
            # create receivable payment
            $this->receivablePaymentService->autoCreateReceivablePaymentFromTransaction($receivablePaymentData);
            
            # return receivable with receivable payment
            return $receivable;
        });
    }

    public function autoUpdateReceivableFromTransaction($transactionId, $data)
    {
        return DB::transaction(function () use ($transactionId, $data) {
            # validate data existence
            $receivable = $this->getReceivableByTransactionId($transactionId);

            /**
             * Transform data receivable
             * - Auto update data receivable from transaction
             */

            # Data
            $customerId     = $data['customer_id'];
            $itemId         = $data['item_id'];
            $quantity       = $data['quantity'];
            $price          = $data['price'];
            $description    = $data['description'];
            $totalAmount    = $price * $quantity;
            $paymentMethod  = $this->resolvePaymentMethod($data);
            $paidAmount     = $data['paid_amount'];

            # Set Paid Amount
            $paymentResult = $this->resolvePaymentStatus(
                $totalAmount,
                $paidAmount ?? null
            );

            # Prepare Receivable Data
            $receivableData = [
                "receivable_id"     => $receivable->id,
                # Validate in this service
                "total_amount"      => $totalAmount,
                # Validate in Transaction Service
                "customer_id"       => $customerId,
                "status"            => $paymentResult['status'],
                "description"       => $description,
                "paid_amount"       => $paymentResult['paid_amount'],
                
                # remaining amount handled in models
            ];

            $receivable = $this->receivableRepository->updateReceivableTransaction($receivable, $receivableData);

            $receivableItemData = [
                "receivable_id" => $receivable->id,
                "item_id"       => $itemId,
                "quantity"      => $quantity,
                "price"         => $price,
            ];

            $this->receivableItemService->autoUpdateReceivableItemFromTransaction($receivable->id, $receivableItemData);

            $receivablePaymentData = [
                "receivable_id"     => $receivable->id,
                "amount"            => $paymentResult['paid_amount'],
                "payment_method"    => $paymentMethod['code'],
                "payment_method_id" => $paymentMethod['id'],
                "description"       => "Payment " . $receivable->invoice_number . " payment method " . $paymentMethod['code'],
            ];  

            $this->receivablePaymentService->autoUpdateReceivablePaymentFromTransaction($receivable->id, $receivablePaymentData);
            
            # return receivable with receivable payment
            return $receivable;
        });
    }

    public function getAll(?string $status = null, ?int $customerId = null)
    {
        return $this->receivableRepository->getAll($status, $customerId);
    }

    public function getByCustomerId(int $customerId)
    {
        return $this->receivableRepository->getByCustomerId($customerId);
    }

    public function getOutstanding(?int $customerId = null, ?string $status = null)
    {
        $receivables = $this->receivableRepository->getOutstanding($customerId, $status);
        $transactionSource = (new Transaction)->getMorphClass();

        $receivables->each(function ($receivable) use ($transactionSource) {
            if ($receivable->source_type === $transactionSource) {
                $receivable->loadMissing(['source.pengiriman', 'source.titipTabung']);
            }
        });

        return $receivables;
    }

    public function getSummary(): array
    {
        return $this->receivableRepository->getSummary();
    }

    public function addPayment(int $receivableId, array $data, $user)
    {
        return DB::transaction(function () use ($receivableId, $data, $user) {
            $receivable = $this->getReceivableById($receivableId);

            if (strtoupper((string) $receivable->status) === 'VOID') {
                throw new HttpResponseException(response()->json([
                    'error' => 'RECEIVABLE_VOID',
                    'message' => 'Piutang ini sudah berstatus VOID dan tidak dapat dibayar.',
                ], 400));
            }

            if ($receivable->status === 'PAID' || $receivable->remaining_amount <= 0) {
                throw new HttpResponseException(response()->json([
                    'error' => 'RECEIVABLE_ALREADY_PAID',
                ], 400));
            }

            $paymentAmount = (int) $data['amount'];

            if ($paymentAmount > $receivable->remaining_amount) {
                throw new HttpResponseException(response()->json([
                    'error' => 'AMOUNT_EXCEEDS_REMAINING_BALANCE',
                    'message' => 'Payment amount exceeds remaining balance of ' . $receivable->remaining_amount,
                ], 400));
            }

            $paymentMethod = $this->resolvePaymentMethod($data);

            # Create payment record
            $this->receivablePaymentService->createPayment([
                'receivable_id'     => $receivable->id,
                'payment_date'      => $data['payment_date'] ?? null,
                'amount'            => $paymentAmount,
                'payment_method'    => $paymentMethod['code'],
                'payment_method_id' => $paymentMethod['id'],
                'description'       => $data['description'] ?? ('Pembayaran ' . $receivable->invoice_number),
                'created_by'        => $user?->id,
            ]);

            # Update receivable paid_amount & status
            $newPaidAmount = $receivable->paid_amount + $paymentAmount;
            $newStatus = $this->resolvePaymentStatus($receivable->total_amount, $newPaidAmount)['status'];

            $this->receivableRepository->updateReceivableTransaction($receivable, [
                'paid_amount' => $newPaidAmount,
                'status'      => $newStatus,
                'updated_by'  => $user?->id,
            ]);

            return $receivable->fresh([
                'customer',
                'receivableItems.masterItem',
                'receivablePayment',
            ]);
        });
    }

    /**
     * Catat pembayaran piutang dari transaksi (dipakai oleh pemenuhan pengiriman
     * dan pengambilan titip tabung).
     */
    public function addPaymentForTransaction(int $transactionId, array $data, $user)
    {
        $receivable = $this->receivableRepository->getReceivableByTransactionId($transactionId);

        if (! $receivable) {
            throw new HttpResponseException(response()->json([
                'message' => 'Transaksi ini tidak memiliki piutang aktif yang dapat dibayar.',
                'errors' => [
                    'payment' => ['Transaksi ini tidak memiliki piutang aktif yang dapat dibayar.'],
                ],
            ], 422));
        }

        if (strtoupper((string) $receivable->status) === 'VOID') {
            throw new HttpResponseException(response()->json([
                'message' => 'Piutang transaksi ini sudah berstatus VOID.',
                'errors' => [
                    'payment' => ['Piutang transaksi ini sudah berstatus VOID.'],
                ],
            ], 422));
        }

        if ($receivable->status === 'PAID' || $receivable->remaining_amount <= 0) {
            throw new HttpResponseException(response()->json([
                'message' => 'Piutang transaksi ini sudah lunas.',
                'errors' => [
                    'payment' => ['Piutang transaksi ini sudah lunas.'],
                ],
            ], 422));
        }

        if (empty($data['payment_method_id']) && empty($data['payment_method'])) {
            throw new HttpResponseException(response()->json([
                'message' => 'Metode pembayaran wajib diisi.',
                'errors' => [
                    'payment.payment_method' => ['Metode pembayaran wajib diisi.'],
                ],
            ], 422));
        }

        $paymentAmount = (int) $data['amount'];

        if ($paymentAmount > (int) $receivable->remaining_amount) {
            throw new HttpResponseException(response()->json([
                'message' => 'Nominal pembayaran melebihi sisa piutang.',
                'errors' => [
                    'payment.amount' => ["Nominal pembayaran melebihi sisa piutang ({$receivable->remaining_amount})."],
                ],
            ], 422));
        }

        return $this->addPayment($receivable->id, [
            'amount'            => $paymentAmount,
            'payment_method'    => $data['payment_method'] ?? null,
            'payment_method_id' => $data['payment_method_id'] ?? null,
            'payment_date'      => $data['payment_date'] ?? null,
            'description'       => $data['description'] ?? null,
        ], $user);
    }

    public function voidForTransaction(int $transactionId): void
    {
        $receivable = $this->receivableRepository->getReceivableByTransactionId($transactionId);

        if (! $receivable || strtoupper((string) $receivable->status) === 'VOID') {
            return;
        }

        $this->receivableRepository->updateReceivableTransaction($receivable, [
            'status' => 'VOID',
            'remaining_amount' => 0,
        ]);
    }

    public function voidReceivable(int $receivableId, array $data = [], $user = null)
    {
        return DB::transaction(function () use ($receivableId, $data, $user) {
            $receivable = $this->receivableRepository->getReceivableByIdForUpdate($receivableId);

            if (! $receivable) {
                throw new HttpResponseException(response()->json([
                    'error' => 'RECEIVABLE_NOT_FOUND',
                ], 404));
            }

            if (strtoupper((string) $receivable->status) === 'VOID') {
                throw new HttpResponseException(response()->json([
                    'message' => 'Piutang ini sudah berstatus VOID.',
                    'errors' => [
                        'status' => ['Piutang yang sudah di-void tidak dapat di-void lagi.'],
                    ],
                ], 422));
            }

            $transactionSource = (new Transaction)->getMorphClass();
            $hasTransactionSource = $receivable->source_type === $transactionSource
                && $receivable->source_id;

            if ($hasTransactionSource) {
                // Reuse alur void transaksi agar transaksi induk, pengiriman,
                // titip tabung, dan piutang berubah dalam satu transaksi DB.
                app(TransactionService::class)->voidTransaction(
                    (int) $receivable->source_id,
                    ['reason' => $data['reason'] ?? null],
                    $user
                );

                return $this->getReceivableById($receivableId);
            }

            $receivable = $this->receivableRepository->updateReceivableTransaction($receivable, [
                'status' => 'VOID',
                'remaining_amount' => 0,
            ]);

            return $receivable->fresh([
                'customer',
                'receivableItems.masterItem',
                'receivablePayment',
            ]);
        });
    }

    public function getReceivableById($id)
    {
        $receivable = $this->receivableRepository->getReceivableById($id);

        if(! $receivable) {
            throw new HttpResponseException(response()->json([
                'error' => 'RECEIVABLE_NOT_FOUND',
            ], 404));
        }

        return $receivable;
    }

    public function getReceivableByTransactionId($transactionId){

        $receivable = $this->receivableRepository->getReceivableByTransactionId($transactionId);
        
        if(! $receivable) {
            throw new HttpResponseException(response()->json([
                'error' => 'RECEIVABLE_NOT_FOUND',
            ], 404));
        }
        return $receivable;
    }


    public function getLastReceivableTransactions(){
        return $this->receivableRepository->getLastInvoiceNumber();
    }

     public function generateInvoiceNumber(): string{
        $now = Carbon::now();
        $prefix = 'INV';
        $period = $now->format('Ymd'); // 20260231

        return DB::transaction(function () use ($prefix, $period) {

            // Ambil invoice terakhir di bulan ini
            $lastInvoiceNumber = $this->getLastReceivableTransactions();

            $nextSequence = 1;

            if ($lastInvoiceNumber) {
                $lastSequence = (int) substr($lastInvoiceNumber->invoice_number, -4);
                $nextSequence = $lastSequence + 1;
            }

            return sprintf(
                '%s-%s-%04d',
                $prefix,
                $period,
                $nextSequence
            );
        });
    }

    private function resolvePaymentStatus(float $totalAmount, ?float $paidAmount = null): array
    {
        $paidAmount = max(0, (int) ($paidAmount ?? 0));
        $totalAmount = (int) $totalAmount;

        if ($paidAmount <= 0) {
            $status = 'UNPAID';
        } elseif ($paidAmount < $totalAmount) {
            $status = 'PARTIAL';
        } else {
            $status = 'PAID';
        }

        return [
            'status'      => $status,
            'paid_amount' => $paidAmount,
        ];
    }

    private function resolvePaymentMethod(array $data): array
    {
        if (! empty($data['payment_method_id'])) {
            $paymentMethod = $this->paymentMethodService->findActiveByIdOrFail((int) $data['payment_method_id']);

            return [
                'id'   => $paymentMethod->id,
                'code' => $paymentMethod->code,
            ];
        }

        return [
            'id'   => null,
            'code' => strtoupper((string) $data['payment_method']),
        ];
    }
}