# Toko Langkah — Alat Rekonsiliasi Stok & Pesanan

Semua data bisnis berasal dari empat file di `data/` dan **tidak ada file Excel yang diubah**. Setiap baris yang disimpan mencatat `source_file`, `source_sheet`, dan `source_row` (baris Excel 1-based).

---

## 1. Arsitektur & Pilihan Desain

### 1.1 Skema 12 tabel

| Tabel                   | Isi                                                           | Sumber Excel                                                                   |
| ----------------------- | ------------------------------------------------------------- | ------------------------------------------------------------------------------ |
| `import_runs`           | jejak setiap eksekusi impor (waktu, jumlah baris, peringatan) | —                                                                              |
| `locations`             | master lokasi                                                 | `00-referensi.xlsx` / `Lokasi`                                                 |
| `bins`                  | master BIN per lokasi                                         | `01-gudang.xlsx` / `Saldo BIN`                                                 |
| `items`                 | master produk (SKU, jenis, ukuran)                            | `00-referensi.xlsx` / `Produk`                                                 |
| `item_locations`        | SKU pernah berada di lokasi + BIN mana                        | `01-gudang.xlsx` / `Saldo BIN`                                                 |
| `orders`                | header pesanan online                                         | `02-online.xlsx` / `Pesanan Online`                                            |
| `order_items`           | baris item pesanan                                            | `02-online.xlsx` / `Item Online`                                               |
| `order_events`          | kejadian proses pengemasan dan retur                          | `02-online.xlsx` / `Proses Online`, `Retur Online`                             |
| `pos_transactions`      | header struk kasir                                            | `03-kasir.xlsx` / `Penjualan Kasir`                                            |
| `pos_transaction_items` | baris item struk kasir                                        | `03-kasir.xlsx` / `Item Kasir`                                                 |
| `stock_movements`       | buku besar mutasi stok + saldo pembuka + snapshot BIN         | `00-referensi.xlsx` / `Stok Awal`, `01-gudang.xlsx` / `Aktivitas`, `Saldo BIN` |
| `physical_stock_counts` | hasil hitung fisik per baris                                  | `01-gudang.xlsx` / `Hitung Fisik`                                              |

Relasi utama:

```text
locations 1─N bins 1─N physical_stock_counts
locations 1─N item_locations N─1 items
items     1─N stock_movements N─1 locations / bins
orders    1─N order_items N─1 items
orders    1─N order_events
orders    1─N pos_transactions 1─N pos_transaction_items
```

`import_runs` adalah log eksekusi impor; tidak ada foreign key dari tabel bisnis ke tabel ini. Jejak asal setiap baris bisnis ada di `source_file`, `source_sheet`, dan `source_row`.

Catatan desain penting:

- `Saldo BIN` dipakai tiga kali: mengisi `bins`, `item_locations`, dan satu baris `stock_movements` bertipe `saldo_bin` dengan `affects_stock = 0`. Snapshot ekspor **bukan mutasi**, jadi tidak dijumlahkan ke stok; ia disimpan sebagai bukti pembanding.
- `Item Kasir` dan `Item Online` **tidak** dijumlahkan ulang ke stok karena efeknya sudah ada di `01-gudang.xlsx` / `Aktivitas`. Menjumlahkan keduanya akan menggandakan pengurangan.
- Sheet `Petunjuk Data` bukan data bisnis, jadi tidak diimpor.

### 1.2 Kolom waktu yang dipilih per file

| File / sheet                   | Kolom waktu                                                   | Alasan                                                                                                                               |
| ------------------------------ | ------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------ |
| `00-referensi` / `Stok Awal`   | `waktu` = `2026-11-01 00:00:00`                               | saldo pembuka; semua mutasi dihitung dari titik ini                                                                                  |
| `01-gudang` / `Aktivitas`      | **`waktu_kejadian`**                                          | waktu bisnis kejadian; `waktu_masuk_laporan` hanya jejak kapan laporan masuk dan bisa telat, jadi tidak dipakai menggeser waktu stok |
| `01-gudang` / `Saldo BIN`      | `waktu_ekspor`                                                | waktu snapshot; hanya bukti, bukan mutasi                                                                                            |
| `01-gudang` / `Hitung Fisik`   | **`waktu_baris`** (pembanding); `waktu_mulai` (mulai)         | `waktu_baris` adalah waktu baris hitung yang dibandingkan dengan ledger; `waktu_mulai` hanya disimpan sebagai `started_at`           |
| `02-online` / `Pesanan Online` | `waktu_pesan`, `waktu_catat`, `tanggal_bayar`                 | `waktu_pesan` = kejadian pesanan; `waktu_catat` = kapan status dicatat; `tanggal_bayar` hanya tanggal (tanpa jam)                    |
| `02-online` / `Proses Online`  | `waktu_catat`, `waktu_kemas`, `waktu_ubah`, `waktu_efek_stok` | waktu proses dibuat, waktu barang dikemas, waktu status diubah; `waktu_efek_stok` kosong di seluruh data                             |
| `02-online` / `Retur Online`   | `waktu_catat`, `waktu_selesai`                                | retur dicatat dan retur selesai                                                                                                      |
| `03-kasir`                     | `waktu_catat`                                                 | waktu struk dicatat                                                                                                                  |

