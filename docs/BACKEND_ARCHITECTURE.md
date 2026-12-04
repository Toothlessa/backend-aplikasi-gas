# BACKEND_ARCHITECTURE.md

> Persistent project knowledge for the **Gas Business Management Application** backend.
> This document describes the implementation **as it exists in the repository** and is intended as context for future coding sessions.
>
> - **Verified against:** current working tree (analysed 2026-12-04)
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

---

## 1. Project overview

This repository is the **REST API backend** for a gas distribution / retail business management application.

It manages, as implemented:

- Users and token-based login.
- Customers (with CSV import).
- Item categories and master items.
- Filled-gas stock movements (signed stock ledger).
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
│   └── TransactionType.php          # transaction, sales, return, adjustment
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
├── migrations/                       # 14 active migrations
├── seeders/                          # demo seeders + Master/*FixedSeeder
├── factories/                        # TitipTabungFactory, UserFactory, CustomerFactory
└── docs/backlog.md                   # untracked product backlog (Indonesian)

config/                               # cors.php, auth.php, database.php, etc.
tests/
├── Feature/                          # 12 integration suites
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
| `users` | `2024_02_01_040821_create_table_users.php` | `username` (unique), `password`, `email` (unique), `phone`, `token` (unique, nullable), `expiresIn`, `created_by`, `updated_by` | Password hashed on register; token stored plaintext |
| `customers` | `2024_11_28_055505_create_customers_table.php` | `customer_name`, `customer_type`, `nik` (unique), `email`, `address`, `phone`, `active_flag`, `inactive_date` | Nik unique |
| `asset_owners` | `2024_12_01_040820_create_asset_owners_table.php` | `name` (unique), `active_flag`, `inactive_date` | |
| `category_items` | `2024_12_01_040821_create_category_items_table.php` | `name` (unique), `prefix` (unique), `active_flag`, `inactive_date` | Prefix used to generate item code |
| `master_items` | `2024_12_01_040822_create_master_items_table.php` | `item_name` (unique), `item_code` (unique), `item_type`, `category_id` FK, `cost_of_goods_sold`, `selling_price`, `active_flag` | `item_type` cast to `ItemType` enum |
| `stock_items` | `2024_12_02_053230_create_stock_items_table.php` | `item_id` FK, `stock`, `cogs`, `selling_price`, `prev_stock_id` (bigint, no FK) | Signed ledger; current stock = SUM(stock) |
| `transactions` | `2025_01_12_105339_create_transactions_table.php` | `trx_number` (unique), `quantity`, `amount`, `total`, `description`, `item_id` FK, `stock_id` FK, `customer_id` FK | `total` auto = amount × quantity |
| `debts` | `2025_01_26_173035_create_debts_table.php` | `customer_id` FK, `description`, `amount_pay`, `total` | Legacy/parallel ledger |
| `assets` | `2025_02_03_170510_create_assets_table.php` | `owner_id` FK, `item_id` FK, `quantity`, `flag`, `cogs`, `selling_price`, `description` | Signed quantity for MASUK/KELUAR |
| `sessions` | `2025_06_13_180521_create_sessions_table.php` | Laravel session columns | Present but unused by token auth |
| `receivables` | `2026_02_03_143415_create_receivables_table.php` | `customer_id` FK, `invoice_number` (unique), `status`, `invoice_date`, `due_date`, `total_amount`, `paid_amount`, `remaining_amount`, `source_type`, `source_id` | Polymorphic source |
| `receivable_items` | `2026_02_03_143419_create_receivable_item_table.php` | `receivable_id` FK, `item_id` FK, `qty`, `price`, `subtotal` | `subtotal` auto = price × qty |
| `receivable_payments` | `2026_02_03_143420_create_receivable_payments_table.php` | `receivable_id` FK, `payment_date`, `amount`, `payment_method`, `description` | |
| `titip_tabung` | `2026_12_02_102500_create_titip_tabung_table.php` + `2026_12_03_041500_upgrade_titip_tabung_for_partial_pickup.php` | `customer_id` FK, `item_id` FK, `jumlah`, `jumlah_diambil`, `tanggal_titip`, `status`, `biaya`, `catatan`, `user_id` FK, soft deletes | Partial pickup upgrade adds `jumlah_diambil`, drops `tanggal_ambil` |
| `titip_tabung_pengambilan` | `2026_12_03_041500_upgrade_titip_tabung_for_partial_pickup.php` | `titip_tabung_id` FK, `jumlah`, `tanggal_ambil`, `catatan`, `user_id`, `voided_at`, `void_reason`, `voided_by` | Pickup history with void audit |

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
- `transaction()` → HasMany `Transaction.stock_id`
- `masteritem()` → BelongsTo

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

