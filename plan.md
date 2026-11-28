# plan.md — Pencatatan Mutasi Stok

Branch kerja: `feature/stock-movements`. Lima langkah = lima commit, berurutan, tanpa squash dan tanpa `--amend` setelah commit langkah 3. Setiap langkah punya cek "Selesai bila" yang bisa dijalankan sendiri tanpa membuka langkah lain. CI akan merah pada commit langkah 3 (memang disengaja) dan harus hijau mulai langkah 4; merge ke `main` hanya setelah langkah 4.

---

## Langkah 1 — Dokumen

- **File:** `AGENTS.md`, `PRD.md`, `erd.md`, `openapi.yaml`, `plan.md` (tidak ada file kode).
- **Selesai bila:**
  - kelima file ada di root repo;
  - `PRD.md` punya 4 bagian dan minimal 3 acceptance criteria;
  - `npx @redocly/cli lint openapi.yaml` tanpa error;
  - `git status --short` hanya menampilkan lima file itu.
- **Gagal bila:** ada file di `backend/` atau `frontend/` ikut berubah.
- **Commit:** `docs(1/5): PRD, ERD, OpenAPI, plan, dan AGENTS untuk mutasi stok`

## Langkah 2 — Migration & Model

- **File:** `backend/database/migrations/2026_11_29_100000_create_stock_movements_table.php`, `backend/app/Models/StockMovement.php` (fillable, `UPDATED_AT = null`, cast integer, konstanta `LOW_STOCK_THRESHOLD = 10`, relasi `material()` dan `user()`), `backend/app/Models/Material.php` (tambah relasi `stockMovements()`).
- **Selesai bila:**
  - `php artisan migrate:fresh` sukses dan `php artisan migrate:rollback` sukses;
  - kolom, FK `RESTRICT`, unique, dan nullable di tabel sama dengan `erd.md` (cek lewat `php artisan db:table stock_movements`);
  - `php artisan test` semua tes lama tetap hijau.
- **Gagal bila:** migrasi error di SQLite atau MySQL, atau ada tes lama yang merah.
- **Commit:** `feat(2/5): migration dan model stock_movements`

## Langkah 3 — Tes dulu (harus merah)

- **File:** `backend/tests/Feature/StockMovementApiTest.php` (hanya file ini; gaya mengikuti `MaterialApiTest.php`).
- **Isi tes (satu per acceptance criteria):**
  - `test_out_exceeding_stock_returns_422_and_keeps_stock` (AC-1)
  - `test_invalid_quantity_or_type_returns_422` (AC-2)
  - `test_out_to_low_stock_requires_note_of_10_chars` (AC-3; termasuk batas stok akhir 10 vs 11)
  - `test_out_to_low_stock_with_valid_note_returns_201_with_low_stock_true` (AC-3)
  - `test_duplicate_reference_code_returns_422_but_null_is_allowed` (AC-4)
  - `test_in_movement_updates_stock_and_appears_in_history` (AC-5)
  - `test_requires_token_and_existing_material` (AC-6)
  - `test_movements_cannot_be_updated_or_deleted` (AC-7, 405)
  - `test_cannot_delete_material_that_has_movements` (AC-7, 409)
- **Selesai bila:**
  - `php artisan test --filter=StockMovementApiTest` keluar dengan kode non-nol dan **semua tes baru merah karena assertion** (mis. dapat 404/500, bukan 201/422/409), bukan karena syntax error atau class tidak ditemukan;
  - `php artisan test --filter="MaterialApiTest|AuthApiTest|HealthCheckTest"` untuk tes lama tetap hijau.
- **Gagal bila:** ada tes baru yang hijau sebelum kodenya ada, atau merah karena error PHP.
- **Setelah commit ini, file tes dikunci:** tidak boleh diubah di langkah mana pun.
- **Commit:** `test(3/5): tes API mutasi stok (merah)`

## Langkah 4 — Controller & Route (hijau)

- **File:** `backend/app/Http/Controllers/Api/StockMovementController.php` (`index`, `store`), `backend/routes/api.php` (hanya `GET` dan `POST` di dalam grup `auth:sanctum`), `backend/app/Http/Controllers/Api/MaterialController.php` (hanya guard 409 di `destroy`).
- **Catatan implementasi:**
  - `store`: validasi bentuk input, lalu `DB::transaction` dengan `Material::lockForUpdate()`; cek stok cukup dan aturan `note` di dalam transaksi memakai `ValidationException::withMessages` (bentuk `{message, errors}` sama dengan `bootstrap/app.php`);
  - `user_id` dari `$request->user()`, bukan dari body; semua kunci (termasuk `reference_code`, `note` bernilai null) selalu diisi saat `create`;
  - `Log::info` dengan blok `who/what/reason` seperti di `MaterialController`.
- **Selesai bila:**
  - `php artisan test` **semua hijau** (tes baru dan lama);
  - `git status --short backend/tests` kosong (tes tidak disentuh);
  - `php artisan route:list --path=stock-movements` hanya menampilkan `GET` dan `POST`.
- **Gagal bila:** ada tes merah, atau ada perubahan di `backend/tests/`.
- **Commit:** `feat(4/5): endpoint mutasi stok, tes hijau`

## Langkah 5 — Frontend Vue

- **File:** `frontend/src/services/stockMovement.js` (baru), `frontend/src/views/MaterialsPage.vue` (tombol "Catat Mutasi", modal form, modal riwayat, banner `low_stock`, error 422 per field).
- **Selesai bila:**
  - `npm run build` di `frontend/` sukses;
  - setelah `docker compose up -d --build`, dari browser: mutasi `in` menaikkan stok di tabel; `out` melebihi stok menampilkan pesan error di field `quantity`; `out` ke stok ≤ 10 tanpa catatan menampilkan error `note`, dengan catatan berhasil dan muncul penanda stok rendah; riwayat tampil di modal;
  - screenshot tiap skenario tersimpan untuk laporan.
- **Gagal bila:** `npm run build` gagal atau salah satu skenario di atas tidak jalan lewat `docker compose`.
- **Commit:** `feat(5/5): UI catat mutasi dan riwayat stok`