### 1.3 Rumus cek stok

```text
tersedia(SKU, lokasi, t) =
    SUM(quantity) dari stock_movements
    WHERE item = SKU
      AND location = lokasi
      AND affects_stock = 1
      AND status = 'active'
      AND event_at <= t
```

Baris `stock_awal` ikut dijumlahkan sebagai saldo pembuka. Barang keluar bernilai negatif.

Asumsi:

1. **Aktivitas adalah satu-satunya buku besar mutasi stok.** `Item Kasir`/`Item Online` adalah detail transaksi dan tidak dijumlahkan ulang.
2. Hanya baris dengan `mengubah_stok = 1` dan `status = active` yang mengubah stok. Satu baris `reserved` (`ACT-0466`, `mengubah_stok = 0`) **tidak** mengurangi stok. Jadi angka ini adalah stok menurut catatan, bukan "stok dikurangi seluruh reservasi".
3. `Saldo BIN` adalah snapshot pada `waktu_ekspor` (`2026-11-05 04:36:09`), bukan saldo berjalan.
4. SKU+lokasi tanpa baris `Stok Awal` tidak dapat dihitung; program menyebutkan data yang kurang.
5. Tanggal di Excel dianggap WIB. Timezone aplikasi `Asia/Jakarta`.
6. Tidak ada data barang rusak, sehingga tidak ada pengurangan khusus untuk itu.

### 1.4 Dua keputusan cek pesanan

- **Picking/Packing** — `TIDAK BOLEH` bila pesanan batal/retur atau barang sudah keluar/dikemas; `BELUM BISA DIPASTIKAN` bila item/lokasi/stok awal tidak lengkap; `BOLEH` bila pesanan aktif dan stok tercatat cukup.
- **Handover** — `TIDAK BOLEH` bila pesanan batal/retur atau sudah pernah diserahkan (status `SHIPPED`, `IN_TRANSIT`, `DELIVERED`, `COMPLETED`, `TO_CONFIRM_RECEIVE`); `BELUM BISA DIPASTIKAN` bila tidak ada bukti bayar, belum dikemas, atau status di luar daftar yang dipahami; `BOLEH` hanya bila pembayaran tercatat, barang sudah dikemas, dan belum diserahkan.

---

## 2. Menyiapkan Database dari Kosong

Prasyarat: PHP 8.3+ dengan ekstensi **`zip`** (untuk PhpSpreadsheet) dan **`pdo_mysql`** aktif (cek dengan `php -m`), serta server MySQL berjalan (misalnya via Laragon).

```bash
composer install
copy .env.example .env          # Windows; Linux/macOS: cp .env.example .env
php artisan key:generate
# buat database kosong di MySQL bila belum ada:
mysql -u root -e "CREATE DATABASE IF NOT EXISTS test_sneaker CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
php artisan migrate:fresh
```

`.env.example` sudah memakai `DB_CONNECTION=mysql` dengan `DB_DATABASE=test_sneaker`, `DB_HOST=127.0.0.1`, `DB_PORT=3306`, dan `DB_USERNAME=root`. Sesuaikan `DB_USERNAME`/`DB_PASSWORD` di `.env` bila MySQL Anda memakai kredensial berbeda, lalu jalankan `php artisan migrate:fresh`.

`php artisan migrate:fresh` membuat seluruh tabel (termasuk 12 tabel Toko Langkah) dari nol tanpa error.

Langkah di atas cukup untuk menjalankan CLI. Bagian 2.1 hanya diperlukan bila ingin memakai halaman web.

### 2.1 Antarmuka Web (Opsional)

Halaman web tidak diwajibkan oleh tugas; jalur wajibnya adalah CLI. Untuk memakainya (atau setelah mengubah tampilan/CSS):

```bash
npm install
npm run build
php artisan serve
```

