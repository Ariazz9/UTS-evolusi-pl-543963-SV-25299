# ERD — Pencatatan Mutasi Stok

Satu tabel baru, `stock_movements`. Tabel `materials` dan `users` tidak berubah strukturnya.
Migrasi: `backend/database/migrations/2026_11_29_100000_create_stock_movements_table.php`.

## Diagram

```mermaid
erDiagram
    users ||--o{ stock_movements : "mencatat"
    materials ||--o{ stock_movements : "memiliki riwayat"

    users {
        bigint id PK
        string name
        string email UK
    }
    materials {
        bigint id PK
        string name
        int stock
    }
    stock_movements {
        bigint id PK
        bigint material_id FK
        bigint user_id FK
        enum type
        int quantity
        int stock_after
        string reference_code UK
        text note
        timestamp created_at
    }
```

## Kolom `stock_movements`

| Kolom | Tipe | Null? | Constraint |
|-------|------|-------|------------|
| `id` | bigint unsigned | tidak | PRIMARY KEY, auto increment |
| `material_id` | bigint unsigned | tidak | FOREIGN KEY → `materials.id`, `ON DELETE RESTRICT` |
| `user_id` | bigint unsigned | tidak | FOREIGN KEY → `users.id`, `ON DELETE RESTRICT` |
| `type` | enum(`in`,`out`) | tidak | hanya dua nilai itu |
| `quantity` | int unsigned | tidak | tidak boleh negatif |
| `stock_after` | int unsigned | tidak | stok material sesudah mutasi (tidak boleh negatif) |
| `reference_code` | varchar(50) | **ya** | **UNIQUE** (nomor nota/surat jalan, opsional) |
| `note` | text | **ya** | — |
| `created_at` | timestamp | tidak | default `CURRENT_TIMESTAMP`; tidak ada `updated_at` karena baris tidak pernah diubah |

Index tambahan: `(material_id, created_at)` untuk membaca riwayat per material.

## Relasi

- `materials` 1 — N `stock_movements`: satu material punya banyak mutasi; mutasi harus menunjuk material yang ada.
- `users` 1 — N `stock_movements`: satu user mencatat banyak mutasi. `user_id` diambil dari token, bukan dari body request.

## Aturan: ditegakkan di mana

| Aturan | Ditegakkan di | Mekanisme |
|--------|---------------|-----------|
| Mutasi harus punya material dan user yang ada | Database | dua FOREIGN KEY |
| Material berriwayat tidak bisa terhapus diam-diam | Database + aplikasi | `RESTRICT` di FK; `MaterialController@destroy` memeriksa dulu dan membalas 409 agar tidak jadi 500 |
| `reference_code` tidak boleh ganda, tapi boleh kosong | Database + aplikasi | `UNIQUE` + kolom nullable (NULL tidak dianggap ganda); aturan `unique` Laravel memberi 422 yang rapi |
| `type` hanya `in`/`out` | Database + aplikasi | `enum` (MySQL ENUM; SQLite memakai CHECK yang dibuat Laravel) + `Rule::in` |
| `quantity`/`stock_after` tidak negatif | Database | `unsignedInteger` |
| `quantity` minimal 1 | Aplikasi | validasi `integer\|min:1`. Tanpa raw `CHECK` agar migrasi sama di SQLite (tes) dan MySQL 8.4 (Docker) |
| Stok tidak cukup untuk `out` | Aplikasi | dicek di dalam `DB::transaction` setelah `lockForUpdate()`; tidak bisa jadi constraint satu tabel karena membandingkan dengan `materials.stock` |
| `note` ≥ 10 karakter jika stok akhir ≤ 10 | Aplikasi | aturan kondisional lintas tabel, dicek di transaksi yang sama |
| Riwayat tidak bisa diubah/dihapus | Aplikasi | tidak ada route PUT/PATCH/DELETE; model tanpa `updated_at` |
