# Rancangan Fitur Backup & Restore Terintegrasi Google Drive

> [!NOTE]
> Dokumen ini adalah cetak biru fitur sebelum implementasi kode (*pre-implementation blueprint*). Seluruh jalur penyimpanan fisik, konvensi Portal, dan stack Laravel 13 pada dokumen ini disesuaikan langsung dengan kondisi codebase saat ini.

---

## 1. Tujuan & Prinsip Desain

Membangun sistem **Backup Otomatis & Manual** serta **Restore Langsung dari Google Drive** khusus untuk `superadmin` melalui menu Portal, dengan 5 prinsip utama:

1. **Lengkap (Database + File Fisik)**: Tidak hanya mencadangkan tabel MySQL, tetapi juga seluruh foto dan dokumen operasional di disk `local` dan `public`.
2. **Hemat Kuota & Cepat (Terpisah + Inkremental)**: Backup database berjalan harian dalam bentuk terkompresi (`.sql.gz`), sedangkan file foto/dokumen disinkronkan secara **inkremental** (hanya file baru atau yang berubah) agar tidak mengunggah ulang file lama setiap hari.
3. **Aman dari Timeout Hosting cPanel**: Backup terjadwal berjalan via Cron CLI, sementara eksekusi dari UI berjalan asinkron berbasis batch/background dengan pemantauan progress realtime.
4. **Restore Tanpa Rasa Takut (*Zero-Regret Restore*)**: Sebelum menimpa database, sistem **wajib** membuat snapshot kondisi terakhir (*pre-restore backup*) dan mengaktifkan mode maintenance otomatis dengan bypass token khusus Superadmin.
5. **Privasi Google Drive Terjaga (`drive.file` Scope)**: Aplikasi hanya meminta izin membaca/menulis folder & file yang dibuat oleh aplikasi ini sendiri—bukan seluruh isi Google Drive akun yayasan.

---

## 2. Cakupan Data yang Dicadangkan

Berdasarkan audit jalur penyimpanan di controller dan `config/filesystems.php`:

### A. Database Aplikasi
- Seluruh tabel utama pada koneksi database aktif (MySQL di produksi, SQLite pada environment dev/test).
- **Pengecualian aman**: tabel transient seperti `sessions`, `cache`, `cache_locks`, `jobs`, dan `failed_jobs` tetap ikut struktur tabelnya (*schema only*), namun datanya boleh dikosongkan/dilewati agar ukuran dump ringan dan tidak menimbulkan konflik sesi login setelah restore.

### B. File Fisik (`storage/app`)
| Disk Laravel | Path Fisik | Subfolder / Isi | Sumber Controller |
|---|---|---|---|
| `local` | `storage/app/private` | `student-photos/` (foto siswa) | `StudentController` |
| `local` | `storage/app/private` | `employee-photos/` (foto pegawai) | `EmployeeController` |
| `local` | `storage/app/private` | `employee_documents/` (SK, ijazah, identitas) | `EmployeeDocumentController` |
| `local` | `storage/app/private` | `employee_permits/` (lampiran perizinan) | `EmployeePermitController`, `EmployeeController` |
| `public` | `storage/app/public` | `logos/` (logo sekolah & Tut Wuri Handayani) | `AdministrationController` |

> [!IMPORTANT]
> **Cadangan Kunci Aplikasi (`APP_KEY`)**: File `.env` produksi tidak ikut diunggah mentah ke Google Drive demi keamanan kredensial. Saat aktivasi awal di Portal, sistem menampilkan pengingat agar `APP_KEY` disimpan terpisah di pengelola sandi / brankas admin yayasan agar backup terenkripsi tetap bisa dipulihkan meski pindah server total.

---

## 3. Arsitektur Koneksi Google Drive