Buka `http://127.0.0.1:8000/toko` (root `/` otomatis diarahkan ke sini). Halaman ini publik, tidak perlu login, memakai layout **sidebar** responsif (`Ringkasan`, `Impor Excel`, `Rekap Stok Terakhir`, `Cek Stok`, `Cek Pesanan`), dan memakai service yang sama dengan perintah terminal sehingga hasilnya identik. PHP yang dipakai web server (Apache/Laragon) juga harus memuat ekstensi `zip`; setelah mengaktifkannya, restart Apache.

| Halaman                                   | Fungsi                                                                                                                                                                                                                                                                                                                                                                              |
| ----------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `/toko`                                   | 5 kartu ringkasan (termasuk **Total stok aktif**), status impor terakhir, form unggah **Impor Manual (File Excel Eksternal)**, form cek stok (dengan tombol **Gunakan waktu sekarang** & default waktu dinamis), form cek pesanan, dan tabel **Rekap Stok Terakhir** (`Stok Awal + Mutasi = Stok Terakhir`, pencarian `?q=...`, total keseluruhan, dan pagination 10 baris/halaman) |
| `/toko/stok?sku=...&lokasi=...&waktu=...` | angka unit, asumsi dinamis, rincian ledger dengan kolom **Saldo** berjalan & total akhir, serta perbandingan hitung fisik                                                                                                                                                                                                                                                           |
| `/toko/pesanan?nomor=...`                 | identitas, item, kejadian kronologis, dua keputusan, batal/retur, catatan data                                                                                                                                                                                                                                                                                                      |

Form impor manual menerima unggahan file Excel eksternal langsung dari perangkat Anda (bisa keempat file sekaligus atau file tertentu saja jika master data sudah ada): baris baru ditambahkan, baris dengan `natural_key` sama yang field-nya berubah diperbarui otomatis, dan baris yang sama persis dilewati. Ringkasan baris baru/diperbarui/sama dilewati dan peringatan ditampilkan di halaman. Untuk pengembangan, `npm run dev` bisa dipakai sebagai pengganti `npm run build`.

---

## 3. Impor Data Excel

```bash
php artisan toko:import
# atau dari folder eksternal lain:
php artisan toko:import --dir="D:\arsip-excel\toko"
# atau pilih file eksternal satuan/parsial:
php artisan toko:import --referensi="D:\file\ref.xlsx" --gudang="D:\file\gudang-baru.xlsx"
# opsional: kosongkan data bisnis lama sebelum impor:
php artisan toko:import --fresh
```

Empat file sumber data: `00-referensi.xlsx`, `01-gudang.xlsx`, `02-online.xlsx`, `03-kasir.xlsx` (atau file eksternal dengan struktur sheet yang sama). Untuk impor manual lewat web, buka `/toko` dan unggah file eksternal langsung melalui form **Impor Manual (File Excel Eksternal)** tanpa harus menaruh file ke folder `data/`.

Contoh keluaran (ringkas):

```text
Import Toko Langkah selesai.
Folder: C:\laragon\www\test_sneaker\data

+-------------------+-----------------+-------+
| File              | Sheet           | Baris |
+-------------------+-----------------+-------+
| 00-referensi.xlsx | Produk          | 46    |
| 00-referensi.xlsx | Lokasi          | 2     |
| 00-referensi.xlsx | Stok Awal       | 56    |
| 01-gudang.xlsx    | Saldo BIN       | 880   |
| 01-gudang.xlsx    | Aktivitas       | 560   |
| 01-gudang.xlsx    | Hitung Fisik    | 10    |
| 02-online.xlsx    | Pesanan Online  | 57    |
| 02-online.xlsx    | Item Online     | 58    |
| 02-online.xlsx    | Proses Online   | 57    |
| 02-online.xlsx    | Retur Online    | 1     |
| 03-kasir.xlsx     | Penjualan Kasir | 86    |
| 03-kasir.xlsx     | Item Kasir      | 120   |
+-------------------+-----------------+-------+

Baris baru disimpan : 3190
Baris diperbarui    : 0
Baris sama dilewati : 0

Peringatan:
 - 03-kasir.xlsx / Item Kasir baris 45: BIN tidak ditemukan pada lokasi struk (BIN-0014)
```

Jumlah baris per tabel setelah impor: `locations` 2, `bins` 377, `items` 46, `item_locations` 880, `orders` 57, `order_items` 58, `order_events` 58, `pos_transactions` 86, `pos_transaction_items` 120, `stock_movements` 1.496, `physical_stock_counts` 10 (total 3.190 baris bisnis).

