<?php

namespace App\Services;

use App\Enums\FulfillmentType;
use App\Enums\StockMovementType;
use App\Enums\TransactionType;
use App\Models\User;
use App\Repositories\TransactionRepository;
use Carbon\Carbon;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Log;

/**
 * TransactionService
 *
 * Bertanggung jawab atas business logic transaksi.
 * - Mengatur alur create & update transaksi
 * - Menjaga konsistensi data antara transaction dan stock
 * - Mengelola atomic operation (DB transaction)
 *
 * NOTE:
 * Controller hanya boleh memanggil service,
 * service yang mengatur alur dan validasi bisnis.
 */
class TransactionService
{
    protected $repository;
    protected $masterItemService;
    protected $stockItemService;
    protected $customerService;
    protected $receivableService;
    protected PengirimanService $pengirimanService;
    protected TitipTabungService $titipTabungService;

    /**
     * Dependency Injection
     *
     * Service bergantung pada repository & service lain,
     * bukan langsung ke model, agar:
     * - mudah di-test
     * - mudah di-refactor
     * - single responsibility
     */
    public function __construct(
        TransactionRepository $repository,
        MasterItemService $masterItemService,
        StockItemService $stockItemService,
        CustomerService $customerService,
        ReceivableService $receivableService,
        PengirimanService $pengirimanService,
        TitipTabungService $titipTabungService,
    ) {
        $this->repository = $repository;
        $this->masterItemService = $masterItemService;
        $this->stockItemService = $stockItemService;
        $this->customerService = $customerService;
        $this->receivableService = $receivableService;
        $this->pengirimanService = $pengirimanService;
        $this->titipTabungService = $titipTabungService;
    }

    /**
     * Create new transaction
     *
     * This process must be atomic (all or nothing):
     * - create stock
     * - generate trx number
     * - create transaction
     */
    public function autoCreateTransaction($data)
{
    Log::info('TransactionService:autoCreateTransaction started', [
        'item_id'           => $data['item_id'],
        'customer_id'       => $data['customer_id'],
        'quantity'          => $data['quantity']
    ]);

    try {

        return DB::transaction(function () use ($data) {

            # validate data existence
            $masterItem = $this->masterItemService->findById($data['item_id']);
            $customer   = $this->customerService->getCustomerById($data['customer_id']);

            Log::debug('TransactionService:master data loaded', [
                'master_item_id'    => $masterItem->id,
                'customer_id'       => $customer->id
            ]);

            /**
             * Transform data stock
             * - Sales → stock decrease (minus)
             */
            # master
            $customerId             = $customer->id;
            $itemId                 = $masterItem->id;
            $cogs                   = $masterItem->cost_of_goods_sold;
            # data
            $salesQuantity          = $this->resolveStockDirection(TransactionType::SALES, $data['quantity']);
            $transactionQuantity    = $this->resolveStockDirection(TransactionType::TRANSACTION, $data['quantity']);
            $amount                 = $data['amount'];
            $description            = $data['description'] ?? null;
            $paymentMethod          = $data['payment_method'];
            $paidAmount             = $data['paid_amount'];

            # Create New Record Stock
            $newStock = $this->stockItemService->autoStockFromTransaction(
                $itemId,
                $salesQuantity,
                $amount,
                $cogs,
                StockMovementType::SALE
            );

            # get new stock id 
            $newStockId     = $newStock->id;

            Log::debug('TransactionService:stock created from transaction', [
                'stock_id' => $newStockId,
                'qty_stock' => $salesQuantity
            ]);

            # Generate Transaction Number
            $trxNumber = $this->generateTrxNumber($itemId);

            /**
             * Transform and load payload transaction
             */
            $fulfillmentType        = FulfillmentType::tryFrom((string) ($data['fulfillment_type'] ?? 'STANDARD')) ?? FulfillmentType::STANDARD;

            $dataTransaction = [
                'item_id'          => $itemId,
                'customer_id'      => $customerId,
                'trx_number'       => $trxNumber,
                'stock_id'         => $newStockId,
                'quantity'         => $transactionQuantity,
                'amount'           => $amount,
                'description'      => $description,
                'fulfillment_type' => $fulfillmentType->value,
            ];

            # create transaction
            $transaction = $this->repository->create($dataTransaction);

            # only allowed in-place ledger update: attach transaction id on create
            $this->stockItemService->attachTransaction($newStock, (int) $transaction->id);

            Log::info('TransactionService:transaction created', [
                'transaction_id'    => $transaction->id,
                'trx_number'        => $trxNumber
            ]);

            /**
             * Transform data receivable
             */

            $dataReceivable = [
                'customer_id'       => $customerId,
                'item_id'           => $itemId,
                'quantity'          => $transactionQuantity,
                'price'             => $amount,
                'payment_method'    => $paymentMethod,
                'payment_method_id' => $data['payment_method_id'] ?? null,
                'paid_amount'       => $paidAmount,
                'description'       => $description,
            ];

            # Auto create receivable from transaction
            $this->receivableService->autoCreateReceivableFromTransaction(
                $transaction,
                $dataReceivable
            );

            if ($fulfillmentType === FulfillmentType::KIRIM) {
                $this->pengirimanService->createFromTransaction($transaction, $data, Auth::user());
            } elseif ($fulfillmentType === FulfillmentType::TITIP) {
                $this->titipTabungService->createFromTransaction($transaction, $data, Auth::user());
            }

            Log::info('TransactionService:receivable created from transaction', [
                'transaction_id' => $transaction->id
            ]);

            return [
                'transaction' => $transaction->fresh([
                    'customer',
                    'masterItem',
                    'receivables.receivableItems',
                    'receivables.receivablePayment'
                ]),
                'warnings' => $this->buildWarnings([$itemId]),
            ];

        });

    } catch (\Throwable $e) {

        Log::error('TransactionService:createTransaction failed', [
            'error' => $e->getMessage(),
            'payload' => $data
        ]);

        throw $e;
    }
}