### 3.3 Constraints, casts, and hooks

- Unique constraints: `users.username`, `users.email`, `users.token`, `customers.nik`, `category_items.name`, `category_items.prefix`, `master_items.item_name`, `master_items.item_code`, `transactions.trx_number`, `receivables.invoice_number`.
- No DB foreign keys on `created_by`, `updated_by`, `prev_stock_id` (plain integers).
- Money columns are `integer` (rupiah), except `titip_tabung.biaya` (`decimal(15,2)`).
- Soft deletes: only `titip_tabung`.
- `Blameable` trait (`app/Models/Traits/Blameable.php`) sets `created_by` on create and `updated_by` on update when `auth()->check()`.

---

## 4. API endpoint documentation

All endpoints are under **`/api`**. Unless noted, authentication is required via the `Authorization` header containing the raw token (see [section 7](#7-authentication-and-authorization)).

### 4.1 Public routes

| Method | Endpoint | Controller method | Service | Purpose |
|---|---|---|---|---|
| POST | `/api/users` | `UserController@register` | `UserService@register` | Register a user |
| POST | `/api/users/login` | `UserController@login` | `UserService@login` | Login, returns new token |

### 4.2 Authenticated routes

#### Users

| Method | Endpoint | Controller method | Service |
|---|---|---|---|
| GET | `/api/users/current` | `UserController@get` | — (`Auth::user()`) |
| PATCH | `/api/users/current` | `UserController@update` | `UserService@update` |
| DELETE | `/api/users/logout` | `UserController@logout` | `UserService@logout` |

#### Customers

| Method | Endpoint | Controller method | Service |
|---|---|---|---|
| POST | `/api/customers` | `CustomerController@create` | `CustomerService@create` |
| GET | `/api/customers` | `CustomerController@search` | `CustomerService@searchCustomer` |
| GET | `/api/customers/all` | `CustomerController@getAll` | `CustomerService@getAllCustomer` |
| GET | `/api/customers/{id}` | `CustomerController@get` | `CustomerService@getCustomerById` |
| PUT | `/api/customers/{id}` | `CustomerController@update` | `CustomerService@update` |
| DELETE | `/api/customers/{id}` | **`CustomerController@delete` (method does NOT exist)** | — |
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
| PUT | `/api/stockitems/{id}` | `StockItemController@updateStock` | `StockItemService@updateStock` |
| GET | `/api/stockitems/current` | `StockItemController@getCurrentStock` | `StockItemService@getCurrentStock` |
| GET | `/api/stockitems/detail/{itemId}` | `StockItemController@getDetailStock` | `StockItemService@getDetailStockByItem` |
| GET | `/api/stockitems/displayStock` | `StockItemController@getDisplayStock` | `StockItemService@getDisplayStock` |

#### Transactions

| Method | Endpoint | Controller method | Service |
|---|---|---|---|
| POST | `/api/transactions` | `TransactionController@autoCreateTransaction` | `TransactionService@autoCreateTransaction` |
| PATCH | `/api/transactions/{id}` | `TransactionController@autoUpdateTransaction` | `TransactionService@autoUpdateTransaction` |
| GET | `/api/transactions/date/{date?}` | `TransactionController@getTransactionByDate` | `TransactionService@getTransactionByDate` |
| GET | `/api/transactions/outstanding` | `TransactionController@getOutstandingTransaction` | `TransactionService@getOutsTransaction` |
| GET | `/api/transactions/chart/daily-sale` | `TransactionController@getDailySale` | `TransactionService@getDailySale` |
| GET | `/api/transactions/chart/top-customer` | `TransactionController@getTopCustomer` | `TransactionService@getTopCustomer` |

`{date?}` defaults to `Carbon::today()` in the route definition.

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

### 4.3 Response shapes (examples of actual conventions)

- Single resource: `{ "data": { ... } }` via `JsonResource`.
- Collection: `{ "data": [ ... ] }` via `ResourceCollection`.
- Paginated collection: Laravel paginator adds `links` and `meta` alongside `data`.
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
| `UserController` | register, login, current user, update, logout | `/register` public; login public |
| `CustomerController` | CRUD-ish + search + CSV import | **`delete` method missing** although route exists |
| `MasterItemController` | master items, filtered lookups, deactivate | wraps single model in `collect([$model])` |
| `StockItemController` | manual stock input, update, current/detail/display stock | |
| `TransactionController` | create/update sales, reports | |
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
| `UserService` | register (hash password, generate UUID token), login (Hash check, rotate token), update profile, logout (null token), uniqueness checks |
| `CustomerService` | create/update with uniqueness checks, search, deactivate/reactivate, CSV import in a DB transaction |
| `CategoryItemService` | create/update, delete guard (blocked if items exist), prefix/name uniqueness, deactivate/reactivate |
| `MasterItemService` | create/update, item-code generation, uniqueness, filtered queries, deactivate/reactivate |
| `StockItemService` | manual stock creation (initial), update single stock row, aggregate current/detail/display metrics |
| `TransactionService` | atomic create/update of transaction + stock + receivable; trx number generation; reports |
| `ReceivableService` | auto create/update receivable from transaction, list/detail/summary/outstanding, add payment, invoice generation |
| `ReceivableItemService` | create/update receivable line item (subtotal via model hook) |
| `ReceivablePaymentService` | create/update receivable payment |
| `DebtService` | legacy debt create/update/query + business rule "at least one amount non-zero" |
| `AssetOwnerService` | owner create/update/deactivate, name uniqueness |
| `AssetService` | asset create/update with direction normalization, summaries/details, empty-gas aggregation |
| `TitipTabungService` | consignment create/update/cancel/delete, pickup recording, void with audit, status derivation, summary |

### 5.3 Repositories (query layer)

Repositories contain Eloquent/`DB::table` queries. Some services bypass them for model saves. Repositories generally do **not** contain business rules.

`app/Repositories/`:
`AssetOwnerRepository`, `AssetRepository`, `CategoryItemRepository`, `CustomerRepository`, `DebtRepository`, `MasterItemRepository`, `ReceivableRepository`, `ReceivableItemRespository` (typo), `ReceivablePaymentRepository`, `StockItemRepository`, `TitipTabungRepository`, `TransactionRepository`, `UserRepository`.

---

## 6. Business process workflows

### 6.1 Item and category management

- Item code is generated as `category.prefix` + 3-digit zero-padded sequence where the sequence is the number of existing items in the category + 1 (`MasterItemService::generateItemCode` → `MasterItemRepository::getLastSequenceByCategoryId`, which uses `lockForUpdate()->count()`).
- Item creation is wrapped in `DB::transaction`.
- Category deletion is blocked if any master item references it (`CategoryItemRepository::validateCategoryMasterItem`).
- Deactivation toggles `active_flag` and `inactive_date`.

### 6.2 Stock / inventory

`stock_items` is an append-style **signed ledger**; current stock for an item is `SUM(stock)`.

- Manual initial stock: `StockItemService::createNewStock` creates a positive row with `prev_stock_id = 0`.
- Sales: `TransactionService` creates a stock row with negative `stock` (`TransactionType::SALES => -quantity`). The transaction record itself stores positive `quantity`.
- `StockItemService::updateStock` updates an existing stock row in place (does not append).
- `getCurrentStock` aggregates by item/category.
- `getDetailStockByItem` returns up to 3 rows where `prev_stock_id = 0` for the item.
- `getDisplayStock` computes:
  - `running_stock` = sum of stock for item named `GAS LPG 3KG ISI`
  - `gas_owned` = sum of asset quantity for item named `GAS LPG 3KG KOSONG`
  - `empty_gas = max(gas_owned - running_stock, 0)`
  - `yesterday_stock` = sum of filled-gas stock rows created before today

### 6.3 Sales transaction and receivable creation

`TransactionService::autoCreateTransaction` (inside `DB::transaction`):

1. Validate customer and item exist.
2. Create a stock row:
   - stock direction from `SALES` = `-quantity`
   - transaction quantity direction from `TRANSACTION` = `+quantity`
3. Generate `trx_number` = `TRX-{YYYYMMDD}-{itemId}-{0001..}` using the last transaction for that item today.
4. Create `transactions` row (`total` computed by model hook).
5. Call `ReceivableService::autoCreateReceivableFromTransaction`, which:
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
6. Return transaction with eager-loaded relations.

`TransactionService::autoUpdateTransaction` updates:
- the transaction row,
- the **same** `stock_items` row (`stock` and `item_id`),
- the receivable, its first receivable item, and its first receivable payment.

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

---

## 7. Authentication and authorization

### 7.1 Authentication flow

`app/Http/Middleware/ApiAuthMiddleware.php`:

1. Reads the `Authorization` header **verbatim** (no `Bearer` parsing).
2. Looks up `User::where('token', $token)->first()`.
3. On match: `Auth::login($user)` so `Auth::user()` and the `Blameable` trait work for the request.
4. On failure: `401` with:
   ```json
   { "errors": { "message": ["unauthorized"] } }
   ```

Registration (`UserService@register`):
- Validates unique username/email.
- Hashes password with `Hash::make`.
- Generates a UUID token via `Str::uuid()`.
- Sets `expiresIn = 100000`.

Login (`UserService@login`):
- Finds user by email.
- Checks password with `Hash::check`.
- Rotates token (new UUID) and sets `expiresIn = 10000`.

Logout:
- Sets the current user's token to `null`.

### 7.2 Authorization

There is **no role/permission/authorization layer**:
- No gates, policies, middleware roles, or per-owner scoping.
- Every authenticated user can call every authenticated endpoint.

### 7.3 Token notes

- `expiresIn` is stored but **never enforced** anywhere.
- Tokens are stored in plaintext in `users.token`.
- `UserResource` returns `token` when present.
- `sanctum` is installed but not used.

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
- `config/cors.php`: `paths = ['api/*', 'sanctum/csrf-cookie']`, `allowed_origins = ['*']`, `supports_credentials = true` (see known issues).
- `phpunit.xml` forces `DB_CONNECTION=mysql`, `DB_DATABASE=gas_app_test`.
- Login/registration are public; everything else is behind `ApiAuthMiddleware`.

---

## 10. Known issues and technical debt

Severity reflects impact on correctness/security, based on verified code.

### Critical

1. **Password is not hashed on user update.**
   - `app/Services/UserService.php::update` passes validated data (including `password`) to `UserRepository::update`.
   - `UserUpdateRequest` requires `password`, so every profile update writes plaintext and breaks login.

2. **Plaintext, non-expiring tokens.**
   - `app/Http/Middleware/ApiAuthMiddleware.php` uses `User::where('token', ...)`.
   - `UserService` writes UUID tokens and `expiresIn`, but `expiresIn` is never checked.
   - `UserResource` exposes the token.

3. **No authorization model.**
   - Any authenticated user can access every endpoint and all data.

4. **CORS wildcard with credentials.**
   - `config/cors.php`: `allowed_origins = ['*']` + `supports_credentials = true`.

### High

5. **`DELETE /api/customers/{id}` is broken.**
   - `routes/api.php` references `CustomerController@delete`, but the controller has no `delete` method.

6. **Typo in `AssetOwnerService::update`.**
   - Uses `$user->idl` instead of `$user->id` (`app/Services/AssetOwnerService.php`).

7. **Generated item code is not persisted on category change.**
   - `MasterItemService::update` computes `$data['item_code']` but saves `$masterItem->item_code` (old code).

8. **Debt outstanding sign is inverted.**
   - `app/Repositories/DebtRepository.php`: summary uses `SUM(total) - SUM(amount_pay)`, outstanding uses `SUM(amount_pay) - SUM(total)` and filters on the inverted expression.

9. **Transaction update mutates stock ledger history.**
   - `TransactionService::autoUpdateTransaction` updates the existing `stock_items` row's `item_id` and `stock` instead of appending a corrective movement; it does not update `cogs`/`selling_price`.

10. **Receivable payment/item edit overwrites only the first record.**
    - `ReceivablePaymentService::autoUpdateReceivablePaymentFromTransaction` and `ReceivableItemService::autoUpdateReceivableItemFromTransaction` use `first()`. Multiple payments created via `addPayment` can be corrupted when the source transaction is edited.

11. **No overpayment/consistency validation at receivable creation.**
    - `ReceivableService::resolvePaymentStatus` accepts `PARTIAL` with `paid_amount > total_amount`, producing a negative `remaining_amount` via the model hook.
    - `CASH` ignores supplied `paid_amount`.

12. **No stock availability check on sales.**
    - Transactions always create a negative stock movement; stock can go negative. The backlog mentions a "Pesanan menunggu" concept for negative stock, but no enforcement/reconciliation exists.

13. **`addPayment` lacks a row lock.**
    - `ReceivableService::addPayment` reads then updates without `lockForUpdate`, allowing concurrent overpayment/lost updates.

14. **Outstanding transactions use free-text/hardcoded filters.**
    - `TransactionRepository::getOutstandingTransaction` filters descriptions (`umum`, `balancing`, `%done%`, `%teh iya%`) and hardcoded customer-name patterns, rather than using receivables.

### Medium

15. **N+1 queries from `in_stock`.**
    - `MasterItem::$appends = ['in_stock']`; the accessor sums `stockitem`, but list queries eager-load only `categoryItem`.

16. **Logging inside a Resource.**
    - `TransactionResource::toArray` calls `\Log::info(...)` on every serialization; `TransactionService` logs full request payloads.

17. **Optional customer fields accessed unconditionally.**
    - `CustomerService::create/update` reads `$data['email']`, `$data['address']`, `$data['phone']` even though requests mark them nullable.

18. **CSV import bypasses validations.**
    - Raw rows are inserted directly; uniqueness checks are skipped; `generateRandomNumber()` is only 3 digits, making unique-`nik` collisions likely.

19. **Category prefix uniqueness not checked on update.**
    - `CategoryItemService::update` validates name but not prefix; DB unique failure surfaces as a 500.

20. **Numbering races / sequence logic.**
    - Invoice sequence derives `substr(invoice_number, -4)` and does not reset per day as the comment implies.
    - Concurrent inserts can collide on unique invoice/trx numbers.

21. **Missing indexes for common filters.**
    - No explicit indexes on `transactions.created_at/customer_id/item_id`, `receivables.status/customer_id`, `assets.owner_id/item_id`, `stock_items.created_at`.

22. **No FKs on audit/ledger columns.**
    - `created_by`, `updated_by`, `prev_stock_id` are plain integers.

23. **Inconsistent error envelopes and status codes.**
    - Mix of 400/422 and `error`/`errors` string/bag/`message+errors`.

24. **Tests depend on a live MySQL database and delete data.**
    - `tests/TestCase.php` performs raw `DB::delete(...)`. The `_test` suffix guard mitigates risk but CI remains environment-dependent.

25. **Hardcoded domain values.**
    - Item names `GAS LPG 3KG ISI` / `GAS LPG 3KG KOSONG` in repositories; in-stock threshold `< 3`; excluded-customer names in transaction reports.

### Low

26. `Asset` has both a real `flag` column and `protected $appends = ['flag']` with a `getFlagAttribute` accessor.
27. `MasterItem::getSellingPricePerUnitAttribute` references an undefined `$this->quantity`.
28. `Receivable::$fillable` lists `invoice_date` twice; `source_id`/`source_type` are mass-assignable.
29. Empty controllers (`ReceivableItemController`, `ReceivablePaymentController`); unused `StockUpdateRequest`, `TransactionGetResourceUnused`.
30. Dead files: `routes/api(backup).php`, `backup/*` migrations, duplicate seeders (`MasterItemSearchSeeder`, `SearchSeeder`), zero-byte root files.
31. `users` migration `down()` drops `table_users` (wrong table name).
32. `sessions` table is unused under token auth.
33. `Customer::setCustomerTypeAttribute` upper-cases, but validation allows max 3 chars while the column is 5.
34. Default Laravel `README.md`; domain docs limited to the untracked `database/docs/backlog.md`.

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

6. **`stock_items` is a signed ledger, but it is editable.** Current code mutates rows on transaction update and stock update. Any change to transaction/stock logic must consider historical rows and `prev_stock_id`.
7. **There are two debt concepts.** `debts` (legacy) and `receivables` (transaction-driven). Do not mix them without an explicit migration/reconciliation plan.
8. **Receivable payment history is currently single-record-oriented on update.** If adding multi-payment support to transaction edits, do not use `first()` blindly.
9. **No stock-availability enforcement exists.** Do not assume stock checks happen; add them explicitly if required.
10. **Invoice/transaction numbering is not concurrency-safe.** If adding idempotency/uniqueness guarantees, consider locks or DB sequences.
11. **`UNPAID` is unreachable from transaction creation** because validation only allows `CASH`/`PARTIAL`. If introducing `UNPAID`, update `TransactionCreateRequest`/`TransactionUpdateRequest` and the status logic together.

### Auth / security cautions

12. **Never log or expose tokens or password fields.** Existing `UserResource` exposes tokens when present; be careful when adding serializers.
13. **Hash passwords wherever `password` is written.** `UserService::update` currently does not; derive any new update path from `UserService::register`/`hashingPassword`.
14. **All endpoints rely on `ApiAuthMiddleware` only.** There is no policy layer, so any assumption of restricted access is unsafe.
15. **Token expiry (`expiresIn`) is not enforced.** Do not assume expired tokens are rejected.

### Compatibility / environment cautions

16. **Tests run against MySQL `gas_app_test` and delete data.** Never point the test DB at development/production data; respect the `_test` suffix guard in `tests/TestCase.php`.
17. **Some routes/methods are dead or broken.** `DELETE /api/customers/{id}` calls a missing method; `routes/api(backup).php` and `backup/` are not loaded. Do not treat them as live documentation.
18. **Hardcoded item names and thresholds exist.** Changes to item naming or the "in stock" threshold must update both the model accessor and repository queries.
19. **Migrations are order-sensitive.** The Titip Tabung upgrade migration throws if `titip_tabung` contains data and drops `tanggal_ambil`. Do not run it on populated environments without a data plan.
20. **Do not add new architecture styles silently.** Match the existing service/repository/resource pattern and error envelope used by the module being touched; discuss cross-cutting changes first.

### Quick "where to change X" map

| Requirement | Primary files |
|---|---|
| Sales transaction logic | `app/Services/TransactionService.php`, `app/Repositories/TransactionRepository.php`, `app/Http/Requests/Transaction/*` |
| Stock computation / display | `app/Services/StockItemService.php`, `app/Repositories/StockItemRepository.php`, `app/Models/MasterItem.php` |
| Receivable / payment logic | `app/Services/ReceivableService.php`, `app/Services/ReceivablePaymentService.php`, `app/Services/ReceivableItemService.php`, `app/Models/Receivable.php` |
| Legacy debt logic | `app/Services/DebtService.php`, `app/Repositories/DebtRepository.php` |
| Titip tabung workflow | `app/Services/TitipTabungService.php`, `app/Repositories/TitipTabungRepository.php`, `app/Enums/StatusTitipTabung.php` |
| Item code/category rules | `app/Services/MasterItemService.php`, `app/Services/CategoryItemService.php`, `app/Repositories/MasterItemRepository.php` |
| Asset in/out | `app/Services/AssetService.php`, `app/Repositories/AssetRepository.php` |
| Auth | `app/Http/Middleware/ApiAuthMiddleware.php`, `app/Services/UserService.php`, `app/Models/User.php` |
| Routes | `routes/api.php` |
| Response shapes | `app/Http/Resources/**` |
| Validation | `app/Http/Requests/**` |

---

*End of document. Keep this file updated whenever routes, schema, service responsibilities, or documented issues change.*