### 3.1 Idempotensi

Jalankan perintah yang sama dua kali:

```bash
php artisan toko:import
php artisan toko:import
```

Impor kedua (dengan isi file sama) menghasilkan `Baris baru disimpan : 0`, `Baris diperbarui : 0`, dan `Baris sama dilewati : 3190`. Jumlah baris seluruh tabel transaksi tidak berubah. Jika ada baris yang `natural_key`-nya sama tetapi nilai kolomnya berubah pada file Excel baru, baris tersebut diperbarui otomatis (tetap tanpa menggandakan baris).

Mekanismenya:

- Setiap baris punya `natural_key` unik yang berasal dari kunci bisnis sumber, misalnya `aktivitas:ACT-0019`, `pesanan:ORD-0057`, `order-item:OL-0058`, `proses:FUL-0057`, `retur:RET-0001`, `struk:POS-0060`, `struk-item:SL-0086`, `hitung:CL-0003`, `stok-awal:SKU-0045:CABANG-PUSAT`, `saldo-bin:BAL-0032`, `produk:SKU-0045`.
- Setiap baris juga punya `row_fingerprint` = SHA-256 dari `source_file | source_sheet | natural_key | source_row` sebagai jejak audit.
- Penyimpanan dilakukan di dalam satu `DB::transaction()`: `natural_key` baru akan di-insert, `natural_key` yang sudah ada dengan nilai kolom berubah akan di-update (sehingga dashboard, cek stok, dan cek pesanan langsung mengikuti data terbaru), sedangkan baris dengan isi yang sama persis dilewati.
- `import_runs` bertambah satu baris setiap eksekusi sebagai log audit. Yang dimaksud “jumlah transaksi tetap” adalah tabel bisnis di atas, bukan log impor.

---

## 4. Cek Stok

```bash
php artisan toko:cek-stok {SKU} {LOKASI} "YYYY-MM-DD HH:MM:SS"
```

Contoh pertanyaan pelanggan "sepatu ukuran 42 di cabang masih ada?" — `SKU-0045` adalah satu-satunya produk berukuran 42 (`00-referensi.xlsx` / `Produk` / baris 46):

```bash
php artisan toko:cek-stok "SKU-0045" "CABANG-PUSAT" "2026-11-01 12:00:00"
```

Keluaran (ringkas):

```text
Cek Stok Toko Langkah
SKU : SKU-0045 (Sepatu, ukuran 42)
Lokasi : CABANG-PUSAT (Cabang Pusat)
Waktu cek : 2026-11-01 12:00:00 WIB

HASIL: 34 unit dapat dijual menurut catatan sampai 2026-11-01 12:00:00 WIB.

Rincian ledger (2 baris, kronologis):
+---------------------+-------------+-------+---------------------------------+--------+-------------------+-----------+-------+
| Waktu (WIB)         | Tipe        | Delta | Ref                             | Status | File              | Sheet     | Baris |
+---------------------+-------------+-------+---------------------------------+--------+-------------------+-----------+-------+
| 2026-11-01 00:00:00 | stock_awal  | +35   | stok-awal:SKU-0045:CABANG-PUSAT | active | 00-referensi.xlsx | Stok Awal | 55    |
| 2026-11-01 11:05:19 | sales_final | -1    | ACT-0019                        | active | 01-gudang.xlsx    | Aktivitas | 22    |
+---------------------+-------------+-------+---------------------------------+--------+-------------------+-----------+-------+
```

Pemeriksaan yang sama memakai waktu setelah seluruh data (`"2026-11-06 00:00:00"`) menghasilkan **32 unit**, sesuai penjumlahan kolom `jumlah_saat_ekspor` Saldo BIN untuk SKU-0045 di CABANG-PUSAT.

Validasi desain: untuk seluruh 56 kombinasi SKU+lokasi, `Stok Awal + SUM(Aktivitas yang mengubah stok)` sama persis dengan `SUM(Saldo BIN)`. Ini menguatkan bahwa Aktivitas adalah buku besar yang tepat.

### 4.1 Jika angka tidak dapat dihitung

```bash
php artisan toko:cek-stok "SKU-0001" "GUDANG-ONLINE" "2026-11-03 12:00:00"
```

```text
ANGKA TIDAK DAPAT DIHITUNG.
Alasan: stok awal untuk SKU ini di lokasi ini tidak tercatat pada waktu yang diminta.
Data yang kurang: baris 00-referensi.xlsx / sheet "Stok Awal" dengan kombinasi SKU+lokasi tersebut, atau stok awal yang lebih awal dari waktu cek.
Stok awal paling awal yang ada untuk kombinasi ini: tidak ada sama sekali
```

