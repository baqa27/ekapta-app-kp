# DAFTAR TEMUAN TAHAP 1 — AUDIT EKAPTA TA & KP (versi terverifikasi)

Status: laporan saja, **tanpa perubahan kode**. Tanggal: 12 Nov 2026.
Aturan: hanya temuan yang file:barisnya sudah dibaca ulang langsung. Klaim agent yang salah dibuang (lihat bagian 4).
Tag `[TA]` = modul TA, hanya diubah atas izin pemilik.

---

## 1. TABEL RINGKAS (urut tingkat)

| No | ID | Tingkat | Judul | Modul | Dampak akses setelah fix | SQL |
|----|----|---------|-------|-------|--------------------------|-----|
| 1 | SEC-A-01 | Kritis | `/setup/storage-link` terbuka untuk siapa saja | Utility | Tamu tidak bisa buka lagi; admin tetap bisa (jika diberi `isAdmin`) | Tidak |
| 2 | T0-01 | Kritis | `Seminar::STATUS_REVISI_DISETUJUI` tidak ada | KP Himpunan | Tidak berubah; tombol validasi revisi berhenti error 500 | Tidak |
| 3 | SEC-A-02 | Tinggi | `/setup/check-images` terbuka, bocor path server | Utility | Tamu tidak bisa buka lagi | Tidak |
| 4 | SEC-A-05 | Tinggi | [TA] Mahasiswa bisa ubah bimbingan orang lain (`update`) | Bimbingan TA | Mahasiswa pemilik tetap bisa | Tidak |
| 5 | SEC-A-06 | Tinggi | [TA] Dosen mana pun bisa ACC/revisi bimbingan mahasiswa lain | Bimbingan TA | Dosen pembimbing tetap bisa; admin perlu konfirmasi | Tidak |
| 6 | SEC-A-09 | Tinggi | [TA] Mahasiswa bisa batalkan pendaftaran orang lain | Pendaftaran TA | Mahasiswa pemilik tetap bisa | Tidak |
| 7 | SEC-A-03 | Tinggi | [TA] Cetak surat tugas mahasiswa lain via ID | Cetak TA | Pemilik, pembimbing, admin, prodi tetap bisa | Tidak |
| 8 | SEC-A-04 | Tinggi | [TA] Cetak berita acara seminar/ujian mahasiswa lain via ID | Cetak TA | Pemilik, penguji, admin, prodi tetap bisa | Tidak |
| 9 | SEC-B-05 | Tinggi | Teks keterangan/catatan ditampilkan mentah `{!! nl2br(...) !!}` (XSS) | TA & KP | Tidak berubah | Tidak |
| 10 | SEC-A-08 | Tinggi | Halaman publik riwayat bimbingan bisa ditebak (base64 ID urut) | Public TA & KP | Link QR lama bisa mati jika format diganti — perlu keputusan | Perlu konfirmasi |
| 11 | SEC-A-07 | Sedang | Aksi ubah data lewat link GET (rawan CSRF) | TA & KP | Tidak berubah, tapi tombol harus jadi form | Tidak |
| 12 | SEC-A-10 | Sedang | Reset password lewat link GET | TA & KP | Tidak berubah, tombol jadi form | Tidak |
| 13 | SEC-B-08 | Sedang | Status jilid diambil mentah dari input | Jilid TA & KP | Tidak berubah | Tidak |
| 14 | ERR-01 | Sedang | [TA] `submitAccManual` error jika bimbingan tanpa dosen | Bimbingan TA | Tidak berubah | Tidak |
| 15 | ERR-02 | Sedang | [TA] Judul `->first()->judul` tanpa cek null | Fotokopi/Jilid TA | Tidak berubah | Tidak |
| 16 | SEC-B-13 | Sedang | File dump/zip/backup ikut masuk git | Repo | Tidak berubah | Tidak |
| 17 | SEC-A-12 | Rendah | Route `kp/cetak/surat-riwayat-bimbingan/{id}` arah ke method tidak ada | Cetak KP | Tidak berubah | Tidak |
| 18 | D-05 | Rendah | 8 `console.log` aktif | Admin KP prodi | Tidak berubah | Tidak |
| 19 | UI-06 | Rendah | Tabel detail offline tanpa `.table-responsive` | Mahasiswa KP | Tidak berubah | Tidak |
| 20 | KODE | Rendah | Kerapian (komentar usang, `use` tak terpakai, dll.) | Berbagai | Tidak berubah | Tidak |

---

## 2. DETAIL

