# AGENTS.md — Aturan untuk coding agent

Proyek: TB Bangun Jaya (Laravel 12 + Sanctum di `backend/`, Vue 3 di `frontend/`, MySQL via `compose.yaml`).
Fitur yang dikerjakan: pencatatan mutasi stok (`stock_movements`).
Sumber kebenaran, berurutan: `PRD.md` → `erd.md` → `openapi.yaml` → `plan.md`. Jika kode dan dokumen berbeda, dokumen menang. Jika dokumen ambigu atau saling bertentangan, berhenti dan tanya; jangan menebak.

## Aturan kerja

1. Baca `plan.md` dulu. Kerjakan **satu langkah per prompt**, hanya langkah yang disebut. Jika prompt meminta lebih dari satu langkah, berhenti dan minta dipecah.
2. **Dilarang menjalankan** `git commit`, `git add`, `git push`, `git reset`, `git checkout`, `git stash`, `git rebase`. Commit dibuat manusia, satu commit per langkah. Yang boleh: `git status`, `git diff`, `git log`.
3. **Dilarang mengubah, menghapus, atau memformat ulang file apa pun di `backend/tests/`** pada langkah selain langkah 3. Pada langkah 3 hanya boleh menambah `backend/tests/Feature/StockMovementApiTest.php`. Jika tes terasa salah atau menghalangi, berhenti dan laporkan; jangan mengubah tes supaya hijau.
4. Hanya sentuh file yang tercantum pada langkah yang sedang dikerjakan (lihat tabel di bawah). Jangan refactor, rename, atau merapikan file lain.
5. Dilarang menambah: kolom `min_stock`, tipe mutasi `adjustment`, endpoint PUT/PATCH/DELETE untuk mutasi, atau paket composer/npm baru.
6. Dilarang membaca atau mencetak `.env`, dan dilarang menulis rahasia (password, token, key) ke file mana pun.

## File yang boleh disentuh per langkah

| Langkah | Boleh |
|---------|-------|
| 1 | `AGENTS.md`, `PRD.md`, `erd.md`, `openapi.yaml`, `plan.md` |
| 2 | migration `create_stock_movements_table`, `backend/app/Models/StockMovement.php`, `backend/app/Models/Material.php` (hanya relasi) |
| 3 | `backend/tests/Feature/StockMovementApiTest.php` (baru) |
| 4 | `backend/app/Http/Controllers/Api/StockMovementController.php`, `backend/routes/api.php`, `backend/app/Http/Controllers/Api/MaterialController.php` (hanya guard 409 di `destroy`) |
| 5 | `frontend/src/services/stockMovement.js`, `frontend/src/views/MaterialsPage.vue` |

## Konvensi kode

- Respons sukses `{status, message, data}`; error 404 `{status: "error", message}`; error validasi lewat `ValidationException` sehingga bentuknya `{message, errors}` (diatur di `bootstrap/app.php`).
- Ambang stok rendah = konstanta `StockMovement::LOW_STOCK_THRESHOLD = 10`. Jangan di-hardcode di tempat lain.
- `user_id` mutasi selalu dari `$request->user()`, tidak pernah dari body request.
- Perubahan stok dan insert mutasi harus satu `DB::transaction` dengan `lockForUpdate()` pada baris material.
- Log memakai `Log::info/warning/error` dengan blok `who`, `what`, `reason`, seperti di `MaterialController`.
- Tes backend memakai `RefreshDatabase` dan header Bearer seperti di `MaterialApiTest.php`.

## Perintah verifikasi

- Backend: `cd backend && php artisan test`
- Frontend: `cd frontend && npm run build`
- Docker: `docker compose up -d --build`

## Laporan akhir setiap langkah

Tulis: (1) checklist "Selesai bila" dari `plan.md` dengan hasil perintah yang **benar-benar dijalankan** (jangan klaim hijau/merah tanpa menjalankannya; jika tidak bisa menjalankan, katakan), (2) daftar file yang diubah, (3) hal yang meragukan. Lalu berhenti; jangan lanjut ke langkah berikutnya.