    /**
     * Update transaction & dependant stock
     *
     * update transaction cannot stand alone
     * because transaction is depend on stock.
     * Mirrors the same atomic flow as createTransaction.
     */
    public function autoUpdateTransaction(int $id, array $data)
    {
        Log::info('TransactionService:updateTransaction started', [
            'transaction_id' => $id,
            'item_id'        => $data['item_id'],
            'customer_id'    => $data['customer_id'],
            'quantity'       => $data['quantity'],
        ]);

        try {

            return DB::transaction(function () use ($id, $data) {

                # Lock the transaction first, then read stock_id from the locked row
                $transaction = $this->repository->findByIdForUpdate($id);

                if (! $transaction) {
                    throw new HttpResponseException(response()->json([
                        'error' => 'NOT_FOUND',
                    ], 404));
                }

                if (strtoupper((string) ($transaction->status ?? '')) === 'VOID') {
                    throw new HttpResponseException(response()->json([
                        'message' => 'Transaksi berstatus VOID tidak dapat diubah.',
                        'errors' => [
                            'status' => ['Transaksi yang sudah di-void bersifat read-only.'],
                        ],
                    ], 422));
                }

                if (isset($data['fulfillment_type'])) {
                    $existingFulfillment = $transaction->fulfillment_type instanceof FulfillmentType
                        ? $transaction->fulfillment_type->value
                        : (string) ($transaction->fulfillment_type ?? FulfillmentType::STANDARD->value);

                    if ($data['fulfillment_type'] !== $existingFulfillment) {
                        throw new HttpResponseException(response()->json([
                            'message' => 'Tipe pemenuhan (fulfillment_type) transaksi tidak dapat diubah.',
                            'errors' => [
                                'fulfillment_type' => ['Tipe pemenuhan tidak dapat diubah setelah transaksi dibuat.'],
                            ],
                        ], 422));
                    }
                }

                $customer    = $this->customerService->getCustomerById($data['customer_id']);
                $masterItem  = $this->masterItemService->findById($data['item_id']);
                $oldStock    = $this->stockItemService->findById($transaction->stock_id);

                Log::debug('TransactionService:updateTransaction master data loaded', [
                    'transaction_id' => $transaction->id,
                    'master_item_id' => $masterItem->id,
                    'customer_id'    => $customer->id,
                    'stock_id'       => $oldStock->id,
                ]);
                /**
                 * Transform data stock
                 * - Sales → stock decrease (minus)
                 */
                $itemId                 = $masterItem->id;
                $customerId             = $customer->id;
                $cogs                   = $masterItem->cost_of_goods_sold;
                $stockId                = $oldStock->id;
                $salesQuantity          = $this->resolveStockDirection(TransactionType::SALES, $data['quantity']);
                $transactionQuantity    = $this->resolveStockDirection(TransactionType::TRANSACTION, $data['quantity']);
                $amount                 = $data['amount'];
                $description            = $data['description'] ?? null;

                $paymentMethod          = $data['payment_method'];
                $paidAmount             = $data['paid_amount'];

                $oldItemId              = (int) $transaction->item_id;
                $oldQuantity            = (int) $transaction->quantity;
                $stockAffecting         = $oldItemId !== (int) $itemId
                                            || $oldQuantity !== (int) $data['quantity'];
                $warnings               = [];

                if ($stockAffecting) {
                    $this->stockItemService->createSaleReversal($oldStock);

                    $newSale = $this->stockItemService->autoStockFromTransaction(
                        $itemId,
                        $salesQuantity,
                        $amount,
                        $cogs,
                        StockMovementType::SALE,
                        (int) $transaction->id
                    );

                    $stockId = $newSale->id;

                    $warnings = $this->buildWarnings([
                        $itemId,
                        (int) $oldStock->item_id,
                    ]);
                }

                /**
                 * Prepare transaction payload
                 * - quantity stored as positive (raw value from request)
                 * - only the stock record uses the signed/negative direction
                 */
                $dataTrx = [
                    'item_id'     => $itemId,
                    'customer_id' => $customerId,
                    'quantity'    => $transactionQuantity,
                    'amount'      => $amount,
                    'description' => $description,
                    'stock_id'    => $stockId,
                ];

                # Update transaction record
                $this->repository->update($transaction, $dataTrx);

                Log::debug('TransactionService:updateTransaction transaction record updated', [
                    'transaction_id' => $transaction->id,
                ]);

                /**
                 * Prepare receivable payload
                 * - key 'price' matches autoUpdateReceivableFromTransaction expectation
                 */
                $dataReceivable = [
                    'customer_id'       => $customer->id,
                    'item_id'           => $masterItem->id,
                    'quantity'          => $transactionQuantity,
                    'price'             => $amount,
                    'payment_method'    => $paymentMethod,
                    'payment_method_id' => $data['payment_method_id'] ?? null,
                    'paid_amount'       => $paidAmount,
                    'description'       => $description,
                ];

                # Auto-update receivable from transaction
                $this->receivableService->autoUpdateReceivableFromTransaction($id, $dataReceivable);

                $this->pengirimanService->synchronizeFromTransaction($transaction);
                $this->titipTabungService->synchronizeFromTransaction($transaction);

                Log::info('TransactionService:updateTransaction receivable updated', [
                    'transaction_id' => $transaction->id,
                ]);

                /**
                 * Return fresh transaction with all relations reloaded,
                 * identical shape to createTransaction so TransactionResource works correctly.
                 */
                return [
                    'transaction' => $transaction->fresh([
                        'customer',
                        'masterItem',
                        'receivables.receivableItems',
                        'receivables.receivablePayment',
                    ]),
                    'warnings' => $warnings,
                ];
            });

        } catch (\Throwable $e) {

            Log::error('TransactionService:updateTransaction failed', [
                'transaction_id' => $id,
                'error'          => $e->getMessage(),
                'payload'        => $data,
            ]);

            throw $e;
        }
    }