### 1. SEC-A-01 [Kritis] `/setup/storage-link` tanpa middleware
- Lokasi: `routes/web.php:1013` (closure, tanpa `->middleware`). Menjalankan `Artisan::call('storage:link')` dan `@symlink()`.
- Skenario: orang luar buka `https://.../setup/storage-link`, server membuat symlink dan menampilkan path folder server.
- Usulan: tambah `->middleware('isAdmin')`. **Ini mengubah middleware route → butuh izin tertulis.** Alternatif: cek `Auth::guard('admin')->check()` di dalam closure (tanpa ubah middleware).
- Dampak akses: tamu ditolak; admin tetap bisa.
- SQL: Tidak.

### 2. T0-01 [Kritis] Konstanta tidak ada
- Lokasi: `routes/web.php:725` → `KP\HimpunanController:734` memakai `Seminar::STATUS_REVISI_DISETUJUI` (tidak didefinisikan, dari Tahap 0).
- Skenario: Himpunan klik validasi revisi pasca seminar → error 500.
- Usulan: pakai konstanta yang ada / tambah konstanta di model. Perlu konfirmasi nilai yang dimaksud.
- SQL: perlu konfirmasi (tergantung nilai status di DB).

### 3. SEC-A-02 [Tinggi] `/setup/check-images` tanpa middleware
- Lokasi: `routes/web.php:1088`. Menampilkan `storage_path`/`public_path` dan file TTD/stempel dekan.
- Usulan: sama dengan no. 1.
- SQL: Tidak (draft lama salah tulis "Ya").

### 4. SEC-A-05 [Tinggi][TA] `BimbinganController@update`
- Lokasi: `app/Http/Controllers/BimbinganController.php:274-308`. `:276` `Bimbingan::findOrFail($request->id)` tanpa cek `mahasiswa_id`. Method `edit` sudah cek.
- Skenario: mahasiswa A kirim form update dengan `id` bimbingan milik B → data B berubah.
- Usulan: setelah `:276` tambah `abort_if($bimbingan->mahasiswa_id != Auth::guard('mahasiswa')->id(), 403);`
- SQL: Tidak.

### 5. SEC-A-06 [Tinggi][TA] ACC / revisi tanpa cek pembimbing
- Lokasi: `BimbinganController.php:325-360` (`accBimbingan`), `:362-401` (`revisiBimbingan`); pola sama `deleteRevisiBimbingan:403-409`, `cancelAcc:411`.
- Skenario: dosen X (bukan pembimbing) kirim `id` bimbingan mahasiswa lain → ACC tercatat.
- Usulan: cek dosen login ada di `$bimbingan->dosens()`. Perlu konfirmasi: apakah admin/prodi juga memakai method ini.
- SQL: Tidak.

### 6. SEC-A-09 [Tinggi][TA] `PendaftaranController@disablePendaftaran`
- Lokasi: `app/Http/Controllers/PendaftaranController.php:436-444`, route GET `web.php:269`.
- Skenario: mahasiswa buka `/pendaftaran/disable/{id orang lain}` → pendaftaran orang lain jadi DISABLED.
- Usulan: cek `$pendaftaran->mahasiswa_id` = mahasiswa login.
- SQL: Tidak.

### 7. SEC-A-03 [Tinggi][TA] Cetak surat tugas via ID
- Lokasi: `app/Http/Controllers/CetakController.php:66-68`, route `web.php:541` (grup `isLogin` saja, `:537`).
- Skenario: mahasiswa ganti angka di `/cetak/surat-tugas-bimbingan/{id}` → dapat PDF mahasiswa lain.
- Usulan: izinkan hanya pemilik, dosen pembimbingnya, admin, prodi.
- SQL: Tidak.

### 8. SEC-A-04 [Tinggi][TA] Cetak berita acara via ID
- Lokasi: `CetakController.php:240-242` (proposal), `:300-302` (pendadaran), route `web.php:542,544`.
- Usulan: sama seperti no. 7 (pemilik, penguji, admin, prodi).
- SQL: Tidak.

### 9. SEC-B-05 [Tinggi] XSS di keterangan/catatan
- Lokasi (contoh, semua `{!! nl2br($x) !!}` tanpa `e()`):
  - `resources/views/pages/dosen/bimbingan/review.blade.php:72` (keterangan dari mahasiswa, dibaca dosen)
  - `resources/views/kp/pages/dosen/bimbingan/review.blade.php:77`
  - `resources/views/pages/mahasiswa/seminar/reviews.blade.php:118` `{!! $review->keterangan !!}`
  - `resources/views/kp/pages/mahasiswa/seminar/reviews.blade.php:118`
  - ±40 lokasi lain (`grep "{!! nl2br("` di `resources/views`).
