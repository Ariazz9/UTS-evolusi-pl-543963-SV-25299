# PRD — Pencatatan Mutasi Stok (Stock Movements)

## Masalah

Stok material (`materials.stock`) saat ini hanya angka yang bisa ditimpa bebas lewat `PUT /api/materials/{id}`. Tidak ada jejak siapa yang mengubah, kapan, berapa, dan kenapa. Saat stok di gudang tidak cocok dengan sistem, tidak ada data untuk menelusurinya. Fitur ini mencatat setiap barang masuk/keluar sebagai satu baris riwayat yang tidak bisa diubah, dan memperbarui stok material dalam satu transaksi yang sama.

## Penggunanya siapa

Admin/kasir gudang TB Bangun Jaya yang login dengan token Sanctum (mis. `admin@example.com`). Mereka mencatat barang masuk (kiriman pemasok) dan barang keluar (penjualan/pemakaian), lalu melihat riwayat per material. Tidak ada peran lain.

## Out of scope

- Mengubah atau menghapus mutasi (tidak ada PUT/PATCH/DELETE; tidak ada tipe `adjustment`).
- Kolom `min_stock` per material: ambang stok rendah tetap `10` (sama dengan penanda merah di `MaterialsPage.vue`).
- Paginasi, filter, laporan, ekspor, notifikasi, multi-gudang.
- Membatasi `PUT /api/materials/{id}`: endpoint lama itu tetap bisa mengubah `stock` langsung dan perubahannya tidak tercatat.

## Acceptance criteria

Prasyarat: sudah login (token valid), material "Semen Tiga Roda" stok 150 kecuali disebut lain.

| ID | Skenario | Hasil yang diharapkan |
|----|----------|-----------------------|
| AC-1 | `POST` mutasi `out` jumlah 151 saat stok 150 | 422, error di `quantity`; stok tetap 150; tidak ada baris baru di `stock_movements` |
| AC-2 | `quantity` bernilai 0, -3, 2.5, atau `"abc"`; atau `type` bukan `in`/`out` | 422, error di `quantity` / `type` |
| AC-3 (aturan bisnis) | Mutasi `out` yang membuat stok akhir **≤ 10** wajib `note` minimal 10 karakter (setelah di-trim). Stok 15, `out` 5 (akhir 10) tanpa `note` atau `note` "habis" | 422, error di `note`; stok tetap 15. Dengan `note` ≥ 10 karakter → 201, stok 10, `low_stock: true`. Stok 15, `out` 4 (akhir 11) tanpa `note` → 201, `low_stock: false` |
| AC-4 | Dua mutasi dengan `reference_code` sama (`SJ-001`) | Yang kedua 422, error di `reference_code`. Beberapa mutasi tanpa `reference_code` tetap boleh |
| AC-5 | `POST` mutasi `in` jumlah 50 | 201; stok material menjadi 200; `stock_after` 200; `user_id` = pemilik token; `GET` riwayat memuatnya paling atas |
| AC-6 | `GET`/`POST` tanpa token; atau `id` material tidak ada | 401 tanpa token; 404 jika material tidak ada |
| AC-7 | `PUT`/`DELETE` ke `/api/materials/{id}/stock-movements`; `DELETE /api/materials/{id}` untuk material yang sudah punya riwayat | 405 untuk PUT/DELETE mutasi; 409 untuk hapus material berriwayat, material tetap ada |