Format waktu yang salah (tanpa detik) ditolak dengan pesan yang menyebut format wajib.

### 4.2 Perbandingan hitung fisik

Program menampilkan **semua** baris `Hitung Fisik` untuk SKU+lokasi itu, lalu memeriksa tiga syarat sebelum mengurangi:

1. **Barang** sama (sudah pasti karena difilter per SKU).
2. **Cakupan** harus sama. Hitung fisik di data ini hanya untuk `BIN-0043`, sedangkan angka program mencakup seluruh lokasi, dan tidak ada rincian mutasi per BIN → tidak boleh dikurangkan.
3. **Waktu** harus sebanding. Hitung fisik tanggal `2026-06-15`, sedangkan stok awal baru tercatat `2026-11-01` → program tidak punya data sebelum itu.

Contoh:

```bash
php artisan toko:cek-stok "SKU-0017" "CABANG-PUSAT" "2026-11-03 12:00:00"
```

```text
 - CL-0003: TIDAK DAPAT DIBANDINGKAN
   alasan: cakupan berbeda: hitung fisik hanya untuk satu BIN (BIN-0043), sedangkan angka program mencakup seluruh lokasi (tidak ada rincian mutasi per BIN)
   alasan: waktu hitung fisik (2026-06-15 02:11:50) lebih awal dari stok awal tercatat (2026-11-01 00:00:00); program tidak punya data sebelum itu
```

Bila ketiga syarat terpenuhi (SKU sama, hitung fisik untuk seluruh lokasi, waktu hitung tidak melewati waktu cek, dan tidak lebih awal dari stok awal), program menampilkan `DAPAT DIBANDINGKAN` beserta `jumlah_dihitung − jumlah program`. Jika ada mutasi antara waktu hitung dan waktu cek, program memberi catatan tambahan.

---

## 5. Cek Pesanan

```bash
php artisan toko:cek-pesanan {NOMOR_PESANAN}
```

Keluaran memuat: identitas pesanan, item + asal baris, seluruh kejadian kronologis (waktu, file, sheet, baris), dua keputusan terpisah, dan bagian pembatalan/retur bila ada.

### 5.1 Contoh: pelanggan mengaku sudah bayar dan mau ambil (ORD-0057)

```bash
php artisan toko:cek-pesanan "ORD-0057"
```

```text
Nomor pesanan : ORD-0057
Lokasi : GUDANG-ONLINE (Gudang Online)
Status pesanan: AWAITING_COLLECTION
Status internal: DONE ONLINE
Tanggal bayar : TIDAK ADA di file (kolom tanggal_bayar kosong)

Item: OL-0058 | SKU-0045 | Sepatu | 42 | 1 | 02-online.xlsx / Item Online / 59

Kejadian:
| 2026-11-04 14:56:12 | Pesanan dibuat          | ... tanggal_bayar=kosong | 02-online.xlsx | Pesanan Online | 58 |
| 2026-11-04 16:04:52 | Proses online FUL-0057  | status=DONE ONLINE       | 02-online.xlsx | Proses Online  | 58 |
| 2026-11-04 16:28:07 | Barang dikemas          | waktu_kemas FUL-0057     | 02-online.xlsx | Proses Online  | 58 |
| 2026-11-04 16:28:07 | Mutasi stok sales_final | -1 (ACT-0477)            | 01-gudang.xlsx | Aktivitas      | 502|

KEPUTUSAN 1 - Pengambilan & Pengemasan Barang (Picking/Packing)
 TIDAK BOLEH
 - Barang sudah tercatat dikemas...

KEPUTUSAN 2 - Penyerahan Barang ke Pelanggan atau Kurir (Handover)
 BELUM BISA DIPASTIKAN
 - Tidak ada bukti pembayaran: kolom tanggal_bayar kosong...
 - Klaim pelanggan "sudah membayar" bukan bukti transaksi...
 - Status di luar daftar yang dipahami program: status_internal=DONE ONLINE...
```

### 5.2 Contoh: pesanan batal tetapi tercatat dikemas (ORD-0006)

```bash
php artisan toko:cek-pesanan "ORD-0006"
```