- Sudah aman (pakai `e()`): `kp/pages/public/review-seminar.blade.php:181`, `kp/pages/pengumpulan-akhir/detail.blade.php:360`, `kp/pages/admin/bimbingan/detail-bimbingan-manual.blade.php:88`.
- Skenario: mahasiswa isi keterangan `<script>...</script>`, dosen buka halaman review → skrip jalan di sesi dosen.
- Usulan: ganti jadi `{!! nl2br(e($x)) !!}`. **Perlu konfirmasi:** jika form memakai Summernote (editor HTML, dimuat di layout `layouts/dashboardMahasiswa.blade.php:28,88`), format tebal/miring akan tampil sebagai teks. Cek dulu form mana yang pakai Summernote.
- SQL: Tidak.

### 10. SEC-A-08 [Tinggi] Riwayat bimbingan publik bisa ditebak
- Lokasi: TA `BimbinganController.php:607-609`, KP `KP/BimbinganController.php:985-987`, route `web.php:553,997`. `base64_decode($id)` dari ID urut.
- Skenario: orang luar coba `base64(1)`, `base64(2)`, … → lihat nama, prodi, dosen, judul semua mahasiswa.
- Usulan: tanda tangan URL (`URL::signedRoute`, bawaan Laravel). **Dampak:** QR yang sudah tercetak di dokumen lama akan tidak berlaku. Perlu keputusan pemilik.
- SQL: Tidak (jika signed URL).

### 11. SEC-A-07 [Sedang] Aksi ubah data via GET
- Lokasi `routes/web.php`: `269` & `779` (pendaftaran/disable), `277-278` & `961-962` (bagian up/down), `457` & `984` (dosen/change-manual), `530` (jilid/confirm-completed).
- Skenario: admin yang sedang login membuka link jebakan → aksi terjadi tanpa sadar.
- Usulan: ubah ke POST. **Mengubah method route → butuh izin tertulis**, dan semua tombol di view harus jadi form.
- SQL: Tidak.

### 12. SEC-A-10 [Sedang] Reset password via GET
- Lokasi `routes/web.php:446,451,456,976,983` (+ grup TA). Password di-reset jadi NIM (`MahasiswaController.php:103`, `KP/MahasiswaController.php:145`).
- Usulan: sama seperti no. 11 (butuh izin).
- SQL: Tidak.

### 13. SEC-B-08 [Sedang] Status jilid dari input mentah
- Lokasi: `app/Http/Controllers/JilidController.php:406` (agent tulis :214 — salah), `app/Http/Controllers/KP/PengumpulanAkhirController.php:486`.
- Skenario: admin/fotokopi kirim status sembarang (mis. 99) → jilid masuk status yang tidak dikenal.
- Usulan: `$request->validate(['status' => 'required|in:...'])` dengan konstanta `Jilid::JILID_*`.
- SQL: Tidak.

### 14. ERR-01 [Sedang][TA] `submitAccManual`
- Lokasi: `app/Http/Controllers/BimbinganController.php:703` `$bimbingan->dosens()->first()->is_manual`.
- Skenario: bimbingan tanpa dosen terlampir → "Attempt to read property on null" (500).
- Usulan: `optional(...)->is_manual` atau `?->`.
- SQL: Tidak.

### 15. ERR-02 [Sedang][TA] Judul tanpa cek null
- Lokasi: `resources/views/pages/fotokopi/detail.blade.php:52`, `resources/views/pages/jilid/jilid.blade.php:82` (tidak ada `@if` / `??`).
- Skenario: pengajuan mahasiswa berubah status setelah jilid dibuat → halaman error.
- Usulan: `?->judul ?? '-'`.
- Catatan: sisa ±28 lokasi dari agent ERR belum dicek satu per satu; contoh `kp/pages/admin/bimbingan/bimbingan.blade.php:125,131` ternyata **sudah dijaga `@if`** (`:124,130`). Perlu konfirmasi per file sebelum dimasukkan.
- SQL: Tidak.

### 16. SEC-B-13 [Sedang] File sensitif ter-track git
- Bukti `git ls-files`: `unsiq_ekapta_new .sql` (dump berisi data pribadi), `deploy.sql`, `app/Http/Controllers/PendaftaranController.zip`, `resources/views/pages/mahasiswa/pendaftaran/vcreateeditmhs.zip`, `.../viewpendaftaranmhs.zip`, `app/Helpers/StorageHelper.php.backup`, `config/filesystems.php.backup`.
- Usulan: **hanya daftar, tidak dihapus** (sesuai aturan). Keputusan pemilik: keluarkan dari git (`git rm --cached`) + `.gitignore`. Pastikan file ini tidak ada di folder hosting yang bisa diakses web.
- SQL: Tidak.

### 17. SEC-A-12 [Rendah] Route ke method tidak ada
- Lokasi: `routes/web.php:948` → `KP\CetakController@cetakRiwayatBimbingan`; file hanya punya `cetakRiwayatBimbinganMahasiswa` (`KP/CetakController.php:347`).
- Usulan: perlu konfirmasi apakah route ini dipakai view mana pun; jika tidak, biarkan (jangan hapus route).
- SQL: Tidak.

