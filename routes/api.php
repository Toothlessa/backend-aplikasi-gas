<?php

use App\Http\Controllers\AssetController;
use App\Http\Controllers\AssetOwnerController;
use App\Http\Controllers\CategoryItemController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DebtController;
use App\Http\Controllers\MasterItemController;
use App\Http\Controllers\PaymentMethodController;
use App\Http\Controllers\ReceivableController;
use App\Http\Controllers\StockItemController;
use App\Http\Controllers\TitipTabungController;
use App\Http\Controllers\TransactionController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\PengirimanController;
use App\Http\Middleware\ApiAuthMiddleware;
use Carbon\Carbon;
use Illuminate\Support\Facades\Route;

/* Login Route */
Route::post('/users/login', [UserController::class, 'login'])->middleware('throttle:login');

Route::middleware(ApiAuthMiddleware::class)->group(function () {

    /*
    |--------------------------------------------------------------------------
    | User
    |--------------------------------------------------------------------------
    */
    Route::prefix('users')->controller(UserController::class)->group(function () {
        Route::get('current', 'get');
        Route::patch('current', 'update');
        Route::delete('logout', 'logout');
        Route::post('/', 'register')->middleware('role:admin');
    });

    /*
    |--------------------------------------------------------------------------
    | Customers
    |--------------------------------------------------------------------------
    */
    Route::prefix('customers')->controller(CustomerController::class)->group(function () {
        Route::post('/', 'create');
        Route::get('/', 'search');
        Route::get('/all', 'getAll');
        Route::get('{id}', 'get')->whereNumber('id');
        Route::put('{id}', 'update')->whereNumber('id');

        Route::patch('{id}/inactive', 'inactiveCustomer')->whereNumber('id')->middleware('role:admin');
        Route::post('import-csv', 'importCsv')->middleware('role:admin');
    });

    /*
    |--------------------------------------------------------------------------
    | Master Items
    |--------------------------------------------------------------------------
    */
    Route::prefix('masteritems')->controller(MasterItemController::class)->group(function () {
        Route::get('/all', 'getAll');
        Route::post('/', 'create')->middleware('role:admin');
        Route::get('{id}', 'findById')->whereNumber('id');
        Route::put('{id}', 'update')->whereNumber('id')->middleware('role:admin');

        Route::get('itemtype/{itemType}', 'getItemByItemType');
        Route::get('status/{flagStatus}', 'getItemByFlagStatus');
        Route::get('itemGasIsi', 'getMItemGasIsi');
        Route::get('itemGas', 'getMItemGas');
        Route::patch('{id}/inactive', 'inactiveItem')->whereNumber('id')->middleware('role:admin');
    });

    /*
    |--------------------------------------------------------------------------
    | Stock Items
    |--------------------------------------------------------------------------
    */
    Route::prefix('stockitems')->controller(StockItemController::class)->group(function () {
        Route::post('{itemId}', 'createNewStock')->whereNumber('itemId');
        Route::post('{itemId}/adjustments', 'createAdjustment')->whereNumber('itemId')->middleware('role:admin');
        Route::put('{id}', 'updateStock')->whereNumber('id')->middleware('role:admin');

        Route::get('current', 'getCurrentStock');
        Route::get('detail/{itemId}', 'getDetailStock')->whereNumber('itemId');
        Route::get('displayStock', 'getDisplayStock');
    });

    /*
    |--------------------------------------------------------------------------
    | Transactions
    |--------------------------------------------------------------------------
    */
    Route::prefix('transactions')->controller(TransactionController::class)->group(function () {
        Route::post('/', 'autoCreateTransaction');
        Route::patch('{id}', 'autoUpdateTransaction')->whereNumber('id')->middleware('role:admin');
        Route::post('{id}/void', 'voidTransaction')->whereNumber('id')->middleware('role:admin');

        Route::get('date/{date?}', 'getTransactionByDate')->defaults('date', Carbon::today());
        Route::get('outstanding', 'getOutstandingTransaction');

        Route::get('chart/daily-sale', 'getDailySale');
        Route::get('chart/top-customer', 'getTopCustomer');
    });

    /*
    |--------------------------------------------------------------------------
    | Debts
    |--------------------------------------------------------------------------
    */
    Route::prefix('debts')->controller(DebtController::class)->group(function () {
        Route::post('/', 'create');
        Route::patch('{id}', 'update')->whereNumber('id')->middleware('role:admin');

        Route::get('customer/{customerId}', 'findDebtByCustId')->whereNumber('customerId');
        Route::get('summary', 'findDebtSummary');
        Route::get('outstanding', 'findDebtOutstanding');
    });

    /*
    |--------------------------------------------------------------------------
    | Receivables
    |--------------------------------------------------------------------------
    */
    Route::prefix('receivables')->controller(ReceivableController::class)->group(function () {
        Route::get('/', 'getAll');
        Route::post('/', 'storeManual')->middleware('role:admin');
        Route::get('summary', 'getSummary');
        Route::get('outstanding', 'getOutstanding');
        Route::get('customer/{customerId}', 'getByCustomerId')->whereNumber('customerId');
        Route::get('{id}', 'getById')->whereNumber('id');
        Route::post('{id}/payments', 'addPayment')->whereNumber('id');
        Route::post('{id}/void', 'voidReceivable')->whereNumber('id')->middleware('role:admin');
    });

    /*
    |--------------------------------------------------------------------------
    | Asset Owners
    |--------------------------------------------------------------------------
    */
    Route::prefix('assetowners')->controller(AssetOwnerController::class)->group(function () {
        Route::post('/', 'create')->middleware('role:admin');
        Route::get('/all', 'getAll');
        Route::get('/active', 'getActiveOwner');
        Route::get('{id}', 'find')->whereNumber('id');
        Route::patch('{id}', 'update')->whereNumber('id')->middleware('role:admin');
        Route::patch('{id}/inactive', 'inactiveOwner')->whereNumber('id')->middleware('role:admin');
    });

    /*
    |--------------------------------------------------------------------------
    | Assets
    |--------------------------------------------------------------------------
    */
    Route::prefix('assets')->controller(AssetController::class)->group(function () {
        Route::post('/', 'create');
        Route::patch('{id}', 'update')->whereNumber('id');

        Route::get('summary', 'getSumAssetByOwner');
        Route::get('details/{ownerId}/{itemId}', 'getDetailAsset')
            ->whereNumber('ownerId')
            ->whereNumber('itemId');
    });

    /*
    |--------------------------------------------------------------------------
    | Payment Methods
    |--------------------------------------------------------------------------
    */
    Route::prefix('payment-methods')->controller(PaymentMethodController::class)->group(function () {
        Route::get('/', 'index')->middleware('role:admin,operator');
        Route::post('/', 'store')->middleware('role:admin');
        Route::put('{id}', 'update')->whereNumber('id')->middleware('role:admin');
        Route::patch('{id}/deactivate', 'deactivate')->whereNumber('id')->middleware('role:admin');
    });

    /*
    |--------------------------------------------------------------------------
    | Dashboard
    |--------------------------------------------------------------------------
    */
    Route::prefix('dashboard')->controller(DashboardController::class)->group(function () {
        Route::get('outstanding-payments', 'outstandingPayments');
        Route::get('pending-titip-kirim', 'pendingTitipKirim');
    });

    /*
    |--------------------------------------------------------------------------
    | Category Items
    |--------------------------------------------------------------------------
    */
    Route::prefix('categoryitems')->controller(CategoryItemController::class)->group(function () {
        Route::post('/', 'create')->middleware('role:admin');
        Route::get('/all', 'getAll');
        Route::get('active', 'getActiveCategoryItems');
        Route::get('{id}', 'get')->whereNumber('id');
        Route::patch('{id}', 'update')->whereNumber('id')->middleware('role:admin');
        Route::delete('{id}', 'delete')->whereNumber('id')->middleware('role:admin');
        Route::patch('{id}/inactive', 'inactiveOwner')->whereNumber('id')->middleware('role:admin');
    });

    /*
    |--------------------------------------------------------------------------
    | Titip Tabung
    |--------------------------------------------------------------------------
    */
    Route::prefix('titip-tabung')->controller(TitipTabungController::class)->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store');
        Route::get('ringkasan', 'ringkasan');
        Route::get('{id}', 'show')->whereNumber('id');
        Route::put('{id}', 'update')->whereNumber('id');
        Route::delete('{id}', 'destroy')->whereNumber('id')->middleware('role:admin');
        Route::post('{id}/pengambilan', 'storePengambilan')->whereNumber('id');
        Route::post('{id}/pengambilan/{pengambilanId}/void', 'voidPengambilan')
            ->whereNumber('id')
            ->whereNumber('pengambilanId')
            ->middleware('role:admin');
        Route::post('{id}/batalkan', 'batalkan')->whereNumber('id')->middleware('role:admin');
    });

    /*
    |--------------------------------------------------------------------------
    | Pengiriman (Kirim)
    |--------------------------------------------------------------------------
    */
    Route::prefix('pengiriman')->controller(PengirimanController::class)->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store');
        Route::get('{id}', 'show')->whereNumber('id');
        Route::post('{id}/pemenuhan', 'storePemenuhan')->whereNumber('id');
        Route::post('{id}/pemenuhan/{pemenuhanId}/void', 'voidPemenuhan')
            ->whereNumber('id')
            ->whereNumber('pemenuhanId')
            ->middleware('role:admin');
        Route::post('{id}/batalkan', 'batalkan')->whereNumber('id')->middleware('role:admin');
    });

});
