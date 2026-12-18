# BACKLOG

Dokumen ini memisahkan **known issues/technical debt aktif** dari **rencana fitur**. Detail teknis dan tingkat keparahan ada di `BACKEND_ARCHITECTURE.md` bagian 10.

## Known issues / technical debt aktif

- Token bearer masih disimpan plaintext di `users.token`; belum ada hashing token atau revoke-all-sessions.
- Stok minus belum diblokir; transaksi hanya mengembalikan warning `STOCK_NEGATIVE`.
- `PUT /stockitems/{id}` masih ada sebagai pengecualian ledger append-only dan baru boleh dihapus setelah frontend sepenuhnya memakai adjustment.
- Edit transaksi/receivable masih berorientasi satu baris (`first()`); riwayat multi-payment bisa salah saat transaksi diedit.
- `addPayment` belum memakai row lock.
- Penomoran invoice/transaksi belum sepenuhnya aman terhadap concurrency.
- `gas_role` hanya terisi otomatis untuk dua nama item lama; belum ada field API untuk mengisi role item baru.
- `getDetailStockByItem` hanya menampilkan maksimal 3 baris `prev_stock_id = 0`, bukan seluruh riwayat ledger.
- Laporan outstanding/top-customer masih memakai filter nama/deskripsi yang tertanam di kode.

## Backlog fitur dan pekerjaan teknis

### Pekerjaan teknis

- Saldo awal stok memakai jenis pergerakan `OPENING` (enum dan kolom sudah disiapkan; belum ada kode yang menghasilkannya).
- Hapus `PUT /stockitems/{id}` setelah frontend memakai `POST /stockitems/{itemId}/adjustments`.
- Tambahkan field/API `gas_role` agar item gas baru tidak bergantung pada nama tetap.
- Ganti filter nama pelanggan/deskripsi di laporan dengan penanda eksplisit di data pelanggan.

### Fitur produk

- Integrasi pengurangan tabung kosong dengan transaksi (nice to have)
- Asset per pemilik dan pengiriman gas kakak pada hari tertentu, dengan jumlah tetap satu angka
- Rekonsiliasi lokasi tabung di dashboard (isi di toko, kosong di toko, di agen, di pelanggan) dan selisih terhadap jumlah yang dimiliki
- Tabung kosong sebagai kewajiban per transaksi
- Metode bayar tambahan dan payment gateway (kolom reference sudah disiapkan)
- Peringatan titip yang melebihi 2 hari
- Tampilan "Pesanan menunggu" untuk stok minus
- Penanda pelanggan yang dikecualikan dari laporan, menggantikan nama yang tertanam di kode