```text
KEPUTUSAN 1 ... TIDAK BOLEH
KEPUTUSAN 2 ... TIDAK BOLEH

Pembatalan / Retur:
 Status proses barang yang didukung data:
 - FUL-0005 / item OL-0006: status=INSTOCK, waktu_catat=2026-11-01 11:04:36, waktu_kemas=2026-11-01 11:08:56
 - Tidak ada mutasi stok (01-gudang / Aktivitas) yang tertaut ke pesanan ini: tidak ada bukti stok keluar.
 - Tidak ada baris bukti fisik barang kembali ke gudang pada keempat file.
 Status pembayaran / refund yang didukung data:
 - Tidak ada bukti pembayaran diterima: tanggal_bayar kosong.
 - RET-0001: jenis=REFUND, status=completed, hasil_proses=CANCEL, selesai=2026-11-01 17:14:21
```

### 5.3 Pesanan yang sudah diserahkan

`ORD-0005` (status `DELIVERED`) → Handover `TIDAK BOLEH` dengan alasan mencegah penyerahan ganda. Program juga menandai bila ada proses berstatus selesai tetapi tidak punya mutasi stok tertaut.

---

## 6. Dua Kasus Anomali yang Bisa Membuat Staf Salah Bertindak

### Kasus 1 — Hitung fisik lama dan hanya satu BIN dibandingkan dengan stok lokasi

- **SKU terkait:** `SKU-0017` (ukuran 37), lokasi `CABANG-PUSAT`.
- **Bukti:**
    - `01-gudang.xlsx` / sheet `Hitung Fisik` / **baris 4** → `CL-0003 | CNT-0001 | SKU-0017 | CABANG-PUSAT | BIN-0043 | closed | 2026-06-15 02:11:50 | 2026-06-15 02:11:50 | sistem 9 | dihitung 0 | selisih -9`.
    - Satu kelompok dengan baris 2–11 (semua `CNT-0001`, `BIN-0043`, tanggal `2026-06-15`).
    - `00-referensi.xlsx` / `Stok Awal` / **baris 18** → saldo awal `SKU-0017` di `CABANG-PUSAT` = **0** pada `2026-11-01 00:00:00`.
    - `01-gudang.xlsx` / `Saldo BIN` → snapshot `2026-11-05 04:36:09`.
- **Apa yang terlihat:** hitung fisik menunjukkan sistem 9 tetapi fisik 0 (selisih −9, "barang hilang"). Staf bisa langsung menyimpulkan ada kehilangan atau memberi tahu pelanggan bahwa stok habis.
- **Akibat jika langsung bertindak:** staf mencatat selisih/kerugian yang tidak nyata, atau menolak penjualan; padahal data itu berasal dari Juni 2026 — 4,5 bulan sebelum periode data dimulai dan sebelum stok awal disusun.
- **Pemeriksaan lebih dulu:** pastikan tanggal kegiatan hitung (`2026-06-15`) dan cakupannya (hanya `BIN-0043`, bukan seluruh cabang); cocokkan dengan `Saldo BIN` per BIN pada waktu ekspor; lakukan hitung ulang untuk seluruh lokasi pada waktu sekarang. Program menolak mengurangkan angka ini dan menuliskan kedua alasannya.

### Kasus 2 — Pesanan "selesai" dan sudah dikemas, tetapi tidak ada bukti pembayaran (ORD-0057)

- **Transaksi terkait:** `ORD-0057` (`SKU-0045`, ukuran 42, `GUDANG-ONLINE`).
- **Bukti:**
    - `02-online.xlsx` / `Pesanan Online` / **baris 58** → `ORD-0057 | GUDANG-ONLINE | AWAITING_COLLECTION | DONE ONLINE | waktu_pesan 2026-11-04 14:56:12 | tanggal_bayar KOSONG | waktu_catat 2026-11-04 15:00:24`.
    - `02-online.xlsx` / `Item Online` / **baris 59** → `OL-0058 | ORD-0057 | SKU-0045 | 1 | 0`.
    - `02-online.xlsx` / `Proses Online` / **baris 58** → `FUL-0057 | OL-0058 | SKU-0045 | 1 | DONE ONLINE | waktu_catat 2026-11-04 16:04:52 | waktu_kemas 2026-11-04 16:28:07`.
    - `01-gudang.xlsx` / `Aktivitas` / **baris 502** → `ACT-0477 | 2026-11-04 16:28:07 | sales_final | -1 | active | id_asal FUL-0057`.