### A. Metode Autentikasi: OAuth 2.0 (Bukan Service Account)
- **Mengapa OAuth 2.0**: Jika yayasan memakai akun Gmail biasa (`@gmail.com`) atau Google One, *Service Account* tidak memiliki kuota penyimpanan pribadi dan gagal mengunggah file ke folder My Drive. OAuth 2.0 menggunakan kuota Drive milik akun yayasan sendiri dan juga tetap kompatibel dengan Google Workspace.
- **Alur Koneksi Sekali Klik di Portal**:
  1. Superadmin mengisikan `Google Client ID` & `Client Secret` di Portal (atau via `.env`), lalu klik **"Hubungkan Akun Google Drive"**.
  2. Redirect ke layar izin Google dengan scope **`https://www.googleapis.com/auth/drive.file`**.
  3. Callback menyimpan `refresh_token`, `access_token`, `connected_email`, dan membuat root folder `Backup-YLUA/` secara otomatis.
  4. Seluruh kredensial token disimpan **terenkripsi** (`Crypt::encryptString`) di database.
- **Implementasi Ringan**: Menggunakan `Illuminate\Support\Facades\Http` (Guzzle) langsung ke Google Drive REST API v3 (upload *resumable* untuk file besar, metadata lookup, dan streaming download) tanpa ketergantungan library Google SDK raksasa yang memberatkan vendor hosting.

> [!WARNING]
> **Syarat Penting Google Cloud Console**: Status *Publishing* pada OAuth Consent Screen wajib dipindah dari **Testing** ke **In Production** (bisa tetap mode *Internal* jika Google Workspace, atau *External — Production* untuk `@gmail.com` dengan hanya login akun admin sendiri). Jika dibiarkan *Testing*, Google akan mencabut `refresh_token` otomatis setiap **7 hari**.

### B. Struktur Folder di Google Drive
```text
Backup-YLUA/
├── database/
│   ├── db_2026-12-07_02-15-00_auto.sql.gz
│   ├── db_2026-12-07_10-30-12_manual.sql.gz
│   └── db_2026-12-08_09-00-05_pre-restore.sql.gz
├── files/
│   ├── private/
│   │   ├── student-photos/
│   │   ├── employee-photos/
│   │   ├── employee_documents/
│   │   └── employee_permits/
│   └── public/
│       └── logos/
└── manifests/
    └── manifest_2026-12-07.json
```

Setiap file database di Google Drive diberi properti metadata (`appProperties`):
- `backup_type`: `auto` | `manual` | `pre-restore`
- `sha256`: checksum file untuk verifikasi sebelum restore
- `db_driver`: `mysql` | `sqlite`
- `app_commit` / `schema_migration`: versi migrasi terakhir saat backup dibuat
- `summary`: ringkasan jumlah baris inti (`students`, `employees`, `users`)

---

## 4. Alur Kerja Backup & Kebijakan Retensi

```mermaid
flowchart LR
    A["Scheduler / Tombol Manual"] --> B{"Jenis Backup"}
    B -->|Database| C["Export SQL (mysqldump / PDO Fallback)"]
    C --> D["Kompresi .sql.gz (+ Enkripsi Opsional)"]
    D --> E["Upload Resumable ke Drive/database/"]
    E --> F["Jalankan Rotasi Retensi (Harian/Mingguan/Bulanan)"]

    B -->|File Fisik| G["Scan storage/app/private & public"]
    G --> H["Bandingkan Manifest & MD5/Ukuran di Drive"]
    H --> I["Upload Hanya File Baru / Berubah ke Drive/files/"]
    I --> J["Update Manifest JSON di Drive/manifests/"]
```

### A. Jadwal Otomatis (Melanjutkan `routes/console.php`)
- `02:15 WIB` Harian — `backup:database --source=auto`: backup & kompresi database, upload ke Drive, simpan salinan terbaru lokal (maksimal N hari), jalankan rotasi retensi.
- `02:45 WIB` Harian/Mingguan (dapat diatur) — `backup:files`: sinkronisasi inkremental foto & dokumen ke folder `files/`.
- **Notifikasi Kegagalan**: Jika terjadi gagal koneksi Drive, token dicabut, atau disk penuh, catat banner peringatan mencolok di Dashboard/Portal Superadmin dan kirim notifikasi email ke admin terdaftar.