### 18. D-05 [Rendah] `console.log`
- Lokasi: `resources/views/kp/pages/admin/prodi/detail.blade.php:513,515,538,540,547,549,572,574`.
- Usulan: hapus 8 baris log.

### 19. UI-06 [Rendah] Tabel tanpa pembungkus responsif
- Lokasi: `resources/views/kp/pages/mahasiswa/bimbingan/detail-offline.blade.php:32`.
- Usulan: bungkus `<div class="table-responsive">`.

### 20. KODE [Rendah] Kerapian
- Contoh terverifikasi: `console.log` (no. 18). Item lain agent KODE (D-01..D-15: header usang, `use` tak terpakai `web.php:52,69,90`, alias ganda, dll.) **belum dicek per baris** — dicek saat tahap kerapian (terakhir).

---

## 3. CATATAN KONFIGURASI (bukan bug kode)
- `APP_DEBUG` di `.env` **lokal** = `true` (dicek tanpa menampilkan nilai lain). Wajar untuk lokal. **Perlu konfirmasi** `.env` hosting = `false`; kalau `true`, error menampilkan isi kode/DB ke publik.
- `config/session.php` sudah aman: `secure` default true (`:171`), `http_only` true (`:184`), `same_site` lax (`:199`).

---

## 4. KLAIM AGENT YANG DIBUANG (sudah dicek, salah / tidak ada bukti)

| Klaim agent | Hasil cek |
|---|---|
| SEC-B-01 upload tanpa cek ekstensi | Salah. `AppHelper.php:129,143-146` whitelist ekstensi |
| SEC-B-02 tanpa cek MIME | Salah. `AppHelper.php:132-140,149-152` cek MIME server |
| SEC-B-03 nama file tidak acak | Salah. `AppHelper.php:156` `Str::uuid()` |
| SEC-B-04 tanpa batas ukuran | Tanpa file:baris; tidak dimasukkan |
| SEC-B-06 SQL injection (Kritis) | Salah. Hanya 3 `selectRaw` konstan: `KP/DashboardController.php:405`, `KP/HimpunanController.php:423,427` |
| SEC-B-07 `$guarded = []` | Salah. Tidak ada di `app/Models` |
| SEC-B-09 login plaintext (Kritis) | Salah. `LoginController.php:118` `Hash::check`; fallback data lama `:131` pakai `hash_equals` lalu langsung di-hash (`:135-137`). Aman |
| SEC-B-10 debug aktif | Dipindah ke bagian 3 (konfigurasi) |
| SEC-B-11 session tidak aman | Salah (lihat bagian 3) |
| SEC-B-12 data pribadi terbuka | Generik, tanpa file:baris; kasus nyata sudah di SEC-A-08 |
| UI-02, UI-03 | Salah. Tabel kecil di dalam `card-body table-responsive` (`bimbingan-manual.blade.php:128`) |
| UI-01, UI-04, UI-05 | Tabel label-isi kecil (`pendaftaran.blade.php:50`, `detail-bimbingan-manual.blade.php:37,53`); bukan masalah nyata |
| UI-09 viewport hilang | Salah; agent sendiri bilang semua layout punya viewport. Daftar "18 layout" karangan — yang ada 11 file |
| UI-10 gambar `profile.blade.php:39` | Salah. Baris 39 adalah `<div class="col-md-4">` |
| UI-07, UI-08 | Belum terbukti; perlu tes di HP |
| ERR (`?? '-'`) | Salah. `kp/pages/dosen/penilaian/index.blade.php:61,108`, `kp/pages/pengumpulan-akhir/*` sudah aman di PHP 8 |
| SEC-A-11 catch-all `/{filename}` | Agent sendiri bilang aman (`StorageController.php:159-202`); bukan temuan |

---

## 5. BAWAAN TAHAP 0 (lihat `00-peta-sistem.md`)
- `jilid_kps.status` varchar default 'review' vs controller tulis angka 0-4 — perlu konfirmasi, mungkin butuh SQL.
- `status_pembayaran`, `status_kerangka_pikir`, `STATUS_KP_*` tidak pernah ditulis — informasi.
- 8 METHOD-HILANG di route — informasi (no. 17 salah satunya).
- Reset password memanggil controller TA vs KONTEKS 5.6 — perlu konfirmasi pemilik.
- `bimbingan.store` tertimpa (`web.php:286,310`) — laten, tidak error karena `create/store` `return back()` (`BimbinganController.php:149,161`, disengaja).
- Route `PUT /kp/pengumpulan-akhir-prodi/acc/{id}` belum ada di hosting — perlu konfirmasi view hosting.

**STOP. Menunggu pilihan nomor dari pemilik untuk Tahap 2.**
