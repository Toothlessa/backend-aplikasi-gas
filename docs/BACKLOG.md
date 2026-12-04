# BACKLOG

Daftar fitur/pekerjaan masa depan (bukan bug aktif). Bug dan risiko teknis aktif didokumentasikan di `BACKEND_ARCHITECTURE.md` bagian 10.

- Integrasi pengurangan tabung kosong dengan transaksi (nice to have)
- Asset per pemilik dan pengiriman gas kakak pada hari tertentu, dengan jumlah tetap satu angka
- Rekonsiliasi lokasi tabung di dashboard (isi di toko, kosong di toko, di agen, di pelanggan) dan selisih terhadap jumlah yang dimiliki
- Tabung kosong sebagai kewajiban per transaksi
- Metode bayar tambahan dan payment gateway (kolom reference sudah disiapkan)
- Peringatan titip yang melebihi 2 hari
- Tampilan "Pesanan menunggu" untuk stok minus
- Penanda pelanggan yang dikecualikan dari laporan, menggantikan nama yang tertanam di kode
- Saldo awal stok memakai jenis pergerakan `OPENING` (enum dan kolom sudah disiapkan; belum ada kode yang menghasilkannya)
- Hapus `PUT /stockitems/{id}` setelah frontend memakai `POST /stockitems/{itemId}/adjustments`