    /**
     * Void transaksi beserta turunannya secara atomik.
     *
     * Aturan bisnis:
     * - stok gudang TIDAK diubah otomatis (disesuaikan manual via Stock Adjustment)
     * - pengiriman / titip tabung yang masih aktif dibatalkan (status VOID, sisa = 0)
     * - piutang di-VOID-kan dan remaining_amount = 0, histori pembayaran dipertahankan
     */
    public function voidTransaction(int $id, array $data = [], ?User $user = null)
    {
        return DB::transaction(function () use ($id, $data, $user) {
            $transaction = $this->repository->findByIdForUpdate($id);

            if (! $transaction) {
                throw new HttpResponseException(response()->json([
                    'error' => 'NOT_FOUND',
                ], 404));
            }

            if (strtoupper((string) ($transaction->status ?? '')) === 'VOID') {
                throw new HttpResponseException(response()->json([
                    'message' => 'Transaksi ini sudah berstatus VOID.',
                    'errors' => [
                        'status' => ['Transaksi yang sudah di-void tidak dapat di-void lagi.'],
                    ],
                ], 422));
            }

            $this->repository->update($transaction, [
                'status'      => 'VOID',
                'voided_at'   => Carbon::now(),
                'void_reason' => $data['reason'] ?? null,
                'voided_by'   => (int) ($user?->id ?? auth()->id()),
            ]);

            $this->pengirimanService->voidForTransaction((int) $transaction->id);
            $this->titipTabungService->voidForTransaction((int) $transaction->id);
            $this->receivableService->voidForTransaction((int) $transaction->id);

            return [
                'transaction' => $transaction->fresh([
                    'customer',
                    'masterItem',
                    'pengiriman',
                    'titipTabung',
                    'receivables.receivableItems',
                    'receivables.receivablePayment',
                ]),
                'warnings' => [],
            ];
        });
    }