### B. Kebijakan Retensi (Rotasi Otomatis Database)
Agar kuota Drive tidak menumpuk tanpa batas, pembersihan berjalan otomatis setiap selesai backup baru dengan aturan berjenjang (dapat diubah di Pengaturan):
- **Harian**: simpan **14 snapshot harian** terakhir.
- **Mingguan**: simpan **4 snapshot hari Ahad** terakhir.
- **Bulanan**: simpan **6–12 snapshot tanggal 1** terakhir.
- **Pre-Restore Snapshot**: disimpan minimal **7 hari** sebelum ikut aturan rotasi.

### C. Ketahanan Engine Database (`mysqldump` + Fallback PHP)
1. **Mode Utama (CLI)**: Memakai `mysqldump --single-transaction --quick --routines --triggers` & `mysql` CLI jika tersedia di server cPanel (paling cepat dan hemat memori).
2. **Mode Fallback (Pure PHP / PDO)**: Jika fungsi `proc_open`/`exec` dibatasi hosting atau environment memakai SQLite, sistem otomatis mengekspor tabel per batch 500 baris ke stream gzip tanpa perlu menampung seluruh tabel di RAM.

---

## 5. Alur Kerja Restore ("Tinggal Panggil dari Drive")

```mermaid
sequenceDiagram
    actor Admin as Superadmin (Portal)
    participant App as Laravel App
    participant Drive as Google Drive API
    participant DB as MySQL Database

    Admin->>App: Pilih snapshot Drive + Password + Ketik "RESTORE DATABASE"
    App->>DB: Buat Pre-Restore Snapshot (kondisi saat ini)
    App->>Drive: Upload Pre-Restore Snapshot ke Drive/database/
    App->>App: Aktifkan Maintenance Mode (dengan Bypass Secret Superadmin)
    App->>Drive: Unduh file .sql.gz terpilih + cek SHA-256
    App->>DB: Restore SQL streaming (FOREIGN_KEY_CHECKS=0 -> import -> 1)
    App->>App: optimize:clear + verifikasi tabel inti + catat log
    App->>App: Matikan Maintenance Mode (App Online)
    App-->>Admin: Tampilkan ringkasan sukses & link rollback jika perlu
```

### Detail Pengamanan Restore
1. **Otorisasi Ketat**: Hanya user dengan role `superadmin`, wajib verifikasi ulang password akun dan mengetik frasa konfirmasi `RESTORE DATABASE`.
2. **Pre-Restore Safety Net**: Database kondisi *sekarang* dibackup terlebih dahulu sebelum ditimpa. Jika setelah restore ternyata salah pilih tanggal, Superadmin tinggal me-restore snapshot `pre-restore` tersebut.
3. **Maintenance Mode + Bypass Cookie**: Saat restore database berjalan, seluruh guru/siswa melihat halaman *"Sistem sedang dalam pemeliharaan/pemulihan data"*, sementara browser Superadmin tetap diberi akses via secret token untuk memantau progress bar hingga selesai.
4. **Opsi Sinkronisasi File Fisik**:
   - Centang *"Sekalian pulihkan file foto/dokumen yang hilang dari Drive"* saat restore (misal pasca insiden terhapusnya folder `storage/`).
   - **Mode Missing Only (Default)**: hanya mengunduh file yang tidak ada di server lokal sehingga aman terhadap file baru.
   - **Mode Full Sync**: mencocokkan persis ukuran & MD5 antara Drive dan server.

---

## 6. Rancangan Struktur Database & Komponen Kode

### A. Tabel Baru (2 Tabel)
1. **`backup_settings`** (single-row / key-value terstruktur):
   - `provider` (`google_drive`)
   - `google_client_id`, `google_client_secret` (encrypted), `google_refresh_token` (encrypted), `google_access_token` (encrypted), `google_token_expires_at`
   - `connected_email`, `drive_root_folder_id`, `drive_db_folder_id`, `drive_files_folder_id`, `drive_manifest_folder_id`
   - `auto_db_enabled` (bool), `auto_db_time` (`02:15`), `auto_files_enabled` (bool), `auto_files_frequency` (`daily` | `weekly`)
   - `retention_daily` (int, default `14`), `retention_weekly` (int, default `4`), `retention_monthly` (int, default `6`)
   - `encrypt_backup` (bool), `alert_email` (string nullable)
