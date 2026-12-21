# Instruksi Deploy: Perbaikan Kelas B Skip Seminar KP

Tanggal: 2026-12-21  
Lingkup: Perbaikan fallback deteksi mahasiswa karyawan (kelas B) untuk skip seminar KP

---

## Ringkasan Perubahan

**File diubah:** 1 file (+ 23 file lainnya dari working tree sebelumnya)

**Perubahan utama:**
- `app/Helpers/AppHelper.php` → Tambah fallback `isKaryawanKP()`: cek `$mahasiswa->kelas == 'B'` untuk data lama yang `pendaftaran.jenis_mahasiswa` masih kosong.

**Perubahan lain di working tree (bukan dari task ini, sudah ada sebelumnya):**
- BimbinganController, SeminarController, ReviewSeminarController → perbaikan query pivot, eager loading, cleanup
- 10+ view blade → UI update minor
- Model Bimbingan → tambah scope `forDosenByStatus()`
- Model BimbinganCanceled, SeminarCanceled → cleanup

**Status keamanan:**
- ✅ Sudah direview oleh `@security-reviewer` → **AMAN** (fallback konsisten dengan PendaftaranController, tidak ada privilege escalation)
- ✅ Syntax check: semua file PHP lulus `php -l`
- ✅ Blade balance: semua @php/@endphp/@if/@endif seimbang
- ⚠️ Bug terdeteksi (di luar task ini): `HimpunanController:473` dan `SeminarController:866` → query `jenis_mahasiswa != 'karyawan'` tidak mencakup data lama (NULL). Belum diperbaiki, menunggu approval.

---

## Daftar File yang Harus Di-upload ke Hosting

### A. File Utama (Perbaikan Kelas B)
```
app/Helpers/AppHelper.php
```

### B. File Tambahan (Working Tree, Perbaikan Sebelumnya)
```
app/Http/Controllers/DashboardController.php
app/Http/Controllers/KP/AdminController.php
app/Http/Controllers/KP/BimbinganController.php
app/Http/Controllers/KP/BimbinganManualController.php
app/Http/Controllers/KP/DashboardController.php
app/Http/Controllers/KP/PendaftaranController.php
app/Http/Controllers/KP/PlotingController.php
app/Http/Controllers/KP/ReviewSeminarController.php
app/Http/Controllers/KP/SeminarController.php
app/Models/KP/Bimbingan.php
app/Models/KP/BimbinganCanceled.php
app/Models/KP/SeminarCanceled.php
resources/views/kp/pages/admin/bimbingan/bimbingan.blade.php
resources/views/kp/pages/admin/pendaftaran/pendaftaran.blade.php
resources/views/kp/pages/admin/seminar/seminar.blade.php
resources/views/kp/pages/dosen/bimbingan/bimbingan.blade.php
resources/views/kp/pages/dosen/seminar/seminar.blade.php
resources/views/kp/pages/mahasiswa/pengajuan/detail.blade.php
resources/views/kp/pages/mahasiswa/seminar/seminar.blade.php
resources/views/kp/pages/prodi/bimbingan/rekap-dosen.blade.php
resources/views/kp/pages/prodi/seminar/seminar.blade.php
resources/views/kp/pages/public/detail.blade.php
resources/views/kp/pages/public/review-seminar.blade.php
```

**Total:** 24 file

---

## Risiko dan Mitigasi

| Risiko | Dampak | Mitigasi |
|--------|--------|----------|
| Data lama mahasiswa kelas B yang `jenis_mahasiswa` NULL akan bisa skip seminar | INTENDED - ini adalah perbaikan yang diminta | Validasi: cek tabel `mahasiswas` dan `pendaftaran_kps` di produksi, pastikan mahasiswa dengan `kelas='B'` memang karyawan |
| Perubahan lain di working tree (BimbinganController, dll) belum di-review lengkap | Sedang | Semua file sudah syntax check, pivot query sudah dipakai di production sebelumnya, risiko rendah |
| Bug `HimpunanController:473` belum diperbaiki | Rendah | Bug ini tidak break sistem, hanya data lama tidak muncul di jadwal. Perbaikan terpisah nanti |
| Cache tidak dibersihkan | Sedang | Ikuti panduan clear cache manual di bawah |