    /**
     * Get transaction by ID
     */
    public function getTransactionById(int $id)
    {
        $transaction = $this->repository->findById($id);

        if (! $transaction) {
            throw new HttpResponseException(response()->json([
                'error' => 'NOT_FOUND',
            ], 404));
        }

        return $transaction;
    }

    /**
     * Get transaction by specific date
     */
    public function getTransactionByDate($date)
    {
        $transaction = $this->repository->getTransactionByDate($date);

        if (! $transaction) {
            throw new HttpResponseException(response()->json([
                'error' => 'NOT_FOUND',
            ], 404));
        }

        return $transaction;
    }

    /**
     * Get daily sales aggregation (per month)
     */
    public function getDailySale()
    {
        $transaction = $this->repository->getDailySalePerMonth();

        if (! $transaction) {
            throw new HttpResponseException(response()->json([
                'error' => 'DAILY_SALE_NOT_FOUND',
            ], 404));
        }

        return $transaction;
    }

    /**
     * Get top 10 customers by transaction value
     */
    public function getTopCustomer()
    {
        $transaction = $this->repository->getTop10Customer();

        if (! $transaction) {
            throw new HttpResponseException(response()->json([
                'error' => 'TOP_CUSTOMER_NOT_FOUND',
            ], 404));
        }

        return $transaction;
    }

    /**
     * Get outstanding transactions
     */
    public function getOutsTransaction()
    {
        $transaction = $this->repository->getOutstandingTransaction();

        if (! $transaction) {
            throw new HttpResponseException(response()->json([
                'error' => 'OUTSTANDING_TRX_NOT_FOUND',
            ], 404));
        }

        return $transaction;
    }

    /**
     * Generate unique transaction number
     *
     * Format:
     * TRX-YYYYMMDD-ITEMID-XXXX
     */
    public function generateTrxNumber($itemId)
    {
        return DB::transaction(function () use ($itemId) {

            $date = Carbon::now()->format('Ymd');

            /**
             * Ambil transaksi terakhir berdasarkan item
             * Digunakan untuk generate sequence berikutnya
             */
            $lastTrx = $this->repository->findLastTransaction($itemId);

            if ($lastTrx && preg_match('/(\d{4})$/', $lastTrx->trx_number, $matches)) {
                $seq = (int) $matches[1] + 1;
            } else {
                $seq = 1;
            }

            // Pastikan sequence selalu 4 digit
            $seqPadded = str_pad($seq, 4, '0', STR_PAD_LEFT);

            $trxNumber = "TRX-{$date}-{$itemId}-{$seqPadded}";

            if (! $trxNumber) {
                throw new HttpResponseException(response()->json([
                    'TRX_NUMBER_FAIL_GENERATE',
                ], 400));
            }

            return $trxNumber;
        });
    }

    private function buildWarnings(array $itemIds): array
    {
        $warnings = [];

        foreach (array_unique(array_map('intval', $itemIds)) as $itemId) {
            $stockAfter = (int) $this->stockItemService->getStockByItemId($itemId);

            if ($stockAfter < 0) {
                $warnings[] = [
                    'code'        => 'STOCK_NEGATIVE',
                    'item_id'     => $itemId,
                    'stock_after' => $stockAfter,
                    'message'     => "Stock for item {$itemId} is negative ({$stockAfter}).",
                ];
            }
        }

        return $warnings;
    }

    private function resolveStockDirection(TransactionType $type, int $quantity): int
    {
        return match($type) {
            TransactionType::SALES       => -$quantity,  // stok berkurang
            TransactionType::TRANSACTION => +$quantity,  // stok bertambah
            TransactionType::RETURN      => +$quantity,  // stok bertambah
            TransactionType::ADJUST      => +$quantity,  // stok bertambah
        };
    }
}
