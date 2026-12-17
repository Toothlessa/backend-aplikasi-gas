# Arsitektur Backend Aplikasi Gas

> Dokumen pengetahuan teknis untuk backend **Aplikasi Pengelolaan Usaha Gas**.
>
> - **Terverifikasi terhadap:** working tree pada 8 Desember 2026.
> - **Cakupan:** `app/`, `routes/`, `bootstrap/`, `config/`, `database/migrations/`, `database/seeders/`, `database/factories/`, `tests/`, dan `composer.json`.
> - **Sumber kebenaran:** kode dan migration yang ada di repository. Dokumen ini tidak mengubah source aplikasi.
> - **Aturan dokumentasi:** sesuatu yang tidak ditemukan di source ditandai sebagai **belum diterapkan**, bukan diasumsikan.
> - **Bahasa:** istilah teknis tetap memakai nama kelas/kolom aslinya agar mudah dicari di codebase.

---

## Daftar isi

1. [Ringkasan dan status dokumentasi](#1-ringkasan-dan-status-dokumentasi)
2. [Stack dan konteks runtime](#2-stack-dan-konteks-runtime)
3. [Arsitektur request dan lapisan aplikasi](#3-arsitektur-request-dan-lapisan-aplikasi)
4. [Struktur direktori](#4-struktur-direktori)
5. [ERD dan model data](#5-erd-dan-model-data)
6. [Detail tabel dan migration](#6-detail-tabel-dan-migration)
7. [Dokumentasi endpoint API](#7-dokumentasi-endpoint-api)
8. [Penjelasan dan flowchart per modul](#8-penjelasan-dan-flowchart-per-modul)
9. [Authentication, authorization, rate limit, dan CORS](#9-authentication-authorization-rate-limit-dan-cors)
10. [Penanganan error dan kontrak respons](#10-penanganan-error-dan-kontrak-respons)
11. [Aturan bisnis penting](#11-aturan-bisnis-penting)
12. [Environment, konfigurasi, dan deployment](#12-environment-konfigurasi-dan-deployment)
13. [Testing](#13-testing)
14. [Glossary](#14-glossary)
15. [Known issues dan technical debt](#15-known-issues-dan-technical-debt)
16. [Panduan sebelum mengubah kode](#16-panduan-sebelum-mengubah-kode)
17. [Konvensi kode, dependensi, dan keputusan desain](#17-konvensi-kode-dependensi-dan-keputusan-desain)

---

## 1. Ringkasan dan status dokumentasi

Repository `backend-aplikasi-gas` adalah REST API untuk aplikasi pengelolaan usaha gas. Frontend Vue berada di repository terpisah, sehingga dokumen ini hanya membahas backend dan kontrak API yang dipakai frontend.

### 1.1 Modul yang benar-benar ada

| Modul | Status implementasi | Inti fitur |
|---|---|---|
| User dan Auth | Ada | Login token, current user, update profil, logout, pembuatan user oleh admin |
| Customer | Ada | CRUD terbatas, pencarian, aktivasi/nonaktivasi, import CSV |
| CategoryItem | Ada | Master kategori, prefix item, aktivasi/nonaktivasi, delete guard |
| MasterItem | Ada | Master item, generate kode item, filter tipe/status/gas, nonaktivasi |
| StockItem | Ada | Ledger stok append-only, purchase input, adjustment admin, histori stok |
| Transaction | Ada | Transaksi penjualan, update dengan reversal stok, void, laporan harian/top customer |
| Receivable | Ada | Piutang otomatis dari transaksi, daftar/detail/summary/outstanding, pembayaran, void |
| Debt | Ada | Ledger utang legacy yang terpisah dari receivable |
| AssetOwner dan Asset | Ada | Pemilik aset dan mutasi aset masuk/keluar |
| PaymentMethod | Ada | Master metode pembayaran, snapshot pada pembayaran piutang |
| TitipTabung | Ada | Titip tabung, pengambilan parsial, void pengambilan, pembatalan, ringkasan |
| Pengiriman | Ada | Rencana kirim, pemenuhan parsial, void pemenuhan, pembatalan |
| Dashboard | Ada | Outstanding payment dan pending titip/kirim gabungan |

### 1.2 Angka penting dari source

- **27 file migration** aktif di `database/migrations/`.
- **16 service** di `app/Services/` dan **15 repository** di `app/Repositories/`.
- **15 controller berisi kode** (termasuk `Controller.php`) dan **2 controller kosong**.
- **19 feature test** dan **2 unit test**.
- Semua endpoint berada di prefix `/api`.
- Hanya `POST /api/users/login` yang publik. Endpoint lain memakai `ApiAuthMiddleware`.

### 1.3 Hasil verifikasi terakhir

Pada verifikasi sebelum dokumen ini diperbarui:

- Backend full suite: **212 passed, 1142 assertions** melalui `./test.sh`.
- Target test 429/CORS/auth/stok: **12 passed, 111 assertions**.
- Dokumen ini **tidak menjalankan ulang test**; angka di atas adalah hasil verifikasi sebelumnya. Jalankan kembali `./test.sh` jika source berubah.

### 1.4 Ketidaksesuaian dokumen lama dengan source

Bagian ini penting karena beberapa catatan lama sudah tidak akurat:

| Catatan lama | Kondisi aktual di source |
|---|---|
| `getDetailStockByItem` hanya mengembalikan maksimal 3 baris `prev_stock_id = 0` | Sekarang mengembalikan **seluruh ledger** item, terbaru dulu, dengan `stock_before` dan `stock_after`. `docs/BACKLOG.md` masih memuat catatan lama ini. |
| `UNPAID` tidak mungkin dari create transaksi karena hanya `CASH`/`PARTIAL` | `ReceivableService::resolvePaymentStatus` sekarang mengembalikan `UNPAID` jika `paid_amount <= 0`, termasuk `CASH` dengan `paid_amount = 0`. |
| `CASH` selalu `PAID` dan mengabaikan `paid_amount` | Tidak lagi. Status dihitung dari `paid_amount` terhadap `total_amount`. |
| Tidak ada custom exception renderer | Sekarang ada renderer 429 di `bootstrap/app.php`. |
| `transactions` belum punya status/void | Sudah ada `status`, `voided_at`, `void_reason`, dan `voided_by` dari migration `2026_12_07_000001`. |
| Jumlah service/repository/test lebih kecil | Jumlah aktual ada di bagian 1.2. |
| Token test selalu `test` | `tests/TestCase.php` membuat user `hanna` dengan token `tes`; beberapa suite juga memakai `UserSeeder` dengan token `test`. |

---

## 2. Stack dan konteks runtime

| Komponen | Kondisi aktual |
|---|---|
| Bahasa | PHP `8.5.11` pada `composer.json` |
| Framework | Laravel `^13.0` |
| Database runtime Docker | MariaDB `11.4` |
| Driver database aplikasi | `mysql` (PDO MySQL) |
| Database test | `gas_app_test` (dipaksa di `phpunit.xml`) |
| Auth | Custom token middleware, bukan Sanctum/Session |
| Testing | PHPUnit `^11.0.1` |
| CSV import | `league/csv:^9.22` |
| Backup | `spatie/laravel-backup:^10.3` |
| Queue | Konfigurasi ada, tetapi tidak ada job di aplikasi |
| Frontend | Vue 3 di repository terpisah; tidak tercakup di dokumen ini |

Catatan runtime:

- Docker Compose menjalankan backend dengan `DB_CONNECTION=mariadb`, sedangkan `test.sh` menjalankan migration dan test terhadap `gas_app_test`.
- `config/database.php` memakai driver `mysql` untuk koneksi `mysql`; MariaDB kompatibel pada level yang dipakai aplikasi ini.
- `AppServiceProvider` menimpa locale menjadi `id`, locale Carbon menjadi `id`, dan timezone proses menjadi `Asia/Jakarta`, meskipun `config/app.php` masih menulis UTC.
- Sanctum terpasang tetapi tidak dipakai untuk autentikasi API.
- Tidak ada versioning API (`/api/v1`). Semua endpoint berada langsung di `/api`.

---

## 3. Arsitektur request dan lapisan aplikasi

### 3.1 Alur umum

```mermaid
flowchart LR
    A["Browser / Frontend"] --> B["Nginx / Docker"]
    B --> C["Laravel API /api"]
    C --> D["ApiAuthMiddleware<br/>cek token dan expiry"]
    D --> E["Role middleware<br/>jika route memakai role"]
    E --> F["Throttle middleware<br/>api atau login"]
    F --> G["FormRequest<br/>validasi"]
    G --> H["Controller<br/>tipis"]
    H --> I["Service<br/>business logic + DB transaction"]
    I --> J["Repository<br/>query / persistence"]
    J --> K["Eloquent Model<br/>cast, relation, hook"]
    K --> L["API Resource / JsonResponse"]
    L --> A
```

Urutan praktisnya:

1. Route menerima request di `routes/api.php`.
2. `ApiAuthMiddleware` membaca header `Authorization` dan memvalidasi token.
3. `role:admin` atau `role:admin,operator` dijalankan bila route memintanya.
4. Rate limiter `throttle:api` atau `throttle:login` dijalankan. `bootstrap/app.php` memprioritaskan auth sebelum throttle agar API limit memakai user id, bukan IP.
5. FormRequest memvalidasi payload.
6. Controller memanggil satu method service dan membentuk response.
7. Service menjalankan aturan bisnis dan `DB::transaction` untuk operasi multi-tabel.
8. Repository menjalankan query; sebagian service masih memanggil model langsung.
9. Resource membentuk JSON.

### 3.2 Tanggung jawab lapisan

| Lapisan | Lokasi | Tanggung jawab | Catatan aktual |
|---|---|---|---|
| Route | `routes/api.php` | Path, method, middleware, default parameter | `routes/api(backup).php` tidak dimuat |
| Middleware | `app/Http/Middleware/` | Auth token dan role | `EnsureRole` alias `role` |
| FormRequest | `app/Http/Requests/<Domain>/` | Validasi input | Error 400 atau 422 tidak seragam |
| Controller | `app/Http/Controllers/` | Orkestrasi tipis | Banyak `Auth::user()` hanya memastikan user terautentikasi |
| Service | `app/Services/` | Business rule, transaksi DB, locking | Sumber aturan bisnis utama |
| Repository | `app/Repositories/` | Query Eloquent/`DB::table` | Sebagian service bypass repository |
| Model | `app/Models/` | Relasi, cast, accessor, hook total | `Blameable` mengisi `created_by`/`updated_by` |
| Resource | `app/Http/Resources/` | Bentuk response | Beberapa resource mengembalikan collection manual |
| Enum | `app/Enums/` | Nilai domain | Beberapa kolom status masih string, bukan enum DB |

### 3.3 Runtime wiring

- `bootstrap/app.php` mendaftarkan `routes/web.php`, `routes/api.php`, `routes/console.php`, dan health check `/up`.
- `throttleApi('api')` memasang limiter `api` pada grup API.
- `role` alias didaftarkan ke `EnsureRole::class`.
- Trusted proxy dibaca dari `TRUSTED_PROXIES`.
- Renderer `ThrottleRequestsException` menghasilkan JSON 429 untuk request `api/*` atau request yang meminta JSON.
- `AppServiceProvider` mendaftarkan rate limiter `api` dan `login`, serta morph map `'transaction' => Transaction::class`.

---

## 4. Struktur direktori

```text
app/
├── Console/Commands/
│   └── CreateAdminCommand.php
├── Enums/
│   ├── FulfillmentType.php
│   ├── ItemType.php
│   ├── StatusPengiriman.php
│   ├── StatusTitipTabung.php
│   ├── StockMovementType.php
│   └── TransactionType.php
├── Http/
│   ├── Controllers/             # 15 berisi kode + 2 kosong
│   ├── Middleware/
│   │   ├── ApiAuthMiddleware.php
│   │   └── EnsureRole.php
│   ├── Requests/<Domain>/       # FormRequest per operasi
│   └── Resources/<Domain>/      # Resource / collection
├── Models/
│   ├── Asset.php, AssetOwner.php, CategoryItem.php, Customer.php
│   ├── Debt.php, MasterItem.php, PaymentMethod.php
│   ├── Pengiriman.php, PengirimanPemenuhan.php
│   ├── Receivable.php, ReceivableItem.php, ReceivablePayment.php
│   ├── StockItem.php, TitipTabung.php, TitipTabungPengambilan.php
│   ├── Transaction.php, User.php
│   └── Traits/Blameable.php
├── Providers/AppServiceProvider.php
├── Repositories/                # 15 repository
└── Services/                    # 16 service

bootstrap/app.php
config/                          # app, auth, cache, cors, database, queue, session, dll.
database/
├── factories/                   # CustomerFactory, TitipTabungFactory, UserFactory
├── migrations/                  # 27 migration aktif
└── seeders/                     # demo + Master/*FixedSeeder

routes/
├── api.php                      # route aktif
├── api(backup).php              # tidak dimuat
├── console.php
└── web.php                      # welcome page

tests/
├── Feature/                     # 19 suite
├── Unit/                        # 2 suite
└── TestCase.php
```

File yang perlu dianggap **mati/tidak aktif**:

- `routes/api(backup).php`
- `app/Http/Controllers/ReceivableItemController.php` (0 byte)
- `app/Http/Controllers/ReceivablePaymentController.php` (0 byte)
- `app/Http/Requests/StockItem/StockUpdateRequest.php` (tidak dipakai route)
- `app/Http/Resources/Transaction/TransactionGetResourceUnused.php`
- Seeder duplikat seperti `MasterItemSearchSeeder` dan `SearchSeeder` (tidak dipanggil `DatabaseSeeder`)
- Zero-byte files di root repo, jika masih ada

---

## 5. ERD dan model data

ERD berikut menampilkan tabel bisnis inti. Kolom audit dan kolom teknis tidak semuanya ditampilkan agar diagram terbaca. Relasi audit (`created_by`, `updated_by`, `voided_by`) adalah relasi **logis tanpa foreign key**.

```mermaid
erDiagram
    USERS {
        bigint id PK
        varchar username UK
        varchar email UK
        varchar token UK
        timestamp token_expires_at
        varchar role
    }

    CUSTOMERS {
        bigint id PK
        varchar customer_name
        varchar customer_type
        varchar nik UK
        varchar email
        varchar phone
        enum active_flag
    }

    CATEGORY_ITEMS {
        bigint id PK
        varchar name UK
        varchar prefix UK
        enum active_flag
    }

    MASTER_ITEMS {
        bigint id PK
        varchar item_name UK
        varchar item_code UK
        varchar item_type
        varchar gas_role
        bigint category_id FK
        int cost_of_goods_sold
        int selling_price
        enum active_flag
    }

    STOCK_ITEMS {
        bigint id PK
        bigint item_id FK
        int stock
        int cogs
        int selling_price
        bigint prev_stock_id
        varchar movement_type
        varchar reason
        bigint transaction_id
    }

    TRANSACTIONS {
        bigint id PK
        varchar trx_number UK
        bigint customer_id FK
        bigint item_id FK
        bigint stock_id FK
        int quantity
        int amount
        int total
        varchar fulfillment_type
        varchar status
        timestamp voided_at
    }

    RECEIVABLES {
        bigint id PK
        bigint customer_id FK
        varchar invoice_number UK
        varchar status
        int total_amount
        int paid_amount
        int remaining_amount
        varchar source_type
        bigint source_id
    }

    RECEIVABLE_ITEMS {
        bigint id PK
        bigint receivable_id FK
        bigint item_id FK
        int qty
        int price
        int subtotal
    }

    RECEIVABLE_PAYMENTS {
        bigint id PK
        bigint receivable_id FK
        datetime payment_date
        int amount
        varchar payment_method
        bigint payment_method_id FK
    }

    PAYMENT_METHODS {
        bigint id PK
        varchar code UK
        varchar name
        boolean is_active
        int sort_order
    }

    DEBTS {
        bigint id PK
        bigint customer_id FK
        varchar description
        int amount_pay
        int total
    }

    ASSET_OWNERS {
        bigint id PK
        varchar name UK
        enum active_flag
    }

    ASSETS {
        bigint id PK
        bigint owner_id FK
        bigint item_id FK
        int quantity
        varchar flag
        int cogs
        int selling_price
    }

    TITIP_TABUNG {
        bigint id PK
        bigint customer_id FK
        bigint item_id FK
        bigint transaction_id FK
        int jumlah
        int jumlah_diambil
        date tanggal_titip
        varchar status
        decimal biaya
        timestamp deleted_at
    }

    TITIP_TABUNG_PENGAMBILAN {
        bigint id PK
        bigint titip_tabung_id FK
        int jumlah
        date tanggal_ambil
        timestamp voided_at
        varchar void_reason
    }

    PENGIRIMAN {
        bigint id PK
        bigint transaction_id FK
        bigint customer_id FK
        bigint item_id FK
        date tanggal_kirim
        int jumlah
        int jumlah_terkirim
        varchar status
    }

    PENGIRIMAN_PEMENUHAN {
        bigint id PK
        bigint pengiriman_id FK
        int jumlah
        date tanggal_pemenuhan
        timestamp voided_at
        varchar void_reason
    }

    CUSTOMERS ||--o{ TRANSACTIONS : "melakukan"
    CUSTOMERS ||--o{ DEBTS : "memiliki utang"
    CUSTOMERS ||--o{ RECEIVABLES : "memiliki piutang"
    CUSTOMERS ||--o{ TITIP_TABUNG : "menitipkan"
    CUSTOMERS ||--o{ PENGIRIMAN : "menerima kirim"

    CATEGORY_ITEMS ||--o{ MASTER_ITEMS : "mengelompokkan"
    MASTER_ITEMS ||--o{ STOCK_ITEMS : "ledger stok"
    MASTER_ITEMS ||--o{ TRANSACTIONS : "item transaksi"
    MASTER_ITEMS ||--o{ RECEIVABLE_ITEMS : "item piutang"
    MASTER_ITEMS ||--o{ ASSETS : "item aset"
    MASTER_ITEMS ||--o{ TITIP_TABUNG : "jenis tabung"
    MASTER_ITEMS ||--o{ PENGIRIMAN : "item kirim"

    STOCK_ITEMS ||--o{ TRANSACTIONS : "stock_id"

    TRANSACTIONS ||--o| RECEIVABLES : "source morph"
    TRANSACTIONS ||--o| TITIP_TABUNG : "transaction_id"
    TRANSACTIONS ||--o| PENGIRIMAN : "transaction_id"

    RECEIVABLES ||--o{ RECEIVABLE_ITEMS : "rincian"
    RECEIVABLES ||--o{ RECEIVABLE_PAYMENTS : "pembayaran"
    PAYMENT_METHODS ||--o{ RECEIVABLE_PAYMENTS : "snapshot metode"

    TITIP_TABUNG ||--o{ TITIP_TABUNG_PENGAMBILAN : "riwayat ambil"
    PENGIRIMAN ||--o{ PENGIRIMAN_PEMENUHAN : "riwayat pemenuhan"
    ASSET_OWNERS ||--o{ ASSETS : "memiliki"
```

### 5.1 Catatan relasi

- `transactions.stock_id` menunjuk ke baris `stock_items` bertipe `SALE` yang menjadi acuan transaksi saat ini.
- `stock_items.transaction_id` sengaja **tidak memiliki foreign key** untuk menghindari circular FK dengan `transactions.stock_id`. Kolom ini hanya di-index.
- `receivables` memakai relasi polymorphic `source_type`/`source_id`. Saat ini source yang dikenal adalah `transaction`; morph map didaftarkan di `AppServiceProvider`.
- `transactions` memiliki maksimal satu `pengiriman` dan maksimal satu `titip_tabung` melalui `transaction_id`.
- `titip_tabung` memakai soft delete; tabel lain tidak.
- `users` tidak dideklarasikan berelasi ke tabel bisnis, tetapi kolom audit menyimpan id user.
- `stock_items.prev_stock_id` menyimpan id baris ledger sebelumnya, bukan foreign key.

---

## 6. Detail tabel dan migration

### 6.1 Detail tabel

| Tabel | Kolom penting | Constraint dan catatan |
|---|---|---|
| `users` | `id`, `username`, `password`, `email`, `phone`, `token`, `expiresIn`, `token_expires_at`, `role`, audit | Unique: `username`, `email`, `token`; password di-hash; token plaintext; role default `operator` |
| `customers` | `customer_name`, `customer_type`, `nik`, `email`, `address`, `phone`, `active_flag`, `inactive_date` | Unique: `nik`; `customer_type` diubah ke uppercase oleh model; validasi request hanya `max:3` |
| `asset_owners` | `name`, `active_flag`, `inactive_date` | Unique: `name` |
| `category_items` | `name`, `prefix`, `active_flag`, `inactive_date` | Unique: `name`, `prefix`; prefix dipakai generate kode item |
| `master_items` | `item_name`, `item_code`, `item_type`, `gas_role`, `category_id`, `cost_of_goods_sold`, `selling_price`, `active_flag` | Unique: `item_name`, `item_code`; FK `category_id`; `item_type` cast ke enum |
| `stock_items` | `item_id`, `stock`, `cogs`, `selling_price`, `prev_stock_id`, `movement_type`, `reason`, `transaction_id` | FK `item_id`; stok bertanda; `movement_type` wajib setelah backfill; index `transaction_id` |
| `transactions` | `trx_number`, `quantity`, `amount`, `total`, `description`, `item_id`, `stock_id`, `customer_id`, `fulfillment_type`, `status`, `voided_at`, `void_reason`, `voided_by` | Unique `trx_number`; FK item/customer/stock; `total` dihitung model; status default `ACTIVE` |
| `debts` | `customer_id`, `description`, `amount_pay`, `total`, audit | FK customer; ledger legacy terpisah dari receivable |
| `assets` | `owner_id`, `item_id`, `quantity`, `flag`, `cogs`, `selling_price`, `description` | FK owner/item; quantity bertanda; `flag` default `MASUK` |
| `receivables` | `customer_id`, `invoice_number`, `status`, `description`, `invoice_date`, `due_date`, `total_amount`, `paid_amount`, `remaining_amount`, `source_type`, `source_id` | Unique `invoice_number`; FK customer; source polymorphic; `remaining_amount` dihitung model |
| `receivable_items` | `receivable_id`, `item_id`, `qty`, `price`, `subtotal` | FK receivable/item; `subtotal` dihitung model |
| `receivable_payments` | `receivable_id`, `payment_date`, `amount`, `payment_method`, `payment_method_id`, `description` | FK receivable; FK payment method nullable dengan `nullOnDelete` |
| `payment_methods` | `code`, `name`, `is_active`, `sort_order` | Unique `code`; migration dan seeder sama-sama menyiapkan `CASH` dan `QRIS` |
| `titip_tabung` | `customer_id`, `item_id`, `transaction_id`, `jumlah`, `jumlah_diambil`, `tanggal_titip`, `status`, `biaya`, `catatan`, `user_id`, `deleted_at` | FK customer/item/user/transaction; soft delete; index status dan tanggal |
| `titip_tabung_pengambilan` | `titip_tabung_id`, `jumlah`, `tanggal_ambil`, `catatan`, `user_id`, `voided_at`, `void_reason`, `voided_by` | FK titip/user/voided_by; index titip |
| `pengiriman` | `transaction_id`, `customer_id`, `item_id`, `tanggal_kirim`, `jumlah`, `jumlah_terkirim`, `status`, `catatan`, `user_id` | FK transaksi/customer/item/user; index status dan tanggal |
| `pengiriman_pemenuhan` | `pengiriman_id`, `jumlah`, `tanggal_pemenuhan`, `catatan`, `user_id`, `voided_at`, `void_reason`, `voided_by` | FK pengiriman cascade delete; index pengiriman |
| `sessions` | Kolom session Laravel | Tidak dipakai karena auth token |
| `cache`, `cache_locks` | Kolom cache database | Dipakai rate limiter/cache jika `CACHE_STORE=database` |

### 6.2 Catatan constraint

- Tidak ada foreign key untuk `created_by`, `updated_by`, `prev_stock_id`, dan `voided_by`.
- `stock_items.transaction_id` adalah integer ber-index tanpa FK.
- Uang disimpan sebagai integer rupiah, kecuali `titip_tabung.biaya` yang `decimal(15,2)`.
- Hanya `titip_tabung` yang memakai soft delete.
- Kolom status berupa string, bukan enum database, kecuali `active_flag`.
- `transactions.total` selalu dihitung ulang oleh hook model saat save.
- `receivables.remaining_amount` dihitung ulang oleh hook model; jika status `VOID`, nilainya dipaksa 0.
- `receivable_items.subtotal` dihitung ulang oleh hook model.

### 6.3 Daftar migration

| Migration | Efek utama |
|---|---|
| `2024_02_01_040821_create_table_users.php` | Membuat `users`; `down()` keliru menghapus `table_users` |
| `2024_11_28_055505_create_customers_table.php` | Membuat `customers`, unique `nik` |
| `2024_12_01_040820_create_asset_owners_table.php` | Membuat `asset_owners`, unique `name` |
| `2024_12_01_040821_create_category_items_table.php` | Membuat `category_items`, unique `name` dan `prefix` |
| `2024_12_01_040822_create_master_items_table.php` | Membuat `master_items`, FK kategori |
| `2024_12_02_053230_create_stock_items_table.php` | Membuat ledger `stock_items`, FK item |
| `2025_01_12_105339_create_transactions_table.php` | Membuat `transactions`, FK item/stok/customer |
| `2025_01_26_173035_create_debts_table.php` | Membuat ledger `debts` |
| `2025_02_03_170510_create_assets_table.php` | Membuat `assets`, FK owner/item |
| `2025_06_13_180521_create_sessions_table.php` | Membuat tabel session; tidak dipakai auth API |
| `2026_02_03_143415_create_receivables_table.php` | Membuat piutang dengan source polymorphic |
| `2026_02_03_143419_create_receivable_item_table.php` | Membuat rincian piutang |
| `2026_02_03_143420_create_receivable_payments_table.php` | Membuat pembayaran piutang |
| `2026_12_02_102500_create_titip_tabung_table.php` | Membuat titip tabung versi awal, soft delete |
| `2026_12_03_041500_upgrade_titip_tabung_for_partial_pickup.php` | Membuat riwayat pengambilan, menambah `jumlah_diambil`, menghapus `tanggal_ambil`; **melempar exception jika tabel sudah berisi data** |
| `2026_12_04_000001_add_movement_type_to_stock_items.php` | Menambah `movement_type`, `reason`, `transaction_id`; backfill dari relasi transaksi; index transaksi |
| `2026_12_04_000002_add_gas_role_to_master_items.php` | Menambah `gas_role`; backfill dua nama item legacy |
| `2026_12_04_000003_add_security_fields_to_users_table.php` | Menambah `token_expires_at` (index) dan `role`; semua user lama dijadikan admin |
| `2026_12_04_000004_create_cache_tables.php` | Membuat `cache` dan `cache_locks` |
| `2026_12_05_000001_create_payment_methods_table.php` | Membuat `payment_methods`; langsung menginsert `CASH` dan `QRIS` |
| `2026_12_05_000002_add_payment_method_id_to_receivable_payments_table.php` | Menambah FK `payment_method_id`; backfill dari kode metode |
| `2026_12_05_000003_add_fulfillment_type_to_transactions_table.php` | Menambah `fulfillment_type` default `STANDARD` |
| `2026_12_05_000004_add_transaction_id_to_titip_tabung_table.php` | Menambah FK `transaction_id` nullable |
| `2026_12_05_000005_create_pengiriman_table.php` | Membuat `pengiriman` |
| `2026_12_05_000006_create_pengiriman_pemenuhan_table.php` | Membuat riwayat pemenuhan pengiriman |
| `2026_12_07_000001_add_status_and_void_fields_to_transactions_table.php` | Menambah status dan field void transaksi |
| `2026_12_07_000002_sync_void_transaction_derivatives.php` | Sinkronisasi data lama: VOID transaksi menularkan VOID ke pengiriman, titip, piutang; `down()` tidak membalikkan data |

Peringatan migration:

- Jangan jalankan `2026_12_03_041500` pada environment yang sudah berisi data `titip_tabung`; migration sengaja gagal untuk mencegah kehilangan data.
- Migration `2026_12_07_000002` adalah cleanup satu arah; rollback tidak mengembalikan status turunan.
- Migration `2026_12_05_000001` melakukan seeding metode pembayaran; ini bukan pola umum dan perlu diingat saat membuat environment baru.
- Migration `users.down()` salah nama tabel. Jangan mengandalkan rollback migration users.

---

## 7. Dokumentasi endpoint API

Semua path di bawah ini berada di bawah prefix `/api`.

Keterangan kolom:

- **Auth**: semua endpoint dalam grup memerlukan header `Authorization: <token>`.
- **Role**: `admin` berarti middleware `role:admin`; `admin,operator` berarti keduanya.
- **Request**: FormRequest yang dipakai.
- **Respons**: status sukses yang dipakai.

### 7.1 Public

| Method | Endpoint | Controller | Request | Limit | Respons |
|---|---|---|---|---|---|
| POST | `/api/users/login` | `UserController@login` | `UserLoginRequest` | `throttle:login` 5/menit per `email\|IP` | 200 `UserResource`, token baru |

### 7.2 User

| Method | Endpoint | Controller | Role | Request | Respons |
|---|---|---|---|---|---|
| POST | `/api/users` | `register` | admin | `UserRegisterRequest` | 201 |
| GET | `/api/users/current` | `get` | auth | — | 200 |
| PATCH | `/api/users/current` | `update` | auth | `UserUpdateRequest` | 200 |
| DELETE | `/api/users/logout` | `logout` | auth | — | 200 `{data:true}` |

Catatan:

- `PATCH /api/users/current` tidak mengubah `role`; field `role` tidak ada di `UserUpdateRequest`.
- `password` masih wajib di request update, meskipun service hanya meng-hash bila nilainya non-empty.
- `UserResource` mengembalikan `token` bila ada, `token_expires_at`, dan `expiresIn` yang dihitung dari config, bukan dari kolom `expiresIn`.

### 7.3 Customer

| Method | Endpoint | Controller | Role | Request |
|---|---|---|---|---|
| POST | `/api/customers` | `create` | auth | `CustomerCreateRequest` |
| GET | `/api/customers` | `search` | auth | query: `customer_name`, `email`, `nik`, `address`, `phone`, `page`, `size` |
| GET | `/api/customers/all` | `getAll` | auth | — |
| GET | `/api/customers/{id}` | `get` | auth | — |
| PUT | `/api/customers/{id}` | `update` | auth | `CustomerUpdateRequest` |
| PATCH | `/api/customers/{id}/inactive` | `inactiveCustomer` | admin | — |
| POST | `/api/customers/import-csv` | `importCsv` | admin | `CustomerImportCsvRequest`, field `csvFile` |

Catatan:

- Tidak ada route delete customer.
- Pencarian mengembalikan paginator dengan `page`/`size`; default size 10.
- `inactive` bersifat toggle: `Y` menjadi `N`, dan sebaliknya.
- Import CSV menerima `csv`/`txt`/`xlsx`; delimiter dideteksi dari baris pertama (`;` atau `,`).

### 7.4 Master item

| Method | Endpoint | Controller | Role | Request |
|---|---|---|---|---|
| GET | `/api/masteritems/all` | `getAll` | auth | — |
| POST | `/api/masteritems` | `create` | admin | `MasterItemCreateRequest` |
| GET | `/api/masteritems/{id}` | `findById` | auth | — |
| PUT | `/api/masteritems/{id}` | `update` | admin | `MasterItemUpdateRequest` |
| GET | `/api/masteritems/itemtype/{itemType}` | `getItemByItemType` | auth | enum `ItemType` |
| GET | `/api/masteritems/status/{flagStatus}` | `getItemByFlagStatus` | auth | `Y`/`N` |
| GET | `/api/masteritems/itemGasIsi` | `getMItemGasIsi` | auth | — |
| GET | `/api/masteritems/itemGas` | `getMItemGas` | auth | — |
| PATCH | `/api/masteritems/{id}/inactive` | `inactiveItem` | admin | — |

Catatan:

- `item_code` tidak diambil dari request create; selalu digenerate dari prefix kategori + sequence 3 digit.
- `gas_role` tidak dapat diisi dari request; service hanya memetakan dua nama legacy.
- Update kategori menghitung kode baru tetapi menyimpan kode lama (lihat technical debt).

### 7.5 Category item

| Method | Endpoint | Controller | Role | Request |
|---|---|---|---|---|
| POST | `/api/categoryitems` | `create` | admin | `CategoryItemCreateRequest` |
| GET | `/api/categoryitems/all` | `getAll` | auth | — |
| GET | `/api/categoryitems/active` | `getActiveCategoryItems` | auth | — |
| GET | `/api/categoryitems/{id}` | `get` | auth | — |
| PATCH | `/api/categoryitems/{id}` | `update` | admin | `CategoryItemCreateRequest` |
| DELETE | `/api/categoryitems/{id}` | `delete` | admin | — |
| PATCH | `/api/categoryitems/{id}/inactive` | `inactiveOwner` | admin | — |

Catatan:

- Update memakai request create yang sama; prefix tidak divalidasi unik saat update.
- Delete ditolak jika masih ada master item yang memakai kategori.

### 7.6 Stock item

| Method | Endpoint | Controller | Role | Request |
|---|---|---|---|---|
| POST | `/api/stockitems/{itemId}` | `createNewStock` | auth | `StockItemCreateRequest` (`stock` min 1) |
| POST | `/api/stockitems/{itemId}/adjustments` | `createAdjustment` | admin | `StockItemAdjustmentRequest` |
| PUT | `/api/stockitems/{id}` | `updateStock` | admin | `StockItemInputRequest` |
| GET | `/api/stockitems/current` | `getCurrentStock` | auth | — |
| GET | `/api/stockitems/detail/{itemId}` | `getDetailStock` | auth | — |
| GET | `/api/stockitems/displayStock` | `getDisplayStock` | auth | — |

Aturan aktual:

- `POST /api/stockitems/{itemId}` membuat baris `PURCHASE` dengan `prev_stock_id = 0`, `transaction_id = null`.
- Adjustment menerima `quantity` integer non-zero dan `reason` 3-100 karakter.
- Adjustment mengurangi stok hingga tepat 0 diperbolehkan; hasil negatif ditolak 422.
- `PUT /api/stockitems/{id}` menolak baris `SALE`, `SALE_REVERSAL`, dan `ADJUSTMENT` dengan 422.
- Detail stok mengembalikan seluruh ledger item, terbaru dulu, dengan `stock_before`/`stock_after`.

### 7.7 Transaction

| Method | Endpoint | Controller | Role | Request |
|---|---|---|---|---|
| POST | `/api/transactions` | `autoCreateTransaction` | auth | `TransactionCreateRequest` |
| PATCH | `/api/transactions/{id}` | `autoUpdateTransaction` | admin | `TransactionUpdateRequest` |
| POST | `/api/transactions/{id}/void` | `voidTransaction` | admin | `TransactionVoidRequest` |
| GET | `/api/transactions/date/{date?}` | `getTransactionByDate` | auth | default hari ini |
| GET | `/api/transactions/outstanding` | `getOutstandingTransaction` | auth | — |
| GET | `/api/transactions/chart/daily-sale` | `getDailySale` | auth | — |
| GET | `/api/transactions/chart/top-customer` | `getTopCustomer` | auth | — |

Payload create/update:

- Wajib: `customer_id`, `item_id`, `quantity` min 1, `amount` min 0, `payment_method`, `paid_amount` min 0.
- `payment_method_id` opsional dan harus ada di `payment_methods`.
- Jika `payment_method_id` diisi, `payment_method` tetap wajib string max 50 dan nilainya diambil dari master.
- Jika `payment_method_id` tidak diisi, `payment_method` hanya boleh `CASH` atau `PARTIAL`.
- `fulfillment_type` opsional: `STANDARD`, `KIRIM`, atau `TITIP`.
- `description` opsional max 100.

Respons:

- Create: 201, resource transaksi + top-level `warnings`.
- Update: 200, resource transaksi + top-level `warnings`.
- Void: 200, resource transaksi + `warnings` kosong.
- `warnings` berisi `STOCK_NEGATIVE` bila total stok item setelah operasi negatif.

### 7.8 Receivable

| Method | Endpoint | Controller | Role | Request / query |
|---|---|---|---|---|
| GET | `/api/receivables` | `getAll` | auth | `status`, `customer_id` |
| GET | `/api/receivables/summary` | `getSummary` | auth | — |
| GET | `/api/receivables/outstanding` | `getOutstanding` | auth | `customer_id` |
| GET | `/api/receivables/customer/{customerId}` | `getByCustomerId` | auth | — |
| GET | `/api/receivables/{id}` | `getById` | auth | — |
| POST | `/api/receivables/{id}/payments` | `addPayment` | auth | `ReceivablePaymentRequest` |
| POST | `/api/receivables/{id}/void` | `voidReceivable` | admin | `ReceivableVoidRequest` |

Catatan:

- `GET /api/receivables` memakai `status` uppercase (`UNPAID`, `PARTIAL`, `PAID`, `VOID`, dan lain-lain); nilai akan di-uppercase.
- `GET /api/receivables/outstanding` selalu membatasi ke status `UNPAID`/`PARTIAL`, `remaining_amount > 0`, bukan `VOID`/`CANCELLED`, dan source transaksi bukan `VOID`.
- Void piutang yang bersumber dari transaksi akan meng-void transaksi induk beserta turunannya.
- Void piutang non-transaksi hanya mengubah piutang menjadi `VOID` dan `remaining_amount = 0`.

### 7.9 Debt

| Method | Endpoint | Controller | Role | Request |
|---|---|---|---|---|
| POST | `/api/debts` | `create` | auth | `DebtCreateRequest` |
| PATCH | `/api/debts/{id}` | `update` | admin | `DebtUpdateRequest` |
| GET | `/api/debts/customer/{customerId}` | `findDebtByCustId` | auth | — |
| GET | `/api/debts/summary` | `findDebtSummary` | auth | — |
| GET | `/api/debts/outstanding` | `findDebtOutstanding` | auth | — |

Catatan:

- `debts` adalah ledger legacy, bukan source piutang transaksi.
- Create mewajibkan minimal salah satu `amount_pay` atau `total` tidak nol.
- Update tidak memanggil validasi yang sama.

### 7.10 Asset owner

| Method | Endpoint | Controller | Role | Request |
|---|---|---|---|---|
| POST | `/api/assetowners` | `create` | admin | `AssetOwnerCreateRequest` |
| GET | `/api/assetowners/all` | `getAll` | auth | — |
| GET | `/api/assetowners/active` | `getActiveOwner` | auth | — |
| GET | `/api/assetowners/{id}` | `find` | auth | — |
| PATCH | `/api/assetowners/{id}` | `update` | admin | `AssetOwnerUpdateRequest` |
| PATCH | `/api/assetowners/{id}/inactive` | `inactiveOwner` | admin | — |

Catatan: resource create/update tidak selalu mengembalikan `id`.

### 7.11 Asset

| Method | Endpoint | Controller | Role | Request |
|---|---|---|---|---|
| POST | `/api/assets` | `create` | auth | `AssetCreateRequest` |
| PATCH | `/api/assets/{id}` | `update` | auth | `AssetUpdateRequest` |
| GET | `/api/assets/summary` | `getSumAssetByOwner` | auth | — |
| GET | `/api/assets/details/{ownerId}/{itemId}` | `getDetailAsset` | auth | — |

Catatan:

- `flag`/`type` menerima `MASUK`, `KELUAR`, `IN`, `OUT`, `+`, `-` (case-insensitive sesuai validasi).
- `quantity` wajib non-zero.
- Service menormalkan `flag` menjadi `MASUK`/`KELUAR` berdasarkan tanda quantity.

### 7.12 Payment method

| Method | Endpoint | Controller | Role | Request |
|---|---|---|---|---|
| GET | `/api/payment-methods` | `index` | admin,operator | `PaymentMethodIndexRequest`, query `active_only` |
| POST | `/api/payment-methods` | `store` | admin | `PaymentMethodStoreRequest` |
| PUT | `/api/payment-methods/{id}` | `update` | admin | `PaymentMethodUpdateRequest` |
| PATCH | `/api/payment-methods/{id}/deactivate` | `deactivate` | admin | — |

Catatan:

- `code` dinormalisasi uppercase dan trim.
- Deactivate bersifat idempotent; jika sudah nonaktif, mengembalikan data yang sama.
- Method nonaktif tidak boleh dipakai jika dipilih lewat `payment_method_id`.

### 7.13 Titip tabung

| Method | Endpoint | Controller | Role | Request |
|---|---|---|---|---|
| GET | `/api/titip-tabung` | `index` | auth | `TitipTabungIndexRequest` |
| POST | `/api/titip-tabung` | `store` | auth | `TitipTabungStoreRequest` |
| GET | `/api/titip-tabung/ringkasan` | `ringkasan` | auth | — |
| GET | `/api/titip-tabung/{id}` | `show` | auth | — |
| PUT | `/api/titip-tabung/{id}` | `update` | auth | `TitipTabungUpdateRequest` |
| DELETE | `/api/titip-tabung/{id}` | `destroy` | admin | — |
| POST | `/api/titip-tabung/{id}/pengambilan` | `storePengambilan` | auth | `TitipTabungPengambilanStoreRequest` |
| POST | `/api/titip-tabung/{id}/pengambilan/{pengambilanId}/void` | `voidPengambilan` | admin | `TitipTabungVoidRequest` |
| POST | `/api/titip-tabung/{id}/batalkan` | `batalkan` | admin | — |

Query list: `status`, `tanggal_dari`, `tanggal_sampai`, `search`, `per_page` (clamp 1-100).

### 7.14 Pengiriman

| Method | Endpoint | Controller | Role | Request |
|---|---|---|---|---|
| GET | `/api/pengiriman` | `index` | auth | `PengirimanIndexRequest` |
| POST | `/api/pengiriman` | `store` | auth | `PengirimanStoreRequest` |
| GET | `/api/pengiriman/{id}` | `show` | auth | — |
| POST | `/api/pengiriman/{id}/pemenuhan` | `storePemenuhan` | auth | `PengirimanPemenuhanStoreRequest` |
| POST | `/api/pengiriman/{id}/pemenuhan/{pemenuhanId}/void` | `voidPemenuhan` | admin | `PengirimanVoidRequest` |
| POST | `/api/pengiriman/{id}/batalkan` | `batalkan` | admin | — |

Query list: `status`, `customer_id`, `search`, `per_page` (clamp 1-100).

### 7.15 Dashboard

| Method | Endpoint | Controller | Query |
|---|---|---|---|
| GET | `/api/dashboard/outstanding-payments` | `outstandingPayments` | `status` (`UNPAID`/`PARTIAL`), `customer_id` |
| GET | `/api/dashboard/pending-titip-kirim` | `pendingTitipKirim` | `customer_id` |

Bentuk respons dashboard memakai top-level `summary` + `data`, bukan hanya `data`.

---

## 8. Penjelasan dan flowchart per modul

### 8.1 Auth dan User

Tujuan:

- Login menghasilkan token baru dan expiry.
- Setiap request API memakai token mentah di header `Authorization`.
- Admin dapat membuat user baru.
- Profil dapat diubah tanpa bisa menaikkan role sendiri.

Alur login:

```mermaid
flowchart TD
    A["POST /api/users/login"] --> B["throttle:login<br/>5 permintaan per menit"]
    B --> C{"Kredensial email/password valid?"}
    C -- Tidak --> C1["401 EMAIL_PASSWORD_WRONG"]
    C -- Ya --> D["Generate UUID token baru"]
    D --> E["Set expiresIn dan token_expires_at<br/>TTL minimal 1 jam"]
    E --> F["Simpan users.token"]
    F --> G["200 UserResource"]
    G --> Z["Selesai"]
```

Aturan:

- `ApiAuthMiddleware` mengambil header apa adanya; tidak memparse `Bearer`.
- Token harus ada, user harus ditemukan, `token_expires_at` tidak null, dan belum lewat.
- Login merotasi token; token lama langsung tidak valid.
- Logout mengosongkan `token` dan `token_expires_at`.
- Register admin memakai `role` opsional `admin`/`operator`; default `operator`.
- `password` di-hash dengan `Hash::make`.
- Token tetap disimpan plaintext.

### 8.2 Customer

Tujuan:

- Menyimpan data pelanggan dan mendukung pencarian.
- Menonaktifkan pelanggan tanpa menghapus data historis.
- Import data pelanggan dari CSV.

Alur create/update:

```mermaid
flowchart TD
    A["POST/PUT /api/customers"] --> B["FormRequest 400 jika tidak valid"]
    B --> C{"customer_name sudah ada?"}
    C -- Ya --> C1["400 CUSTOMER_NAME_EXISTS"]
    C -- Tidak --> D{"NIK kosong atau 0?"}
    D -- Ya --> E["Generate NIK acak 100-999"]
    D -- Tidak --> F["Pakai NIK input"]
    E --> G{"NIK / email duplikat?"}
    F --> G
    G -- Ya --> G1["400 CUSTOMER_NIK_EXISTS<br/>atau CUSTOMER_EMAIL_EXISTS"]
    G -- Tidak --> H["Simpan customer + audit user"]
    H --> I["201/200 CustomerResource"]
    I --> Z["Selesai"]
```

Alur import CSV:

```mermaid
flowchart TD
    A["POST /api/customers/import-csv"] --> B["Validasi file csv/txt/xlsx"]
    B --> C["Baca baris pertama untuk deteksi delimiter"]
    C --> D["Buka DB transaction"]
    D --> E["Loop record"]
    E --> F{"NIK kosong atau 0?"}
    F -- Ya --> G["Generate NIK acak"]
    F -- Tidak --> H["Pakai NIK CSV"]
    G --> I["Insert langsung via repository"]
    H --> I
    I --> J{"Masih ada record?"}
    J -- Ya --> E
    J -- Tidak --> K["Commit"]
    K --> L["200 total_success"]
    L --> Z["Selesai"]
```

Aturan dan risiko:

- CSV insert **tidak** menjalankan validasi nama/email/NIK unik.
- NIK acak hanya 3 digit sehingga rawan bentrok dengan unique index.
- `customer_type` diuppercase model, tetapi request `max:3` sementara kolom 5 karakter.
- `email`, `address`, dan `phone` nullable di request tetapi service create/update mengakses key tersebut secara langsung; payload tanpa key berisiko error.
- Inactive bersifat toggle `Y`/`N`.

### 8.3 Category dan Master Item

Tujuan:

- Kategori menyimpan prefix untuk generate kode item.
- Master item menjadi referensi transaksi, stok, aset, titip, dan pengiriman.

Alur create master item:

```mermaid
flowchart TD
    A["POST /api/masteritems"] --> B["Validasi request 400"]
    B --> C["Mulai DB transaction"]
    C --> D{"Nama item sudah ada?"}
    D -- Ya --> D1["400 ITEM_NAME_EXISTS"]
    D -- Tidak --> E["Ambil kategori + lock count"]
    E --> F["Generate kode prefix + 3 digit sequence"]
    F --> G{"Kode sudah ada?"}
    G -- Ya --> G1["400 ITEM_CODE_EXISTS"]
    G -- Tidak --> H["resolveGasRole dari dua nama legacy"]
    H --> I["Simpan master item"]
    I --> J["201 MasterItemCollection"]
    J --> Z["Selesai"]
```

Aturan:

- Prefix diambil dari `category_items.prefix`.
- Sequence memakai `lockForUpdate()->count()` item dalam kategori + 1.
- `gas_role` hanya terisi untuk `GAS LPG 3KG ISI` dan `GAS LPG 3KG KOSONG`.
- Delete kategori ditolak jika masih ada master item.
- Update kategori menghitung kode baru tetapi menyimpan kode lama; ini bug yang belum diperbaiki.

### 8.4 Stock ledger dan adjustment

Tujuan:

- Semua perubahan stok dicatat sebagai baris baru.
- Stok saat ini adalah `SUM(stock_items.stock)`.
- Adjustment admin dapat mengoreksi stok dengan alasan.

Alur adjustment:

```mermaid
flowchart TD
    A["POST /api/stockitems/{itemId}/adjustments"] --> B["Validasi quantity non-zero<br/>reason 3-100 karakter"]
    B --> C["Cek role admin"]
    C --> D["Cari master item"]
    D --> E["Mulai DB transaction"]
    E --> F["Lock master item dan ledger item"]
    F --> G["Hitung current stock + quantity"]
    G --> H{"Hasil negatif?"}
    H -- Ya --> H1["422 errors.quantity<br/>rollback"]
    H -- Tidak --> I["Append baris ADJUSTMENT"]
    I --> J["Commit"]
    J --> K["201 StockItemResource"]
    K --> Z["Selesai"]
```

Jenis pergerakan:

| Movement | Dibuat oleh | Tanda | Catatan |
|---|---|---|---|
| `OPENING` | Tidak ada kode | — | Enum disiapkan, belum dipakai |
| `PURCHASE` | `POST /api/stockitems/{itemId}` | positif | Input stok manual, `prev_stock_id = 0` |
| `SALE` | Create/update transaksi | negatif | Di-link ke transaksi |
| `SALE_REVERSAL` | Update transaksi yang mengubah item/qty | positif | Membalik `SALE` lama |
| `ADJUSTMENT` | Adjustment admin | bertanda | Wajib alasan, atomic dan locked |

Aturan:

- Hanya `attachTransaction` pada `SALE` baru yang boleh mengubah baris ledger.
- `PUT /api/stockitems/{id}` adalah pengecualian legacy; hanya boleh untuk `PURCHASE`/`OPENING`.
- Histori detail sekarang memuat seluruh ledger tanpa pagination.
- `displayStock`:
  - `running_stock` = total stok item `gas_role = FILLED`
  - `gas_owned` = total quantity aset item `gas_role = EMPTY`
  - `empty_gas = max(gas_owned - running_stock, 0)`
  - `yesterday_stock` = total stok FILLED yang dibuat sebelum hari ini

### 8.5 Transaksi penjualan

Tujuan:

- Membuat transaksi, pergerakan stok `SALE`, piutang, dan fulfillment dalam satu transaksi DB.

Alur create:

```mermaid
flowchart TD
    A["POST /api/transactions"] --> B["Validasi request 400"]
    B --> C["Mulai DB transaction"]
    C --> D["Validasi customer dan item"]
    D --> E["Append stock SALE negatif"]
    E --> F["Generate trx_number"]
    F --> G["Create transaction<br/>total = amount x quantity"]
    G --> H["Attach transaction_id ke baris SALE"]
    H --> I["Create receivable otomatis"]
    I --> J{"fulfillment_type"}
    J -- KIRIM --> K["Create pengiriman"]
    J -- TITIP --> L["Create titip tabung"]
    J -- STANDARD --> M["Tidak ada fulfillment"]
    K --> N["Hitung warnings stok negatif"]
    L --> N
    M --> N
    N --> O["Commit"]
    O --> P["201 TransactionResource + warnings"]
    P --> Z["Selesai"]
```

Aturan piutang otomatis:

- Nomor invoice: `INV-{YYYYMMDD}-{sequence 4 digit}`.
- Invoice date sekarang, due date +30 hari.
- `total_amount = price * quantity`.
- Status dari `paid_amount`:
  - `<= 0` menjadi `UNPAID`
  - `< total` menjadi `PARTIAL`
  - `>= total` menjadi `PAID`
- Satu receivable item dan satu receivable payment dibuat.
- Payment method disimpan sebagai snapshot `code` dan `payment_method_id` bila ada.
- `payment_method_id` harus aktif jika dipilih.

Aturan stok:

- Quantity transaksi disimpan positif.
- Stock `SALE` disimpan negatif.
- Stok negatif tidak diblokir; hanya menghasilkan warning `STOCK_NEGATIVE`.

### 8.6 Update dan void transaksi

Alur update:

```mermaid
flowchart TD
    A["PATCH /api/transactions/{id}"] --> B["Validasi request 400"]
    B --> C["Cek role admin"]
    C --> D["Mulai DB transaction"]
    D --> E["Lock transaksi"]
    E --> F{"Status VOID?"}
    F -- Ya --> F1["422 read-only"]
    F -- Tidak --> G{"fulfillment_type berubah?"}
    G -- Ya --> G1["422 tidak boleh ubah tipe"]
    G -- Tidak --> H["Validasi customer dan item"]
    H --> I{"Item atau quantity berubah?"}
    I -- Ya --> J["Append SALE_REVERSAL stok lama"]
    J --> K["Append SALE baru"]
    K --> L["Repoint stock_id"]
    I -- Tidak --> M["Tidak ada baris stok baru"]
    L --> N["Update transaksi + piutang"]
    M --> N
    N --> O["Sinkronisasi pengiriman/titip"]
    O --> P["Hitung warnings"]
    P --> Q["Commit"]
    Q --> R["200 TransactionResource + warnings"]
    R --> Z["Selesai"]
```

Alur void:

```mermaid
flowchart TD
    A["POST /api/transactions/{id}/void"] --> B["Cek role admin"]
    B --> C["Mulai DB transaction"]
    C --> D["Lock transaksi"]
    D --> E{"Sudah VOID?"}
    E -- Ya --> E1["422 tidak bisa void ulang"]
    E -- Tidak --> F["Set status VOID + voided_at + reason + by"]
    F --> G["Set pengiriman terkait VOID"]
    G --> H["Set titip tabung terkait VOID"]
    H --> I["Set receivable VOID dan remaining 0"]
    I --> J["Histori pembayaran dan jumlah dipertahankan"]
    J --> K["Commit"]
    K --> L["200 TransactionResource"]
    L --> Z["Selesai"]
```

Aturan:

- Void transaksi **tidak** mengubah stok. Koreksi stok dilakukan manual via adjustment.
- Void tidak menghapus histori pemenuhan/pengambilan/pembayaran.
- `sisa` pada pengiriman/titip menjadi 0 karena status `VOID`.
- Transaksi `VOID` read-only.
- `fulfillment_type` tidak dapat diubah setelah create.

### 8.7 Receivable dan pembayaran

Alur pembayaran manual:

```mermaid
flowchart TD
    A["POST /api/receivables/{id}/payments"] --> B["Validasi amount min 1<br/>metode valid"]
    B --> C["Mulai DB transaction"]
    C --> D["Ambil receivable"]
    D --> E{"Status VOID atau PAID<br/>atau remaining <= 0?"}
    E -- Ya --> E1["400 RECEIVABLE_VOID<br/>atau RECEIVABLE_ALREADY_PAID"]
    E -- Tidak --> F{"amount > remaining?"}
    F -- Ya --> F1["400 AMOUNT_EXCEEDS_REMAINING_BALANCE"]
    F -- Tidak --> G["Resolve payment method"]
    G --> H["Create receivable_payment"]
    H --> I["Update paid_amount dan status"]
    I --> J["remaining dihitung model"]
    J --> K["Commit"]
    K --> L["200 ReceivableResource"]
    L --> Z["Selesai"]
```

Alur void piutang:

```mermaid
flowchart TD
    A["POST /api/receivables/{id}/void"] --> B["Cek role admin"]
    B --> C["Mulai DB transaction"]
    C --> D["Lock receivable"]
    D --> E{"Sudah VOID?"}
    E -- Ya --> E1["422 void ulang ditolak"]
    E -- Tidak --> F{"Source transaksi?"}
    F -- Ya --> G["Panggil TransactionService.voidTransaction"]
    G --> H["Transaksi, pengiriman, titip, piutang VOID"]
    F -- Tidak --> I["Set piutang VOID + remaining 0"]
    H --> J["Return receivable fresh"]
    I --> J
    J --> K["Commit"]
    K --> L["200 ReceivableResource"]
    L --> Z["Selesai"]
```

Aturan:

- `addPayment` tidak memakai row lock.
- `addPaymentForTransaction` dipakai oleh pemenuhan/pengambilan; caller mengisi `payment_date` dari tanggal fulfillment/pickup.
- Overpayment pada jalur fulfillment/pengambilan menghasilkan 422 dan rollback seluruh outer transaction.
- Summary piutang menjumlahkan seluruh status, termasuk `VOID`; ini masalah teknis yang belum diperbaiki.
- Auto-update piutang dari edit transaksi hanya mengambil item/payment pertama.

### 8.8 Debt legacy

Tujuan:

- Mencatat utang lama yang tidak terkait transaksi/receivable.

```mermaid
flowchart TD
    A["POST /api/debts"] --> B["Validasi numeric"]
    B --> C{"amount_pay dan total keduanya nol?"}
    C -- Ya --> C1["400 ONE_OF_AMOUNT_MUST_NOT_ZERO"]
    C -- Tidak --> D["Simpan debt + audit"]
    D --> E["201 DebtCreateResource"]
    E --> Z["Selesai"]
```

Aturan:

- `debts` terpisah dari `receivables`.
- Update tidak memakai validasi minimal salah satu nominal.
- Summary dan outstanding memiliki rumus `debt_left` yang berbeda tanda.

### 8.9 Asset owner dan Asset

Tujuan:

- Mencatat tabung/aset yang dimiliki pemilik tertentu.
- Quantity bertanda: positif masuk, negatif keluar.

```mermaid
flowchart TD
    A["POST/PATCH /api/assets"] --> B["Validasi owner, item, quantity non-zero"]
    B --> C["Mulai DB transaction"]
    C --> D["Cari owner dan master item"]
    D --> E["Resolve flag/type dan tanda quantity"]
    E --> F["Normalisasi flag MASUK/KELUAR"]
    F --> G["Default cogs/selling_price ke 0"]
    G --> H["Simpan asset + audit"]
    H --> I["Commit"]
    I --> J["201/200 AssetCreateResource"]
    J --> Z["Selesai"]
```

Aturan:

- `getEmptyGasStock` menjumlahkan quantity aset dengan `gas_role = EMPTY`.
- Summary dikelompokkan owner + item.
- `flag` disimpan sebagai kolom sekaligus accessor; ini duplikasi yang membingungkan.

### 8.10 Payment method

```mermaid
flowchart TD
    A["POST/PUT /api/payment-methods"] --> B["Cek role admin"]
    B --> C["Validasi code/name/sort"]
    C --> D["Normalisasi code uppercase + trim"]
    D --> E{"Code duplikat?"}
    E -- Ya --> E1["400 PAYMENT_METHOD_CODE_EXISTS"]
    E -- Tidak --> F["Create/update metode"]
    F --> G["201/200 PaymentMethodResource"]
    G --> Z["Selesai"]
```

Aturan:

- `GET` boleh admin dan operator; mutasi hanya admin.
- Deactivate tidak menghapus data.
- Metode nonaktif tidak boleh dipakai via `payment_method_id`.
- Snapshot `payment_method` code disimpan pada pembayaran piutang.

### 8.11 Titip tabung

Tujuan:

- Mencatat tabung yang dititipkan pelanggan.
- Mendukung pengambilan parsial dan pembatalan pengambilan.
- Terhubung opsional ke transaksi dan piutang.

Alur create:

```mermaid
flowchart TD
    A["POST /api/titip-tabung"] --> B["Validasi customer/item/jumlah/tanggal"]
    B --> C["Mulai DB transaction"]
    C --> D["Status dititipkan, jumlah_diambil 0"]
    D --> E["Simpan titip tabung"]
    E --> F["Commit"]
    F --> G["201 TitipTabungResource"]
    G --> Z["Selesai"]
```

Alur pengambilan:

```mermaid
flowchart TD
    A["POST /api/titip-tabung/{id}/pengambilan"] --> B["Validasi jumlah, tanggal, payment"]
    B --> C["Mulai DB transaction"]
    C --> D["Lock titip tabung"]
    D --> E{"Status boleh ambil?"}
    E -- Tidak --> E1["422 status tidak valid"]
    E -- Ya --> F{"1 <= jumlah <= sisa?"}
    F -- Tidak --> F1["422 jumlah tidak valid"]
    F -- Ya --> G["Tanggal tidak sebelum titip<br/>dan tidak masa depan"]
    G --> H["Insert pengambilan"]
    H --> I["Hitung total pengambilan aktif"]
    I --> J["Update jumlah_diambil + status"]
    J --> K{"Ada payment?"}
    K -- Ya --> L["addPaymentForTransaction"]
    K -- Tidak --> M["Tanpa pembayaran"]
    L --> N["Commit"]
    M --> N
    N --> O["201 TitipTabungResource"]
    O --> Z["Selesai"]
```

Aturan:

- Status: `dititipkan`, `sebagian`, `selesai`, `dibatalkan`, `VOID`.
- `sisa = max(0, jumlah - jumlah_diambil)`, dan 0 jika `VOID`.
- Edit hanya boleh pada `dititipkan`/`sebagian`.
- Jika sudah ada pengambilan aktif: customer/item tidak boleh berubah; jumlah tidak boleh kurang dari jumlah diambil; tanggal titip tidak boleh melewati tanggal ambil paling awal.
- `biaya` yang tidak dikirim saat update dipertahankan; `biaya: null` menjadi 0.
- Void pengambilan wajib alasan, tidak boleh void ganda; total dihitung ulang dari pengambilan non-void.
- Batalkan hanya jika belum ada pengambilan aktif.
- Delete soft delete hanya jika status `dititipkan`/`dibatalkan` dan tidak ada pengambilan aktif.
- Modul ini tidak mengubah `stock_items` maupun `assets`.

### 8.12 Pengiriman

Alur pemenuhan:

```mermaid
flowchart TD
    A["POST /api/pengiriman/{id}/pemenuhan"] --> B["Validasi jumlah, tanggal, payment"]
    B --> C["Mulai DB transaction"]
    C --> D["Lock pengiriman"]
    D --> E{"Status pending atau sebagian?"}
    E -- Tidak --> E1["422 status tidak valid"]
    E -- Ya --> F{"1 <= jumlah <= sisa?"}
    F -- Tidak --> F1["422 jumlah tidak valid"]
    F -- Ya --> G["Tanggal tidak sebelum tanggal kirim<br/>dan tidak masa depan"]
    G --> H["Insert pemenuhan"]
    H --> I["Hitung total pemenuhan aktif"]
    I --> J["Update jumlah_terkirim + status"]
    J --> K{"Ada payment?"}
    K -- Ya --> L["addPaymentForTransaction"]
    K -- Tidak --> M["Tanpa pembayaran"]
    L --> N["Commit"]
    M --> N
    N --> O["201 PengirimanResource"]
    O --> Z["Selesai"]
```

Aturan:

- Status: `pending`, `sebagian`, `selesai`, `dibatalkan`, `VOID`.
- `sisa = max(0, jumlah - jumlah_terkirim)`, dan 0 jika `VOID`.
- Pemenuhan tidak mengubah stok; stok sudah dikurangi saat transaksi dibuat.
- Void pemenuhan wajib alasan dan tidak boleh ganda.
- Batalkan hanya pada status `pending`/`sebagian` dan belum ada pemenuhan aktif.
- `synchronizeFromTransaction` menyesuaikan customer/item/jumlah/status saat transaksi diedit, dengan guard jika sudah ada pemenuhan.

### 8.13 Dashboard

```mermaid
flowchart TD
    A["GET /api/dashboard/*"] --> B["Validasi filter customer/status"]
    B --> C{"Endpoint"}
    C -- outstanding-payments --> D["Ambil receivable outstanding"]
    D --> E["Hitung summary nominal dan count"]
    E --> F["Resolve fulfillment KIRIM/TITIP dari source transaksi"]
    C -- pending-titip-kirim --> G["Ambil titip dan kirim pending"]
    G --> H["Filter customer di collection"]
    H --> I["Gabung dan urutkan tanggal"]
    I --> J["Hitung summary sisa"]
    F --> K["200 summary + data"]
    J --> K
    K --> Z["Selesai"]
```

Aturan:

- Pending titip/kirim mengecualikan transaksi `VOID`.
- Outstanding payment mengecualikan piutang `VOID`/`CANCELLED` dan source transaksi `VOID`.
- `pending-titip-kirim` menggabungkan dua tipe dengan `uid` `KIRIM-{id}`/`TITIP-{id}`.
- Filter customer pada pending dilakukan setelah query, bukan di SQL.

---

## 9. Authentication, authorization, rate limit, dan CORS

### 9.1 Token authentication

File: `app/Http/Middleware/ApiAuthMiddleware.php`.

Alur:

1. Baca header `Authorization` apa adanya.
2. Jika kosong -> 401.
3. Cari `User::where('token', $token)->first()`.
4. Tolak jika user tidak ada, `token_expires_at` null, atau sudah lewat.
5. `Auth::login($user)` agar `Auth::user()` dan `Blameable` bekerja.
6. Lanjutkan request.

Respons 401:

```json
{
  "errors": {
    "message": ["unauthorized"]
  }
}
```

Lifecycle token:

- TTL dari `AUTH_TOKEN_TTL_HOURS`, default 24 jam, minimum 1 jam.
- Register user membuat UUID token dan expiry.
- Login merotasi token dan expiry.
- Logout mengosongkan keduanya.
- `expiresIn` hanya kompatibilitas, dihitung dalam hari.
- Token tidak di-hash.
- Tidak ada revoke-all-session.

### 9.2 Role authorization

File: `app/Http/Middleware/EnsureRole.php`.

- User tidak ada -> 401 `unauthorized`.
- Role tidak cocok -> 403 `forbidden`.
- Role yang dikenal: `admin`, `operator`.
- Endpoint `role:admin,operator` saat ini hanya `GET /api/payment-methods`.

Matriks admin-only:

| Area | Operasi admin-only |
|---|---|
| User | `POST /api/users` |
| Customer | import CSV, inactive |
| Master item | create, update, inactive |
| Category item | create, update, delete, inactive |
| Stock item | adjustment, legacy update |
| Transaction | update, void |
| Receivable | void |
| Debt | update |
| Asset owner | create, update, inactive |
| Payment method | create, update, deactivate |
| Titip tabung | delete, void pengambilan, batalkan |
| Pengiriman | void pemenuhan, batalkan |

Tidak ada scoping per record/owner. Role hanya dicek per endpoint.

### 9.3 Rate limiting

File: `app/Providers/AppServiceProvider.php` dan `bootstrap/app.php`.

| Limiter | Key | Batas |
|---|---|---|
| `login` | `lowercase(email)\|IP` | 5/menit |
| `api` | user id atau IP | 60/menit |

Catatan:

- Route login juga berada di grup API, sehingga limiter API grup dan limiter login dapat berlaku.
- Auth diprioritaskan sebelum throttle supaya key user id tersedia.
- Cache default database; tabel cache tersedia.
- Test memakai `CACHE_STORE=array` dan `Cache::flush()` di setup.

Respons 429:

```json
{
  "message": "Terlalu banyak permintaan. Silakan tunggu 60 detik sebelum mencoba lagi.",
  "retry_after": 60
}
```

Header yang dipertahankan:

- `Retry-After`
- `X-RateLimit-Limit`
- `X-RateLimit-Remaining`
- `X-RateLimit-Reset`

Renderer hanya menghasilkan JSON untuk `api/*` atau request yang mengharapkan JSON. Request web lain dikembalikan ke handler default.

### 9.4 CORS dan proxy

File: `config/cors.php`, `bootstrap/app.php`.

- Path CORS: `api/*`, `sanctum/csrf-cookie`.
- Methods dan headers: `*`.
- `supports_credentials = false`.
- Allowed origins dari `CORS_ALLOWED_ORIGINS` (comma-separated, trim, kosong dibuang); default `http://localhost:5173`.
- Exposed headers: `Retry-After`, `X-RateLimit-Limit`, `X-RateLimit-Remaining`, `X-RateLimit-Reset`.
- Trusted proxies dari `TRUSTED_PROXIES`; default loopback + private network Docker.
- `max_age = 0`.

Frontend harus membaca `message` dan `retry_after` dari body 429, bukan hanya status.

### 9.5 Admin bootstrap

```bash
docker compose exec app php artisan app:create-admin {name} {email} {password}
```

Perilaku:

- Jika email sudah ada: promote ke admin, reset username/password.
- Jika username dipakai akun lain: gagal.
- Jika belum ada: buat user admin baru dengan token null.
- Tidak ada endpoint signup publik.

---

## 10. Penanganan error dan kontrak respons

### 10.1 Status HTTP yang dipakai

| Status | Pemakaian |
|---|---|
| 200 | Get/update/void/logout/payment/deactivate |
| 201 | Create user/customer/master/stock/transaksi/asset/owner/payment method/titip/pengiriman/pemenuhan |
| 204 | Preflight CORS |
| 400 | Validasi FormRequest lama, duplikasi, aturan bisnis tertentu, overpayment receivable |
| 401 | Token tidak valid/expired, login gagal, unauthenticated |
| 403 | Role tidak sesuai |
| 404 | Resource tidak ditemukan |
| 422 | Validasi FormRequest baru, business error Titip/Pengiriman/PaymentMethod/Dashboard/Void, adjustment negatif, stock immutable, perubahan fulfillment, overpayment fulfillment |
| 429 | Rate limit |
| 500 | Error tak tertangani, termasuk duplicate DB yang tidak dicek service |

### 10.2 Bentuk error aktual

Tidak ada satu envelope tunggal. Bentuk yang benar-benar muncul:

```json
{ "error": "CUSTOMER_NOT_FOUND" }
```

```json
{ "errors": "OWNER_NOT_FOUND" }
```

```json
{ "errors": { "field": ["pesan validasi"] } }
```

```json
{
  "message": "Data yang dikirim tidak valid.",
  "errors": { "field": ["pesan validasi"] }
}
```

```json
{
  "error": "AMOUNT_EXCEEDS_REMAINING_BALANCE",
  "message": "Payment amount exceeds remaining balance of 50000"
}
```

Implikasi frontend:

- Jangan mengasumsikan `error` selalu string; bisa object message bag.
- Jangan mengasumsikan `errors` selalu object; bisa string.
- Untuk 422 baru, tampilkan `message` dan `errors`.
- Untuk 429, tampilkan `message` dan hitung countdown dari `retry_after`.

### 10.3 Validasi FormRequest

Dua pola:

1. **Lama**: override `failedValidation()` -> HTTP 400, `{errors: messageBag}`.
   - User, Customer, MasterItem, CategoryItem, StockItem, Transaction, Debt, Receivable payment, Asset, AssetOwner.
2. **Baru**: override `failedValidation()` -> HTTP 422, `{message, errors}`.
   - TitipTabung, Pengiriman, PaymentMethod, Dashboard, dan request void transaksi/receivable.

Konsekuensi:

- Endpoint lama mengembalikan 400 untuk input tidak valid.
- Endpoint baru mengembalikan 422.
- Business rule di service juga tidak seragam: sebagian 400, sebagian 422.
- Jangan “merapikan” status tanpa menyesuaikan frontend dan test.

### 10.4 Contoh respons sukses

- Single: `{ "data": { ... } }`.
- Collection: `{ "data": [ ... ] }`.
- Paginator: `{ "data": [...], "links": {...}, "meta": {...} }`.
- Transaksi: `{ "data": {...}, "warnings": [...] }`.
- Stock movement: `{ "data": { "stock": 25 } }`.
- Dashboard: `{ "summary": {...}, "data": [...] }`.
- Logout/delete: `{ "data": true }` atau `{ "message": "...", "data": true }`.

Warning stok:

```json
{
  "code": "STOCK_NEGATIVE",
  "item_id": 1,
  "stock_after": -3,
  "message": "Stock for item 1 is negative (-3)."
}
```

---

## 11. Aturan bisnis penting

### 11.1 Stok dan transaksi

1. Stok adalah ledger append-only; current stock = `SUM(stock)`.
2. `SALE` mengurangi stok, `PURCHASE` menambah, `SALE_REVERSAL` membalik `SALE`, `ADJUSTMENT` mengoreksi.
3. Transaksi menyimpan quantity positif; hanya baris stok yang bertanda negatif.
4. Edit item/quantity transaksi membuat reversal + sale baru, bukan mengubah baris lama.
5. Sales boleh membuat stok negatif; hanya warning, tidak diblokir.
6. Adjustment tidak boleh membuat stok negatif dari hasil akhir.
7. Hanya `attachTransaction` pada `SALE` baru yang boleh update baris ledger.
8. `OPENING` belum pernah dihasilkan kode.

### 11.2 Piutang

1. Piutang dibuat otomatis saat transaksi dibuat.
2. Satu transaksi -> satu receivable via morph.
3. Total piutang = price × quantity.
4. `remaining_amount` = total - paid, kecuali VOID -> 0.
5. Status mengikuti paid amount, bukan kode metode.
6. Pembayaran manual menambah record pembayaran, bukan mengubah satu payment.
7. Edit transaksi menggunakan item/payment pertama; ini tidak cocok untuk multi-payment.
8. Void piutang transaksi menularkan void ke transaksi induk.
9. Void transaksi tidak mengubah stok.
10. Summary piutang belum mengecualikan VOID.

### 11.3 Fulfillment

1. `fulfillment_type` adalah `STANDARD`, `KIRIM`, atau `TITIP`.
2. `KIRIM` membuat satu `pengiriman`; `TITIP` membuat satu `titip_tabung`.
3. `fulfillment_type` tidak dapat diubah setelah transaksi dibuat.
4. Pemenuhan/pengambilan tidak mengubah stok; stok sudah dipotong saat transaksi.
5. Status turunan memakai jumlah aktif, bukan jumlah baris.
6. Void pemenuhan/pengambilan mengembalikan sisa dan menurunkan status.
7. Status `DIBATALKAN` dipertahankan saat sinkronisasi; status `VOID` berasal dari void transaksi.
8. Pembayaran dari fulfillment/pengambilan atomic dengan pencatatan pemenuhan/pengambilan.
9. Overpayment pada fulfillment/pengambilan -> 422 dan rollback.
10. Void pengambilan/pemenuhan tidak membalik pembayaran piutang.

### 11.4 Tanggal dan angka

- Timezone proses `Asia/Jakarta`.
- Tanggal pengambilan tidak boleh sebelum tanggal titip dan tidak boleh masa depan.
- Tanggal pemenuhan tidak boleh sebelum tanggal kirim dan tidak boleh masa depan.
- Tanggal kosong memakai hari ini.
- Format transaksi: `TRX-YYYYMMDD-ITEMID-####`.
- Format invoice: `INV-YYYYMMDD-####`.
- Uang integer rupiah; `biaya` titip decimal 2.

### 11.5 Customer dan master data

- Customer inactive adalah toggle, bukan delete.
- NIK kosong/0 digenerate 3 digit.
- CSV import langsung insert tanpa uniqueness check.
- Category delete ditolak jika masih dipakai.
- Master item code digenerate dari prefix kategori.
- `gas_role` hanya diisi dari dua nama item legacy.
- `in_stock` menganggap stok < 3 sebagai `N` (hardcoded).

### 11.6 Role

- `admin` boleh operasi master/destructive.
- `operator` boleh transaksi, customer, stock purchase, asset, titip/pengiriman operasional, payment.
- Tidak ada per-record ownership.
- User tidak dapat promote diri lewat update profil.

---

## 12. Environment, konfigurasi, dan deployment

### 12.1 Environment variable kustom

Hanya tiga variabel kustom yang didokumentasikan di `.env.example`:

| Variabel | Default | Fungsi |
|---|---|---|
| `CORS_ALLOWED_ORIGINS` | `http://localhost:5173` | Daftar origin frontend, comma-separated |
| `TRUSTED_PROXIES` | loopback + private network | Proxy/CDN yang dipercaya |
| `AUTH_TOKEN_TTL_HOURS` | `24` | TTL token, minimum 1 jam |

Variabel standar Laravel yang relevan:

- `APP_*`
- `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`
- `CACHE_STORE` (default `database`)
- `SESSION_DRIVER` (default `database`, tetapi API tidak memakai session)
- `QUEUE_CONNECTION` (default `database`, tetapi tidak ada job)
- `LOG_CHANNEL`, `LOG_LEVEL`
- `FILESYSTEM_DISK`
- `MAIL_*`
- `REDIS_*` jika memakai Redis
- `CORS_*` lain bila diperlukan

Jangan membaca atau menampilkan isi `.env` nyata. Dokumen ini hanya memakai `.env.example` dan default config.

### 12.2 Konfigurasi penting

| File | Isi aktual |
|---|---|
| `config/auth.php` | `token_ttl_hours` dari env, default 24; default guard `web`; provider Eloquent |
| `config/cors.php` | Allowed origins env, exposed rate-limit headers, credentials false |
| `config/database.php` | Default `sqlite`, tetapi runtime memakai mysql/MariaDB; `strict=false` |
| `config/cache.php` | Default database; array untuk test |
| `config/session.php` | Default database; tidak dipakai auth API |
| `config/queue.php` | Default database; tidak ada job |
| `config/logging.php` | Default stack; level dari env |
| `bootstrap/app.php` | Routing, middleware, trusted proxy, 429 renderer |
| `AppServiceProvider` | Locale id, timezone Jakarta, rate limiter, morph map |

### 12.3 Deployment

Langkah produksi yang aman berdasarkan source:

1. Siapkan `.env` produksi: database, `APP_KEY`, CORS, trusted proxy, token TTL.
2. Jalankan dependency production dan cache konfigurasi/route.
3. Jalankan `php artisan migrate --force` **tanpa** seeder demo.
4. Buat admin pertama:
   ```bash
   docker compose exec app php artisan app:create-admin {name} {email} {password}
   ```
5. Pastikan frontend origin ada di `CORS_ALLOWED_ORIGINS`.
6. Uji health `/up`, login, dan satu endpoint read-only.
7. Jangan menjalankan `db:seed` di produksi.
8. Backup database karena token plaintext dan data transaksi penting.

Catatan operasional:

- Rate limiter memakai cache database; jika cache dihapus, counter reset.
- Token hanya hilang lewat expiry, rotasi login, logout, atau update DB manual.
- Tidak ada session server-side per token.
- Tidak ada queue worker yang dibutuhkan oleh fitur saat ini.
- Backup package tersedia, tetapi jangan mengandalkan konfigurasi default tanpa review.

---

## 13. Testing

### 13.1 Cara menjalankan

Gunakan **hanya** wrapper root:

```bash
./test.sh
./test.sh --filter=NamaTest
```

`test.sh`:

1. `docker compose exec -e DB_DATABASE=gas_app_test app php artisan migrate --force --quiet`
2. `docker compose exec -e DB_DATABASE=gas_app_test app php artisan test "$@"`

Jangan menjalankan `php artisan test` langsung sesuai aturan repo.

### 13.2 Guard database

`tests/TestCase.php`:

- `assertSafeTestDatabase()` mewajibkan nama database berakhiran `_test`.
- Nama seperti `gas_app_test` lolos.
- Nama seperti `gas_app` atau `test_gas` ditolak.
- `phpunit.xml` memaksa `DB_CONNECTION=mysql` dan `DB_DATABASE=gas_app_test`.

### 13.3 Setup test

- `Cache::flush()`.
- Menghapus tabel bisnis dengan `DB::delete(...)`, termasuk pengiriman, titip, user, receivable, transaksi, debt, customer, stock, asset, master, category, owner, payment method.
- Menjalankan `PaymentMethodSeeder`.
- Membuat user `hanna` dengan token `tes`, role admin.
- Beberapa suite juga menjalankan `UserSeeder` dengan token `test` dan `test1`.
- Tidak memakai `RefreshDatabase`/`DatabaseTransactions`.

Risiko:

- Test membutuhkan database MySQL/MariaDB hidup.
- Test menghapus data; guard suffix adalah pengaman utama.
- Test bergantung pada urutan/seed manual, bukan isolated transaction.

### 13.4 Cakupan suite

Feature:

- `AssetOwnerTest`
- `AssetTest`
- `CategoryItemTest`
- `CorsTest`
- `CreateAdminCommandTest`
- `CustomerTest`
- `DashboardTest`
- `DebtTest`
- `MasterItemTest`
- `PaymentMethodTest`
- `PengirimanTest`
- `ReceivableTest`
- `SecurityAuthTest`
- `StockItemTest`
- `TitipTabungTest`
- `TransactionTest`
- `TransactionV2Test`
- `TransactionVoidTest`
- `UserTest`

Unit:

- `StatusTitipTabungTest`
- `TestDatabaseGuardTest`

### 13.5 Hasil terakhir

- Full suite: **212 passed, 1142 assertions**.
- Targeted auth/CORS/stock: **12 passed, 111 assertions**.

Jalankan ulang setelah perubahan source. Jangan mengklaim lulus tanpa menjalankan.

---

## 14. Glossary

| Istilah | Arti dalam aplikasi ini |
|---|---|
| **Transaksi** | Penjualan barang; record utama di `transactions`; memotong stok dan membuat piutang |
| **Ledger stok** | Deretan baris `stock_items`; stok saat ini adalah jumlah seluruh baris |
| **Movement type** | Jenis baris ledger: `OPENING`, `PURCHASE`, `SALE`, `SALE_REVERSAL`, `ADJUSTMENT` |
| **Append-only** | Data historis tidak diubah/dihapus; koreksi membuat baris baru |
| **Adjustment** | Koreksi stok manual oleh admin dengan alasan |
| **Reversal** | Baris `SALE_REVERSAL` yang membalik `SALE` lama saat transaksi diedit |
| **Receivable** | Piutang pelanggan; dibuat otomatis dari transaksi |
| **Receivable item** | Rincian item pada piutang |
| **Receivable payment** | Satu record pembayaran piutang; bisa lebih dari satu |
| **Source polymorphic** | Relasi `source_type`/`source_id` dari piutang ke transaksi |
| **Snapshot metode** | Menyimpan `payment_method` code dan `payment_method_id` pada pembayaran |
| **Titip tabung** | Tabung pelanggan yang dititipkan di usaha |
| **Pengambilan** | Pengambilan sebagian/seluruh tabung titipan |
| **Pengiriman** | Rencana pengiriman barang ke pelanggan |
| **Pemenuhan** | Realisasi pengiriman sebagian/seluruh |
| **Sisa** | Sisa jumlah yang belum diambil/dikirim |
| **Void** | Pembatalan ber-audit yang mempertahankan histori |
| **Fulfillment type** | `STANDARD`, `KIRIM`, atau `TITIP` |
| **Gas role** | Penanda `FILLED`/`EMPTY` pada master item |
| **Running stock** | Total stok item gas isi |
| **Empty gas** | Estimasi tabung kosong dari aset kosong dikurangi stok isi |
| **Blameable** | Trait yang mengisi `created_by`/`updated_by` dari user login |
| **FormRequest** | Kelas validasi request |
| **Resource** | Kelas pembentuk response JSON |
| **Morph map** | Pemetaan alias `transaction` ke model `Transaction` |
| **Token expiry** | Batas waktu valid token di `token_expires_at` |
| **Throttle** | Rate limiting |
| **CORS** | Aturan origin browser yang boleh mengakses API |
| **Trusted proxy** | Proxy yang dipercaya untuk meneruskan IP asli |

---

## 15. Known issues dan technical debt

Severity berdasarkan dampak koreksi/keamanan. Item yang sudah diperbaiki tidak dimasukkan.

### 15.1 Critical

1. **Token bearer disimpan plaintext**
   - `users.token` menyimpan token mentah.
   - `UserResource` mengembalikan token.
   - Tidak ada hashing token atau revoke-all-session.
   - Backup database harus diperlakukan sebagai secret.

### 15.2 High

2. **Penjualan tidak memblokir stok negatif**
   - Sales tetap membuat baris `SALE` walau stok menjadi negatif.
   - Hanya mengembalikan warning `STOCK_NEGATIVE`.

3. **Legacy stock update masih ada**
   - `PUT /api/stockitems/{id}` masih terdaftar, admin-only.
   - Menolak `SALE`/`SALE_REVERSAL`/`ADJUSTMENT`, tetapi masih bisa mengubah `PURCHASE`/`OPENING` in-place.

4. **`addPayment` tidak memakai row lock**
   - Baca lalu update tanpa `lockForUpdate`.
   - Concurrent payment dapat menyebabkan lost update/overpayment.
   - Jalur fulfillment/pengambilan juga memanggil `addPayment` tanpa lock.

5. **Edit transaksi mengasumsikan satu receivable item/payment**
   - `autoUpdateReceivableItemFromTransaction` dan `autoUpdateReceivablePaymentFromTransaction` memakai `first()`.
   - Multi-payment dapat berubah salah saat transaksi diedit.

6. **Summary receivable memasukkan VOID**
   - `ReceivableRepository::getSummary()` menjumlahkan seluruh status.
   - Setelah void, `total_receivable`/`total_paid`/count masih memasukkan data VOID.

7. **Penomoran transaksi/invoice belum sepenuhnya concurrency-safe**
   - Invoice memakai `substr(-4)` dari nomor terakhir.
   - Transaksi memakai transaksi terakhir per item hari itu.
   - Unique index masih bisa memunculkan 500 saat race.

8. **Filter laporan memakai nama/deskripsi hardcoded**
   - `getOutstandingTransaction` memfilter `umum`, `balancing`, `%done%`, `%teh iya%`.
   - `getTop10Customer` mengecualikan pola nama tertentu.

9. **Kode item tidak tersimpan saat kategori berubah**
   - `MasterItemService::update` menghitung `$data['item_code']` baru, tetapi menyimpan `$masterItem->item_code` lama.

10. **Field customer nullable diakses langsung**
    - Service create/update membaca `email`, `address`, `phone` tanpa `?? null`.
    - Payload tanpa key dapat error.

11. **CSV import melewati validasi**
    - Langsung insert via repository.
    - NIK acak hanya 3 digit.
    - Duplikasi unique dapat menggagalkan seluruh batch.

### 15.3 Medium

12. **`gas_role` hanya untuk dua nama legacy**
    - Tidak ada field API untuk mengisi `gas_role`.
    - Item gas baru tidak masuk perhitungan `displayStock`.

13. **Histori stok tanpa pagination**
    - Seluruh ledger item dikirim.
    - Item aktif dapat menghasilkan response besar.

14. **N+1 dari `in_stock`**
    - `MasterItem::$appends = ['in_stock']`.
    - List item eager-load hanya `categoryItem`, bukan `stockitem`.

15. **Prefix kategori tidak dicek unik saat update**
    - Duplikasi prefix menghasilkan 500 dari unique index.

16. **Login/update response mengekspos token**
    - `UserResource` mengembalikan token bila ada.
    - Perlu dipertimbangkan untuk tidak mengirim token pada endpoint selain login.

17. **Index filter belum memadai**
    - Tidak ada index eksplisit untuk `transactions.created_at/customer_id/item_id`, `receivables.status/customer_id`, `assets.owner_id/item_id`, `stock_items.created_at`.
    - `token_expires_at` dan `stock_items.transaction_id` sudah index.

18. **Tidak ada FK untuk audit/history**
    - `created_by`, `updated_by`, `prev_stock_id`, `voided_by` adalah integer biasa.
    - Konsistensi bergantung pada aplikasi.

19. **Envelope error tidak seragam**
    - Campuran 400/422 dan `error`/`errors` string/bag/message+errors.
    - Frontend harus menangani beberapa bentuk.

20. **Status domain berupa string**
    - Tidak ada enum/check constraint DB untuk status transaksi, piutang, pengiriman, titip.
    - Nilai invalid bisa masuk lewat query/DB langsung.

21. **`PATCH /api/users/current` mewajibkan password**
    - Client tidak bisa update profil tanpa mengirim password.
    - Service hanya hash jika non-empty, tetapi request menolak string kosong.

22. **`UNPAID` mungkin tetapi kontrak payment_method membingungkan**
    - Request transaksi hanya mengizinkan `CASH`/`PARTIAL` jika tanpa `payment_method_id`.
    - Status tetap bisa `UNPAID` saat `paid_amount = 0`.

23. **Status `CANCELLED` pada receivable tidak pernah dibuat kode**
    - Repository mengecualikan `CANCELLED`, tetapi tidak ada service yang menulis status itu.

24. **`down()` migration users salah**
    - Menghapus `table_users`, bukan `users`.

25. **Migration titip tabung tidak bisa dijalankan pada data existing**
    - Sengaja throw; butuh data plan.

### 15.4 Low

26. **`OPENING` belum diimplementasikan**
    - Enum dan kolom ada, tetapi tidak ada service/route yang menghasilkannya.

27. **Asset `flag` ganda**
    - Ada kolom `flag` dan accessor `getFlagAttribute`.

28. **`MasterItem::getSellingPricePerUnitAttribute` memakai `$this->quantity` yang tidak ada**
    - Accessor tidak dipakai secara jelas.

29. **`Receivable::$fillable` menduplikasi `invoice_date`**
    - `source_type`/`source_id` mass-assignable.

30. **Controller kosong dan resource/request mati**
    - `ReceivableItemController`, `ReceivablePaymentController`, `StockUpdateRequest`, `TransactionGetResourceUnused`.

31. **File dead/stale**
    - `routes/api(backup).php`, `backup/` migration lama, seeder duplikat, zero-byte files.

32. **`sessions` tidak dipakai**
    - Auth token tidak memakai session.

33. **Default README Laravel**
    - Dokumentasi domain ada di `docs/`.

34. **`customer_type` validasi 3 karakter, kolom 5**
    - Model menguppercase nilai.

35. **Sebagian route laporan memakai tanggal string tanpa validasi format**
    - `transactions/date/{date?}` langsung memakai nilai route.

36. **Rate limit test API melakukan 60 request nyata**
    - Test lambat dan bergantung cache/database.

### 15.5 Catatan teknis lain

- `transactions.status` default `ACTIVE`, tetapi `getOutstandingTransaction` memakai `whereNull(status) OR status != VOID`; nilai default tetap masuk.
- `ReceivableService::getOutstanding` memuat relasi source tambahan per item setelah query, sehingga menghindari N+1 sebagian tetapi tetap melakukan load tambahan.
- `DashboardService` memfilter `customer_id` di collection setelah query.
- `TitipTabungService::synchronizeFromTransaction` tidak memperbarui `tanggal_titip`, `biaya`, atau `user_id`.
- `PengirimanService::synchronizeFromTransaction` dapat menurunkan status `selesai` menjadi `sebagian` jika quantity transaksi dinaikkan setelah pemenuhan; ini konsekuensi dari perhitungan ulang status.
- `void` pengambilan/pemenuhan tidak membalik pembayaran yang sudah tercatat.
- `void` transaksi tidak membuat reversal stok; stok harus dikoreksi manual.
- `TransactionService` mencatat payload transaksi pada level info/debug dan mencatat payload lengkap saat gagal; jangan menambahkan data sensitif ke payload/log tanpa redaksi.

---

## 16. Panduan sebelum mengubah kode

### 16.1 Aturan arsitektur

1. Ikuti alur `Route -> Middleware -> FormRequest -> Controller -> Service -> Repository -> Model -> Resource`.
2. Taruh aturan bisnis di Service, bukan Controller atau Repository.
3. Taruh query di Repository; jangan menambah query kompleks di Controller.
4. Gunakan `DB::transaction` untuk semua operasi multi-tabel.
5. Gunakan row lock (`lockForUpdate`) untuk state yang bisa berubah bersamaan: transaksi, stok, titip, pengiriman, receivable void.
6. Pertahankan bentuk response resource yang sudah dipakai frontend.
7. Jangan mengubah status/error envelope satu endpoint tanpa menyesuaikan test dan frontend.

### 16.2 Aturan data

1. Jangan mengubah/menghapus baris `SALE`, `SALE_REVERSAL`, atau `ADJUSTMENT` historis.
2. Koreksi transaksi harus lewat reversal + sale baru.
3. Jangan mencampur `debts` legacy dengan `receivables`.
4. Jangan mengandalkan `first()` untuk data yang bisa multi-baris.
5. Hormati hook model: `total`, `subtotal`, `remaining_amount`.
6. Hormati soft delete `titip_tabung`.
7. Jangan membuat stok negatif dari adjustment; untuk sales, keputusan bisnis masih warning.

### 16.3 Aturan auth dan keamanan

1. Jangan pernah log token/password.
2. Hash password lewat `UserRepository::hashingPassword` atau `Hash::make`.
3. Hormati `token_expires_at`; `expiresIn` bukan sumber enforcement.
4. Perlakukan `users.token` sebagai secret.
5. Tambahkan role middleware untuk operasi master/destructive baru.
6. Jangan menambah public endpoint tanpa diskusi eksplisit.

### 16.4 Aturan testing

1. Jalankan hanya `./test.sh`.
2. Jangan arahkan test ke database non-`_test`.
3. Jangan mengubah `phpunit.xml`, `test.sh`, `docker-compose.yml`, atau migration lama tanpa izin.
4. Tambahkan test untuk flow baru dan edge case status.
5. Jangan mengklaim test lulus jika belum dijalankan.

### 16.5 Peta “di mana mengubah X”

| Kebutuhan | File utama |
|---|---|
| Route/endpoint | `routes/api.php` |
| Auth token | `app/Http/Middleware/ApiAuthMiddleware.php` |
| Role | `app/Http/Middleware/EnsureRole.php`, `routes/api.php` |
| Rate limit/CORS | `app/Providers/AppServiceProvider.php`, `bootstrap/app.php`, `config/cors.php` |
| Transaksi | `app/Services/TransactionService.php`, `app/Repositories/TransactionRepository.php`, `app/Http/Requests/Transaction/*` |
| Ledger stok | `app/Services/StockItemService.php`, `app/Repositories/StockItemRepository.php`, `app/Enums/StockMovementType.php` |
| Adjustment | `app/Http/Requests/StockItem/StockItemAdjustmentRequest.php`, `StockItemService.php` |
| Piutang | `app/Services/ReceivableService.php`, `app/Repositories/ReceivableRepository.php`, `app/Models/Receivable.php` |
| Pembayaran piutang | `ReceivablePaymentService.php`, `ReceivablePaymentRepository.php`, `PaymentMethodService.php` |
| Titip tabung | `app/Services/TitipTabungService.php`, `app/Repositories/TitipTabungRepository.php`, `app/Enums/StatusTitipTabung.php` |
| Pengiriman | `app/Services/PengirimanService.php`, `app/Repositories/PengirimanRepository.php`, `app/Enums/StatusPengiriman.php` |
| Dashboard | `app/Services/DashboardService.php`, resource dashboard |
| Customer/CSV | `app/Services/CustomerService.php`, `app/Repositories/CustomerRepository.php` |
| Master item/kategori | `app/Services/MasterItemService.php`, `CategoryItemService.php`, repository terkait |
| Asset | `app/Services/AssetService.php`, `AssetOwnerService.php`, `AssetRepository.php` |
| Debt legacy | `app/Services/DebtService.php`, `DebtRepository.php` |
| Payment method | `app/Services/PaymentMethodService.php`, `PaymentMethodRepository.php` |
| Admin bootstrap | `app/Console/Commands/CreateAdminCommand.php` |
| Migration | `database/migrations/` |
| Test | `tests/Feature/`, `tests/Unit/` |

---

## 17. Konvensi kode, dependensi, dan keputusan desain

### 17.1 Konvensi kode

- Class dan method mengikuti PSR-4 (`PascalCase`/`camelCase`); kolom database umumnya `snake_case`. Pengecualian legacy: `expiresIn` dan `prev_stock_id`.
- Nama file/class repository memiliki typo legacy `ReceivableItemRespository`; jangan rename sepihak tanpa refactor semua pemanggil.
- Modul lama memakai bahasa Inggris, sedangkan modul Titip Tabung memakai istilah Indonesia (`jumlah`, `pengambilan`, `ringkasan`, `batalkan`).
- Controller tipis: validasi lewat FormRequest, delegasi ke service, lalu kembalikan Resource/JsonResponse dengan status eksplisit. Banyak controller memanggil `Auth::user()` hanya untuk memastikan request terautentikasi.
- FormRequest disimpan per operasi di `app/Http/Requests/<Domain>/`; pola status 400 vs 422 dijelaskan di bagian 10.3.
- Service memegang aturan bisnis dan `DB::transaction`; repository memegang query. Sebagian service masih memanggil model langsung untuk agregat.
- Model memakai `$fillable`, cast, relasi, accessor, dan hook derivasi (`Transaction.total`, `Receivable.remaining_amount`, `ReceivableItem.subtotal`). Jangan mengubah nilai turunan tanpa memahami hook tersebut.
- Laravel Pint tersedia sebagai dev dependency dan `.editorconfig` ada. Tidak ada `declare(strict_types=1)` di file aplikasi.
- Pertahankan bentuk error/response yang sudah dipakai modul terkait; jangan menyeragamkan status/envelope tanpa menyesuaikan frontend dan test.

### 17.2 Dependensi

Produksi dari `composer.json`:

| Package | Kegunaan |
|---|---|
| `laravel/framework:^13.0` | Framework inti |
| `laravel/sanctum:^4.0` | Terpasang, tidak dipakai untuk auth API |
| `laravel/tinker:^3.0` | REPL CLI |
| `laravel/ui:^4.6` | Terpasang |
| `league/csv:^9.22` | Import CSV customer |
| `nunomaduro/termwind:^2.3` | Formatting CLI |
| `spatie/laravel-backup:^10.3` | Backup database/file |

Development:

| Package | Kegunaan |
|---|---|
| `phpunit/phpunit:^11.0.1` | Test |
| `laravel/pint:^1.13` | Code style |
| `laravel/pail:^1.1` | Log viewer |
| `laravel/sail:^1.26` | Docker dev environment |
| `fakerphp/faker:^1.23` | Factory/seeder |
| `mockery/mockery:^1.6` | Mocking |
| `nunomaduro/collision:^8.1` | Output test |

### 17.3 Keputusan desain

- **Ledger stok append-only.** Setiap perubahan stok adalah baris baru dengan `stock` bertanda dan `movement_type`; stok saat ini selalu `SUM(stock)`, bukan kolom saldo yang diubah in-place.
- **Koreksi transaksi lewat reversal.** Perubahan item/quantity menambah `SALE_REVERSAL` lalu `SALE` baru, bukan menulis ulang histori.
- **Tanpa FK melingkar.** `stock_items.transaction_id` tidak memiliki foreign key karena `transactions.stock_id` sudah menunjuk ke `stock_items`; transaksi dibuat lebih dulu, lalu baris `SALE` di-attach.
- **Stok negatif sebagai warning.** Penjualan tetap dicatat walau stok menjadi negatif dan hanya mengembalikan `STOCK_NEGATIVE`; pemblokiran/rekonsiliasi adalah keputusan produk. Adjustment tetap ditolak jika hasil akhir negatif.
- **`OPENING` disiapkan, belum dipakai.** Stok manual pertama saat ini dicatat sebagai `PURCHASE` dengan `prev_stock_id = 0`.
- **Legacy stock update dipertahankan sementara.** `PUT /api/stockitems/{id}` masih ada untuk kompatibilitas, admin-only, dan menolak movement immutable.
- **`gas_role` eksplisit.** Semantik isi/kosong disimpan di `master_items.gas_role` (`FILLED`/`EMPTY`), bukan dicocokkan dari nama item di setiap query. Migration mem-backfill dua nama legacy; request API belum membuka field ini.
- **Satu role per user.** Otorisasi memakai string `admin`/`operator` dan route middleware, bukan policy layer. `operator` adalah default; admin pertama dibuat/dipromosikan lewat `app:create-admin`.
- **Expiry token server-side.** Enforcement memakai `token_expires_at`; `expiresIn` hanya kompatibilitas client dalam satuan hari.
- **CORS allow-list, tanpa credentials.** API memakai token mentah, bukan cookie; origin frontend dibatasi `CORS_ALLOWED_ORIGINS`.
- **Rate limit di level aplikasi.** Login 5/menit per `email|IP`, API 60/menit per user id atau IP, memakai cache database.
- **Trusted proxy dikonfigurasi.** `TRUSTED_PROXIES` menjaga IP client tetap bermakna di balik proxy/CDN/Docker.

### 17.4 Status repository

- Backend adalah repository Git privat terpisah dari frontend Vue; tidak ada monorepo atau proses rilis bersama.
- Dokumen ini hanya mencakup backend. Build/deploy frontend dimiliki repository frontend.
- API ditujukan untuk frontend privat dan tidak memiliki layer versioning publik (`/api/v1` tidak ada).
- Jangan commit perubahan environment lokal, kredensial, atau file working-tree yang tidak terkait saat memperbarui dokumen.
- Inisialisasi produksi dan catatan operasional ada di bagian 12.3.

---

*Dokumen ini harus diperbarui setiap kali route, schema, aturan bisnis, atau known issue berubah. Jika dokumen dan source berbeda, source adalah sumber kebenaran.*
