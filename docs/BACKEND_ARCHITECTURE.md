# BACKEND_ARCHITECTURE.md

> Persistent project knowledge for the **Gas Business Management Application** backend.
> This document describes the implementation **as it exists in the repository** and is intended as context for future coding sessions.
>
> - **Verified against:** current working tree (analysed 2026-12-05)
> - **Latest pass:** append-only stock ledger, stock adjustments, `gas_role`, role-based access, token expiry, rate limiting, CORS, production deployment, plus pengiriman/titip fulfillment and atomic receivable payment on fulfillment/pickup.
> - **Scope:** `app/`, `routes/`, `database/migrations/`, `database/seeders/`, `database/factories/`, `config/`, `tests/`, `composer.json`
> - **Rule:** Anything not present in the source is marked as *not implemented* rather than assumed.
> - **No application source code was modified when producing this document.**

---

## Table of contents

1. [Project overview](#1-project-overview)
2. [Backend directory structure](#2-backend-directory-structure)
3. [Database tables and relationships](#3-database-tables-and-relationships)
4. [API endpoint documentation](#4-api-endpoint-documentation)
5. [Controller and service responsibilities](#5-controller-and-service-responsibilities)
6. [Business process workflows](#6-business-process-workflows)
7. [Authentication and authorization](#7-authentication-and-authorization)
8. [Coding conventions](#8-coding-conventions)
9. [Important dependencies](#9-important-dependencies)
10. [Known issues and technical debt](#10-known-issues-and-technical-debt)
11. [Important considerations before modifying existing code](#11-important-considerations-before-modifying-existing-code)
12. [Design decisions](#12-design-decisions)
13. [Repository status and production deployment](#13-repository-status-and-production-deployment)

---

## 1. Project overview

This repository is the **REST API backend** for a gas distribution / retail business management application.

It manages, as implemented:

- Users, role-based access, and token-based login.
- Customers (with CSV import).
- Item categories and master items.
- Filled-gas stock movements (signed, append-only ledger with adjustments).
- Sales transactions (which automatically create receivables).
- Receivables, receivable line items, and partial/full payments.
- A legacy debt ledger.
- Asset owners and cylinder assets (in/out).
- Cylinder consignment ("titip tabung") with partial pickups and void history.

### Stack (verified)

| Component | Details |
|---|---|
| Language | PHP 8.5 (`composer.json` requires `^8.5.11`; runtime observed 8.5.13) |
| Framework | Laravel `^13.0` |
| Database | MySQL |
| API style | REST, JSON |
| Auth | Custom token middleware (`app/Http/Middleware/ApiAuthMiddleware.php`) |
| Tests | PHPUnit 11, integration tests against MySQL database `gas_app_test` |

### Architectural style

A layered service/repository pattern:

```
routes/api.php
  → ApiAuthMiddleware
  → Controller (thin)
  → FormRequest (validation)
  → Service (business logic, DB::transaction)
  → Repository (queries)
  → Eloquent Model
  → API Resource (response formatting)
```

The layering is mostly followed but not uniformly enforced (several services call `Model::save()` directly or bypass repositories for aggregates). See [Known issues](#10-known-issues-and-technical-debt).

### Runtime wiring

- `bootstrap/app.php` registers `routes/web.php`, `routes/api.php`, and `routes/console.php`.
- All API routes are automatically prefixed with `/api`.
- No custom exception renderer is configured (`withExceptions` is empty); domain errors are thrown as `Illuminate\Http\Exceptions\HttpResponseException` from services.
- Global timezone/locale set in `app/Providers/AppServiceProvider.php`: `app.locale = id`, `Carbon::setLocale('id')`, `date_default_timezone_set('Asia/Jakarta')`.
- A morph map alias is registered: `'transaction' => App\Models\Transaction::class` (`AppServiceProvider.php`).

---

## 2. Backend directory structure

```
app/
├── Enums/
│   ├── ItemType.php                 # ITEM, ASSET, PRODUCT, CONSUMABLE, SERVICE
│   ├── StatusTitipTabung.php        # dititipkan, sebagian, selesai, dibatalkan + helpers
│   ├── StockMovementType.php        # OPENING, PURCHASE, SALE, SALE_REVERSAL, ADJUSTMENT
│   └── TransactionType.php          # transaction, sales, return, adjustment
├── Console/Commands/
│   └── CreateAdminCommand.php        # php artisan app:create-admin
├── Models/
│   ├── Asset.php, AssetOwner.php, CategoryItem.php, Customer.php,
│   ├── Debt.php, MasterItem.php, Receivable.php, ReceivableItem.php,
│   ├── ReceivablePayment.php, StockItem.php, TitipTabung.php,
│   ├── TitipTabungPengambilan.php, Transaction.php, User.php
│   └── Traits/Blameable.php          # auto created_by / updated_by
├── Services/                         # business logic (13 services)
│   ├── AssetOwnerService.php, AssetService.php, CategoryItemService.php,
│   ├── CustomerService.php, DebtService.php, MasterItemService.php,
│   ├── ReceivableService.php, ReceivableItemService.php,
│   ├── ReceivablePaymentService.php, StockItemService.php,
│   ├── TitipTabungService.php, TransactionService.php, UserService.php
├── Repositories/                     # query layer (13 repositories)
│   ├── AssetOwnerRepository.php, AssetRepository.php,
│   ├── CategoryItemRepository.php, CustomerRepository.php, DebtRepository.php,
│   ├── MasterItemRepository.php, ReceivableRepository.php,
│   ├── ReceivableItemRespository.php (filename typo), ReceivablePaymentRepository.php,
│   ├── StockItemRepository.php, TitipTabungRepository.php,
│   ├── TransactionRepository.php, UserRepository.php
├── Http/
│   ├── Controllers/                  # thin controllers (13 + 2 empty files)
│   ├── Middleware/ApiAuthMiddleware.php
│   ├── Requests/<Domain>/            # FormRequest validation
│   └── Resources/<Domain>/           # JSON response shaping
└── Providers/AppServiceProvider.php

routes/
├── api.php                           # all live API routes
├── web.php                           # default welcome page only
└── api(backup).php                   # dead/stale copy, NOT loaded

database/
├── migrations/                       # 19 active migrations
├── seeders/                          # demo seeders + Master/*FixedSeeder
└── factories/                        # TitipTabungFactory, UserFactory, CustomerFactory

docs/
├── BACKEND_ARCHITECTURE.md
└── BACKLOG.md                        # product backlog (Indonesian)

config/                               # cors.php, auth.php, database.php, etc.
tests/
├── Feature/                          # 15 integration suites
└── Unit/                             # StatusTitipTabungTest, TestDatabaseGuardTest
backup/                               # stale migration copies, not loaded
```

Notes:
- `app/Http/Controllers/ReceivableItemController.php` and `ReceivablePaymentController.php` are **empty files**.
- Root contains stray zero-byte files (`apa`, `diambil,`, `dibatalkan`, `siap_diambil`, etc.) — repo hygiene, not application code.

---

## 3. Database tables and relationships

### 3.1 Tables

| Table | Created by migration | Important columns | Notes |
|---|---|---|---|
| `users` | `2024_02_01_040821_create_table_users.php` + `2026_12_04_000003_add_security_fields_to_users_table.php` | `username` (unique), `password`, `email` (unique), `phone`, `token` (unique, nullable), `expiresIn`, `token_expires_at` (indexed), `role` (default `operator`), `created_by`, `updated_by` | Password hashed on register/update/admin creation; token stored plaintext; expiry enforced by middleware |
| `customers` | `2024_11_28_055505_create_customers_table.php` | `customer_name`, `customer_type`, `nik` (unique), `email`, `address`, `phone`, `active_flag`, `inactive_date` | Nik unique |
| `asset_owners` | `2024_12_01_040820_create_asset_owners_table.php` | `name` (unique), `active_flag`, `inactive_date` | |
| `category_items` | `2024_12_01_040821_create_category_items_table.php` | `name` (unique), `prefix` (unique), `active_flag`, `inactive_date` | Prefix used to generate item code |
| `master_items` | `2024_12_01_040822_create_master_items_table.php` + `2026_12_04_000002_add_gas_role_to_master_items.php` | `item_name` (unique), `item_code` (unique), `item_type`, `gas_role` (`FILLED`/`EMPTY`, nullable), `category_id` FK, `cost_of_goods_sold`, `selling_price`, `active_flag` | `item_type` cast to `ItemType` enum; `gas_role` drives filled/empty stock queries |
| `stock_items` | `2024_12_02_053230_create_stock_items_table.php` + `2026_12_04_000001_add_movement_type_to_stock_items.php` | `item_id` FK, `stock`, `cogs`, `selling_price`, `prev_stock_id` (bigint, no FK), `movement_type`, `reason` (max 100), `transaction_id` (indexed, no FK) | Signed, append-only ledger; current stock = SUM(stock) |
| `transactions` | `2025_01_12_105339_create_transactions_table.php` | `trx_number` (unique), `quantity`, `amount`, `total`, `description`, `item_id` FK, `stock_id` FK, `customer_id` FK | `total` auto = amount × quantity; `stock_id` points at the current `SALE` stock row |
| `debts` | `2025_01_26_173035_create_debts_table.php` | `customer_id` FK, `description`, `amount_pay`, `total` | Legacy/parallel ledger |
| `assets` | `2025_02_03_170510_create_assets_table.php` | `owner_id` FK, `item_id` FK, `quantity`, `flag`, `cogs`, `selling_price`, `description` | Signed quantity for MASUK/KELUAR |
| `sessions` | `2025_06_13_180521_create_sessions_table.php` | Laravel session columns | Present but unused by token auth |
| `cache`, `cache_locks` | `2026_12_04_000004_create_cache_tables.php` | Laravel cache columns | Supports database cache/rate-limiter storage |
| `receivables` | `2026_02_03_143415_create_receivables_table.php` | `customer_id` FK, `invoice_number` (unique), `status`, `invoice_date`, `due_date`, `total_amount`, `paid_amount`, `remaining_amount`, `source_type`, `source_id` | Polymorphic source |
| `receivable_items` | `2026_02_03_143419_create_receivable_item_table.php` | `receivable_id` FK, `item_id` FK, `qty`, `price`, `subtotal` | `subtotal` auto = price × qty |
| `receivable_payments` | `2026_02_03_143420_create_receivable_payments_table.php` + `2026_12_05_000002_add_payment_method_id_to_receivable_payments_table.php` | `receivable_id` FK, `payment_date`, `amount`, `payment_method`, `payment_method_id` FK nullable, `description` | `payment_method_id` references `payment_methods` |
| `titip_tabung` | `2026_12_02_102500_create_titip_tabung_table.php` + `2026_12_03_041500_upgrade_titip_tabung_for_partial_pickup.php` + `2026_12_05_000004_add_transaction_id_to_titip_tabung_table.php` | `customer_id` FK, `item_id` FK, `jumlah`, `jumlah_diambil`, `tanggal_titip`, `status`, `biaya`, `catatan`, `user_id` FK, `transaction_id` FK nullable, soft deletes | Partial pickup upgrade adds `jumlah_diambil`, drops `tanggal_ambil` |
| `titip_tabung_pengambilan` | `2026_12_03_041500_upgrade_titip_tabung_for_partial_pickup.php` | `titip_tabung_id` FK, `jumlah`, `tanggal_ambil`, `catatan`, `user_id`, `voided_at`, `void_reason`, `voided_by` | Pickup history with void audit |
| `payment_methods` | `2026_12_05_000001_create_payment_methods_table.php` | `code` (unique), `name`, `is_active`, `sort_order` | Seeded with `CASH` and `QRIS` |
| `pengiriman` | `2026_12_05_000005_create_pengiriman_table.php` | `transaction_id` FK nullable, `customer_id` FK, `item_id` FK, `tanggal_kirim`, `jumlah`, `jumlah_terkirim`, `status`, `catatan`, `user_id` FK | Delivery fulfillment plan; `status` is pending/sebagian/selesai/dibatalkan |
| `pengiriman_pemenuhan` | `2026_12_05_000006_create_pengiriman_pemenuhan_table.php` | `pengiriman_id` FK, `jumlah`, `tanggal_pemenuhan`, `catatan`, `user_id`, `voided_at`, `void_reason`, `voided_by` | Delivery fulfillment history with void audit |

`transactions` also has `fulfillment_type` (`STANDARD`/`KIRIM`/`TITIP`, default `STANDARD`) added by `2026_12_05_000003_add_fulfillment_type_to_transactions_table.php`.

### 3.2 Relationships (as implemented in models)

**User** (`app/Models/User.php`)
- Implements `Authenticatable` manually (identifier = `username`, remember token = `token`).
- No declared relations.

**Customer** (`app/Models/Customer.php`)
- `transaction()` → HasMany `Transaction.customer_id`
- `debt()` → HasMany `Debt.customer_id`
- Does **not** declare relations to `receivables` or `titip_tabung` (those are declared from the owning side only).

**CategoryItem** (`app/Models/CategoryItem.php`)
- `masterItem()` → HasMany `MasterItem.category_id`

**MasterItem** (`app/Models/MasterItem.php`)
- `transaction()` → HasMany
- `stockitem()` → HasMany
- `assets()` → HasMany
- `categoryItem()` → BelongsTo
- Appended accessor `in_stock` (`sum(stock) < 3 ? 'N' : 'Y'`)

**StockItem** (`app/Models/StockItem.php`)
- `transaction()` → HasMany `Transaction.stock_id` (a transaction points at its current `SALE` row)
- `masteritem()` → BelongsTo
- Casts `movement_type` to `StockMovementType`; `transaction_id` is indexed but has no relation method/FK.

**Transaction** (`app/Models/Transaction.php`)
- `masterItem()`, `customer()`, `stockItem()` → BelongsTo
- `receivables()` → MorphOne `Receivable` via `source`
- Saving hook: `total = amount * quantity`

**Receivable** (`app/Models/Receivable.php`)
- `customer()` → BelongsTo
- `source()` → MorphTo
- `receivablePayment()` → HasMany `ReceivablePayment`
- `receivableItems()` → HasMany `ReceivableItem`
- Saving hook: `remaining_amount = total_amount - paid_amount`

**ReceivableItem**
- `receivable()` → BelongsTo
- `masterItem()` → BelongsTo
- Saving hook: `subtotal = price * qty`

**ReceivablePayment**
- `receivable()` → BelongsTo

**AssetOwner ↔ Asset**
- `AssetOwner::assets()` HasMany; `Asset::assetOwner()/asset_owner()` BelongsTo
- `Asset::masterItem()/master_item()` BelongsTo

**TitipTabung** (`app/Models/TitipTabung.php`)
- `customer()`, `masterItem()`, `user()` → BelongsTo
- `pengambilan()` → HasMany `TitipTabungPengambilan` ordered by `tanggal_ambil DESC, id DESC`
- Accessor `sisa = max(0, jumlah - jumlah_diambil)`
- EasySoftDeletes, casts `status` to `StatusTitipTabung`, `biaya` decimal:2

**TitipTabungPengambilan**
- `titipTabung()`, `user()`, `voidedByUser()` → BelongsTo
- Accessor `is_void = voided_at !== null`

**Pengiriman** (`app/Models/Pengiriman.php`)
- `transaction()`, `customer()`, `masterItem()`, `user()` → BelongsTo
- `pemenuhan()` → HasMany `PengirimanPemenuhan` ordered by `tanggal_pemenuhan DESC, id DESC`
- Accessor `sisa = max(0, jumlah - jumlah_terkirim)`; casts `status` to `StatusPengiriman`

**PengirimanPemenuhan**
- `pengiriman()`, `user()` → BelongsTo
- Accessor `is_void = voided_at !== null`

**Transaction** also exposes `pengiriman()` (HasOne) and `titipTabung()` (HasOne) so a transaction's fulfillment can be resolved from either direction.

### 3.3 Constraints, casts, and hooks

- Unique constraints: `users.username`, `users.email`, `users.token`, `customers.nik`, `category_items.name`, `category_items.prefix`, `master_items.item_name`, `master_items.item_code`, `transactions.trx_number`, `receivables.invoice_number`.
- No DB foreign keys on `created_by`, `updated_by`, `prev_stock_id` (plain integers). `stock_items.transaction_id` is intentionally an indexed integer without an FK to avoid a circular FK with `transactions.stock_id`.
- Money columns are `integer` (rupiah), except `titip_tabung.biaya` (`decimal(15,2)`).
- Soft deletes: only `titip_tabung`.
- `Blameable` trait (`app/Models/Traits/Blameable.php`) sets `created_by` on create and `updated_by` on update when `auth()->check()`.

---

## 4. API endpoint documentation

All endpoints are under **`/api`**. Unless noted, authentication is required via the `Authorization` header containing the raw token (see [section 7](#7-authentication-and-authorization)).

### 4.1 Public routes

| Method | Endpoint | Controller method | Service | Purpose |
|---|---|---|---|---|
| POST | `/api/users/login` | `UserController@login` | `UserService@login` | Login, rotates token; rate-limited |

`POST /api/users` is **not public** anymore: it is an admin-only authenticated endpoint.

### 4.2 Authenticated routes

#### Users

| Method | Endpoint | Controller method | Service | Notes |
|---|---|---|---|---|
| POST | `/api/users` | `UserController@register` | `UserService@register` | Admin-only; role defaults to `operator`, accepts `admin`/`operator` |
| GET | `/api/users/current` | `UserController@get` | — (`Auth::user()`) | |
| PATCH | `/api/users/current` | `UserController@update` | `UserService@update` | Hashes new password when supplied |
| DELETE | `/api/users/logout` | `UserController@logout` | `UserService@logout` | Clears token and expiry |

#### Customers

| Method | Endpoint | Controller method | Service |
|---|---|---|---|
| POST | `/api/customers` | `CustomerController@create` | `CustomerService@create` |
| GET | `/api/customers` | `CustomerController@search` | `CustomerService@searchCustomer` |
| GET | `/api/customers/all` | `CustomerController@getAll` | `CustomerService@getAllCustomer` |
| GET | `/api/customers/{id}` | `CustomerController@get` | `CustomerService@getCustomerById` |
| PUT | `/api/customers/{id}` | `CustomerController@update` | `CustomerService@update` |
| PATCH | `/api/customers/{id}/inactive` | `CustomerController@inactiveCustomer` | `CustomerService@inactiveCustomer` |
| POST | `/api/customers/import-csv` | `CustomerController@importCsv` | `CustomerService@importCsv` |

#### Master items

| Method | Endpoint | Controller method | Service |
|---|---|---|---|
| GET | `/api/masteritems/all` | `MasterItemController@getAll` | `MasterItemService@getAll` |
| POST | `/api/masteritems` | `MasterItemController@create` | `MasterItemService@create` |
| GET | `/api/masteritems/{id}` | `MasterItemController@findById` | `MasterItemService@findById` |
| PUT | `/api/masteritems/{id}` | `MasterItemController@update` | `MasterItemService@update` |
| GET | `/api/masteritems/itemtype/{itemType}` | `MasterItemController@getItemByItemType` | `MasterItemService@getItemByItemType` |
| GET | `/api/masteritems/status/{flagStatus}` | `MasterItemController@getItemByFlagStatus` | `MasterItemService@getItemByFlagStatus` |
| GET | `/api/masteritems/itemGasIsi` | `MasterItemController@getMItemGasIsi` | `MasterItemService@getMItemGasIsi` |
| GET | `/api/masteritems/itemGas` | `MasterItemController@getMItemGas` | `MasterItemService@getMItemGas` |
| PATCH | `/api/masteritems/{id}/inactive` | `MasterItemController@inactiveItem` | `MasterItemService@inactiveItem` |

#### Stock items

| Method | Endpoint | Controller method | Service |
|---|---|---|---|
| POST | `/api/stockitems/{itemId}` | `StockItemController@createNewStock` | `StockItemService@createNewStock` |
| POST | `/api/stockitems/{itemId}/adjustments` | `StockItemController@createAdjustment` | `StockItemService@createAdjustment` |
| PUT | `/api/stockitems/{id}` | `StockItemController@updateStock` | `StockItemService@updateStock` |
| GET | `/api/stockitems/current` | `StockItemController@getCurrentStock` | `StockItemService@getCurrentStock` |
| GET | `/api/stockitems/detail/{itemId}` | `StockItemController@getDetailStock` | `StockItemService@getDetailStockByItem` |
| GET | `/api/stockitems/displayStock` | `StockItemController@getDisplayStock` | `StockItemService@getDisplayStock` |

`POST /api/stockitems/{itemId}/adjustments` is admin-only and accepts `quantity` (non-zero integer, signed) plus `reason` (required, max 100). `PUT /api/stockitems/{id}` is admin-only; it rejects `SALE`, `SALE_REVERSAL`, and `ADJUSTMENT` rows with 422.

#### Transactions

| Method | Endpoint | Controller method | Service |
|---|---|---|---|
| POST | `/api/transactions` | `TransactionController@autoCreateTransaction` | `TransactionService@autoCreateTransaction` |
| PATCH | `/api/transactions/{id}` | `TransactionController@autoUpdateTransaction` | `TransactionService@autoUpdateTransaction` |
| POST | `/api/transactions/{id}/void` | `TransactionController@voidTransaction` | `TransactionService@voidTransaction` |
| GET | `/api/transactions/date/{date?}` | `TransactionController@getTransactionByDate` | `TransactionService@getTransactionByDate` |
| GET | `/api/transactions/outstanding` | `TransactionController@getOutstandingTransaction` | `TransactionService@getOutsTransaction` |
| GET | `/api/transactions/chart/daily-sale` | `TransactionController@getDailySale` | `TransactionService@getDailySale` |
| GET | `/api/transactions/chart/top-customer` | `TransactionController@getTopCustomer` | `TransactionService@getTopCustomer` |

`{date?}` defaults to `Carbon::today()` in the route definition.

`POST /api/transactions` and `PATCH /api/transactions/{id}` return a transaction resource plus a top-level `warnings` array. Warnings are emitted when stock after a movement is below zero (`STOCK_NEGATIVE`); they do not block the transaction.

#### Debts

| Method | Endpoint | Controller method | Service |
|---|---|---|---|
| POST | `/api/debts` | `DebtController@create` | `DebtService@create` |
| PATCH | `/api/debts/{id}` | `DebtController@update` | `DebtService@update` |
| GET | `/api/debts/customer/{customerId}` | `DebtController@findDebtByCustId` | `DebtService@findDebtByCustId` |
| GET | `/api/debts/summary` | `DebtController@findDebtSummary` | `DebtService@findSummaryDebtGroupByCustomer` |
| GET | `/api/debts/outstanding` | `DebtController@findDebtOutstanding` | `DebtService@findDebtOutstanding` |

#### Receivables

| Method | Endpoint | Controller method | Service |
|---|---|---|---|
| GET | `/api/receivables` | `ReceivableController@getAll` | `ReceivableService@getAll` |
| GET | `/api/receivables/summary` | `ReceivableController@getSummary` | `ReceivableService@getSummary` |
| GET | `/api/receivables/outstanding` | `ReceivableController@getOutstanding` | `ReceivableService@getOutstanding` |
| GET | `/api/receivables/customer/{customerId}` | `ReceivableController@getByCustomerId` | `ReceivableService@getByCustomerId` |
| GET | `/api/receivables/{id}` | `ReceivableController@getById` | `ReceivableService@getReceivableById` |
| POST | `/api/receivables/{id}/payments` | `ReceivableController@addPayment` | `ReceivableService@addPayment` |
| POST | `/api/receivables/{id}/void` | `ReceivableController@voidReceivable` | `ReceivableService@voidReceivable` |

Both void endpoints are admin-only. `POST /api/transactions/{id}/void` and
`POST /api/receivables/{id}/void` run the same atomic flow: the parent transaction gets
`status = VOID`, `voided_at = now()`, and `voided_by = <user id>`; related
`pengiriman`/`titip_tabung` rows get `status = VOID` (their computed `sisa` becomes 0 while
`jumlah`/`jumlah_terkirim`/`jumlah_diambil` are preserved); and the linked receivable gets
`status = VOID` with `remaining_amount = 0` while payment history is preserved. Stock is not
adjusted automatically. Pending kirim/titip and outstanding-payment queries exclude VOID records.

Optional query params for `GET /api/receivables`: `status`, `customer_id`. Optional for `/outstanding`: `customer_id`.

#### Asset owners

| Method | Endpoint | Controller method | Service |
|---|---|---|---|
| POST | `/api/assetowners` | `AssetOwnerController@create` | `AssetOwnerService@create` |
| GET | `/api/assetowners/all` | `AssetOwnerController@getAll` | `AssetOwnerService@getAll` |
| GET | `/api/assetowners/{id}` | `AssetOwnerController@find` | `AssetOwnerService@findById` |
| PATCH | `/api/assetowners/{id}` | `AssetOwnerController@update` | `AssetOwnerService@update` |
| PATCH | `/api/assetowners/{id}/inactive` | `AssetOwnerController@inactiveOwner` | `AssetOwnerService@inactiveOwner` |

#### Assets

| Method | Endpoint | Controller method | Service |
|---|---|---|---|
| POST | `/api/assets` | `AssetController@create` | `AssetService@create` |
| PATCH | `/api/assets/{id}` | `AssetController@update` | `AssetService@update` |
| GET | `/api/assets/summary` | `AssetController@getSumAssetByOwner` | `AssetService@getSummaryAssetByOwner` |
| GET | `/api/assets/details/{ownerId}/{itemId}` | `AssetController@getDetailAsset` | `AssetService@getDetailAsset` |

#### Category items

| Method | Endpoint | Controller method | Service |
|---|---|---|---|
| POST | `/api/categoryitems` | `CategoryItemController@create` | `CategoryItemService@create` |
| GET | `/api/categoryitems/all` | `CategoryItemController@getAll` | `CategoryItemService@getAllCategoryItem` |
| GET | `/api/categoryitems/active` | `CategoryItemController@getActiveCategoryItems` | `CategoryItemService@getActiveCategoryItem` |
| GET | `/api/categoryitems/{id}` | `CategoryItemController@get` | `CategoryItemService@getCategoryItemId` |
| PATCH | `/api/categoryitems/{id}` | `CategoryItemController@update` | `CategoryItemService@update` |
| DELETE | `/api/categoryitems/{id}` | `CategoryItemController@delete` | `CategoryItemService@delete` |
| PATCH | `/api/categoryitems/{id}/inactive` | `CategoryItemController@inactiveOwner` | `CategoryItemService@inactiveCategoryItem` |

#### Titip tabung

| Method | Endpoint | Controller method | Service |
|---|---|---|---|
| GET | `/api/titip-tabung` | `TitipTabungController@index` | `TitipTabungService@list` |
| POST | `/api/titip-tabung` | `TitipTabungController@store` | `TitipTabungService@create` |
| GET | `/api/titip-tabung/ringkasan` | `TitipTabungController@ringkasan` | `TitipTabungService@ringkasan` |
| GET | `/api/titip-tabung/{id}` | `TitipTabungController@show` | `TitipTabungService@findById` |
| PUT | `/api/titip-tabung/{id}` | `TitipTabungController@update` | `TitipTabungService@update` |
| DELETE | `/api/titip-tabung/{id}` | `TitipTabungController@destroy` | `TitipTabungService@delete` |
| POST | `/api/titip-tabung/{id}/pengambilan` | `TitipTabungController@storePengambilan` | `TitipTabungService@catatPengambilan` |
| POST | `/api/titip-tabung/{id}/pengambilan/{pengambilanId}/void` | `TitipTabungController@voidPengambilan` | `TitipTabungService@voidPengambilan` |
| POST | `/api/titip-tabung/{id}/batalkan` | `TitipTabungController@batalkan` | `TitipTabungService@batalkan` |

List query params (`TitipTabungIndexRequest`): `status`, `tanggal_dari`, `tanggal_sampai`, `search`, `per_page` (max 100).

#### Pengiriman (Kirim)

| Method | Endpoint | Controller method | Service |
|---|---|---|---|
| GET | `/api/pengiriman` | `PengirimanController@index` | `PengirimanService@list` |
| POST | `/api/pengiriman` | `PengirimanController@store` | `PengirimanService@create` |
| GET | `/api/pengiriman/{id}` | `PengirimanController@show` | `PengirimanService@findById` |
| POST | `/api/pengiriman/{id}/pemenuhan` | `PengirimanController@storePemenuhan` | `PengirimanService@catatPemenuhan` |
| POST | `/api/pengiriman/{id}/pemenuhan/{pemenuhanId}/void` | `PengirimanController@voidPemenuhan` | `PengirimanService@voidPemenuhan` |
| POST | `/api/pengiriman/{id}/batalkan` | `PengirimanController@batalkan` | `PengirimanService@batalkan` |

`POST /api/pengiriman/{id}/pemenuhan` accepts an optional `payment` object:
`payment.amount` (required when present, numeric, min 1), `payment.payment_method_id`
(nullable, exists in `payment_methods`), and `payment.payment_method` (nullable, max 50).
Void and cancel are admin-only.

#### Dashboard

| Method | Endpoint | Controller method | Service |
|---|---|---|---|
| GET | `/api/dashboard/outstanding-payments` | `DashboardController@outstandingPayments` | `DashboardService@getOutstandingPayments` |
| GET | `/api/dashboard/pending-titip-kirim` | `DashboardController@pendingTitipKirim` | `DashboardService@getPendingTitipKirim` |

`outstanding-payments` items include a `fulfillment` object
(`{ type: 'KIRIM'|'TITIP', id, status, jumlah, sisa }`) resolved from the transaction source,
or `null` for `STANDARD` transactions. `pending-titip-kirim` items include the linked
`receivable` summary (`{ id, invoice_number, status, total_amount, paid_amount, remaining_amount }`)
or `null` when the record has no transaction/receivable.

### 4.3 Response shapes (examples of actual conventions)

- Single resource: `{ "data": { ... } }` via `JsonResource`.
- Collection: `{ "data": [ ... ] }` via `ResourceCollection`.
- Paginated collection: Laravel paginator adds `links` and `meta` alongside `data`.
- Stock movement result: `{ "data": { "stock": <signed integer> } }`.
- Transaction create/update: `{ "data": { ... }, "warnings": [ ... ] }`.
  - Warning shape: `{ "code": "STOCK_NEGATIVE", "item_id": 1, "stock_after": -3, "message": "..." }`.
  - Transaction create returns 201; update returns 200.
- Error examples actually used across modules:
  - `{ "error": "CUSTOMER_NOT_FOUND" }`
  - `{ "errors": "OWNER_NOT_FOUND" }`
  - `{ "errors": { "field": ["message"] } }`
  - `{ "message": "...", "errors": { "field": ["..."] } }` (Titip Tabung)

---

## 5. Controller and service responsibilities

### 5.1 Controllers (all thin)

Controllers generally:
1. Resolve the authenticated user.
2. Take `$request->validated()`.
3. Call one service method.
4. Return an API Resource with an explicit HTTP status.

Files: `app/Http/Controllers/`.

| Controller | Responsibility | Notes |
|---|---|---|
| `UserController` | register, login, current user, update, logout | login public; register admin-only (`role:admin`) |
| `CustomerController` | create/update/search + CSV import + deactivate | delete route is no longer registered |
| `MasterItemController` | master items, filtered lookups, deactivate | wraps single model in `collect([$model])` |
| `StockItemController` | purchase input, adjustment, legacy update, current/detail/display stock | adjustment and legacy update are admin-only |
| `TransactionController` | create/update sales, reports | create 201/update 200, both add `warnings` |
| `DebtController` | legacy debt ledger | |
| `ReceivableController` | list/detail/outstanding/summary/payments | |
| `AssetOwnerController` | owners CRUD/deactivate | |
| `AssetController` | asset in/out and reports | |
| `CategoryItemController` | categories CRUD/deactivate | reuses `CategoryItemCreateRequest` for update |
| `TitipTabungController` | consignment CRUD, pickups, void, cancel, summary | newest, most complete module |

`ReceivableItemController.php` and `ReceivablePaymentController.php` are empty.

### 5.2 Services (business layer)

| Service | Responsibilities |
|---|---|
| `UserService` | register (hash password, generate UUID token + expiry, default role), login (Hash check, rotate token + expiry), update profile (hash new password), logout (clear token/expiry), uniqueness checks |
| `CustomerService` | create/update with uniqueness checks, search, deactivate/reactivate, CSV import in a DB transaction |
| `CategoryItemService` | create/update, delete guard (blocked if items exist), prefix/name uniqueness, deactivate/reactivate |
| `MasterItemService` | create/update, item-code generation, uniqueness, filtered queries, deactivate/reactivate |
| `StockItemService` | append stock movements (`PURCHASE`, `SALE`, `SALE_REVERSAL`, `ADJUSTMENT`), attach transaction id, guard legacy updates, aggregate current/detail/display metrics |
| `TransactionService` | atomic create/update of transaction + append-only stock ledger + receivable; reversal on stock-affecting edits; negative-stock warnings; trx number generation; reports |
| `ReceivableService` | auto create/update receivable from transaction, list/detail/summary/outstanding, add payment, transaction-sourced payment for fulfillment/pickup, invoice generation |
| `ReceivableItemService` | create/update receivable line item (subtotal via model hook) |
| `ReceivablePaymentService` | create/update receivable payment |
| `DebtService` | legacy debt create/update/query + business rule "at least one amount non-zero" |
| `AssetOwnerService` | owner create/update/deactivate, name uniqueness |
| `AssetService` | asset create/update with direction normalization, summaries/details, empty-gas aggregation |
| `TitipTabungService` | consignment create/update/cancel/delete, pickup recording (optionally with atomic payment), void with audit, status derivation, summary |
| `PengirimanService` | delivery create/update/sync, fulfillment recording (optionally with atomic payment), void fulfillment, cancel |

### 5.3 Repositories (query layer)

Repositories contain Eloquent/`DB::table` queries. Some services bypass them for model saves. Repositories generally do **not** contain business rules.

`app/Repositories/`:
`AssetOwnerRepository`, `AssetRepository`, `CategoryItemRepository`, `CustomerRepository`, `DebtRepository`, `MasterItemRepository`, `PaymentMethodRepository`, `PengirimanRepository`, `ReceivableRepository`, `ReceivableItemRespository` (typo), `ReceivablePaymentRepository`, `StockItemRepository`, `TitipTabungRepository`, `TransactionRepository`, `UserRepository`.

---

## 6. Business process workflows

### 6.1 Item and category management

- Item code is generated as `category.prefix` + 3-digit zero-padded sequence where the sequence is the number of existing items in the category + 1 (`MasterItemService::generateItemCode` → `MasterItemRepository::getLastSequenceByCategoryId`, which uses `lockForUpdate()->count()`).
- Item creation is wrapped in `DB::transaction`.
- Category deletion is blocked if any master item references it (`CategoryItemRepository::validateCategoryMasterItem`).
- Deactivation toggles `active_flag` and `inactive_date`.

### 6.2 Stock / inventory

`stock_items` is a **signed, append-only ledger**; current stock for an item is `SUM(stock)`. Every row records a `movement_type` and optionally a `reason` and `transaction_id`.

| Movement | Written by | Sign | Notes |
|---|---|---|---|
| `OPENING` | — | — | Enum value reserved for opening balances; no code emits it yet (backlog) |
| `PURCHASE` | `POST /api/stockitems/{itemId}` | positive `stock` | Manual incoming stock; `prev_stock_id = 0`, `transaction_id = null` |
| `SALE` | transaction create/edit | negative `stock` | `transaction_id` is attached immediately after the transaction row is created |
| `SALE_REVERSAL` | stock-affecting transaction edit | positive (`-original.stock`) | Reverses the previous `SALE`; keeps the original `transaction_id` |
| `ADJUSTMENT` | `POST /api/stockitems/{itemId}/adjustments` | signed non-zero | Admin-only; `reason` required (max 100); `transaction_id = null` |

- `StockItemService::autoStockFromTransaction` sets `prev_stock_id` to the latest stock row for the item; `createNewStock` deliberately uses `0` to mark manual purchase input.
- The only legitimate in-place ledger update is `attachTransaction` on a newly-created `SALE` row during transaction creation. Legacy `PUT /api/stockitems/{id}` can still edit `PURCHASE`/`OPENING` rows but rejects `SALE`, `SALE_REVERSAL`, and `ADJUSTMENT` with 422; its removal is in the backlog.
- `getCurrentStock` aggregates by item/category.
- `getDetailStockByItem` returns up to 3 rows where `prev_stock_id = 0`; it is purchase-input history, **not** a complete ledger history.
- `getDisplayStock` computes:
  - `running_stock` = sum of stock for items with `gas_role = FILLED`
  - `gas_owned` = sum of asset quantity for items with `gas_role = EMPTY`
  - `empty_gas = max(gas_owned - running_stock, 0)`
  - `yesterday_stock` = sum of filled-gas stock rows created before today

### 6.3 Sales transaction and receivable creation

`TransactionService::autoCreateTransaction` (inside `DB::transaction`):

1. Validate customer and item exist.
2. Append a `SALE` stock row with `stock = -quantity` (transaction quantity itself is stored positive).
3. Generate `trx_number` = `TRX-{YYYYMMDD}-{itemId}-{0001..}` using the last transaction for that item today.
4. Create the `transactions` row (`total` computed by model hook).
5. Attach the new transaction id to the `SALE` row (`stock_items.transaction_id`) — the only in-place ledger update in the create flow.
6. Call `ReceivableService::autoCreateReceivableFromTransaction`, which:
   - generates invoice number `INV-{YYYYMMDD}-{seq}`,
   - sets invoice date = now, due date = now + 30 days,
   - computes `total_amount = price × quantity`,
   - resolves payment status:
     - `CASH` → `PAID`, paid = total
     - `PARTIAL` → `PARTIAL`, paid = supplied `paid_amount`
     - otherwise → `UNPAID`, paid = 0
   - creates receivable via morph relation,
   - creates one receivable item,
   - creates one receivable payment record.
7. Compute warnings and return the transaction with eager-loaded relations.

`TransactionService::autoUpdateTransaction` (inside `DB::transaction`, transaction row locked):

- It first locks the transaction, then reads its current `stock_id`.
- If `item_id` or `quantity` changes, it appends:
  1. `SALE_REVERSAL` for the old stock row, and
  2. a new `SALE` row for the new item/quantity, already linked to the transaction.
- The transaction's `stock_id` is repointed to the new `SALE` row. Historical ledger rows are not deleted or rewritten.
- If neither item nor quantity changes, no new stock movement is written; only the transaction/receivable fields are updated.
- Warnings cover both the new item and the previously affected item when a stock-affecting edit occurs.

`quantity` validation requires `min:1`; `amount` requires `min:0`; `payment_method` is restricted to `CASH` or `PARTIAL` (`TransactionCreateRequest`, `TransactionUpdateRequest`).

### 6.4 Receivable payments

`ReceivableService::addPayment` (inside `DB::transaction`):

1. Load receivable (no row lock).
2. Reject if status is `PAID` or `remaining_amount <= 0` → `RECEIVABLE_ALREADY_PAID` (400).
3. Reject if payment amount exceeds remaining → `AMOUNT_EXCEEDS_REMAINING_BALANCE` (400).
4. Create `receivable_payments` row.
5. Recompute `paid_amount` and status (`PAID` if paid ≥ total, else `PARTIAL`).
6. `remaining_amount` is recalculated by the model saving hook.

`ReceivablePaymentRequest` validation: `amount` required numeric min 1; `payment_method` in `CASH,TRANSFER,QRIS,DEBIT,PARTIAL`.

### 6.5 Debts (legacy)

Independent of transactions/receivables. Create/update accepts `customer_id`, `description`, `amount_pay`, `total`; service enforces that at least one of `amount_pay`/`total` is non-zero (`DebtService::validateOneAmountNotZero` → `ONE_OF_AMOUNT_MUST_NOT_ZERO`, 400).

Summary groups by customer. Outstanding uses a `havingRaw` filter. **Note:** the `debt_left` sign differs between summary and outstanding queries (see [section 10](#10-known-issues-and-technical-debt)).

### 6.6 Assets

`AssetService`:
- Resolves direction from `flag` or `type` (`MASUK/IN/+` → positive; `KELUAR/OUT/-` → negative).
- Normalizes stored `flag` to `MASUK` when quantity ≥ 0, else `KELUAR`.
- Defaults `cogs`/`selling_price` to 0 when absent.
- Wrapped in `DB::transaction`.
- Uses `Schema::hasColumn('assets', 'flag')` before writing `flag`.
- Summary aggregates by owner + item; details return rows for owner/item.

### 6.7 Titip tabung (cylinder consignment)

`TitipTabungService` (all mutations inside `DB::transaction`, and row-locking reads via `findByIdForUpdate`):

- **Create:** status `dititipkan`, `jumlah_diambil = 0`, optional `biaya`, `catatan`, `user_id`.
- **Update:** allowed only for `dititipkan`/`sebagian`; `jumlah` cannot go below `jumlah_diambil`; customer/item cannot change once pickups exist; `tanggal_titip` cannot move past the earliest active pickup; `biaya` preserved when key absent, set to 0 when explicitly null; status re-derived.
- **Pickup:** allowed only for `dititipkan`/`sebagian`; `1 ≤ jumlah ≤ sisa`; date not before `tanggal_titip` and not in the future; default today (Asia/Jakarta); inserts pickup row; recomputes `jumlah_diambil` from non-void pickups; status = `fromJumlah(...)`.
- **Void pickup:** requires a reason; already-void rejected; marks `voided_at`, `void_reason`, `voided_by`; recomputes totals/status (keeps `dibatalkan` final).
- **Cancel:** only when `jumlah_diambil = 0`; sets `dibatalkan`.
- **Delete:** soft delete only when status is `dititipkan`/`dibatalkan` and `jumlah_diambil = 0`.
- **Summary (`ringkasan`):** groups active statuses (`dititipkan`, `sebagian`), returns total `jumlah`, total remaining, and count.
- **Important:** this module **does not modify `stock_items` or `assets`** (asserted by tests).

`StatusTitipTabung` enum (`app/Enums/StatusTitipTabung.php`):
- `DITITIPKAN`, `SEBAGIAN`, `SELESAI`, `DIBATALKAN`
- `fromJumlah(jumlahDiambil, jumlah)`, `canBeEdited()`, `canBeDeleted()`, `canRecordPickup()`, `label()`.

### 6.8 Customer CSV import

`CustomerService::importCsv`:
- Detects delimiter (`;` if present on first line, else `,`).
- Reads with `league/csv` (`setHeaderOffset(0)`).
- Runs inside `DB::beginTransaction()` / `commit()` / `rollBack()`.
- Generates a random NIK for blank/zero values.
- Writes rows directly via `CustomerRepository::create` (bypasses name/email/nik uniqueness checks).

### 6.9 Atomic receivable payment on fulfillment/pickup

`PengirimanService::catatPemenuhan` and `TitipTabungService::catatPengambilan` run inside their
existing `DB::transaction`. When the request carries `payment`:

1. The linked `transaction_id` must exist and resolve to an active receivable
   (`remaining_amount > 0`, status not `PAID`); otherwise a 422 validation error is thrown.
2. `ReceivableService::addPaymentForTransaction` validates the amount against the remaining
   balance (overpayment → 422), resolves the payment method (code auto-filled from
   `payment_method_id` when supplied), and records the payment with `payment_date` equal to
   `tanggal_pemenuhan` / `tanggal_ambil`.
3. Any failure rolls back the entire outer transaction, so the fulfillment/pickup row and the
   `jumlah_terkirim`/`jumlah_diambil` update are cancelled together with the payment.
4. The returned model reloads `transaction.receivables` (and its usual relations) so the
   resource can expose the updated `receivable` summary.

Repository list/detail/pending queries eager-load `transaction.receivables`;
`ReceivableService::getOutstanding` eager-loads `source.pengiriman` and `source.titipTabung` so
the dashboard can expose the cross-fulfillment indicator without N+1 queries.

---

## 7. Authentication and authorization

### 7.1 Token authentication

`app/Http/Middleware/ApiAuthMiddleware.php`:

1. Reads the `Authorization` header **verbatim** (no `Bearer` parsing).
2. Looks up `User::where('token', $token)->first()`.
3. Rejects when the token is missing, the user is not found, `token_expires_at` is null, or the expiry is in the past.
4. On success: `Auth::login($user)` so `Auth::user()` and the `Blameable` trait work for the request.
5. On failure: `401` with:
   ```json
   { "errors": { "message": ["unauthorized"] } }
   ```

Token lifecycle:

- `AUTH_TOKEN_TTL_HOURS` (`config/auth.php`) defaults to 24 and enforces a minimum of 1 hour.
- Registration/admin user creation generates a UUID token and `token_expires_at`.
- Login checks the password, rotates the token, and refreshes `token_expires_at`.
- Logout sets both `token` and `token_expires_at` to `null`.
- `expiresIn` is retained for backward compatibility as `ceil(TTL hours / 24)` (day granularity).
- `UserResource` returns `role`, the token when present, ISO-8601 `token_expires_at`, and `expiresIn`.
- Tokens remain stored in plaintext in `users.token` (active risk; see [section 10](#10-known-issues-and-technical-debt)).
- `sanctum` is installed but not used.

### 7.2 Roles and authorization matrix

Authorization uses `users.role` (`admin` or `operator`) through the `EnsureRole` middleware, registered as the `role` alias in `bootstrap/app.php`.

- Missing authenticated user → 401 `unauthorized`.
- Authenticated but wrong role → 403 `forbidden`.

Admin-only endpoints (everything else in the authenticated group is available to both roles):

| Area | Admin-only operations |
|---|---|
| Users | `POST /api/users` |
| Customers | `POST /api/customers/import-csv`, `PATCH /api/customers/{id}/inactive` |
| Master items | create, update, deactivate |
| Stock items | `POST /api/stockitems/{itemId}/adjustments`, legacy `PUT /api/stockitems/{id}` |
| Transactions | `PATCH /api/transactions/{id}`, `POST /api/transactions/{id}/void` |
| Receivables | `POST /api/receivables/{id}/void` |
| Debts | `PATCH /api/debts/{id}` |
| Asset owners | create, update, deactivate |
| Category items | create, update, delete, deactivate |
| Titip tabung | delete, void pickup, cancel |

There is still **no per-owner/per-record scoping**; the role check is endpoint-level only.

### 7.3 Rate limiting

- Login: 5 requests/minute keyed by `lowercase(email)|IP`.
- API: 60 requests/minute keyed by authenticated user id, falling back to IP.
- `bootstrap/app.php` calls `throttleApi('api')` and registers `ApiAuthMiddleware` before `ThrottleRequests` so authenticated requests are keyed by user id.
- Excess requests receive Laravel's standard 429 response.

### 7.4 CORS and proxies

- `config/cors.php`: paths `api/*` and `sanctum/csrf-cookie`; methods/headers `*`; `supports_credentials = false`.
- Allowed origins come from `CORS_ALLOWED_ORIGINS` (comma-separated, trimmed, empty entries removed); default `http://localhost:5173`.
- Trusted proxies come from `TRUSTED_PROXIES` in `bootstrap/app.php` (defaults include loopback and private Docker networks; override for the actual proxy/CDN ranges).

### 7.5 Admin bootstrap

`php artisan app:create-admin {name} {email} {password}` creates an admin account or promotes an existing account with that email to `admin`. It hashes the password and resets the username to the supplied value. There is no public bootstrap/signup endpoint; production admin creation uses this command after migration (see [section 13](#13-repository-status-and-production-deployment)).

---

## 8. Coding conventions

### Naming
- Classes/methods: PascalCase/camelCase (PSR-4).
- DB columns: mostly `snake_case`; legacy outliers: `expiresIn`, `prev_stock_id`.
- Mixed Indonesian/English appears in the newest module (`TitipTabungService`: `jumlah`, `pengambilan`, `ringkasan`, `batalkan`). Older modules are English.
- Repository typo exists in a filename/class: `ReceivableItemRespository`.

### Controllers
- Thin; validate via FormRequest; delegate to one service; return Resource with explicit status.
- Many methods call `Auth::user();` as a no-op before delegating.

### Validation
- One FormRequest per operation under `app/Http/Requests/<Domain>/`.
- Older requests override `failedValidation()` returning HTTP **400** with an `errors` message bag.
- Newer Titip Tabung requests return HTTP **422** with `message` + `errors`.
- Existence checks (`exists:...`) are used in Titip Tabung, but older modules often rely on service-level lookups instead.

### Services
- Constructor dependency injection.
- Business rules and `DB::transaction` live here.
- Domain failures thrown as `HttpResponseException` with JSON payloads.
- Error payload shapes vary (see section 4.3).

### Repositories
- Eloquent queries; `DB::table` + `selectRaw` for aggregates; `lockForUpdate` in selected paths.
- Return models/collections/paginators; generally no business rules.

### Models
- Explicit `$table`, `$primaryKey`, `$keyType`, `$timestamps`, `$incrementing`.
- `$fillable` lists used consistently.
- Casts declared via `casts()` method (Laravel 11+ style).
- Model boot hooks used for derived totals (`Transaction`, `Receivable`, `ReceivableItem`).

### Formatting / tooling
- Laravel Pint is available as a dev dependency.
- `.editorconfig` present.
- No `declare(strict_types=1)` in application files.

### Testing
- Feature tests hit real HTTP endpoints against MySQL `gas_app_test`.
- `tests/TestCase.php` deletes all business tables in `setUp()` and seeds a `hanna` user with token `test`.
- Guard exists: `assertSafeTestDatabase()` requires the DB name to end with `_test`.
- No `RefreshDatabase`/`DatabaseTransactions` trait is used.
- Unit coverage is minimal (`StatusTitipTabungTest`, `TestDatabaseGuardTest`).

---

## 9. Important dependencies

From `composer.json`:

### Production
| Package | Use |
|---|---|
| `laravel/framework: ^13.0` | Core framework |
| `laravel/sanctum: ^4.0` | Installed but unused |
| `laravel/tinker: ^3.0` | CLI REPL |
| `laravel/ui: ^4.6` | Installed |
| `league/csv: ^9.22` | Customer CSV import |
| `nunomaduro/termwind: ^2.3` | CLI formatting |
| `spatie/laravel-backup: ^10.3` | Backups (`config/backup.php`) |

### Development
| Package | Use |
|---|---|
| `phpunit/phpunit: ^11.0.1` | Tests |
| `laravel/pint: ^1.13` | Code style |
| `fakerphp/faker: ^1.23` | Factories/seeders |
| `mockery/mockery: ^1.6` | Mocking |
| `nunomaduro/collision: ^8.1` | Test output |
| `laravel/sail: ^1.26` | Docker dev environment |
| `laravel/pail: ^1.1` | Log viewer |

### Configuration notes
- `config/cors.php`: `paths = ['api/*', 'sanctum/csrf-cookie']`; allowed origins from `CORS_ALLOWED_ORIGINS` (default `http://localhost:5173`); `supports_credentials = false`.
- `config/auth.php`: `token_ttl_hours` from `AUTH_TOKEN_TTL_HOURS` (default 24, effective minimum 1).
- `bootstrap/app.php`: `throttleApi('api')`, `role` middleware alias, `TRUSTED_PROXIES` support, and auth-before-throttle priority.
- Rate limits: login 5/minute per `email|IP`; API 60/minute per user id or IP.
- Only login is public; every other API route is behind `ApiAuthMiddleware`, with selected endpoints additionally guarded by `role:admin`.
- `app:create-admin` is the supported way to create/promote an admin; no seeder is required in production.
- `phpunit.xml` forces `DB_CONNECTION=mysql`, `DB_DATABASE=gas_app_test`.

---

## 10. Known issues and technical debt

Severity reflects impact on correctness/security, based on verified code. Fixed items have been removed from this active list: password hashing on update, role authorization, token expiry enforcement, CORS wildcard/credentials, broken customer delete route, `AssetOwnerService::$user->idl`, and in-place transaction ledger mutation.

### Critical

1. **Plaintext bearer tokens at rest.**
   - `ApiAuthMiddleware` looks up `User::where('token', ...)` and `UserResource` exposes the token.
   - Tokens are UUIDs, but are not hashed or individually revoked apart from logout/rotation; a DB read exposes usable sessions until expiry.

### High

2. **No stock availability enforcement.**
   - Sales and adjustments always append the requested movement. Negative stock is reported through `warnings` (`STOCK_NEGATIVE`) but not blocked or reconciled.

3. **Legacy stock update remains an append-only exception.**
   - `PUT /api/stockitems/{id}` is still registered (admin-only). It rejects `SALE`, `SALE_REVERSAL`, and `ADJUSTMENT`, but can still mutate `PURCHASE`/`OPENING` rows in place. Removal is tracked in `BACKLOG.md`.

4. **Receivable payment/item edit overwrites only the first record.**
   - `ReceivablePaymentService::autoUpdateReceivablePaymentFromTransaction` and `ReceivableItemService::autoUpdateReceivableItemFromTransaction` use `first()`. Multiple payments created via `addPayment` can be corrupted when the source transaction is edited.

5. **`addPayment` lacks a row lock.**
   - `ReceivableService::addPayment` reads then updates without `lockForUpdate`, allowing concurrent overpayment/lost updates.

6. **No overpayment/consistency validation at receivable creation.**
   - `ReceivableService::resolvePaymentStatus` accepts `PARTIAL` with `paid_amount > total_amount`, producing a negative `remaining_amount` via the model hook.
   - `CASH` ignores supplied `paid_amount`.

7. **Debt outstanding sign is inverted.**
   - `DebtRepository::findSummaryDebtGroupByCustomer` uses `SUM(total) - SUM(amount_pay)`, while `findDebtOutstanding` uses `SUM(amount_pay) - SUM(total)` and filters on that inverted expression.

8. **Generated item code is not persisted on category change.**
   - `MasterItemService::update` computes a new `item_code` when `category_id` changes but saves `$masterItem->item_code` (the old code).

9. **Outstanding/report filters use hardcoded names and descriptions.**
   - `TransactionRepository::getOutstandingTransaction` filters descriptions (`umum`, `balancing`, `%done%`, `%teh iya%`), and `getTop10Customer` excludes hardcoded customer-name patterns. `BACKLOG.md` plans an explicit excluded-customer flag.

10. **Numbering races / sequence logic.**
    - Invoice sequence derives `substr(invoice_number, -4)` and does not truly reset per day.
    - Transaction numbers use the last transaction for the item today; concurrent creates can still collide on unique `trx_number`.

### Medium

11. **`gas_role` is only auto-populated for two exact legacy names.**
    - `MasterItemService::resolveGasRole` maps only `GAS LPG 3KG ISI` and `GAS LPG 3KG KOSONG`; requests do not expose `gas_role`. New/custom filled/empty gas items will not contribute to `displayStock` until data is corrected manually.

12. **Stock detail is not full ledger history.**
    - `getDetailStockByItem` returns at most 3 rows with `prev_stock_id = 0`, so it shows purchase-input history only and hides sales, reversals, and adjustments.

13. **N+1 queries from `in_stock`.**
    - `MasterItem::$appends = ['in_stock']`; the accessor sums `stockitem`, but list queries eager-load only `categoryItem`.

14. **Full request payloads are logged.**
    - `TransactionService` logs transaction payloads (including customer/item/amount fields) at info/debug level and logs the payload on failure.

15. **Optional customer fields accessed unconditionally.**
    - `CustomerService::create/update` reads `$data['email']`, `$data['address']`, `$data['phone']` even though requests mark them nullable.

16. **CSV import bypasses validations.**
    - Raw rows are inserted directly; uniqueness checks are skipped; `generateRandomNumber()` is only 3 digits, making unique-`nik` collisions likely.

17. **Category prefix uniqueness not checked on update.**
    - `CategoryItemService::update` validates name but not prefix; a DB unique failure surfaces as a 500.

18. **Missing indexes for common filters.**
    - No explicit indexes on `transactions.created_at/customer_id/item_id`, `receivables.status/customer_id`, `assets.owner_id/item_id`, or `stock_items.created_at`. (`token_expires_at` and `stock_items.transaction_id` are indexed.)

19. **No FKs on audit/history columns.**
    - `created_by`, `updated_by`, and `prev_stock_id` are plain integers. `stock_items.transaction_id` intentionally has no FK to avoid a circular dependency; this is a design decision, not an oversight.

20. **Inconsistent error envelopes and status codes.**
    - Mix of 400/422 and `error`/`errors` string/bag/`message+errors`.

21. **Tests depend on a live MySQL database and delete data.**
    - `tests/TestCase.php` performs raw `DB::delete(...)`. The `_test` suffix guard mitigates risk but CI remains environment-dependent.

22. **`OPENING` is not implemented.**
    - The enum value and `movement_type` column exist, but no service/route emits `OPENING`; manual first stock is recorded as `PURCHASE`.

23. **Profile update request still requires `password`.**
    - `UserUpdateRequest` marks `password` required; the service only hashes it when non-empty, but clients cannot omit it cleanly.

### Low

24. **Hardcoded domain values remain outside reports.**
    - The in-stock threshold `< 3` is hardcoded in `MasterItem::inStock`; gas item name mapping remains in `MasterItemService`.

25. `Asset` has both a real `flag` column and `protected $appends = ['flag']` with a `getFlagAttribute` accessor.
26. `MasterItem::getSellingPricePerUnitAttribute` references an undefined `$this->quantity`.
27. `Receivable::$fillable` lists `invoice_date` twice; `source_id`/`source_type` are mass-assignable.
28. Empty controllers (`ReceivableItemController`, `ReceivablePaymentController`); unused `StockUpdateRequest`, `TransactionGetResourceUnused`.
29. Dead files: `routes/api(backup).php`, `backup/*` migrations, duplicate seeders (`MasterItemSearchSeeder`, `SearchSeeder`), zero-byte root files.
30. `users` migration `down()` drops `table_users` (wrong table name).
31. `sessions` table is unused under token auth.
32. `Customer::setCustomerTypeAttribute` upper-cases, but validation allows max 3 chars while the column is 5.
33. Default Laravel `README.md`; domain docs are split between `docs/BACKEND_ARCHITECTURE.md` and `docs/BACKLOG.md`.

---

## 11. Important considerations before modifying existing code

### General rules for future changes

1. **Preserve working flows first.** Sales creation, receivable payment, and Titip Tabung pickup/void have passing feature tests. Treat their current behavior as the contract unless a task explicitly changes it.
2. **Respect the layering.** New business logic belongs in a Service; DB access in a Repository; validation in a FormRequest; response shape in a Resource. Do not add business rules to controllers or repositories.
3. **Reuse existing services.** In particular:
   - `TransactionService` already orchestrates stock + transaction + receivable.
   - `ReceivableService` owns receivable lifecycle and payment state.
   - `TitipTabungService` owns consignment state transitions.
4. **Use `DB::transaction` for multi-table writes.** Follow existing patterns (transaction creation, receivable creation, Titip Tabung mutations).
5. **Keep the derived-value hooks consistent.** `Transaction.total`, `Receivable.remaining_amount`, and `ReceivableItem.subtotal` are computed in model `booted()` hooks. Any change to these fields must account for those hooks.

### Data-integrity cautions

6. **`stock_items` is append-only by design.** Transaction edits append `SALE_REVERSAL` + a new `SALE`; adjustments append `ADJUSTMENT`. Do not mutate historical `SALE`, `SALE_REVERSAL`, or `ADJUSTMENT` rows. The only intended in-place write is attaching `transaction_id` to a new `SALE` row. Legacy `PUT /api/stockitems/{id}` is an exception that remains for `PURCHASE`/`OPENING` rows pending removal.
7. **There are two debt concepts.** `debts` (legacy) and `receivables` (transaction-driven). Do not mix them without an explicit migration/reconciliation plan.
8. **Receivable payment history is currently single-record-oriented on update.** If adding multi-payment support to transaction edits, do not use `first()` blindly.
9. **No stock-availability enforcement exists.** Negative stock is only warned (`STOCK_NEGATIVE`); add explicit blocking/reconciliation if required.
10. **Invoice/transaction numbering is not fully concurrency-safe.** If adding idempotency/uniqueness guarantees, consider locks or DB sequences.
11. **`UNPAID` is unreachable from transaction creation** because validation only allows `CASH`/`PARTIAL`. If introducing `UNPAID`, update `TransactionCreateRequest`/`TransactionUpdateRequest` and the status logic together.

### Auth / security cautions

12. **Never log or expose tokens or password fields.** Existing `UserResource` exposes tokens when present and `TransactionService` logs payloads; be careful when adding serializers/logging.
13. **Hash passwords wherever `password` is written.** `UserService::register`, `UserService::update`, and `app:create-admin` use `hashingPassword`; derive any new path from the same method.
14. **Authorization is endpoint-level only.** `role:admin` protects selected mutations, but there is no policy layer or per-record/owner scoping. Add explicit checks for new sensitive endpoints.
15. **Token expiry is enforced via `token_expires_at`, not `expiresIn`.** `expiresIn` is retained only as a day-granularity compatibility field; middleware rejects null/past `token_expires_at`.

### Compatibility / environment cautions

16. **Tests run against MySQL `gas_app_test` and delete data.** Never point the test DB at development/production data; respect the `_test` suffix guard in `tests/TestCase.php`.
17. **Some files are dead or stale.** `routes/api(backup).php`, `backup/`, empty `ReceivableItemController`/`ReceivablePaymentController`, and duplicate seeders are not live behavior. Do not treat them as documentation.
18. **Gas-role mapping and the in-stock threshold still contain domain assumptions.** `MasterItemService::resolveGasRole` recognizes only two exact item names, and `MasterItem::inStock` hardcodes `< 3`; update both data and code deliberately.
19. **Migrations are order-sensitive.** The Titip Tabung upgrade migration throws if `titip_tabung` contains data and drops `tanggal_ambil`. Do not run it on populated environments without a data plan.
20. **Do not add new architecture styles silently.** Match the existing service/repository/resource pattern and error envelope used by the module being touched; discuss cross-cutting changes first.

### Quick "where to change X" map

| Requirement | Primary files |
|---|---|
| Sales transaction logic | `app/Services/TransactionService.php`, `app/Repositories/TransactionRepository.php`, `app/Http/Requests/Transaction/*` |
| Stock ledger / adjustments | `app/Services/StockItemService.php`, `app/Enums/StockMovementType.php`, `app/Http/Requests/StockItem/StockItemAdjustmentRequest.php` |
| Stock computation / display | `app/Services/StockItemService.php`, `app/Repositories/StockItemRepository.php`, `app/Models/MasterItem.php`, `app/Repositories/AssetRepository.php` |
| Receivable / payment logic | `app/Services/ReceivableService.php`, `app/Services/ReceivablePaymentService.php`, `app/Services/ReceivableItemService.php`, `app/Models/Receivable.php` |
| Legacy debt logic | `app/Services/DebtService.php`, `app/Repositories/DebtRepository.php` |
| Titip tabung workflow | `app/Services/TitipTabungService.php`, `app/Repositories/TitipTabungRepository.php`, `app/Enums/StatusTitipTabung.php` |
| Item code/category rules | `app/Services/MasterItemService.php`, `app/Services/CategoryItemService.php`, `app/Repositories/MasterItemRepository.php` |
| Asset in/out | `app/Services/AssetService.php`, `app/Repositories/AssetRepository.php` |
| Auth / roles | `app/Http/Middleware/ApiAuthMiddleware.php`, `app/Http/Middleware/EnsureRole.php`, `app/Services/UserService.php`, `app/Models/User.php` |
| Admin bootstrap | `app/Console/Commands/CreateAdminCommand.php` |
| Rate limit / CORS / proxies | `app/Providers/AppServiceProvider.php`, `config/cors.php`, `bootstrap/app.php` |
| Routes | `routes/api.php` |
| Response shapes | `app/Http/Resources/**` |
| Validation | `app/Http/Requests/**` |

---

## 12. Design decisions

### 12.1 Append-only stock ledger

- Every stock change is a new `stock_items` row with a signed `stock` and a `movement_type`. Current stock is always an aggregate (`SUM(stock)`), never a mutable balance column.
- Stock-affecting transaction edits are corrected by appending `SALE_REVERSAL` and a new `SALE`, not by rewriting history. This keeps past movements auditable and makes the edit path consistent with reporting/reconciliation.
- `stock_items.transaction_id` deliberately has **no foreign key**. `transactions.stock_id` already references `stock_items`, so an FK in both directions creates a circular dependency. The transaction row is created first with the new stock id, then the `SALE` row is linked in place.
- Negative stock is allowed but surfaced as a non-blocking warning (`STOCK_NEGATIVE`) so the operator sees the inconsistency without losing the sale. Blocking/reconciliation remains a product decision.
- `OPENING` is reserved for a future opening-balance flow; today the first manual stock is `PURCHASE` with `prev_stock_id = 0`.
- The legacy `PUT /api/stockitems/{id}` is retained temporarily for compatibility. It is admin-only and rejects immutable ledger types; removing it after the frontend fully uses adjustments is tracked in `BACKLOG.md`.

### 12.2 Explicit gas role

- Filled/empty semantics are stored in `master_items.gas_role` (`FILLED`/`EMPTY`) instead of matching fixed item names in every query.
- The migration backfills the two legacy names; `MasterItemService` still maps those names on create/update because the request API does not expose `gas_role` yet.
- Stock/asset queries (`StockItemRepository`, `MasterItemRepository`, `AssetRepository`) use `gas_role`, so renaming an item no longer breaks display-stock calculations once the role is set.

### 12.3 Single-role authorization and token TTL

- Authorization uses one `role` string per user (`admin`/`operator`) and a route middleware instead of a full policy layer. This matches the current small team/operator model and keeps the change surface contained.
- `operator` is the default role for created users; only `admin` can perform destructive/master-data operations. The first admin is created/promoted via `app:create-admin`, not a public signup.
- Bearer tokens now have a real server-side expiry (`token_expires_at`) configured by `AUTH_TOKEN_TTL_HOURS`. `expiresIn` is kept only for client compatibility because some clients/tests still read it.
- Public registration was removed from the product flow; user creation is an authenticated admin action.

### 12.4 Security configuration

- CORS is allow-list based (`CORS_ALLOWED_ORIGINS`) with credentials disabled; the API uses raw tokens rather than cookies.
- Deciding rate limits at the application level (login 5/min, API 60/min) provides basic brute-force/abuse protection without introducing a new package.
- Trusted proxies are configurable because the deployment may sit behind a proxy/CDN or Docker network; this keeps client IPs (and therefore rate-limit keys) meaningful.

---

## 13. Repository status and production deployment

### Repository status

- The backend is its own **private Git repository**; the Vue frontend lives in a separate repository. There is no shared monorepo release process.
- This document describes the backend only. Frontend build/deploy steps are owned by the frontend repository.
- The API contract in [section 4](#4-api-endpoint-documentation) is intended for the private frontend; there is no public API versioning layer.
- Do not commit local environment changes, credentials, or unrelated working-tree modifications when updating docs.

### Production initialization

1. Configure the environment before booting the app:
   - database credentials and `APP_*` values;
   - `CORS_ALLOWED_ORIGINS` (comma-separated frontend origins);
   - `TRUSTED_PROXIES` for the actual proxy/CDN ranges;
   - `AUTH_TOKEN_TTL_HOURS` (default 24).
2. Install production dependencies and build caches using the project’s container/deployment tooling.
3. Run migrations **without demo seeders**:
   - `php artisan migrate --force`
   - Do not run `db:seed` in production; seeders are for demo/local data.
4. Create or promote the first admin:
   - `php artisan app:create-admin {name} {email} {password}`
   - The account can log in immediately; the command hashes the password and sets `role = admin`.
5. If config/route caching is used, rebuild caches after environment changes (`php artisan config:cache`, `php artisan route:cache`).
6. Point the separately deployed frontend at the API base URL and verify CORS from the real origin.
7. Verify `/up` for health and perform a login + read-only request smoke test; avoid creating production test transactions unnecessarily.

### Operational notes

- The `cache`/`cache_locks` tables exist, so database-backed cache/rate limiting works without Redis.
- Token sessions are invalidated only by expiry, rotation on login, logout, or manual DB update; there is no admin “revoke all sessions” feature.
- Because tokens are stored plaintext, protect database backups and restrict DB access as production secrets.
- Run `./test.sh` **only** against the test database (via the project test wrapper); never run destructive test setup against production.

---

*End of document. Keep this file updated whenever routes, schema, service responsibilities, or documented issues change.*