- **Apa yang terlihat:** status mengandung kata `DONE`, barang sudah dikemas, dan stok sudah dikurangi. Pelanggan mengaku sudah membayar dan ingin mengambil barang. Semua terlihat "siap serah".
- **Akibat jika langsung bertindak:** barang diserahkan tanpa bukti pembayaran yang tercatat → potensi kerugian; status `DONE ONLINE` juga bukan status yang dikenal program sehingga artinya belum pasti.
- **Pemeriksaan lebih dulu:** cek mutasi/riwayat pembayaran (tanggal, nominal, rekening) di sistem online; konfirmasi arti `DONE ONLINE`; pastikan barang belum pernah diserahkan. Program menjawab Handover `BELUM BISA DIPASTIKAN` dengan alasan di atas.

### 6.1 Anomali tambahan yang ditemukan (bukan dua kasus utama)

| Temuan                                          | Bukti                                                                                                                                                                                                                            | Implikasi                                                                                                                        |
| ----------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------- |
| Pesanan batal tetapi barang tercatat dikemas    | `02-online.xlsx` / `Pesanan Online` / baris 7 (`ORD-0006`, `CANCELLED`, dicatat 11:03:21) dan `Proses Online` / baris 6 (`FUL-0005`, `waktu_kemas 11:08:56`); `Retur Online` / baris 2 (`RET-0001`, REFUND, `completed`, CANCEL) | staf bisa mengemas/menyerahkan pesanan yang sudah batal                                                                          |
| Kasir mencatat pembatalan dengan jumlah negatif | `03-kasir.xlsx` / `Penjualan Kasir` / baris 15 (`POS-0060`, `CANCEL`) dan `Item Kasir` / baris 19 (`SL-0086`, `SKU-0019`, jumlah **-1**, BIN kosong)                                                                             | penjumlahan naif kolom jumlah kasir bisa mengurangi stok dua kali                                                                |
| Proses selesai tanpa mutasi stok                | `02-online.xlsx` / `Proses Online` baris 7 (`FUL-0006`) dan 8 lainnya: `FUL-0001, 0002, 0006, 0017, 0018, 0019, 0038, 0044` berstatus `DONE` tetapi tidak punya baris Aktivitas                                                  | stok bisa tampak lebih banyak daripada fisik                                                                                     |
| BIN di struk bukan milik lokasi struk           | `03-kasir.xlsx` / `Item Kasir` / baris 45 (`SL-0043`, `BIN-0014`) dengan `Penjualan Kasir` / baris 36 (`POS-0034`, `GUDANG-ONLINE`), sedangkan `BIN-0014` hanya ada di `CABANG-PUSAT` (`Saldo BIN` / baris 100, `BAL-0815`)      | asal BIN tidak dapat dipercaya; jangan pakai BIN kasir untuk perbandingan per BIN                                                |
| Snapshot BIN negatif                            | `01-gudang.xlsx` / `Saldo BIN` / baris 17 (`BAL-0032`, `SKU-0016`, `CABANG-PUSAT`, `BIN-0001`, **-1**)                                                                                                                           | snapshot menunjukkan anomali yang perlu dihitung ulang                                                                           |
| Reservasi tidak mengurangi stok                 | `01-gudang.xlsx` / `Aktivitas` / baris 481 (`ACT-0466`, `reserved`, jumlah 1, **`mengubah_stok = 0`**)                                                                                                                           | stok tersedia menurut catatan tidak memperhitungkan reservasi; jangan pakai sebagai "available to promise" tanpa aturan tambahan |

---

## 7. Besok Pagi: Memasukkan File Excel Baru

Program tidak perlu diubah untuk file baru yang **struktur sheet dan kolomnya sama**. Langkah operasional:

1. **Simpan salinan file asli** (jangan menimpa arsip lama).
    - File baru tidak harus ditaruh di `data/` dan namanya boleh berbeda (mis. `gudang-2026-11-06.xlsx`):
        - Lewat web `/toko`: langsung unggah file eksternal pada input yang sesuai (**Referensi**, **Gudang**, **Pesanan Online**, atau **Kasir**) — bisa unggah file baru yang dikirim hari itu saja karena master ID di database dimuat otomatis.
        - Lewat CLI: jalankan `php artisan toko:import --gudang="D:\path\gudang-2026-11-06.xlsx"` (atau `--dir="D:\path\folder"` bila memakai keempat nama file standar).
2. Jika menaruh di folder standar, jalankan `php artisan toko:import --dir=data` (tambahkan `--fresh` hanya bila ingin mengosongkan data bisnis lama terlebih dahulu).
3. Baca ringkasan: jumlah baris baru, baris diperbarui, baris sama dilewati, dan peringatan (mis. BIN tidak dikenal). Periksa `import_runs` untuk jejak setiap eksekusi:

    ```bash
    php artisan tinker --execute="dump(DB::table('import_runs')->latest('id')->first());"
    ```