2. **`backup_logs`**:
   - `id`, `job_type` (`db_backup` | `file_sync` | `db_restore` | `file_restore`)
   - `trigger_source` (`scheduled` | `manual` | `pre_restore` | `upload`)
   - `status` (`pending` | `running` | `success` | `failed`)
   - `progress_percent` (0–100), `current_step` (string ringkas untuk UI)
   - `file_name`, `drive_file_id`, `file_size_bytes`, `checksum_sha256`
   - `summary` (json: jumlah tabel/file diproses, dilewati, gagal)
   - `error_message` (text nullable), `created_by` (nullable FK `users.id`)
   - `started_at`, `finished_at`, `timestamps`

### B. Struktur File Backend & Frontend (Saat Implementasi)
- **Services (`app/Services/Backup/`)**:
  - `GoogleDriveClient.php`: OAuth2 token refresh, folder lookup/create, resumable upload, list snapshot + `appProperties`, stream download, delete.
  - `DatabaseBackupService.php`: Deteksi `mysqldump` vs fallback PDO, kompresi `.sql.gz`, enkripsi opsional, verifikasi checksum, rotasi retensi.
  - `FileSyncBackupService.php`: Scan `storage/app/private` & `public`, diff MD5/size terhadap Drive, upload batch inkremental & restore missing/full files.
  - `DatabaseRestoreService.php`: Pre-restore snapshot, maintenance mode handling, stream import SQL, verifikasi post-restore.
- **Console Commands (`app/Console/Commands/`)**:
  - `BackupDatabaseCommand.php`, `SyncBackupFilesCommand.php`, `RunBackupJobCommand.php` (untuk eksekusi non-blocking dari UI/queue).
- **Controller & Routes**:
  - `BackupRestoreController.php` di bawah middleware `auth` + guard khusus `superadmin` (di `routes/web.php` prefix `/portal/backup-restore`).
- **Frontend (`resources/js/`)**:
  - Menambah tab di `resources/js/Pages/Portal.vue`: `{ id: 'backup_restore', label: 'Backup & Restore', icon: 'cloud_sync', superadminOnly: true }`.
  - Komponen panel `resources/js/Components/Portal/BackupRestorePanel.vue` mengikuti pola komponen `RolePermissionPanel.vue` dan `UsersPanel`.

---

## 7. Desain Antarmuka (UI/UX di Tab Portal `Backup & Restore`)

1. **Header Kartu Koneksi & Kesehatan Backup**
   - Status koneksi Drive: *Terhubung sebagai `admin@gmail.com`* / *Belum Terhubung*.
   - Informasi pemakaian kuota Google Drive (terpakai / kapasitas akun) & folder tujuan `Backup-YLUA/`.
   - Indikator backup terakhir (Database & File), jadwal otomatis berikutnya, dan tombol **Hubungkan / Putuskan Drive**.
2. **Aksi Cepat & Panel Pengaturan**
   - Tombol **Backup Database Sekarang**, **Sync Foto & Dokumen Sekarang**, serta **Upload & Restore File `.sql.gz`** (untuk file backup offline dari PC admin).
   - Drawer/Modal **Pengaturan Jadwal & Retensi** (jam backup, frekuensi sync file, batas simpan harian/mingguan/bulanan, opsi enkripsi, email notifikasi gagal).
3. **Tabel Daftar Snapshot Google Drive (Siap Restore)**
   - Mengambil daftar langsung dari Google Drive (disinkronkan dengan `backup_logs`).
   - Kolom: Tanggal & Waktu, Nama File, Tipe (`Otomatis` / `Manual` / `Pre-Restore`), Ukuran, Ringkasan Data (`X Siswa, Y Pegawai`), Aksi (**Download**, **Restore**, **Hapus**).
   - Filter cepat berdasarkan tipe (`Semua`, `Otomatis`, `Manual`, `Pre-Restore`).
