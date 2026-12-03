<?php

namespace App\Services;

use App\Repositories\ReceivableRepository;
use Carbon\Carbon;
use DB;
use Illuminate\Http\Exceptions\HttpResponseException;

class ReceivableService
{
    protected $receivableRepository;
    protected $receivableItemService;
    protected $receivablePaymentService;

    public function __construct(ReceivableRepository $receivableRepository, 
    ReceivableItemService $receivableItemService,
    ReceivablePaymentService $receivablePaymentService)
    {
        $this->receivableRepository = $receivableRepository;
        $this->receivableItemService = $receivableItemService;
        $this->receivablePaymentService = $receivablePaymentService;
    }

    public function createReceivableTransaction($data)
    {
        return DB::transaction(function () use ($data){

            
            return $this->receivableRepository->createReceivableTransaction($data);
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

            # Set Paid Amount
            $paymentResult = $this->resolvePaymentStatus(
                $data['payment_method'],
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
                "receivable_id" => $receivable->id,
                "amount"        => $paymentResult['paid_amount'],
                "payment_method"=> $data["payment_method"],
                "description"   => "Auto Create Payment " . $invoice_number . " payment method " . $data["payment_method"],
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
            $paymentMethod  = $data['payment_method'];
            $paidAmount     = $data['paid_amount'];

            # Set Paid Amount
            $paymentResult = $this->resolvePaymentStatus(
                $paymentMethod,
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
                "receivable_id" => $receivable->id,
                "amount"        => $paymentResult['paid_amount'],
                "payment_method"=> $paymentMethod,
                "description"   => "Payment " . $receivable->invoice_number . " payment method " . $paymentMethod,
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

    public function getOutstanding(?int $customerId = null)
    {
        return $this->receivableRepository->getOutstanding($customerId);
    }

    public function getSummary(): array
    {
        return $this->receivableRepository->getSummary();
    }

    public function addPayment(int $receivableId, array $data, $user)
    {
        return DB::transaction(function () use ($receivableId, $data, $user) {
            $receivable = $this->getReceivableById($receivableId);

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

            # Create payment record
            $this->receivablePaymentService->createPayment([
                'receivable_id'  => $receivable->id,
                'amount'         => $paymentAmount,
                'payment_method' => $data['payment_method'],
                'description'    => $data['description'] ?? ('Pembayaran ' . $receivable->invoice_number),
                'created_by'     => $user->id,
            ]);

            # Update receivable paid_amount & status
            $newPaidAmount = $receivable->paid_amount + $paymentAmount;
            $newStatus = ($newPaidAmount >= $receivable->total_amount) ? 'PAID' : 'PARTIAL';

            $this->receivableRepository->updateReceivableTransaction($receivable, [
                'paid_amount' => $newPaidAmount,
                'status'      => $newStatus,
                'updated_by'  => $user->id,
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

    private function resolvePaymentStatus(string $paymentMethod, 
                                          float $totalAmount, 
                                          ?float $paidAmount = null): array
    {
        switch ($paymentMethod) {
            case 'CASH':
                return [
                    'status'      => 'PAID',
                    'paid_amount' => $totalAmount,
                ];

            case 'PARTIAL':
                return [
                    'status'      => 'PARTIAL',
                    'paid_amount' => $paidAmount ?? 0,
                ];

            default:
                return [
                    'status'      => 'UNPAID',
                    'paid_amount' => 0,
                ];
        }
    }

}