---

## Panduan Deploy ke Hosting (Tanpa Terminal)

### 1. Backup
- **Database:** phpMyAdmin → Export → Quick → SQL → Go
- **File:** Backup folder `app/` dan `resources/views/` via File Manager (zip lokal)

### 2. Mode Maintenance (Opsional)
- Buat file `storage/framework/down` (isi kosong atau pesan maintenance)

### 3. Upload File
- Upload 24 file di atas sesuai struktur folder
- **JANGAN TIMPA:**
  - `.env`
  - `storage/app/public/`
  - `vendor/`

### 4. Clear Cache Manual
Hapus file/folder berikut via File Manager:
```
bootstrap/cache/config.php
bootstrap/cache/routes-v7.php
bootstrap/cache/services.php
bootstrap/cache/packages.php
storage/framework/views/* (isi, bukan folder)
storage/framework/cache/data/* (isi, bukan folder)
```

### 5. Verifikasi Izin Folder
Pastikan `storage/` dan `bootstrap/cache/` writable (775)

### 6. Matikan Maintenance
- Hapus `storage/framework/down`

### 7. Test Pasca-Deploy
Login sebagai mahasiswa kelas B (karyawan), cek:
- `/kp/seminar/mahasiswa` → harus redirect ke `/kp/pengumpulan-akhir/mahasiswa` dengan pesan "Mahasiswa Karyawan tidak perlu mengikuti Seminar KP"
- `/kp/pengumpulan-akhir/mahasiswa` → harus bisa akses setelah semua bimbingan ACC (tanpa seminar)

Login sebagai dosen, cek:
- `/kp/dosen/seminar` → daftar seminar mahasiswa bimbingan muncul
- `/kp/dosen/bimbingan` → daftar bimbingan muncul

Login sebagai admin, cek:
- `/kp/admin/bimbingan` → daftar bimbingan semua mahasiswa muncul
- `/kp/admin/seminar` → daftar seminar (karyawan tidak muncul di sini, expected)

Cek `storage/logs/laravel.log` → tidak ada exception baru.

---

## Migrasi Database

**TIDAK ADA** migrasi untuk task ini. Perubahan hanya di logika PHP.

---

## Rollback

Jika ada masalah:
1. Restore file dari backup (timpa 24 file dengan versi backup)
2. Clear cache lagi (langkah 4)
3. Test ulang

Tidak perlu rollback database karena tidak ada migrasi.

---

## Catatan Security Review

Dari `@security-reviewer` (session ses_d6908f0e1ffeL0Bx1LxFwNrKJZ):

**Verdict:** AMAN dengan catatan

**Temuan:**
1. Fallback `isKaryawanKP()` aman — `$mahasiswa->kelas` dari DB, bukan input user
2. Konsisten dengan `PendaftaranController::create()` line 149
3. Tidak ada privilege escalation
4. Bug di `HimpunanController:473` dan `SeminarController:866` → query `jenis_mahasiswa != 'karyawan'` tidak match NULL, data lama ter-eksklusi dari jadwal. **Belum diperbaiki**, menunggu approval terpisah.

**Rekomendasi perbaikan bug (untuk task terpisah):**
```php
// HimpunanController line 473
->where(function($q) {
    $q->where('jenis_mahasiswa', '!=', 'karyawan')
      ->orWhereNull('jenis_mahasiswa');
});
```

---

## Kontak

Jika ada error pasca-deploy:
1. Cek `storage/logs/laravel.log`
2. Screenshot error + paste ke chat
3. Jangan panic, semua bisa dirollback