4. **Banner Progress Realtime & Log Aktivitas**
   - Saat proses berjalan (Backup, Sync, atau Restore), UI melakukan polling status job tiap 2 detik menampilkan progress bar & tahapan aktif (mis. *"Mengunggah ke Google Drive (65%)..."* atau *"Memulihkan 120/450 foto pegawai..."*).

---

## 8. Risiko Teknis & Mitigasi

| Risiko | Dampak | Mitigasi |
|---|---|---|
| Shared hosting memutus request HTTP > 30–60 detik saat backup/restore besar | Backup/restore terputus setengah jalan | Eksekusi via Cron/background worker (`php artisan`) + polling progress; sync/restore file dipecah per batch kecil (25–50 file/batch). |
| `refresh_token` Google OAuth mati tiap 7 hari | Backup otomatis gagal setelah seminggu | Panduan setup wajib mempublikasikan OAuth App ke status *Production* + notifikasi email & banner merah di Portal jika refresh gagal. |
| Salah pilih tanggal saat Restore | Data terbaru sejak tanggal backup ikut tertimpa | Wajib **Auto Pre-Restore Snapshot** sebelum restore + Maintenance Mode + konfirmasi password & ketik `RESTORE DATABASE`. |
| Hosting memblokir `exec()` / `mysqldump` | Backup gagal pada lingkungan terbatas | Sediakan dual-engine: otomatis fallback ke pure-PHP PDO chunked exporter/importer bila CLI tidak tersedia. |
| Kebocoran data sensitif (NIK, HP, akun) bila akun Drive diakses pihak lain | Pelanggaran privasi data warga sekolah | Scope minimal `drive.file`, rekomendasi akun Drive khusus dengan 2FA aktif, serta opsi enkripsi arsip backup (AES / password ZIP). |

---

## 9. Peta Tahapan Implementasi (Jika Disetujui)

1. **Tahap 1 — Audit Lingkungan Produksi & Fondasi Koneksi**: Cek ketersediaan `mysqldump`, `mysql`, `proc_open`, ekstensi `zip`/`zlib`/`openssl` di cPanel; buat migrasi `backup_settings` & `backup_logs` serta `GoogleDriveClient` + alur OAuth di Portal.
2. **Tahap 2 — Mesin Backup Database & Retensi**: Implementasi `DatabaseBackupService`, command terjadwal harian di `routes/console.php`, rotasi otomatis di Drive, dan tombol *Backup Sekarang* + *Download*.
3. **Tahap 3 — Mesin Sinkronisasi File Foto & Dokumen**: Implementasi `FileSyncBackupService` untuk `storage/app/private` & `public` secara inkremental + pembuatan manifest.
4. **Tahap 4 — Mesin Restore & Pengujian Ketat**: Implementasi `DatabaseRestoreService` (pre-restore snapshot, maintenance mode bypass, streaming import, restore file opsional), feature test lengkap (mock Google Drive HTTP API), serta uji coba backup & restore nyata di staging/lokal sebelum deploy ke produksi.

---

## 10. Keputusan Sebelum Mulai Implementasi

Sebelum penulisan kode dimulai nanti, pastikan 3 keputusan berikut sudah ditetapkan:
1. **Jenis Akun Google Drive**: Menggunakan akun **`@gmail.com` biasa / Google One** atau **Google Workspace Yayasan**? *(Keduanya didukung oleh desain OAuth 2.0 di atas, namun memengaruhi panduan setup Google Cloud Console).*
2. **Frekuensi Sync Foto & Dokumen**: Cukup **1x sehari** di malam hari (setelah backup DB) atau **1x seminggu**? *(Backup database tetap direkomendasikan harian).*
3. **Enkripsi File Backup**: Apakah file `.sql.gz` di Google Drive perlu dienkripsi otomatis (lebih aman jika akun Drive bermasalah, tapi butuh kunci/password saat mau dibuka manual di PC), atau cukup format standar `.sql.gz`?