4. Jalankan ulang cek stok/pesanan yang relevan. Perhitungan selalu dibangun dari ledger, jadi hasil otomatis memakai data terbaru.

**Mengenali transaksi yang sudah pernah diimpor.** Setiap baris bisnis punya `natural_key` unik (mis. `aktivitas:ACT-0019`, `pesanan:ORD-0057`, `struk:POS-0060`) dan `row_fingerprint` SHA-256. Penyimpanan memakai pencocokan `natural_key` + perbandingan kolom:

- File yang sama dikirim ulang tanpa perubahan isi → 0 baris baru, 0 diperbarui (idempoten).
- File yang sama dengan nama file berbeda dan isi sama → tetap 0 baris baru karena `natural_key` dan isi kolom sama.
- File baru dengan `natural_key` sama namun isi kolom berubah (mis. status pesanan, `tanggal_bayar`, atau jumlah stok berubah) → baris yang bersangkutan diperbarui otomatis mengikuti file terbaru.
- Satu transaksi yang muncul di dua file (mis. `FUL-0057` di Proses Online dan Aktivitas) tetap tersimpan sebagai dua fakta berbeda dengan kunci berbeda; efek stok hanya dihitung dari Aktivitas.

**Transaksi lama yang baru dikirim (late-arriving).** Baris dengan `natural_key` baru akan masuk sebagai baris baru; baris dengan `natural_key` lama yang nilainya berubah akan diperbarui. Karena cek stok menghitung ulang dari ledger pada waktu yang diminta, hasil cek historis dan ringkasan dashboard otomatis berubah mengikuti data terbaru. Dampaknya:

- Cek stok setelah tanggal kejadian akan memasukkan transaksi telat tersebut.
- Selisih hitung fisik bisa berubah; jalankan ulang `toko:cek-stok` untuk tanggal hitung fisik dan catat mutasi telat sebagai penjelas selisih.
- `waktu_masuk_laporan` tetap disimpan sebagai jejak kapan data diterima, tanpa menggeser `waktu_kejadian`.

---

## 8. Asumsi & Hal yang Belum Bisa Dipastikan

1. **Tidak ada buku pembayaran.** `tanggal_bayar` hanya berisi tanggal (tanpa jam) dan kosong pada 44 dari 57 pesanan. Klaim pelanggan tidak bisa diverifikasi dari file.
2. **Tidak ada nominal/bukti refund.** `Retur Online` hanya mencatat `jenis`, `status`, `hasil_proses`, dan waktu.
3. **Tidak ada bukti serah terima/kurir.** Status pesanan adalah satu-satunya penanda barang keluar.
4. **Status tidak terdokumentasi.** `DONE ONLINE` (status internal dan status proses) tidak ada padanannya di daftar status lain; program menandainya sebagai tidak dikenal.
5. **Kasir tidak menyebut nomor pesanan.** `POS-0060` tidak bisa dipastikan terkait `ORD-0006` hanya dari data, meskipun waktunya berdekatan.
6. **`waktu_efek_stok` kosong di seluruh 57 baris Proses Online**, sehingga waktu efek stok harus disimpulkan dari Aktivitas.
7. **Delapan proses `DONE` tanpa mutasi stok** (FUL-0001, 0002, 0006, 0017, 0018, 0019, 0038, 0044) membuat stok menurut catatan berpotensi lebih tinggi dari fisik.
8. **Saldo BIN adalah satu snapshot** pada `2026-11-05 04:36:09`, bukan saldo berjalan; ia tidak bisa dipakai untuk cek stok pada waktu lain.
9. **Hitung Fisik di luar periode data** (`2026-06-15`) dan hanya mencakup `BIN-0043`; tidak ada hasil hitung fisik yang bisa dibandingkan langsung dengan angka seluruh lokasi.
10. **Reservasi tidak mengurangi stok** karena sumber menandai `mengubah_stok = 0`.
11. **Ukuran produk** mayoritas `-` (40 dari 46 SKU); hanya `SKU-0045` berukuran `42`.
12. **Impor mengasumsikan struktur kolom tetap.** Perubahan nama/urutan kolom pada file baru akan menghasilkan peringatan atau baris terlewat, bukan pemetaan otomatis.

---

## 9. Pemeriksaan Kode

Pemeriksaan gaya kode dan analisis tipe statis dapat dijalankan dengan:

```bash
vendor/bin/pint --test
vendor/bin/phpstan analyse
```
