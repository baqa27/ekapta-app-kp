# Tahap 0: Peta Sistem EKAPTA

Dokumen ini hanya hasil membaca kode. Tidak ada file aplikasi yang diubah.

- Kode yang dibaca: branch `fix/route-integritas-v2`, HEAD `b37736f`. Lokasi repo `D:\ekapta final\ekapta-app-new`.
- Framework: Laravel 8.83.23. PHP lokal 8.2.12, hosting PHP 8.1.
- Matriks akses dibuat dari router Laravel, bukan dari regex. Skrip yang dipakai mencatat file:baris setiap pemanggilan `Route::` lewat backtrace, jadi route yang tertimpa ikut terdeteksi.
- Aturan resmi pemilik ada di `KONTEKS-PERAN-TA-KP.md`. Dokumen ini tidak menggantikannya.

> **Penting: kode ini belum tentu sama dengan hosting.** `routes/web.php` di branch ini berbeda dari `origin/new-version` (basis resmi menurut KONTEKS bagian 1): +8/-5 baris, rinciannya di bagian 6.3. Selain itu, menurut KONTEKS bagian 1, pemilik pernah mengedit server langsung. Sebelum Tahap 2, matriks ini perlu dicocokkan dengan `routes/web.php` di hosting.

---

## 1. Peran dan login

| Peran | Guard / provider / model (`config/auth.php`) | Form login (GET) | Proses login (POST) | Cara autentikasi | Regenerasi session | Throttle | Redirect setelah login | Logout |
|---|---|---|---|---|---|---|---|---|
| Mahasiswa | `mahasiswa` / `mahasiswas` / `App\Models\Mahasiswa` | `/login` dan `/login/mahasiswa` (`LoginController@loginMahasiswa`, `web.php:138`, `:177`) | `/login/mahasiswa` (`LoginController@cekMahasiswa`, `web.php:181`) | Mencari mahasiswa lalu memanggil `Auth::guard('mahasiswa')->login($mahasiswa)` (`LoginController.php:38`). Tidak memakai `attempt`; password dicek dengan `passwordMatches` | Ya (`LoginController.php:39`) | `throttle:5,1` | `dashboard-mahasiswa` (`LoginController.php:41`) | `/logout/mahasiswa`: closure di `web.php:556-565`, melakukan logout, `invalidate`, dan `regenerateToken` |
| Prodi | `prodi` / `prodis` / `App\Models\Prodi` | `/login/prodi` (`web.php:183`) | `/login/prodi` (`LoginController@cekProdi`, `web.php:184`) | `Auth::guard('prodi')->attempt` (`LoginController.php:58`) | Ya (`:59`) | `throttle:5,1` | `dashboard-prodi` (`:60`) | `/logout/prodi` (`web.php:578-587`) |
| Dosen | `dosen` / `dosens` / `App\Models\Dosen` | `/login/dosen` (`web.php:185`) | `/login/dosen` (`LoginController@cekDosen`, `web.php:186`) | `Auth::guard('dosen')->attempt` (`LoginController.php:105`) | Ya (`:106`) | `throttle:5,1` | `dashboard-dosen` (`:107`) | `/logout/dosen` (`web.php:567-576`) |
| Admin super (type 1) | `admin` / `admins` / `App\Models\Admin` | `/login/admin` (`web.php:187`) | `/login/admin` (`LoginController@cekAdmin`, `web.php:188`) | `attempt([..., 'type' => TYPE_SUPER_ADMIN])` (`LoginController.php:80`) | Ya (`:81`) | `throttle:5,1` | `dashboard-admin` (`:82`) | `/logout/admin` (`web.php:589-598`) |
| Admin fotokopi (type 2) | sama dengan admin | sama dengan admin | sama dengan admin | Jika percobaan type 1 gagal, dicoba lagi dengan `TYPE_ADMIN_FOTOCOPY` (`LoginController.php:83`) | Ya (`:84`) | `throttle:5,1` | `dashboard-fotokopi` (`:85`) | sama dengan admin |
| Himpunan (khusus KP) | `himpunan` / `himpunans` / `App\Models\KP\Himpunan` | `/kp/login/himpunan` (`KPLoginController@loginHimpunan`, `web.php:683`). `/login/himpunan` hanya redirect ke sini (`web.php:191`) | `/kp/login/himpunan` (`KPLoginController@cekHimpunan`, `web.php:684`) | `Auth::guard('himpunan')->attempt` (`KP/LoginController.php:127`) | Ya (`:128`) | `throttle:5,1` | `kp.dashboard.himpunan` (`:129`) | `/kp/logout/himpunan` (`KP/LoginController.php:167-177`) |

Catatan:
- `App\Http\Controllers\KP\LoginController` menduplikasi `LoginController` untuk mahasiswa, prodi, dosen, dan admin. Bedanya hanya namespace view (`kp.pages.*`). Sistem TA atau KP dipilih lewat session `ekapta_context`, yang diisi middleware global `SystemContext` (`Kernel.php:24`).
- Guard `web` (`App\Models\User`) tidak dipakai untuk login peran mana pun.
- Semua route logout memakai GET (tanpa CSRF). Ini dicatat untuk Tahap 1, bukan untuk diubah sekarang.

## 2. Middleware

Daftarnya ada di `app/Http/Kernel.php`. Middleware custom ada di `app/Http/Middleware/`.

| Alias | Guard yang dicek | Syarat lolos | Jika ditolak | Peran yang lolos (dipakai di matriks) |
|---|---|---|---|---|
| `isMahasiswa` | `mahasiswa` | `Auth::guard('mahasiswa')->user()` | redirect ke `login.mahasiswa` (`IsMahasiswa.php:19`) | mahasiswa |
| `isDosen` | `dosen` | `check()` | redirect ke `login.dosen` (`IsDosen.php:23`) | dosen |
| `isProdi` | `prodi` | `check()` | redirect ke `login.prodi` (`IsProdi.php:23`) | prodi |
| `isAdmin` | `admin` | `check()` **dan** `type == 1` (super admin) | sudah login tetapi bukan type 1: `abort(403)` (`IsAdmin.php:27`); belum login: redirect ke `login.admin` (`:31`) | admin super |
| `isAdminFotokopi` | `admin` | `check()` dan `type` 1 atau 2 | redirect ke `login.admin` dengan pesan error (`IsAdminFotokopi.php:29`) | admin super, admin fotokopi |
| `isAdminProdi` | `admin` **atau** `prodi` | `Auth::guard('admin')->user() \|\| Auth::guard('prodi')->user()` (`IsAdminProdi.php:20`). Type admin **tidak** dicek | `abort(404)` (`:23`) | admin super, admin fotokopi, prodi |
| `isHimpunan` | `himpunan` | `check()` | redirect ke `kp.login.himpunan` (`isHimpunan.php:19`) | himpunan |
| `isLogin` | `mahasiswa`, `dosen`, `prodi`, atau `admin` | salah satu guard berisi user (`IsLogin.php:20`). Type admin tidak dicek, dan **himpunan tidak termasuk** | redirect ke `home` (`:23`) | mahasiswa, dosen, prodi, admin super, admin fotokopi |
| `isMahasiswaLogin`, `isDosenLogin`, `isProdiLogin`, `isAdminLogin` | guard peran masing-masing | **Khusus tamu**: lolos jika BELUM login di guard tersebut | jika sudah login, redirect ke dashboard peran itu (`IsMahasiswaLogin.php:20-21` dan seterusnya) | tamu |
| `SystemContext` | tidak memeriksa guard | middleware global (`Kernel.php:24`): mengisi session `ekapta_context` dan membagikan `currentContext` ke view | tidak pernah menolak | semua |
| `auth` / `guest` | `web` | bawaan Laravel | `auth` mengarah ke `route('login')` (`Authenticate.php:18`) | `guest` tidak dipakai di `web.php`. `auth:sanctum` hanya dipakai di `routes/api.php` |

**Beda `isX` dan `isXLogin`:** `isX` mewajibkan pengguna sudah login sebagai peran X. `isXLogin` kebalikannya, khusus tamu, dan dipasang di halaman form login supaya pengguna yang sudah login langsung diarahkan ke dashboard-nya.

Kejanggalan middleware (dicatat saja, tidak diubah):
1. `isAdminProdi` dan `isLogin` tidak mengecek `type`, jadi admin fotokopi (type 2) ikut lolos. Apakah ini sengaja: **perlu konfirmasi**.
2. `isLogin` tidak menerima himpunan (`IsLogin.php:20`). Apakah himpunan perlu cetak atau unduh lewat route `isLogin`: **perlu konfirmasi**.
3. Penolakan tidak seragam. `isAdmin` memakai 403, `isAdminProdi` memakai 404, dan yang lain redirect ke halaman login.

## 3. Matriks akses

### 3.1 Ringkasan

| Metrik | Jumlah |
|---|---|
| Definisi route (`web.php` 480 + `api.php` 1) | 481 |
| Route aktif setelah tertimpa (ditambah `sanctum/csrf-cookie` = 477 di `route:list`) | 476 |
| `TERTIMPA`: method+URI didefinisikan ulang di bawahnya, sehingga definisi ini tidak pernah dipakai | 5 |
| `NAMA-GANDA`: nama route dipakai lebih dari sekali | 8 baris (4 nama) |
| `METHOD-HILANG`: method controller tidak ada, akses ke route ini menghasilkan error 500 | 8 |
| `TANPA-MW-PERAN`: tanpa middleware peran (publik) | 26 |
| `LUAR-GRUP`: didefinisikan di luar `Route::group`/`prefix` | 167 |
| `MW-BERTUMPUK`: lebih dari satu middleware peran | 0 |

Arti kolom "Peran yang bisa akses": hasil pemetaan middleware ke peran memakai tabel di bagian 2. Kolom ini hanya menggambarkan **lapisan middleware**. Pengecekan tambahan di dalam controller (misalnya kepemilikan data) belum dianalisis dan masuk Tahap 1.

### 3.2 Route publik (tanpa middleware peran)

| Baris | Method | URI | Nama | Keterangan |
|---|---|---|---|---|
| web:133 | GET | `/` | home | landing |
| web:145 | GET | `/storage-file/{path}` | storage.file | `StorageController@serveFile`, menyajikan file storage. Diperiksa di Tahap 1 |
| web:153 | GET | `/ekapta-app/storage/app/public/{path}` | - | closure penyaji file |
| web:158 | GET | `/ekapta-app-new/storage/app/public/{path}` | - | closure penyaji file |
| web:163 | GET | `/lampiran/{path}` | - | closure penyaji lampiran |
| web:169 | GET | `/lampirans/{path}` | - | closure penyaji lampiran |
| web:177 | GET | `/login/mahasiswa` | login.mahasiswa | form login, tanpa `isMahasiswaLogin` (berbeda dengan `/login`) |
| web:191 | GET | `/login/himpunan` | - | redirect ke `kp.login.himpunan` |
| web:553 | GET | `/public/riwayat-bimbingan/{id}` | bimbingan.public | TA, id berurutan. Diperiksa di Tahap 1 |
| web:556 | GET | `/logout/mahasiswa` | logout.mahasiswa | logout via GET |
| web:567 | GET | `/logout/dosen` | logout.dosen | logout via GET |
| web:578 | GET | `/logout/prodi` | logout.prodi | logout via GET |
| web:589 | GET | `/logout/admin` | logout.admin | logout via GET |
| web:601 | GET | `/back/dashboard` | back.dashboard | redirect sesuai guard |
| web:683 | GET | `/kp/login/himpunan` | kp.login.himpunan | form login |
| web:684 | POST | `/kp/login/himpunan` | kp.cek.himpunan | `throttle:5,1` |
| web:685 | GET | `/kp/logout/himpunan` | kp.logout.himpunan | logout via GET |
| web:997 | GET | `/kp/public/riwayat-bimbingan/{id}` | kp.bimbingan.public | KP, id berurutan. Diperiksa di Tahap 1 |
| web:998 | GET | `/kp/public/review-seminar/{token}` | kp.review.seminar.public | bertoken |
| web:999 | POST | `/kp/public/review-seminar/{token}` | kp.review.seminar.public.store | bertoken |
| web:1002 | GET | `/kp/penilaian-seminar/{token}` | kp.penilaian.seminar | bertoken, rancangan resmi (KONTEKS bagian 7) |
| web:1003 | GET | `/kp/penilaian-seminar/{token}/laporan/{seminarId}` | kp.penilaian.seminar.laporan | bertoken. Route baru di branch ini, tidak ada di `new-version` |
| web:1004 | POST | `/kp/penilaian-seminar/{token}/submit` | kp.penilaian.seminar.submit | bertoken |
| web:1013 | GET | `/setup/storage-link` | - | **closure utilitas, terbuka untuk publik**, membuat symlink storage. Juga ada di `new-version:1010` |
| web:1088 | GET | `/setup/check-images` | - | **closure diagnostik, terbuka untuk publik**, menampilkan path gambar/stempel dari DB. Juga ada di `new-version:1085` |
| web:1139 | GET | `/{filename}` | - | catch-all `StorageController@serveByFilename` untuk ekstensi pdf, doc, jpg, zip, dan lain-lain. Mencari file di `lampirans/ta` dan `lampirans/kp` |

### 3.3 Route bermasalah secara struktur

| Baris | Method | URI | Nama | Controller@method | Masalah | Yang terjadi sekarang (dari router) |
|---|---|---|---|---|---|---|
| web:286 | POST | `/bimbingan/store` | bimbingan.store | `BimbinganController@store` [isMahasiswa] | TERTIMPA oleh web:310 | `POST /bimbingan/store` ditangani `BimbinganController@bimbinganAdminInputStore` [isAdminProdi], dan `route('bimbingan.store')` melempar `Route [bimbingan.store] not defined`. Nama ini dipakai form mahasiswa TA `resources/views/pages/mahasiswa/bimbingan/create.blade.php:33`. Kondisi ini sudah ada di `origin/main` (285/308) dan sejak commit `f32077f` (2024-03-13). Apakah input bimbingan mahasiswa TA di hosting berfungsi: **perlu konfirmasi** |
| web:446 | GET | `/prodi/reset-password/{id}` | prodi.reset.password | `KP\ProdiController@resetPassword` [isAdmin] | TERTIMPA oleh web:618 | yang dipakai `ProdiController@resetPassword` [isAdmin]. **Berlawanan** dengan KONTEKS bagian 5.6, yang menyebut definisi pertama (KP) yang menang |
| web:451 | GET | `/mahasiswa/reset-password/{id}` | mahasiswa.reset.password | `KP\MahasiswaController@resetPassword` | TERTIMPA oleh web:616 | yang dipakai `MahasiswaController@resetPassword` [isAdmin] |
| web:456 | GET | `/dosen/reset-password/{id}` | dosen.reset.password | `KP\DosenController@resetPassword` | TERTIMPA oleh web:617 | yang dipakai `DosenController@resetPassword` [isAdmin] |
| web:544 | GET | `/cetak/berita-acara-ujian-pendadaran/{ujian}` | cetak.berita.acara.ujian.pendadaran | `CetakController@cetakBeritaAcaraUjianPendadaran` | TERTIMPA oleh web:545 dengan isi identik | tidak berdampak |
| web:278 | GET | `/bagian/down/{id}` | bagian.down | `BagianController@down` | METHOD-HILANG | error 500 jika diakses |
| web:357 | DELETE | `/ujian/delete/{id}` | ujian.delete | `UjianController@delete` | METHOD-HILANG | error 500 |
| web:459 | POST | `/fakultas/store` | fakultas.store | `KP\FakultasController@store` | METHOD-HILANG | error 500 |
| web:510 | GET | `/himpunans` | himpunans | `KP\AdminController@himpunans` | METHOD-HILANG | error 500 |
| web:547 | GET | `/cetak/surat-riwayat-bimbingan/{id}` | cetak.riwayat.bimbingan | `CetakController@cetakRiwayatBimbingan` | METHOD-HILANG | error 500 |
| web:859 | POST | `/kp/seminar/upload-revisi/{id}` | kp.seminar.upload.revisi | `KP\SeminarController@uploadRevisi` | METHOD-HILANG | error 500 |
| web:948 | GET | `/kp/cetak/surat-riwayat-bimbingan/{id}` | kp.cetak.riwayat.bimbingan | `KP\CetakController@cetakRiwayatBimbingan` | METHOD-HILANG | error 500 |
| web:988 | POST | `/kp/fakultas/store` | kp.fakultas.store | `KP\FakultasController@store` | METHOD-HILANG | error 500 |

Apakah route METHOD-HILANG dipanggil dari view atau hanya sisa kode: dicek di Tahap 1 (kategori B).

### 3.4 Matriks lengkap

Kolom "Baris" menunjuk lokasi pemanggilan `Route::` di file route. Arti tanda: `TERTIMPA`, `NAMA-GANDA`, `METHOD-HILANG`, `TANPA-MW-PERAN`, dan `LUAR-GRUP` dijelaskan di 3.1.

| # | Baris | Method | URI | Nama | Controller@method | Middleware | Peran yang bisa akses | Tanda |
|---|---|---|---|---|---|---|---|---|
| 1 | web:133 | GET | / | home | HomeController@index | - | publik | TANPA-MW-PERAN LUAR-GRUP |
| 2 | web:138 | GET | /login | login | LoginController@loginMahasiswa | isMahasiswaLogin | tamu (belum login mahasiswa) | LUAR-GRUP |
| 3 | web:145 | GET | /storage-file/{path} | storage.file | StorageController@serveFile | - | publik | TANPA-MW-PERAN LUAR-GRUP |
| 4 | web:153 | GET | /ekapta-app/storage/app/public/{path} |  | Closure | - | publik | TANPA-MW-PERAN LUAR-GRUP |
| 5 | web:158 | GET | /ekapta-app-new/storage/app/public/{path} |  | Closure | - | publik | TANPA-MW-PERAN LUAR-GRUP |
| 6 | web:163 | GET | /lampiran/{path} |  | Closure | - | publik | TANPA-MW-PERAN LUAR-GRUP |
| 7 | web:169 | GET | /lampirans/{path} |  | Closure | - | publik | TANPA-MW-PERAN LUAR-GRUP |
| 8 | web:177 | GET | /login/mahasiswa | login.mahasiswa | Closure | - | publik | TANPA-MW-PERAN LUAR-GRUP |
| 9 | web:181 | POST | /login/mahasiswa | cek.mahasiswa | LoginController@cekMahasiswa | isMahasiswaLogin, throttle:5,1 | tamu (belum login mahasiswa) | LUAR-GRUP |
| 10 | web:182 | POST | /login |  | LoginController@cekMahasiswa | isMahasiswaLogin, throttle:5,1 | tamu (belum login mahasiswa) | LUAR-GRUP |
| 11 | web:183 | GET | /login/prodi | login.prodi | LoginController@loginProdi | isProdiLogin | tamu (belum login prodi) | LUAR-GRUP |
| 12 | web:184 | POST | /login/prodi | cek.prodi | LoginController@cekProdi | isProdiLogin, throttle:5,1 | tamu (belum login prodi) | LUAR-GRUP |
| 13 | web:185 | GET | /login/dosen | login.dosen | LoginController@loginDosen | isDosenLogin | tamu (belum login dosen) | LUAR-GRUP |
| 14 | web:186 | POST | /login/dosen | cek.dosen | LoginController@cekDosen | isDosenLogin, throttle:5,1 | tamu (belum login dosen) | LUAR-GRUP |
| 15 | web:187 | GET | /login/admin | login.admin | LoginController@loginAdmin | isAdminLogin | tamu (belum login admin) | LUAR-GRUP |
| 16 | web:188 | POST | /login/admin | cek.admin | LoginController@cekAdmin | isAdminLogin, throttle:5,1 | tamu (belum login admin) | LUAR-GRUP |
| 17 | web:191 | GET | /login/himpunan |  | Closure | - | publik | TANPA-MW-PERAN LUAR-GRUP |
| 18 | web:199 | GET | /dashboard-mahasiswa | dashboard.mahasiswa | Closure | isMahasiswa | mahasiswa | LUAR-GRUP |
| 19 | web:204 | GET | /dashboard-mahasiswa-kp | dashboard.mahasiswa.kp | Closure | isMahasiswa | mahasiswa | LUAR-GRUP |
| 20 | web:208 | GET | /dashboard-mahasiswa-jilid | dashboard.mahasiswa.jilid | Closure | isMahasiswa | mahasiswa | LUAR-GRUP |
| 21 | web:212 | GET | /dashboard-prodi | dashboard.prodi | Closure | isProdi | prodi | LUAR-GRUP |
| 22 | web:216 | GET | /dashboard-dosen | dashboard.dosen | Closure | isDosen | dosen | LUAR-GRUP |
| 23 | web:220 | GET | /dashboard-admin | dashboard.admin | Closure | isAdmin | admin super | LUAR-GRUP |
| 24 | web:227 | GET | /pengajuan-admin | pengajuan.admin | PengajuanController@pengajuanAdmin | isAdmin | admin super | LUAR-GRUP |
| 25 | web:228 | GET | /pengajuan-prodi | pengajuan.prodi | PengajuanController@pengajuanProdi | isProdi | prodi | LUAR-GRUP |
| 26 | web:229 | GET | /pengajuan-mahasiswa | pengajuan.mahasiswa | PengajuanController@pengajuanMahasiswa | isMahasiswa | mahasiswa | LUAR-GRUP |
| 27 | web:230 | GET | /pengajuan/create | pengajuan.create | PengajuanController@create | isMahasiswa | mahasiswa | LUAR-GRUP |
| 28 | web:231 | POST | /pengajuan/store | pengajuan.store | PengajuanController@store | isMahasiswa | mahasiswa | LUAR-GRUP |
| 29 | web:232 | GET | /pengajuan/edit/{id} |  | PengajuanController@edit | isMahasiswa | mahasiswa | LUAR-GRUP |
| 30 | web:233 | POST | /pengajuan/update | pengajuan.update | PengajuanController@update | isMahasiswa | mahasiswa | LUAR-GRUP |
| 31 | web:234 | POST | /pengajuan/delete | pengajuan.delete | PengajuanController@delete | isMahasiswa | mahasiswa | LUAR-GRUP |
| 32 | web:235 | POST | /pengajuan/acc | pengajuan.acc | PengajuanController@accPengajuan | isProdi | prodi | LUAR-GRUP |
| 33 | web:236 | POST | /pengajuan/revisi | pengajuan.revisi | PengajuanController@revisiPengajuan | isProdi | prodi | LUAR-GRUP |
| 34 | web:237 | POST | /pengajuan/revisi/delete | pengajuan.revisi.delete | PengajuanController@deleteRevisiPengajuan | isProdi | prodi | LUAR-GRUP |
| 35 | web:238 | POST | /pengajuan/tolak | pengajuan.tolak | PengajuanController@tolakPengajuan | isProdi | prodi | LUAR-GRUP |
| 36 | web:239 | GET | /pengajuan/detail/{id} |  | PengajuanController@pengajuanDetail | isMahasiswa | mahasiswa | LUAR-GRUP |
| 37 | web:240 | GET | /pengajuan/review/{id} |  | PengajuanController@pengajuanReview | isProdi | prodi | LUAR-GRUP |
| 38 | web:241 | GET | /pengajuan/review-admin/{id} |  | PengajuanController@pengajuanReviewAdmin | isAdmin | admin super | LUAR-GRUP |
| 39 | web:242 | POST | /pengajuan/cancel/acc | pengajuan.cancel.acc | PengajuanController@cancelAcc | isProdi | prodi | LUAR-GRUP |
| 40 | web:243 | POST | /pengajuan/cancel/tolak | pengajuan.cancel.tolak | PengajuanController@cancelTolak | isProdi | prodi | LUAR-GRUP |
| 41 | web:244 | PUT | /pengajuan/edit/judul/{id} | pengajuan.edit.judul | PengajuanController@editJudulPengajuan | isProdi | prodi | LUAR-GRUP |
| 42 | web:249 | POST | /ploting/pembimbing | ploting.pembimbing | PlotingController@plotingPembimbing | isProdi | prodi | LUAR-GRUP |
| 43 | web:250 | POST | /ploting/penguji | ploting.penguji | PlotingController@plotingPenguji | isAdminProdi | admin super, admin fotokopi, prodi | LUAR-GRUP |
| 44 | web:251 | POST | /ploting/penguji/ujian | ploting.penguji.ujian | PlotingController@plotingPengujiUjian | isAdminProdi | admin super, admin fotokopi, prodi | LUAR-GRUP |
| 45 | web:256 | GET | /pendaftaran-admin | pendaftaran.admin | PendaftaranController@pendaftaranAdmin | isAdmin | admin super | LUAR-GRUP |
| 46 | web:257 | GET | /pendaftaran-mahasiswa | pendaftaran.mahasiswa | PendaftaranController@pendaftaranMahasiswa | isMahasiswa | mahasiswa | LUAR-GRUP |
| 47 | web:258 | GET | /pendaftaran/create | pendaftaran.create | PendaftaranController@create | isMahasiswa | mahasiswa | LUAR-GRUP |
| 48 | web:259 | GET | /pendaftaran/detail/{id} |  | PendaftaranController@pendaftaranDetail | isMahasiswa | mahasiswa | LUAR-GRUP |
| 49 | web:260 | GET | /pendaftaran/review/{id} |  | PendaftaranController@pendaftaranReview | isAdmin | admin super | LUAR-GRUP |
| 50 | web:261 | POST | /pendaftaran/store | pendaftaran.store | PendaftaranController@store | isMahasiswa | mahasiswa | LUAR-GRUP |
| 51 | web:262 | GET | /pendaftaran/edit/{id} |  | PendaftaranController@edit | isMahasiswa | mahasiswa | LUAR-GRUP |
| 52 | web:263 | POST | /pendaftaran/update | pendaftaran.update | PendaftaranController@update | isMahasiswa | mahasiswa | LUAR-GRUP |
| 53 | web:264 | POST | /pendaftaran/delete | pendaftaran.delete | PendaftaranController@delete | isMahasiswa | mahasiswa | LUAR-GRUP |
| 54 | web:265 | POST | /pendaftaran/acc | pendaftaran.acc | PendaftaranController@accPendaftaran | isAdmin | admin super | LUAR-GRUP |
| 55 | web:266 | POST | /pendaftaran/revisi | pendaftaran.revisi | PendaftaranController@revisiPendaftaran | isAdmin | admin super | LUAR-GRUP |
| 56 | web:267 | POST | /pendaftaran/revisi/delete | pendaftaran.revisi.delete | PendaftaranController@deleteRevisiPendaftaran | isAdmin | admin super | LUAR-GRUP |
| 57 | web:268 | POST | /pendaftaran/cancel/acc | pendaftaran.cancel.acc | PendaftaranController@cancelAcc | isAdmin | admin super | LUAR-GRUP |
| 58 | web:269 | GET | /pendaftaran/disable/{id} | pendaftaran.disable | PendaftaranController@disablePendaftaran | isMahasiswa | mahasiswa | LUAR-GRUP |
| 59 | web:272 | POST | /bagian/store | bagian.store | BagianController@store | isAdmin | admin super | LUAR-GRUP |
| 60 | web:273 | POST | /bagian/update | bagian.update | BagianController@update | isAdmin | admin super | LUAR-GRUP |
| 61 | web:274 | POST | /bagian/delete | bagian.delete | BagianController@delete | isAdmin | admin super | LUAR-GRUP |
| 62 | web:275 | POST | /bagian/import | bagian.import | BagianController@import | isAdmin | admin super | LUAR-GRUP |
| 63 | web:276 | POST | /bagian/active | bagian.active | BagianController@bagianActive | isAdmin | admin super | LUAR-GRUP |
| 64 | web:277 | GET | /bagian/up/{id} | bagian.up | BagianController@up | isAdmin | admin super | LUAR-GRUP |
| 65 | web:278 | GET | /bagian/down/{id} | bagian.down | BagianController@down | isAdmin | admin super | METHOD-HILANG LUAR-GRUP |
| 66 | web:281 | GET | /bimbingan-prodi | bimbingan.prodi | BimbinganController@bimbinganProdi | isProdi | prodi | LUAR-GRUP |
| 67 | web:282 | GET | /bimbingan-dosen | bimbingan.dosen | BimbinganController@bimbinganDosen | isDosen | dosen | LUAR-GRUP |
| 68 | web:283 | GET | /bimbingan-dosen-progress | bimbingan.dosen.progress | BimbinganController@bimbinganDosenProgress | isDosen | dosen | LUAR-GRUP |
| 69 | web:284 | GET | /bimbingan-mahasiswa | bimbingan.mahasiswa | BimbinganController@bimbinganMahasiswa | isMahasiswa | mahasiswa | LUAR-GRUP |
| 70 | web:285 | GET | /bimbingan/create | bimbingan.create | BimbinganController@create | isMahasiswa | mahasiswa | LUAR-GRUP |
| 71 | web:286 | POST | /bimbingan/store | bimbingan.store | BimbinganController@store | isMahasiswa | mahasiswa | TERTIMPA LUAR-GRUP |
| 72 | web:287 | GET | /bimbingan/edit/{id} |  | BimbinganController@edit | isMahasiswa | mahasiswa | LUAR-GRUP |
| 73 | web:288 | POST | /bimbingan/update | bimbingan.update | BimbinganController@update | isMahasiswa | mahasiswa | LUAR-GRUP |
| 74 | web:289 | POST | /bimbingan/delete | bimbingan.delete | BimbinganController@delete | isMahasiswa | mahasiswa | LUAR-GRUP |
| 75 | web:290 | POST | /bimbingan/acc | bimbingan.acc | BimbinganController@accBimbingan | isDosen | dosen | LUAR-GRUP |
| 76 | web:291 | POST | /bimbingan/revisi/store | bimbingan.revisi.store | BimbinganController@revisiBimbingan | isDosen | dosen | LUAR-GRUP |
| 77 | web:292 | POST | /bimbingan/revisi/delete | bimbingan.revisi.delete | BimbinganController@deleteRevisiBimbingan | isDosen | dosen | LUAR-GRUP |
| 78 | web:293 | GET | /bimbingan/detail/{id} |  | BimbinganController@bimbinganDetail | isMahasiswa | mahasiswa | LUAR-GRUP |
| 79 | web:294 | GET | /bimbingan/review/{id} |  | BimbinganController@bimbinganReview | isDosen | dosen | LUAR-GRUP |
| 80 | web:295 | POST | /bimbingan/cancel/acc | bimbingan.cancel.acc | BimbinganController@cancelAcc | isDosen | dosen | LUAR-GRUP |
| 81 | web:296 | POST | /bimbingan/cancel/revisi | bimbingan.cancel.revisi | BimbinganController@cancelRevisi | isDosen | dosen | LUAR-GRUP |
| 82 | web:297 | GET | /bimbingan/review-prodi/{id} | bimbingan.review.prodi | BimbinganController@reviewProdi | isProdi | prodi | LUAR-GRUP |
| 83 | web:298 | GET | /bimbingan/review-admin/{id} | bimbingan.review.admin | BimbinganController@reviewAdmin | isAdmin | admin super | LUAR-GRUP |
| 84 | web:299 | GET | /bimbingan/rekap-dosen | bimbingan.rekap.dosen | BimbinganController@rekapDosen | isProdi | prodi | LUAR-GRUP |
| 85 | web:301 | GET | /bimbingan/input | bimbingan.admin.input | BimbinganController@bimbinganAdminInput | isAdmin | admin super | LUAR-GRUP |
| 86 | web:302 | GET | /bimbingan/input-prodi | bimbingan.prodi.input | BimbinganController@bimbinganAdminInput | isProdi | prodi | LUAR-GRUP |
| 87 | web:303 | GET | /bimbingan/input/{dosen_id}/{mahasiswa_id} | bimbingan.admin.input.create | BimbinganController@bimbinganAdminInputCreate | isAdminProdi | admin super, admin fotokopi, prodi | LUAR-GRUP |
| 88 | web:304 | GET | /bimbingan/input-prodi/{dosen_id}/{mahasiswa_id} | bimbingan.prodi.input.create | BimbinganController@bimbinganAdminInputCreate | isProdi | prodi | LUAR-GRUP |
| 89 | web:310 | POST | /bimbingan/store | bimbingan.admin.input.store | BimbinganController@bimbinganAdminInputStore | isAdminProdi | admin super, admin fotokopi, prodi | LUAR-GRUP |
| 90 | web:311 | POST | /bimbingan/store-prodi | bimbingan.prodi.input.store | BimbinganController@bimbinganAdminInputStore | isProdi | prodi | LUAR-GRUP |
| 91 | web:312 | GET | /bimbingan/acc-submit-manual/{id} | bimbingan.acc.submit.manual | BimbinganController@bimbinganAccManual | isAdminProdi | admin super, admin fotokopi, prodi | LUAR-GRUP |
| 92 | web:313 | PUT | /bimbingan/reject-submit-manual/{id} | bimbingan.reject.submit.manual | BimbinganController@bimbinganRejectManual | isAdminProdi | admin super, admin fotokopi, prodi | LUAR-GRUP |
| 93 | web:316 | GET | /seminar/review/{id} | seminar.review.admin | SeminarController@seminarReviewAdmin | isAdminProdi | admin super, admin fotokopi, prodi | LUAR-GRUP |
| 94 | web:317 | POST | /seminar/acc | seminar.acc | SeminarController@accSeminar | isAdminProdi | admin super, admin fotokopi, prodi | LUAR-GRUP |
| 95 | web:318 | POST | /seminar/revisi | seminar.revisi | SeminarController@revisiSeminar | isAdminProdi | admin super, admin fotokopi, prodi | LUAR-GRUP |
| 96 | web:319 | POST | /seminar/cancel-acc | seminar.cancel.acc | SeminarController@cancelAcc | isAdminProdi | admin super, admin fotokopi, prodi | LUAR-GRUP |
| 97 | web:320 | POST | /seminar/revisi/delete | seminar.revisi.delete | SeminarController@deleteRevisi | isAdminProdi | admin super, admin fotokopi, prodi | LUAR-GRUP |
| 98 | web:321 | POST | /seminar/set/date-exam | seminar.set.date.exam | SeminarController@setDateExam | isAdminProdi | admin super, admin fotokopi, prodi | LUAR-GRUP |
| 99 | web:322 | GET | /seminar/rekap | seminar.rekap | SeminarController@rekapSeminar | isAdminProdi | admin super, admin fotokopi, prodi | LUAR-GRUP |
| 100 | web:325 | GET | /ujian/review/{id} | ujian.review.admin | UjianController@ujianReviewAdmin | isAdminProdi | admin super, admin fotokopi, prodi | LUAR-GRUP |
| 101 | web:326 | POST | /ujian/acc | ujian.acc | UjianController@accUjian | isAdminProdi | admin super, admin fotokopi, prodi | LUAR-GRUP |
| 102 | web:327 | POST | /ujian/revisi | ujian.revisi | UjianController@revisiUjian | isAdminProdi | admin super, admin fotokopi, prodi | LUAR-GRUP |
| 103 | web:328 | POST | /ujian/cancel-acc | ujian.cancel.acc | UjianController@cancelAcc | isAdminProdi | admin super, admin fotokopi, prodi | LUAR-GRUP |
| 104 | web:329 | POST | /ujian/revisi/delete | ujian.revisi.delete | UjianController@deleteRevisi | isAdminProdi | admin super, admin fotokopi, prodi | LUAR-GRUP |
| 105 | web:330 | POST | /ujian/set/date-exam | ujian.set.date.exam | UjianController@setDateExam | isAdminProdi | admin super, admin fotokopi, prodi | LUAR-GRUP |
| 106 | web:331 | GET | /ujian/rekap | ujian.rekap | UjianController@rekapujian | isAdminProdi | admin super, admin fotokopi, prodi | LUAR-GRUP |
| 107 | web:335 | GET | /seminar-mahasiswa | seminar.mahasiswa | SeminarController@seminarMahasiswa | isMahasiswa | mahasiswa |  |
| 108 | web:336 | GET | /seminar/create | seminar.create | SeminarController@create | isMahasiswa | mahasiswa |  |
| 109 | web:337 | GET | /seminar/edit/{id} | seminar.edit | SeminarController@edit | isMahasiswa | mahasiswa |  |
| 110 | web:338 | GET | /seminar/detail/{id} | seminar.detail | SeminarController@detail | isMahasiswa | mahasiswa |  |
| 111 | web:339 | GET | /seminar/reviews/{id} | seminar.reviews | SeminarController@seminarReviews | isMahasiswa | mahasiswa |  |
| 112 | web:340 | POST | /seminar/store | seminar.store | SeminarController@store | isMahasiswa | mahasiswa |  |
| 113 | web:341 | PUT | /seminar/update/{id} | seminar.update | SeminarController@update | isMahasiswa | mahasiswa |  |
| 114 | web:342 | GET | /seminar/edit/proposal/{id} | seminar.edit.proposal | SeminarController@editProposal | isMahasiswa | mahasiswa |  |
| 115 | web:343 | PUT | /seminar/update/proposal/{id} | seminar.update.proposal | SeminarController@updateProposal | isMahasiswa | mahasiswa |  |
| 116 | web:344 | POST | /seminar/delete | seminar.delete | SeminarController@delete | isMahasiswa | mahasiswa |  |
| 117 | web:345 | GET | /review/seminar/edit/{id} | review.seminar.edit | ReviewSeminarController@edit | isMahasiswa | mahasiswa |  |
| 118 | web:346 | POST | /review/seminar/update | review.seminar.update | ReviewSeminarController@update | isMahasiswa | mahasiswa |  |
| 119 | web:347 | GET | /review/seminar/submit-acc-manual/{id} | review.seminar.submit.acc.manual | ReviewSeminarController@submitManual | isMahasiswa | mahasiswa |  |
| 120 | web:348 | PUT | /review/seminar/submit-acc-manual/{id} | review.seminar.submit.acc.manual.store | ReviewSeminarController@submitManualStore | isMahasiswa | mahasiswa |  |
| 121 | web:351 | GET | /ujian-mahasiswa | ujian.mahasiswa | UjianController@ujianMahasiswa | isMahasiswa | mahasiswa |  |
| 122 | web:352 | GET | /ujian/create | ujian.create | UjianController@create | isMahasiswa | mahasiswa |  |
| 123 | web:353 | POST | /ujian/store | ujian.store | UjianController@store | isMahasiswa | mahasiswa |  |
| 124 | web:354 | GET | /ujian/detail/{id} | ujian.detail | UjianController@detail | isMahasiswa | mahasiswa |  |
| 125 | web:355 | GET | /ujian/edit/{id} | ujian.edit | UjianController@edit | isMahasiswa | mahasiswa |  |
| 126 | web:356 | PUT | /ujian/update/{id} | ujian.update | UjianController@update | isMahasiswa | mahasiswa |  |
| 127 | web:357 | DELETE | /ujian/delete/{id} | ujian.delete | UjianController@delete | isMahasiswa | mahasiswa | METHOD-HILANG |
| 128 | web:358 | GET | /ujian/reviews/{id} | ujian.reviews | UjianController@ujianReviews | isMahasiswa | mahasiswa |  |
| 129 | web:359 | GET | /review/ujian/edit/{id} | review.ujian.edit | ReviewUjianController@edit | isMahasiswa | mahasiswa |  |
| 130 | web:360 | POST | /review/ujian/update | review.ujian.update | ReviewUjianController@update | isMahasiswa | mahasiswa |  |
| 131 | web:361 | GET | /ujian/edit/proposal/{id} | ujian.edit.proposal | UjianController@editProposal | isMahasiswa | mahasiswa |  |
| 132 | web:362 | PUT | /ujian/update/proposal/{id} | ujian.update.proposal | UjianController@updateProposal | isMahasiswa | mahasiswa |  |
| 133 | web:363 | GET | /review/ujian/submit-acc-manual/{id} | review.ujian.submit.acc.manual | ReviewUjianController@submitManual | isMahasiswa | mahasiswa |  |
| 134 | web:364 | PUT | /review/ujian/submit-acc-manual/{id} | review.ujian.submit.acc.manual.store | ReviewUjianController@submitManualStore | isMahasiswa | mahasiswa |  |
| 135 | web:366 | GET | /bimbingan/submit-acc-manual/{id} | bimbingan.submit.acc.manual | BimbinganController@submitAccManual | isMahasiswa | mahasiswa |  |
| 136 | web:367 | POST | /bimbingan/submit-acc-manual-store | bimbingan.submit.acc.manual.store | BimbinganController@submitAccManualStore | isMahasiswa | mahasiswa |  |
| 137 | web:372 | GET | /seminar-admin | seminar.admin | SeminarController@seminarAdmin | isAdmin | admin super |  |
| 138 | web:375 | GET | /ujian-admin | ujian.admin | UjianController@ujianAdmin | isAdmin | admin super |  |
| 139 | web:378 | POST | /dosen-prodi/import | dosen.prodi.import | DosenProdiController@import | isAdmin | admin super |  |
| 140 | web:379 | PUT | /dosen-prodi/update/{dosen} | dosen.prodi.update | DosenProdiController@update | isAdmin | admin super |  |
| 141 | web:382 | GET | /admin/account | admin.account | AdminController@account | isAdmin | admin super |  |
| 142 | web:383 | PUT | /admin/account/{id} | admin.account.update | AdminController@accountUpdate | isAdmin | admin super |  |
| 143 | web:386 | GET | /bimbingan/canceled/{id} | bimbingan.canceled | BimbinganController@bimbinganCanceled | isAdmin | admin super |  |
| 144 | web:391 | GET | /seminar-dosen | seminar.dosen | SeminarController@seminarDosen | isDosen | dosen |  |
| 145 | web:392 | GET | /review/seminar/{id} | review.seminar.dosen | ReviewSeminarController@reviewDosen | isDosen | dosen |  |
| 146 | web:393 | POST | /review/seminar/revisi/store | review.seminar.revisi.store | ReviewSeminarController@revisiStore | isDosen | dosen |  |
| 147 | web:394 | POST | /review/seminar/revisi/delete | review.seminar.revisi.delete | ReviewSeminarController@revisiDelete | isDosen | dosen |  |
| 148 | web:395 | POST | /review/seminar/acc | review.seminar.acc | ReviewSeminarController@reviewAcc | isDosen | dosen |  |
| 149 | web:396 | POST | /review/seminar/nilai | review.seminar.nilai | ReviewSeminarController@reviewNilai | isDosen | dosen |  |
| 150 | web:397 | POST | /review/seminar/cancel/acc | review.seminar.cancel.acc | ReviewSeminarController@reviewCancelAcc | isDosen | dosen |  |
| 151 | web:400 | GET | /ujian-dosen | ujian.dosen | UjianController@ujianDosen | isDosen | dosen |  |
| 152 | web:401 | GET | /review/ujian/{id} | review.ujian.dosen | ReviewUjianController@reviewDosen | isDosen | dosen |  |
| 153 | web:402 | POST | /review/ujian/revisi/store | review.ujian.revisi.store | ReviewUjianController@revisiStore | isDosen | dosen |  |
| 154 | web:403 | POST | /review/ujian/revisi/delete | review.ujian.revisi.delete | ReviewUjianController@revisiDelete | isDosen | dosen |  |
| 155 | web:404 | POST | /review/ujian/acc | review.ujian.acc | ReviewUjianController@reviewAcc | isDosen | dosen |  |
| 156 | web:405 | POST | /review/ujian/nilai | review.ujian.nilai | ReviewUjianController@reviewNilai | isDosen | dosen |  |
| 157 | web:406 | POST | /review/ujian/cancel/acc | review.ujian.cancel.acc | ReviewUjianController@reviewCancelAcc | isDosen | dosen |  |
| 158 | web:409 | GET | /dosen/account | dosen.account | DosenController@account | isDosen | dosen |  |
| 159 | web:410 | PUT | /dosen/account/{id} | dosen.account.update | DosenController@accountUpdate | isDosen | dosen |  |
| 160 | web:415 | GET | /seminar-prodi | seminar.prodi | SeminarController@seminarProdi | isProdi | prodi |  |
| 161 | web:416 | GET | /seminar/detail-prodi/{id} | seminar.prodi.detail | SeminarController@seminarProdiDetail | isProdi | prodi |  |
| 162 | web:417 | POST | /review/seminar/acc-prodi | review.seminar.acc.prodi | ReviewSeminarController@reviewAcc | isProdi | prodi |  |
| 163 | web:418 | POST | /seminar/update-status | seminar.update.status | SeminarController@updateStatus | isProdi | prodi |  |
| 164 | web:419 | POST | /review/seminar/update-nilai | review.update.nilai | ReviewSeminarController@updateNilai | isProdi | prodi |  |
| 165 | web:422 | GET | /ujian-prodi | ujian.prodi | UjianController@ujianProdi | isProdi | prodi |  |
| 166 | web:423 | GET | /ujian/detail-prodi/{id} | ujian.prodi.detail | UjianController@ujianProdiDetail | isProdi | prodi |  |
| 167 | web:424 | POST | /review/ujian/acc-prodi | review.ujian.acc.prodi | ReviewUjianController@reviewAcc | isProdi | prodi |  |
| 168 | web:425 | POST | /ujian/update-status | ujian.update.status | UjianController@updateStatus | isProdi | prodi |  |
| 169 | web:426 | POST | /review/ujian/update-nilai | review.update.nilai.ujian | ReviewUjianController@updateNilai | isProdi | prodi |  |
| 170 | web:429 | GET | /prodi/account | prodi.account | ProdiController@account | isProdi | prodi |  |
| 171 | web:430 | PUT | /prodi/account/{id} | prodi.account.update | ProdiController@accountUpdate | isProdi | prodi |  |
| 172 | web:440 | POST | /prodi/store | prodi.store | KP\ProdiController@store | isAdmin | admin super | LUAR-GRUP |
| 173 | web:441 | POST | /prodi/import | prodi.import | KP\ProdiController@import | isAdmin | admin super | LUAR-GRUP |
| 174 | web:444 | GET | /prodi/presentase-nilai/{id} | prodi.presentase.nilai | ProdiController@presentaseNilai | isAdmin | admin super | LUAR-GRUP |
| 175 | web:445 | POST | /prodi/presentase-nilai/store | prodi.presentase.nilai.store | ProdiController@presentaseNilaiStore | isAdmin | admin super | LUAR-GRUP |
| 176 | web:446 | GET | /prodi/reset-password/{id} | prodi.reset.password | KP\ProdiController@resetPassword | isAdmin | admin super | TERTIMPA NAMA-GANDA LUAR-GRUP |
| 177 | web:448 | POST | /mahasiswa/store | mahasiswa.store | KP\MahasiswaController@store | isAdmin | admin super | LUAR-GRUP |
| 178 | web:449 | POST | /mahasiswa/import | mahasiswa.import | KP\MahasiswaController@import | isAdmin | admin super | LUAR-GRUP |
| 179 | web:450 | POST | /mahasiswa/detail/import | mahasiswa.detail.import | KP\MahasiswaController@importDetail | isAdmin | admin super | LUAR-GRUP |
| 180 | web:451 | GET | /mahasiswa/reset-password/{id} | mahasiswa.reset.password | KP\MahasiswaController@resetPassword | isAdmin | admin super | TERTIMPA NAMA-GANDA LUAR-GRUP |
| 181 | web:453 | POST | /dosen/store | dosen.store | KP\DosenController@store | isAdmin | admin super | LUAR-GRUP |
| 182 | web:454 | PUT | /dosen/{id} | dosen.update | KP\DosenController@update | isAdmin | admin super | LUAR-GRUP |
| 183 | web:455 | POST | /dosen/import | dosen.import | KP\DosenController@import | isAdmin | admin super | LUAR-GRUP |
| 184 | web:456 | GET | /dosen/reset-password/{id} | dosen.reset.password | KP\DosenController@resetPassword | isAdmin | admin super | TERTIMPA NAMA-GANDA LUAR-GRUP |
| 185 | web:457 | GET | /dosen/change-manual/{id} | dosen.change.manual | KP\DosenController@changeManual | isAdmin | admin super | LUAR-GRUP |
| 186 | web:459 | POST | /fakultas/store | fakultas.store | KP\FakultasController@store | isAdmin | admin super | METHOD-HILANG LUAR-GRUP |
| 187 | web:460 | POST | /fakultas/import | fakultas.import | KP\FakultasController@import | isAdmin | admin super | LUAR-GRUP |
| 188 | web:461 | POST | /fakultas/update | fakultas.update | KP\FakultasController@update | isAdmin | admin super | LUAR-GRUP |
| 189 | web:462 | POST | /fakultas/add/prodi | fakultas.add.prodi | KP\FakultasController@addProdi | isAdmin | admin super | LUAR-GRUP |
| 190 | web:463 | POST | /fakultas/delete/prodi | fakultas.delete.prodi | KP\FakultasController@deleteProdi | isAdmin | admin super | LUAR-GRUP |
| 191 | web:467 | GET | /prodis | prodis | Closure | isAdmin | admin super | LUAR-GRUP |
| 192 | web:471 | GET | /prodi/{id} |  | Closure | isAdmin | admin super | LUAR-GRUP |
| 193 | web:475 | GET | /mahasiswas | mahasiswas | Closure | isAdmin | admin super | LUAR-GRUP |
| 194 | web:479 | GET | /dosens | dosens | Closure | isAdmin | admin super | LUAR-GRUP |
| 195 | web:483 | GET | /dosen/{id} | dosen.edit | Closure | isAdmin | admin super | LUAR-GRUP |
| 196 | web:487 | GET | /fakultas | fakultas | Closure | isAdmin | admin super | LUAR-GRUP |
| 197 | web:491 | GET | /fakultas/setting/{fakultas} |  | Closure | isAdmin | admin super | LUAR-GRUP |
| 198 | web:500 | GET | /prodi/presentase-nilai-kp/{id} | prodi.presentase.nilai.kp | KP\ProdiController@presentaseNilai | isAdmin | admin super | LUAR-GRUP |
| 199 | web:501 | POST | /prodi/presentase-nilai-kp/store | prodi.presentase.nilai.kp.store | KP\ProdiController@presentaseNilaiStore | isAdmin | admin super | LUAR-GRUP |
| 200 | web:504 | GET | /mahasiswa/profile | profile | MahasiswaController@profile | isMahasiswa | mahasiswa | LUAR-GRUP |
| 201 | web:505 | GET | /mahasiswa/account | mahasiswa.account | MahasiswaController@account | isMahasiswa | mahasiswa | LUAR-GRUP |
| 202 | web:506 | PUT | /mahasiswa/account/{id} | mahasiswa.account.update | MahasiswaController@accountUpdate | isMahasiswa | mahasiswa | LUAR-GRUP |
| 203 | web:507 | POST | /profile/update | profile.update | MahasiswaController@update | isMahasiswa | mahasiswa | LUAR-GRUP |
| 204 | web:510 | GET | /himpunans | himpunans | KP\AdminController@himpunans | isAdmin | admin super | METHOD-HILANG LUAR-GRUP |
| 205 | web:513 | POST | /dekan/store | dekan.store | DekanController@store | isAdmin | admin super | LUAR-GRUP |
| 206 | web:514 | POST | /dekan/import | dekan.import | DekanController@import | isAdmin | admin super | LUAR-GRUP |
| 207 | web:515 | POST | /dekan/update | dekan.update | DekanController@update | isAdmin | admin super | LUAR-GRUP |
| 208 | web:516 | POST | /dekan/delete | dekan.delete | DekanController@delete | isAdmin | admin super | LUAR-GRUP |
| 209 | web:517 | POST | /dekan/enabled | dekan.enabled | DekanController@enabled | isAdmin | admin super | LUAR-GRUP |
| 210 | web:518 | POST | /dekan/disabled | dekan.disabled | DekanController@disabled | isAdmin | admin super | LUAR-GRUP |
| 211 | web:521 | GET | /dashboard-fotokopi | jilid.index | JilidController@index | isAdminFotokopi | admin super, admin fotokopi | LUAR-GRUP |
| 212 | web:522 | GET | /jilid/detail/{id} | jilid.detail | JilidController@detail | isAdminFotokopi | admin super, admin fotokopi | LUAR-GRUP |
| 213 | web:523 | GET | /jilid/detail-mahasiswa/{id} | jilid.detail.mahasiswa | JilidController@detailMahasiswa | isMahasiswa | mahasiswa | LUAR-GRUP |
| 214 | web:524 | PUT | /jilid/acc/{id} | jilid.acc | JilidController@acc | isAdminFotokopi | admin super, admin fotokopi | LUAR-GRUP |
| 215 | web:525 | GET | /jilid-mahasiswa | jilid.mahasiswa | JilidController@jilidMahasiswa | isMahasiswa | mahasiswa | LUAR-GRUP |
| 216 | web:526 | GET | /jilid/create | jilid.create | JilidController@create | isMahasiswa | mahasiswa | LUAR-GRUP |
| 217 | web:527 | POST | /jilid/store | jilid.store | JilidController@store | isMahasiswa | mahasiswa | LUAR-GRUP |
| 218 | web:528 | GET | /jilid/edit/{id} | jilid.edit | JilidController@edit | isMahasiswa | mahasiswa | LUAR-GRUP |
| 219 | web:529 | PUT | /jilid/update/{id} | jilid.update | JilidController@update | isMahasiswa | mahasiswa | LUAR-GRUP |
| 220 | web:530 | GET | /jilid/confirm-completed/{id} | jilid.confirm.completed | JilidController@confirmCompleted | isAdmin | admin super | LUAR-GRUP |
| 221 | web:533 | GET | /jilid-prodi | jilid.prodi.index | JilidController@prodiIndex | isProdi | prodi | LUAR-GRUP |
| 222 | web:534 | GET | /jilid-prodi/detail/{id} | jilid.prodi.detail | JilidController@prodiDetail | isProdi | prodi | LUAR-GRUP |
| 223 | web:538 | GET | /cetak/lembar-persetujuan-pembimbing-mahasiswa | cetak.lembar.persetujuan.mahasiswa | CetakController@cetakLembarPersetujuanMahasiswa | isLogin | mahasiswa, dosen, prodi, admin super, admin fotokopi |  |
| 224 | web:539 | GET | /cetak/lembar-pernyataan-keaslian | cetak.lembar.pernyataan.keaslian | CetakController@cetakLembarPernyataanKeaslian | isLogin | mahasiswa, dosen, prodi, admin super, admin fotokopi |  |
| 225 | web:540 | GET | /cetak/surat-tugas-bimbingan | cetak.surat.tugas.bimbingan | CetakController@cetakSuratTugasBimbinganMahasiswa | isLogin | mahasiswa, dosen, prodi, admin super, admin fotokopi |  |
| 226 | web:541 | GET | /cetak/surat-tugas-bimbingan/{pendaftaran} |  | CetakController@cetakSuratTugasBimbingan | isLogin | mahasiswa, dosen, prodi, admin super, admin fotokopi |  |
| 227 | web:542 | GET | /cetak/berita-acara-ujian-proposal/{seminar} | cetak.berita.acara.ujian.proposal | CetakController@cetakBeritaAcaraUjianProposal | isLogin | mahasiswa, dosen, prodi, admin super, admin fotokopi |  |
| 228 | web:543 | GET | /cetak/berita-acara-ujian-proposal-blank/{ujian_or_seminar}/{type} | cetak.berita.acara.ujian.proposal.blank | CetakController@cetakBeritaAcaraUjianProposalBlank | isLogin | mahasiswa, dosen, prodi, admin super, admin fotokopi |  |
| 229 | web:544 | GET | /cetak/berita-acara-ujian-pendadaran/{ujian} | cetak.berita.acara.ujian.pendadaran | CetakController@cetakBeritaAcaraUjianPendadaran | isLogin | mahasiswa, dosen, prodi, admin super, admin fotokopi | TERTIMPA NAMA-GANDA |
| 230 | web:545 | GET | /cetak/berita-acara-ujian-pendadaran/{ujian} | cetak.berita.acara.ujian.pendadaran | CetakController@cetakBeritaAcaraUjianPendadaran | isLogin | mahasiswa, dosen, prodi, admin super, admin fotokopi | NAMA-GANDA |
| 231 | web:546 | GET | /cetak/surat-riwayat-bimbingan-mahasiswa | cetak.riwayat.bimbingan.mahasiswa | CetakController@cetakRiwayatBimbinganMahasiswa | isLogin | mahasiswa, dosen, prodi, admin super, admin fotokopi |  |
| 232 | web:547 | GET | /cetak/surat-riwayat-bimbingan/{id} | cetak.riwayat.bimbingan | CetakController@cetakRiwayatBimbingan | isLogin | mahasiswa, dosen, prodi, admin super, admin fotokopi | METHOD-HILANG |
| 233 | web:548 | GET | /cetak/lembar-persetujuan/{type} | cetak.lembar.persetujuan | CetakController@cetakLembarPersetujuan | isLogin | mahasiswa, dosen, prodi, admin super, admin fotokopi |  |
| 234 | web:549 | GET | /cetak/lembar-pengesahan | cetak.lembar.pengesahan | CetakController@cetakLembarPengesahan | isLogin | mahasiswa, dosen, prodi, admin super, admin fotokopi |  |
| 235 | web:553 | GET | /public/riwayat-bimbingan/{id} | bimbingan.public | BimbinganController@public | - | publik | TANPA-MW-PERAN LUAR-GRUP |
| 236 | web:556 | GET | /logout/mahasiswa | logout.mahasiswa | Closure | - | publik | TANPA-MW-PERAN LUAR-GRUP |
| 237 | web:567 | GET | /logout/dosen | logout.dosen | Closure | - | publik | TANPA-MW-PERAN LUAR-GRUP |
| 238 | web:578 | GET | /logout/prodi | logout.prodi | Closure | - | publik | TANPA-MW-PERAN LUAR-GRUP |
| 239 | web:589 | GET | /logout/admin | logout.admin | Closure | - | publik | TANPA-MW-PERAN LUAR-GRUP |
| 240 | web:601 | GET | /back/dashboard | back.dashboard | Closure | - | publik | TANPA-MW-PERAN LUAR-GRUP |
| 241 | web:616 | GET | /mahasiswa/reset-password/{id} | mahasiswa.reset.password | MahasiswaController@resetPassword | isAdmin | admin super | NAMA-GANDA |
| 242 | web:617 | GET | /dosen/reset-password/{id} | dosen.reset.password | DosenController@resetPassword | isAdmin | admin super | NAMA-GANDA |
| 243 | web:618 | GET | /prodi/reset-password/{id} | prodi.reset.password | ProdiController@resetPassword | isAdmin | admin super | NAMA-GANDA |
| 244 | web:620 | GET | /laporan-bimbingan-mahasiswa | bimbingan.admin | BimbinganController@bimbinganAdmin | isAdmin | admin super |  |
| 245 | web:673 | GET | /dashboard-ta | dashboard.mahasiswa.ta | DashboardController@dashboardMahasiswaTA | isMahasiswa | mahasiswa | LUAR-GRUP |
| 246 | web:683 | GET | /kp/login/himpunan | kp.login.himpunan | KP\LoginController@loginHimpunan | - | publik | TANPA-MW-PERAN |
| 247 | web:684 | POST | /kp/login/himpunan | kp.cek.himpunan | KP\LoginController@cekHimpunan | throttle:5,1 | publik | TANPA-MW-PERAN |
| 248 | web:685 | GET | /kp/logout/himpunan | kp.logout.himpunan | KP\LoginController@logoutHimpunan | - | publik | TANPA-MW-PERAN |
| 249 | web:693 | GET | /kp/pilih-sistem | kp.pilih.sistem | KP\DashboardController@pilihSistem | isMahasiswa | mahasiswa |  |
| 250 | web:696 | GET | /kp/dashboard | kp.dashboard.mahasiswa | KP\DashboardController@dashboardMahasiswaKP | isMahasiswa | mahasiswa |  |
| 251 | web:699 | GET | /kp/mahasiswa/profile | kp.profile | KP\MahasiswaController@profile | isMahasiswa | mahasiswa |  |
| 252 | web:700 | POST | /kp/mahasiswa/profile/update | kp.profile.update | KP\MahasiswaController@update | isMahasiswa | mahasiswa |  |
| 253 | web:701 | GET | /kp/mahasiswa/account | kp.mahasiswa.account | KP\MahasiswaController@account | isMahasiswa | mahasiswa |  |
| 254 | web:702 | PUT | /kp/mahasiswa/account/{id} | kp.mahasiswa.account.update | KP\MahasiswaController@accountUpdate | isMahasiswa | mahasiswa |  |
| 255 | web:705 | GET | /kp/dashboard-admin | kp.dashboard.admin | KP\AdminController@dashboardAdmin | isAdmin | admin super |  |
| 256 | web:706 | GET | /kp/dashboard-prodi | kp.dashboard.prodi | KP\DashboardController@dashboardProdi | isProdi | prodi |  |
| 257 | web:707 | GET | /kp/dashboard-dosen | kp.dashboard.dosen | KP\DashboardController@dashboardDosen | isDosen | dosen |  |
| 258 | web:708 | GET | /kp/dashboard-himpunan | kp.dashboard.himpunan | KP\DashboardController@dashboardHimpunan | isHimpunan | himpunan |  |
| 259 | web:712 | GET | /kp/himpunan/account | kp.himpunan.account | KP\HimpunanController@account | isHimpunan | himpunan |  |
| 260 | web:713 | PUT | /kp/himpunan/account/{id} | kp.himpunan.account.update | KP\HimpunanController@accountUpdate | isHimpunan | himpunan |  |
| 261 | web:714 | GET | /kp/himpunan/seminar | kp.seminar.himpunan | KP\HimpunanController@seminarIndex | isHimpunan | himpunan |  |
| 262 | web:715 | GET | /kp/himpunan/seminar/review/{id} | kp.seminar.himpunan.review | KP\HimpunanController@seminarReview | isHimpunan | himpunan |  |
| 263 | web:716 | POST | /kp/himpunan/seminar/acc | kp.seminar.himpunan.acc | KP\HimpunanController@seminarAcc | isHimpunan | himpunan |  |
| 264 | web:717 | POST | /kp/himpunan/seminar/batal-acc | kp.seminar.himpunan.batal-acc | KP\HimpunanController@seminarBatalAcc | isHimpunan | himpunan |  |
| 265 | web:718 | POST | /kp/himpunan/seminar/revisi | kp.seminar.himpunan.revisi | KP\HimpunanController@seminarRevisi | isHimpunan | himpunan |  |
| 266 | web:719 | POST | /kp/himpunan/seminar/toggle-pendaftaran | kp.seminar.himpunan.toggle | KP\HimpunanController@togglePendaftaranSeminar | isHimpunan | himpunan |  |
| 267 | web:720 | GET | /kp/himpunan/jadwal | kp.jadwal.himpunan | KP\HimpunanController@jadwalIndex | isHimpunan | himpunan |  |
| 268 | web:721 | POST | /kp/himpunan/jadwal/create-sesi | kp.jadwal.himpunan.create | KP\HimpunanController@createSesi | isHimpunan | himpunan |  |
| 269 | web:722 | GET | /kp/himpunan/jadwal/sesi/{id} | kp.jadwal.himpunan.detail | KP\HimpunanController@detailSesi | isHimpunan | himpunan |  |
| 270 | web:723 | DELETE | /kp/himpunan/jadwal/sesi/{id} | kp.jadwal.himpunan.delete | KP\HimpunanController@deleteSesi | isHimpunan | himpunan |  |
| 271 | web:724 | POST | /kp/himpunan/jadwal/validasi-selesai | kp.jadwal.himpunan.validasi.selesai | KP\HimpunanController@validasiSelesaiSeminar | isHimpunan | himpunan |  |
| 272 | web:725 | POST | /kp/himpunan/seminar/validasi-revisi | kp.seminar.himpunan.validasi.revisi | KP\HimpunanController@validasiRevisiPasca | isHimpunan | himpunan |  |
| 273 | web:726 | POST | /kp/himpunan/seminar/finalisasi-nilai | kp.seminar.himpunan.finalisasi | KP\HimpunanController@finalisasiNilai | isHimpunan | himpunan |  |
| 274 | web:727 | POST | /kp/himpunan/seminar/input-nilai | kp.seminar.himpunan.input-nilai | KP\HimpunanController@inputNilaiManual | isHimpunan | himpunan |  |
| 275 | web:728 | GET | /kp/himpunan/seminar/rekap | kp.seminar.himpunan.rekap | KP\HimpunanController@rekapSeminar | isHimpunan | himpunan |  |
| 276 | web:729 | GET | /kp/himpunan/seminar/rekap-bulanan | kp.seminar.himpunan.rekap.bulanan | KP\HimpunanController@rekapSeminarBulanan | isHimpunan | himpunan |  |
| 277 | web:732 | GET | /kp/himpunan/payment | kp.payment.himpunan | KP\HimpunanController@paymentSettings | isHimpunan | himpunan |  |
| 278 | web:733 | POST | /kp/himpunan/payment/update | kp.payment.himpunan.update | KP\HimpunanController@updatePayment | isHimpunan | himpunan |  |
| 279 | web:736 | POST | /kp/himpunan/payment/metode/store | kp.payment.metode.store | KP\HimpunanController@storeMetodePembayaran | isHimpunan | himpunan |  |
| 280 | web:737 | DELETE | /kp/himpunan/payment/metode/{id} | kp.payment.metode.delete | KP\HimpunanController@deleteMetodePembayaran | isHimpunan | himpunan |  |
| 281 | web:741 | GET | /kp/pengajuan-admin | kp.pengajuan.admin | KP\PengajuanController@pengajuanAdmin | isAdmin | admin super |  |
| 282 | web:742 | GET | /kp/pengajuan-prodi | kp.pengajuan.prodi | KP\PengajuanController@pengajuanProdi | isProdi | prodi |  |
| 283 | web:743 | GET | /kp/pengajuan-mahasiswa | kp.pengajuan.mahasiswa | KP\PengajuanController@pengajuanMahasiswa | isMahasiswa | mahasiswa |  |
| 284 | web:744 | GET | /kp/pengajuan/create | kp.pengajuan.create | KP\PengajuanController@create | isMahasiswa | mahasiswa |  |
| 285 | web:745 | POST | /kp/pengajuan/store | kp.pengajuan.store | KP\PengajuanController@store | isMahasiswa | mahasiswa |  |
| 286 | web:746 | GET | /kp/pengajuan/edit/{id} | kp.pengajuan.edit | KP\PengajuanController@edit | isMahasiswa | mahasiswa |  |
| 287 | web:747 | POST | /kp/pengajuan/update | kp.pengajuan.update | KP\PengajuanController@update | isMahasiswa | mahasiswa |  |
| 288 | web:748 | POST | /kp/pengajuan/delete | kp.pengajuan.delete | KP\PengajuanController@delete | isMahasiswa | mahasiswa |  |
| 289 | web:749 | POST | /kp/pengajuan/acc | kp.pengajuan.acc | KP\PengajuanController@accPengajuan | isProdi | prodi |  |
| 290 | web:750 | POST | /kp/pengajuan/catatan | kp.pengajuan.catatan | KP\PengajuanController@catatanPengajuan | isProdi | prodi |  |
| 291 | web:751 | POST | /kp/pengajuan/revisi | kp.pengajuan.revisi | KP\PengajuanController@revisiPengajuan | isProdi | prodi |  |
| 292 | web:752 | POST | /kp/pengajuan/revisi/delete | kp.pengajuan.revisi.delete | KP\PengajuanController@deleteRevisiPengajuan | isProdi | prodi |  |
| 293 | web:753 | POST | /kp/pengajuan/tolak | kp.pengajuan.tolak | KP\PengajuanController@tolakPengajuan | isProdi | prodi |  |
| 294 | web:754 | GET | /kp/pengajuan/detail/{id} | kp.pengajuan.detail | KP\PengajuanController@pengajuanDetail | isMahasiswa | mahasiswa |  |
| 295 | web:755 | GET | /kp/pengajuan/review/{id} | kp.pengajuan.review | KP\PengajuanController@pengajuanReview | isProdi | prodi |  |
| 296 | web:756 | GET | /kp/pengajuan/review-admin/{id} | kp.pengajuan.review.admin | KP\PengajuanController@pengajuanReviewAdmin | isAdmin | admin super |  |
| 297 | web:757 | POST | /kp/pengajuan/cancel/acc | kp.pengajuan.cancel.acc | KP\PengajuanController@cancelAcc | isProdi | prodi |  |
| 298 | web:758 | POST | /kp/pengajuan/cancel/tolak | kp.pengajuan.cancel.tolak | KP\PengajuanController@cancelTolak | isProdi | prodi |  |
| 299 | web:759 | PUT | /kp/pengajuan/edit/judul/{id} | kp.pengajuan.edit.judul | KP\PengajuanController@editJudulPengajuan | isProdi | prodi |  |
| 300 | web:762 | POST | /kp/ploting/pembimbing | kp.ploting.pembimbing | KP\PlotingController@plotingPembimbing | isProdi | prodi |  |
| 301 | web:763 | POST | /kp/ploting/penguji | kp.ploting.penguji | KP\PlotingController@plotingPenguji | isAdminProdi | admin super, admin fotokopi, prodi |  |
| 302 | web:766 | GET | /kp/pendaftaran-admin | kp.pendaftaran.admin | KP\PendaftaranController@pendaftaranAdmin | isAdmin | admin super |  |
| 303 | web:767 | GET | /kp/pendaftaran-mahasiswa | kp.pendaftaran.mahasiswa | KP\PendaftaranController@pendaftaranMahasiswa | isMahasiswa | mahasiswa |  |
| 304 | web:768 | GET | /kp/pendaftaran/create | kp.pendaftaran.create | KP\PendaftaranController@create | isMahasiswa | mahasiswa |  |
| 305 | web:769 | GET | /kp/pendaftaran/detail/{id} | kp.pendaftaran.detail | KP\PendaftaranController@pendaftaranDetail | isMahasiswa | mahasiswa |  |
| 306 | web:770 | GET | /kp/pendaftaran/review/{id} | kp.pendaftaran.review | KP\PendaftaranController@pendaftaranReview | isAdmin | admin super |  |
| 307 | web:771 | POST | /kp/pendaftaran/store | kp.pendaftaran.store | KP\PendaftaranController@store | isMahasiswa | mahasiswa |  |
| 308 | web:772 | GET | /kp/pendaftaran/edit/{id} | kp.pendaftaran.edit | KP\PendaftaranController@edit | isMahasiswa | mahasiswa |  |
| 309 | web:773 | POST | /kp/pendaftaran/update | kp.pendaftaran.update | KP\PendaftaranController@update | isMahasiswa | mahasiswa |  |
| 310 | web:774 | POST | /kp/pendaftaran/delete | kp.pendaftaran.delete | KP\PendaftaranController@delete | isMahasiswa | mahasiswa |  |
| 311 | web:775 | POST | /kp/pendaftaran/acc | kp.pendaftaran.acc | KP\PendaftaranController@accPendaftaran | isAdmin | admin super |  |
| 312 | web:776 | POST | /kp/pendaftaran/revisi | kp.pendaftaran.revisi | KP\PendaftaranController@revisiPendaftaran | isAdmin | admin super |  |
| 313 | web:777 | POST | /kp/pendaftaran/revisi/delete | kp.pendaftaran.revisi.delete | KP\PendaftaranController@deleteRevisiPendaftaran | isAdmin | admin super |  |
| 314 | web:778 | POST | /kp/pendaftaran/cancel/acc | kp.pendaftaran.cancel.acc | KP\PendaftaranController@cancelAcc | isAdmin | admin super |  |
| 315 | web:779 | GET | /kp/pendaftaran/disable/{id} | kp.pendaftaran.disable | KP\PendaftaranController@disablePendaftaran | isMahasiswa | mahasiswa |  |
| 316 | web:782 | GET | /kp/bimbingan-prodi | kp.bimbingan.prodi | KP\BimbinganController@bimbinganProdi | isProdi | prodi |  |
| 317 | web:783 | GET | /kp/bimbingan-dosen | kp.bimbingan.dosen | KP\BimbinganController@bimbinganDosen | isDosen | dosen |  |
| 318 | web:784 | GET | /kp/bimbingan-dosen-progress | kp.bimbingan.dosen.progress | KP\BimbinganController@bimbinganDosenProgress | isDosen | dosen |  |
| 319 | web:785 | GET | /kp/bimbingan-mahasiswa | kp.bimbingan.mahasiswa | KP\BimbinganController@bimbinganMahasiswa | isMahasiswa | mahasiswa |  |
| 320 | web:786 | GET | /kp/bimbingan/create | kp.bimbingan.create | KP\BimbinganController@create | isMahasiswa | mahasiswa |  |
| 321 | web:787 | GET | /kp/bimbingan/create-manual | kp.bimbingan.create.manual | KP\BimbinganController@createManual | isMahasiswa | mahasiswa |  |
| 322 | web:788 | POST | /kp/bimbingan/store-manual | kp.bimbingan.store.manual | KP\BimbinganController@storeManual | isMahasiswa | mahasiswa |  |
| 323 | web:789 | POST | /kp/bimbingan/store | kp.bimbingan.store | KP\BimbinganController@store | isMahasiswa | mahasiswa |  |
| 324 | web:790 | GET | /kp/bimbingan/edit/{id} | kp.bimbingan.edit | KP\BimbinganController@edit | isMahasiswa | mahasiswa |  |
| 325 | web:791 | POST | /kp/bimbingan/update | kp.bimbingan.update | KP\BimbinganController@update | isMahasiswa | mahasiswa |  |
| 326 | web:792 | POST | /kp/bimbingan/delete | kp.bimbingan.delete | KP\BimbinganController@delete | isMahasiswa | mahasiswa |  |
| 327 | web:793 | POST | /kp/bimbingan/acc | kp.bimbingan.acc | KP\BimbinganController@accBimbingan | isDosen | dosen |  |
| 328 | web:794 | POST | /kp/bimbingan/revisi/store | kp.bimbingan.revisi.store | KP\BimbinganController@revisiBimbingan | isDosen | dosen |  |
| 329 | web:795 | POST | /kp/bimbingan/revisi/delete | kp.bimbingan.revisi.delete | KP\BimbinganController@deleteRevisiBimbingan | isDosen | dosen |  |
| 330 | web:796 | GET | /kp/bimbingan/detail/{id} | kp.bimbingan.detail | KP\BimbinganController@bimbinganDetail | isMahasiswa | mahasiswa |  |
| 331 | web:797 | GET | /kp/bimbingan/submit-acc-manual/{id} | kp.bimbingan.submit.acc.manual | KP\BimbinganController@submitAccManual | isMahasiswa | mahasiswa |  |
| 332 | web:798 | POST | /kp/bimbingan/submit-acc-manual-store | kp.bimbingan.submit.acc.manual.store | KP\BimbinganController@submitAccManualStore | isMahasiswa | mahasiswa |  |
| 333 | web:799 | GET | /kp/bimbingan/review/{id} | kp.bimbingan.review | KP\BimbinganController@bimbinganReview | isDosen | dosen |  |
| 334 | web:802 | GET | /kp/bimbingan-offline/create | kp.bimbingan-offline.create | KP\BimbinganController@createOffline | isMahasiswa | mahasiswa |  |
| 335 | web:803 | POST | /kp/bimbingan-offline/store | kp.bimbingan-offline.store | KP\BimbinganController@storeOffline | isMahasiswa | mahasiswa |  |
| 336 | web:804 | GET | /kp/bimbingan-offline/detail/{id} | kp.bimbingan-offline.detail | KP\BimbinganController@detailOffline | isMahasiswa | mahasiswa |  |
| 337 | web:805 | POST | /kp/bimbingan-offline/verify | kp.bimbingan-offline.verify | KP\BimbinganController@verifyOffline | isProdi | prodi |  |
| 338 | web:806 | POST | /kp/bimbingan-offline/reject | kp.bimbingan-offline.reject | KP\BimbinganController@rejectOffline | isProdi | prodi |  |
| 339 | web:807 | POST | /kp/bimbingan/cancel/acc | kp.bimbingan.cancel.acc | KP\BimbinganController@cancelAcc | isDosen | dosen |  |
| 340 | web:808 | POST | /kp/bimbingan/cancel/revisi | kp.bimbingan.cancel.revisi | KP\BimbinganController@cancelRevisi | isDosen | dosen |  |
| 341 | web:809 | GET | /kp/bimbingan/review-prodi/{id} | kp.bimbingan.review.prodi | KP\BimbinganController@reviewProdi | isProdi | prodi |  |
| 342 | web:810 | GET | /kp/bimbingan/review-admin/{id} | kp.bimbingan.review.admin | KP\BimbinganController@reviewAdmin | isAdmin | admin super |  |
| 343 | web:811 | GET | /kp/bimbingan/rekap-dosen | kp.bimbingan.rekap.dosen | KP\BimbinganController@rekapDosen | isProdi | prodi |  |
| 344 | web:812 | GET | /kp/bimbingan-admin | kp.bimbingan.admin | KP\BimbinganController@bimbinganAdmin | isAdmin | admin super |  |
| 345 | web:813 | GET | /kp/bimbingan/input-admin | kp.bimbingan.admin.input | KP\BimbinganController@bimbinganAdminInput | isAdmin | admin super |  |
| 346 | web:814 | GET | /kp/bimbingan/input-prodi | kp.bimbingan.prodi.input | KP\BimbinganController@bimbinganAdminInput | isProdi | prodi |  |
| 347 | web:815 | GET | /kp/bimbingan/input/{dosen_id}/{mahasiswa_id} | kp.bimbingan.admin.input.create | KP\BimbinganController@bimbinganAdminInputCreate | isAdminProdi | admin super, admin fotokopi, prodi |  |
| 348 | web:816 | GET | /kp/bimbingan/input-prodi/{dosen_id}/{mahasiswa_id} | kp.bimbingan.prodi.input.create | KP\BimbinganController@bimbinganAdminInputCreate | isProdi | prodi |  |
| 349 | web:817 | POST | /kp/bimbingan/input/store | kp.bimbingan.admin.input.store | KP\BimbinganController@bimbinganAdminInputStore | isAdminProdi | admin super, admin fotokopi, prodi |  |
| 350 | web:818 | POST | /kp/bimbingan/acc-prodi | kp.bimbingan.acc.prodi | KP\BimbinganController@accBimbinganProdi | isAdminProdi | admin super, admin fotokopi, prodi |  |
| 351 | web:819 | POST | /kp/bimbingan/revisi-prodi | kp.bimbingan.revisi.prodi | KP\BimbinganController@revisiBimbinganProdi | isAdminProdi | admin super, admin fotokopi, prodi |  |
| 352 | web:822 | GET | /kp/bimbingan/input-ta | kp.bimbingan.admin.input.ta | KP\AdminController@bimbinganInput | isAdmin | admin super |  |
| 353 | web:823 | GET | /kp/bimbingan/input-ta/{dosen_id}/{mahasiswa_id} | kp.bimbingan.admin.input.create.ta | KP\AdminController@bimbinganInputCreate | isAdmin | admin super |  |
| 354 | web:824 | POST | /kp/bimbingan/input-ta/store | kp.bimbingan.admin.input.store.ta | KP\AdminController@bimbinganInputStore | isAdmin | admin super |  |
| 355 | web:828 | GET | /kp/bimbingan-manual/create/{bimbingan_id} | kp.bimbingan-manual.create | KP\BimbinganManualController@create | isMahasiswa | mahasiswa |  |
| 356 | web:829 | POST | /kp/bimbingan-manual/store | kp.bimbingan-manual.store | KP\BimbinganManualController@store | isMahasiswa | mahasiswa |  |
| 357 | web:830 | GET | /kp/bimbingan-manual/detail/{id} | kp.bimbingan-manual.detail | KP\BimbinganManualController@detail | isMahasiswa | mahasiswa |  |
| 358 | web:834 | GET | /kp/bimbingan-manual/review | kp.bimbingan-manual.review | KP\BimbinganManualController@reviewIndex | isAdminProdi | admin super, admin fotokopi, prodi |  |
| 359 | web:835 | GET | /kp/bimbingan-manual/review/{id} | kp.bimbingan-manual.review.detail | KP\BimbinganManualController@reviewDetail | isAdminProdi | admin super, admin fotokopi, prodi |  |
| 360 | web:836 | POST | /kp/bimbingan-manual/acc | kp.bimbingan-manual.acc | KP\BimbinganManualController@acc | isAdminProdi | admin super, admin fotokopi, prodi |  |
| 361 | web:837 | POST | /kp/bimbingan-manual/revisi | kp.bimbingan-manual.revisi | KP\BimbinganManualController@revisi | isAdminProdi | admin super, admin fotokopi, prodi |  |
| 362 | web:838 | POST | /kp/bimbingan-manual/acc-prodi | kp.bimbingan-manual.acc.prodi | KP\BimbinganManualController@acc | isAdminProdi | admin super, admin fotokopi, prodi |  |
| 363 | web:839 | POST | /kp/bimbingan-manual/cancel-acc | kp.bimbingan-manual.cancel-acc | KP\BimbinganManualController@cancelAcc | isAdminProdi | admin super, admin fotokopi, prodi |  |
| 364 | web:844 | GET | /kp/seminar/review/{id} | kp.seminar.review.admin | KP\SeminarController@seminarReviewAdmin | isAdminProdi | admin super, admin fotokopi, prodi |  |
| 365 | web:845 | GET | /kp/seminar/rekap | kp.seminar.rekap | KP\SeminarController@rekapSeminar | isAdminProdi | admin super, admin fotokopi, prodi |  |
| 366 | web:849 | GET | /kp/seminar-mahasiswa | kp.seminar.mahasiswa | KP\SeminarController@seminarMahasiswa | isMahasiswa | mahasiswa |  |
| 367 | web:850 | GET | /kp/seminar/create | kp.seminar.create | KP\SeminarController@create | isMahasiswa | mahasiswa |  |
| 368 | web:851 | GET | /kp/seminar/edit/{id} | kp.seminar.edit | KP\SeminarController@edit | isMahasiswa | mahasiswa |  |
| 369 | web:852 | GET | /kp/seminar/detail/{id} | kp.seminar.detail | KP\SeminarController@detail | isMahasiswa | mahasiswa |  |
| 370 | web:853 | GET | /kp/seminar/reviews/{id} | kp.seminar.reviews | KP\SeminarController@seminarReviews | isMahasiswa | mahasiswa |  |
| 371 | web:854 | POST | /kp/seminar/store | kp.seminar.store | KP\SeminarController@store | isMahasiswa | mahasiswa |  |
| 372 | web:855 | PUT | /kp/seminar/update/{id} | kp.seminar.update | KP\SeminarController@update | isMahasiswa | mahasiswa |  |
| 373 | web:856 | GET | /kp/seminar/edit/proposal/{id} | kp.seminar.edit.proposal | KP\SeminarController@editProposal | isMahasiswa | mahasiswa |  |
| 374 | web:857 | PUT | /kp/seminar/update/proposal/{id} | kp.seminar.update.proposal | KP\SeminarController@updateProposal | isMahasiswa | mahasiswa |  |
| 375 | web:858 | POST | /kp/seminar/delete | kp.seminar.delete | KP\SeminarController@delete | isMahasiswa | mahasiswa |  |
| 376 | web:859 | POST | /kp/seminar/upload-revisi/{id} | kp.seminar.upload.revisi | KP\SeminarController@uploadRevisi | isMahasiswa | mahasiswa | METHOD-HILANG |
| 377 | web:860 | POST | /kp/seminar/upload-nilai-instansi/{id} | kp.seminar.upload.nilai.instansi | KP\SeminarController@uploadNilaiInstansi | isMahasiswa | mahasiswa |  |
| 378 | web:861 | GET | /kp/review/seminar/edit/{id} | kp.review.seminar.edit | KP\ReviewSeminarController@edit | isMahasiswa | mahasiswa |  |
| 379 | web:862 | POST | /kp/review/seminar/update | kp.review.seminar.update | KP\ReviewSeminarController@update | isMahasiswa | mahasiswa |  |
| 380 | web:863 | GET | /kp/review/seminar/submit-acc-manual/{id} | kp.review.seminar.submit.acc.manual | KP\ReviewSeminarController@submitManual | isMahasiswa | mahasiswa |  |
| 381 | web:864 | PUT | /kp/review/seminar/submit-acc-manual/{id} | kp.review.seminar.submit.acc.manual.store | KP\ReviewSeminarController@submitManualStore | isMahasiswa | mahasiswa |  |
| 382 | web:869 | GET | /kp/seminar-admin | kp.seminar.admin | KP\SeminarController@seminarAdmin | isAdmin | admin super |  |
| 383 | web:870 | GET | /kp/bimbingan/canceled/{id} | kp.bimbingan.canceled | KP\BimbinganController@bimbinganCanceled | isAdmin | admin super |  |
| 384 | web:873 | GET | /kp/admin/account | kp.admin.account | KP\AdminController@account | isAdmin | admin super |  |
| 385 | web:874 | PUT | /kp/admin/account/{id} | kp.admin.account.update | KP\AdminController@accountUpdate | isAdmin | admin super |  |
| 386 | web:877 | GET | /kp/himpunans | kp.himpunans | KP\HimpunanMasterController@index | isAdmin | admin super |  |
| 387 | web:878 | POST | /kp/himpunan/store | kp.himpunan.store | KP\HimpunanMasterController@store | isAdmin | admin super |  |
| 388 | web:879 | POST | /kp/himpunan/update | kp.himpunan.update | KP\HimpunanMasterController@update | isAdmin | admin super |  |
| 389 | web:880 | POST | /kp/himpunan/delete | kp.himpunan.delete | KP\HimpunanMasterController@delete | isAdmin | admin super |  |
| 390 | web:881 | POST | /kp/himpunan/import | kp.himpunan.import | KP\HimpunanMasterController@import | isAdmin | admin super |  |
| 391 | web:887 | GET | /kp/seminar-dosen | kp.seminar.dosen | KP\SeminarController@seminarDosen | isDosen | dosen |  |
| 392 | web:888 | GET | /kp/review/seminar/{id} | kp.review.seminar.dosen | KP\ReviewSeminarController@reviewDosen | isDosen | dosen |  |
| 393 | web:889 | POST | /kp/review/seminar/revisi/store | kp.review.seminar.revisi.store | KP\ReviewSeminarController@revisiStore | isDosen | dosen |  |
| 394 | web:890 | POST | /kp/review/seminar/revisi/delete | kp.review.seminar.revisi.delete | KP\ReviewSeminarController@revisiDelete | isDosen | dosen |  |
| 395 | web:891 | POST | /kp/review/seminar/acc | kp.review.seminar.acc | KP\ReviewSeminarController@reviewAcc | isDosen | dosen |  |
| 396 | web:892 | POST | /kp/review/seminar/nilai | kp.review.seminar.nilai | KP\ReviewSeminarController@reviewNilai | isDosen | dosen |  |
| 397 | web:893 | POST | /kp/review/seminar/cancel/acc | kp.review.seminar.cancel.acc | KP\ReviewSeminarController@reviewCancelAcc | isDosen | dosen |  |
| 398 | web:896 | GET | /kp/penilaian-pembimbing | kp.penilaian.pembimbing.index | KP\PenilaianPembimbingController@index | isDosen | dosen |  |
| 399 | web:897 | POST | /kp/penilaian-pembimbing/store | kp.penilaian.pembimbing.store | KP\PenilaianPembimbingController@store | isDosen | dosen |  |
| 400 | web:902 | GET | /kp/seminar-prodi | kp.seminar.prodi | KP\SeminarController@seminarProdi | isProdi | prodi |  |
| 401 | web:903 | GET | /kp/seminar/detail-prodi/{id} | kp.seminar.prodi.detail | KP\SeminarController@seminarProdiDetail | isProdi | prodi |  |
| 402 | web:904 | POST | /kp/review/seminar/acc-prodi | kp.review.seminar.acc.prodi | KP\ReviewSeminarController@reviewAcc | isProdi | prodi |  |
| 403 | web:905 | POST | /kp/seminar/update-status | kp.seminar.update.status | KP\SeminarController@updateStatus | isProdi | prodi |  |
| 404 | web:906 | POST | /kp/review/seminar/update-nilai | kp.review.seminar.update.nilai | KP\ReviewSeminarController@updateNilai | isProdi | prodi |  |
| 405 | web:909 | GET | /kp/seminar/penilaian/{id} | kp.seminar.penilaian | KP\PenilaianSeminarController@detailPenilaian | isProdi | prodi |  |
| 406 | web:910 | POST | /kp/seminar/penilaian/update-nilai | kp.seminar.penilaian.update.nilai | KP\PenilaianSeminarController@updateNilai | isProdi | prodi |  |
| 407 | web:911 | POST | /kp/seminar/penilaian/update-nilai-komponen | kp.seminar.penilaian.update.nilai.komponen | KP\PenilaianSeminarController@updateNilaiKomponen | isProdi | prodi |  |
| 408 | web:912 | POST | /kp/seminar/penilaian/update-nilai-instansi | kp.seminar.penilaian.update.nilai.instansi | KP\PenilaianSeminarController@updateNilaiInstansi | isProdi | prodi |  |
| 409 | web:913 | POST | /kp/seminar/penilaian/update-status-lulus | kp.seminar.penilaian.update.status.lulus | KP\PenilaianSeminarController@updateStatusLulus | isProdi | prodi |  |
| 410 | web:917 | GET | /kp/pengumpulan-akhir | kp.pengumpulan-akhir.index | KP\PengumpulanAkhirController@index | isAdminFotokopi | admin super, admin fotokopi |  |
| 411 | web:918 | GET | /kp/pengumpulan-akhir/detail/{id} | kp.pengumpulan-akhir.detail | KP\PengumpulanAkhirController@detail | isAdminFotokopi | admin super, admin fotokopi |  |
| 412 | web:919 | GET | /kp/pengumpulan-akhir/detail-mahasiswa/{id} | kp.pengumpulan-akhir.detail.mahasiswa | KP\PengumpulanAkhirController@detailMahasiswa | isMahasiswa | mahasiswa |  |
| 413 | web:920 | PUT | /kp/pengumpulan-akhir/acc/{id} | kp.pengumpulan-akhir.acc | KP\PengumpulanAkhirController@acc | isAdminFotokopi | admin super, admin fotokopi |  |
| 414 | web:921 | GET | /kp/pengumpulan-akhir-mahasiswa | kp.pengumpulan-akhir.mahasiswa | KP\PengumpulanAkhirController@mahasiswaIndex | isMahasiswa | mahasiswa |  |
| 415 | web:922 | GET | /kp/pengumpulan-akhir/create | kp.pengumpulan-akhir.create | KP\PengumpulanAkhirController@create | isMahasiswa | mahasiswa |  |
| 416 | web:923 | POST | /kp/pengumpulan-akhir/store | kp.pengumpulan-akhir.store | KP\PengumpulanAkhirController@store | isMahasiswa | mahasiswa |  |
| 417 | web:924 | GET | /kp/pengumpulan-akhir/edit/{id} | kp.pengumpulan-akhir.edit | KP\PengumpulanAkhirController@edit | isMahasiswa | mahasiswa |  |
| 418 | web:925 | PUT | /kp/pengumpulan-akhir/update/{id} | kp.pengumpulan-akhir.update | KP\PengumpulanAkhirController@update | isMahasiswa | mahasiswa |  |
| 419 | web:926 | GET | /kp/pengumpulan-akhir/confirm-completed/{id} | kp.pengumpulan-akhir.confirm.completed | KP\PengumpulanAkhirController@confirmCompleted | isAdmin | admin super |  |
| 420 | web:929 | GET | /kp/pengumpulan-akhir-prodi | kp.pengumpulan-akhir.prodi.index | KP\PengumpulanAkhirController@indexProdi | isProdi | prodi |  |
| 421 | web:930 | GET | /kp/pengumpulan-akhir-prodi/detail/{id} | kp.pengumpulan-akhir.prodi.detail | KP\PengumpulanAkhirController@detailProdi | isProdi | prodi |  |
| 422 | web:931 | PUT | /kp/pengumpulan-akhir-prodi/acc/{id} | kp.pengumpulan-akhir.prodi.acc | KP\PengumpulanAkhirController@accProdi | isProdi | prodi |  |
| 423 | web:932 | PUT | /kp/pengumpulan-akhir-prodi/update-nilai/{id} | kp.pengumpulan-akhir.prodi.update-nilai | KP\PengumpulanAkhirController@updateNilai | isProdi | prodi |  |
| 424 | web:935 | GET | /kp/pengumpulan-akhir-ta/detail/{id} | kp.pengumpulan-akhir.detail.ta | KP\PengumpulanAkhirController@detailTA | isAdmin | admin super |  |
| 425 | web:936 | GET | /kp/pengumpulan-akhir-ta-prodi/detail/{id} | kp.pengumpulan-akhir.prodi.detail.ta | KP\PengumpulanAkhirController@detailProdiTA | isProdi | prodi |  |
| 426 | web:940 | GET | /kp/cetak/lembar-persetujuan-pembimbing-mahasiswa | kp.cetak.lembar.persetujuan.mahasiswa | KP\CetakController@cetakLembarPersetujuanMahasiswa | isLogin | mahasiswa, dosen, prodi, admin super, admin fotokopi |  |
| 427 | web:941 | GET | /kp/cetak/lembar-pernyataan-keaslian | kp.cetak.lembar.pernyataan.keaslian | KP\CetakController@cetakLembarPernyataanKeaslian | isLogin | mahasiswa, dosen, prodi, admin super, admin fotokopi |  |
| 428 | web:942 | GET | /kp/cetak/surat-tugas-bimbingan | kp.cetak.surat.tugas.bimbingan | KP\CetakController@cetakSuratTugasBimbinganMahasiswa | isLogin | mahasiswa, dosen, prodi, admin super, admin fotokopi |  |
| 429 | web:943 | GET | /kp/cetak/surat-tugas-bimbingan/{pendaftaran} | kp.cetak.surat.tugas.bimbingan.pendaftaran | KP\CetakController@cetakSuratTugasBimbingan | isLogin | mahasiswa, dosen, prodi, admin super, admin fotokopi |  |
| 430 | web:944 | GET | /kp/cetak/berita-acara-seminar-kp/{seminar} | kp.cetak.berita.acara.ujian.proposal | KP\CetakController@cetakBeritaAcaraUjianProposal | isLogin | mahasiswa, dosen, prodi, admin super, admin fotokopi |  |
| 431 | web:945 | GET | /kp/cetak/berita-acara-seminar-kp-blank/{ujian_or_seminar}/{type} | kp.cetak.berita.acara.ujian.proposal.blank | KP\CetakController@cetakBeritaAcaraUjianProposalBlank | isLogin | mahasiswa, dosen, prodi, admin super, admin fotokopi |  |
| 432 | web:946 | GET | /kp/cetak/surat-penolakan/{pengajuan} | kp.cetak.surat.penolakan | KP\CetakController@cetakSuratPenolakan | isLogin | mahasiswa, dosen, prodi, admin super, admin fotokopi |  |
| 433 | web:947 | GET | /kp/cetak/surat-riwayat-bimbingan-mahasiswa | kp.cetak.riwayat.bimbingan.mahasiswa | KP\CetakController@cetakRiwayatBimbinganMahasiswa | isLogin | mahasiswa, dosen, prodi, admin super, admin fotokopi |  |
| 434 | web:948 | GET | /kp/cetak/surat-riwayat-bimbingan/{id} | kp.cetak.riwayat.bimbingan | KP\CetakController@cetakRiwayatBimbingan | isLogin | mahasiswa, dosen, prodi, admin super, admin fotokopi | METHOD-HILANG |
| 435 | web:949 | GET | /kp/cetak/lembar-persetujuan/{type} | kp.cetak.lembar.persetujuan | KP\CetakController@cetakLembarPersetujuan | isLogin | mahasiswa, dosen, prodi, admin super, admin fotokopi |  |
| 436 | web:950 | GET | /kp/cetak/lembar-pengesahan | kp.cetak.lembar.pengesahan | KP\CetakController@cetakLembarPengesahan | isLogin | mahasiswa, dosen, prodi, admin super, admin fotokopi |  |
| 437 | web:951 | GET | /kp/cetak/formulir-nilai-akhir | kp.cetak.formulir.nilai.akhir | KP\CetakController@cetakFormulirNilaiAkhir | isLogin | mahasiswa, dosen, prodi, admin super, admin fotokopi |  |
| 438 | web:952 | GET | /kp/cetak/berita-acara-serah-terima | kp.cetak.berita.acara.serah.terima | KP\CetakController@cetakBeritaAcaraSerahTerima | isLogin | mahasiswa, dosen, prodi, admin super, admin fotokopi |  |
| 439 | web:956 | POST | /kp/bagian/store | kp.bagian.store | KP\BagianController@store | isAdmin | admin super |  |
| 440 | web:957 | POST | /kp/bagian/update | kp.bagian.update | KP\BagianController@update | isAdmin | admin super |  |
| 441 | web:958 | POST | /kp/bagian/delete | kp.bagian.delete | KP\BagianController@delete | isAdmin | admin super |  |
| 442 | web:959 | POST | /kp/bagian/import | kp.bagian.import | KP\BagianController@import | isAdmin | admin super |  |
| 443 | web:960 | POST | /kp/bagian/active | kp.bagian.active | KP\BagianController@bagianActive | isAdmin | admin super |  |
| 444 | web:961 | GET | /kp/bagian/up/{id} | kp.bagian.up | KP\BagianController@up | isAdmin | admin super |  |
| 445 | web:962 | GET | /kp/bagian/down/{id} | kp.bagian.down | KP\BagianController@down | isAdmin | admin super |  |
| 446 | web:965 | GET | /kp/prodi | kp.prodi | KP\ProdiController@index | isAdmin | admin super |  |
| 447 | web:966 | GET | /kp/prodi/{id} | kp.prodi.detail | KP\ProdiController@detail | isAdmin | admin super |  |
| 448 | web:967 | POST | /kp/prodi/store | kp.prodi.store | KP\ProdiController@store | isAdmin | admin super |  |
| 449 | web:968 | POST | /kp/prodi/import | kp.prodi.import | KP\ProdiController@import | isAdmin | admin super |  |
| 450 | web:969 | GET | /kp/prodi/presentase-nilai/{id} | kp.prodi.presentase.nilai | KP\ProdiController@presentaseNilai | isAdmin | admin super |  |
| 451 | web:970 | POST | /kp/prodi/presentase-nilai/store | kp.prodi.presentase.nilai.store | KP\ProdiController@presentaseNilaiStore | isAdmin | admin super |  |
| 452 | web:972 | GET | /kp/mahasiswa | kp.mahasiswa | KP\MahasiswaController@index | isAdmin | admin super |  |
| 453 | web:973 | POST | /kp/mahasiswa/store | kp.mahasiswa.store | KP\MahasiswaController@store | isAdmin | admin super |  |
| 454 | web:974 | POST | /kp/mahasiswa/import | kp.mahasiswa.import | KP\MahasiswaController@import | isAdmin | admin super |  |
| 455 | web:975 | POST | /kp/mahasiswa/detail/import | kp.mahasiswa.detail.import | KP\MahasiswaController@importDetail | isAdmin | admin super |  |
| 456 | web:976 | GET | /kp/mahasiswa/reset-password/{id} | kp.mahasiswa.reset.password | KP\MahasiswaController@resetPassword | isAdmin | admin super |  |
| 457 | web:978 | GET | /kp/dosen | kp.dosen | KP\DosenController@index | isAdmin | admin super |  |
| 458 | web:979 | GET | /kp/dosen/{id} | kp.dosen.edit | KP\DosenController@edit | isAdmin | admin super |  |
| 459 | web:980 | POST | /kp/dosen/store | kp.dosen.store | KP\DosenController@store | isAdmin | admin super |  |
| 460 | web:981 | PUT | /kp/dosen/{id} | kp.dosen.update | KP\DosenController@update | isAdmin | admin super |  |
| 461 | web:982 | POST | /kp/dosen/import | kp.dosen.import | KP\DosenController@import | isAdmin | admin super |  |
| 462 | web:983 | GET | /kp/dosen/reset-password/{id} | kp.dosen.reset.password | KP\DosenController@resetPassword | isAdmin | admin super |  |
| 463 | web:984 | GET | /kp/dosen/change-manual/{id} | kp.dosen.change.manual | KP\DosenController@changeManual | isAdmin | admin super |  |
| 464 | web:986 | GET | /kp/fakultas | kp.fakultas | KP\FakultasController@index | isAdmin | admin super |  |
| 465 | web:987 | GET | /kp/fakultas/setting/{fakultas} | kp.fakultas.setting | KP\FakultasController@setting | isAdmin | admin super |  |
| 466 | web:988 | POST | /kp/fakultas/store | kp.fakultas.store | KP\FakultasController@store | isAdmin | admin super | METHOD-HILANG |
| 467 | web:989 | POST | /kp/fakultas/import | kp.fakultas.import | KP\FakultasController@import | isAdmin | admin super |  |
| 468 | web:990 | POST | /kp/fakultas/update | kp.fakultas.update | KP\FakultasController@update | isAdmin | admin super |  |
| 469 | web:991 | POST | /kp/fakultas/add/prodi | kp.fakultas.add.prodi | KP\FakultasController@addProdi | isAdmin | admin super |  |
| 470 | web:992 | POST | /kp/fakultas/delete/prodi | kp.fakultas.delete.prodi | KP\FakultasController@deleteProdi | isAdmin | admin super |  |
| 471 | web:994 | GET | /kp/prodi/reset-password/{id} | kp.prodi.reset.password | KP\ProdiController@resetPassword | isAdmin | admin super |  |
| 472 | web:997 | GET | /kp/public/riwayat-bimbingan/{id} | kp.bimbingan.public | KP\BimbinganController@public | - | publik | TANPA-MW-PERAN |
| 473 | web:998 | GET | /kp/public/review-seminar/{token} | kp.review.seminar.public | KP\ReviewSeminarController@reviewPublic | - | publik | TANPA-MW-PERAN |
| 474 | web:999 | POST | /kp/public/review-seminar/{token} | kp.review.seminar.public.store | KP\ReviewSeminarController@storePublic | - | publik | TANPA-MW-PERAN |
| 475 | web:1002 | GET | /kp/penilaian-seminar/{token} | kp.penilaian.seminar | KP\PenilaianSeminarController@index | - | publik | TANPA-MW-PERAN |
| 476 | web:1003 | GET | /kp/penilaian-seminar/{token}/laporan/{seminarId} | kp.penilaian.seminar.laporan | KP\PenilaianSeminarController@laporan | - | publik | TANPA-MW-PERAN |
| 477 | web:1004 | POST | /kp/penilaian-seminar/{token}/submit | kp.penilaian.seminar.submit | KP\PenilaianSeminarController@submit | - | publik | TANPA-MW-PERAN |
| 478 | web:1013 | GET | /setup/storage-link |  | Closure | - | publik | TANPA-MW-PERAN LUAR-GRUP |
| 479 | web:1088 | GET | /setup/check-images |  | Closure | - | publik | TANPA-MW-PERAN LUAR-GRUP |
| 480 | web:1139 | GET | /{filename} |  | StorageController@serveByFilename | - | publik | TANPA-MW-PERAN LUAR-GRUP |
| 481 | api:17 | GET | /api/user |  | Closure | auth:sanctum | user guard web |  |

## 4. Alur utama per modul

Bagian ini disusun dari setiap penulisan kolom status (`'status…' =>`, `->status… =`, `['status…'] =`) di controller. Kode yang dipakai hanya yang tidak berakhiran ` old`. Setiap penulisan dicocokkan dengan route aktif dan peran dari matriks 3.4. Notasinya `Controller@method:baris`. Hasil explorer alur tidak dipakai karena tidak mencantumkan file:baris.

Konstanta status ada di model: `Pengajuan.php:12-15`, `Pendaftaran.php:12-17`, `Bimbingan.php:12-14`, `Seminar.php:12-17` (integer), `Ujian.php:12-17` (integer), `Jilid.php:12-22` (integer), `ReviewSeminar.php`/`ReviewUjian.php:12-16`, `KP/Pengajuan.php:25-37`, `KP/Pendaftaran.php:21-37`, `KP/Bimbingan.php:22-24`, `KP/Seminar.php:21-42`, `KP/Jilid.php:29-40`, `KP/AjuanBimbinganManualKP.php:25-31`, dan `Mahasiswa.php:40-48` (`STATUS_KP_*`).

### 4.1 Pengajuan judul
| Modul | Aksi | Peran (route) | Status ditulis |
|---|---|---|---|
| TA | buat (`PengajuanController@store`) / perbaiki (`@update:205`) | mahasiswa | default kolom `review` (migration `2022_08_06_070919…:22`); `update` menulis `REVIEW` |
| TA | `@accPengajuan:237`, `@revisiPengajuan:351`, `@tolakPengajuan:296` | prodi | `diterima`, `revisi`, `ditolak` |
| TA | `@cancelAcc:263`, `@cancelTolak:321` | prodi | kembali ke `review` |
| KP | `KP\PengajuanController@store`/`@update:276` | mahasiswa | `review` |
| KP | `@accPengajuan:313`, `@revisiPengajuan:442`, `@tolakPengajuan:379`, `@cancelAcc:343`, `@cancelTolak:412` | prodi | `diterima`, `revisi`, `ditolak`, `review`, `review` |
| KP | kolom `status_kerangka_pikir` (`KP/Pengajuan.php:52`, konstanta `KERANGKA_*` di `:34-37`) | - | **tidak ada controller yang menulis kolom ini.** Hanya dibaca di `KP/Pengajuan.php:107`. Perlu konfirmasi apakah fitur ini sudah dipakai |

Syarat pengajuan baru: mahasiswa belum punya pengajuan berstatus `review`, `revisi`, atau `diterima` (`PengajuanController.php:141`, `KP/PengajuanController.php:186`).

### 4.2 Pendaftaran
| Modul | Aksi | Peran | Status |
|---|---|---|---|
| TA | `PendaftaranController@store` / `@update:290` | mahasiswa | `review` |
| TA | `@accPendaftaran:339`, `@revisiPendaftaran:410`, `@cancelAcc:384` | admin super | `diterima`, `revisi`, `review` |
| TA | `@disablePendaftaran:440` (**GET** `/pendaftaran/disable/{id}`) | mahasiswa | `disabled` |
| KP | `KP\PendaftaranController@store` / `@update:336` | mahasiswa | `review`, plus `status_pendaftaran` `baru`/`perpanjang` yang dihitung dari biaya (`:123`) |
| KP | `@accPendaftaran:401`, `@revisiPendaftaran:463`, `@cancelAcc:437` | admin super | `diterima`, `revisi`, `review` |
| KP | `@disablePendaftaran:493` (**GET**) | mahasiswa | `disabled` |
| KP | kolom `status_pembayaran` (default `belum_bayar`, migration `kp/2026_01_23_100004…:34`, konstanta `BAYAR_*` di `KP/Pendaftaran.php:29-32`) | - | **tidak ada controller yang menulis kolom ini**. Hanya dibaca di `KP/Pendaftaran.php:177`. Perlu konfirmasi |

Syarat: harus ada pengajuan `diterima` (`KP/PendaftaranController.php:103`) dan belum ada pendaftaran `review`/`diterima` (`:105`).

### 4.3 Plotting dosen (`dosen_mahasiswas.status`)
| Modul | Aksi | Peran | Nilai |
|---|---|---|---|
| TA | `PlotingController@plotingPembimbing:32-39` | prodi | `utama`, `pendamping` |
| TA | `@plotingPenguji:72`, `@plotingPengujiUjian:103` | admin super, admin fotokopi, prodi (`isAdminProdi`) | membuat `review_seminars`/`review_ujians` dengan status `review`. Peran dosen `penguji` (`:52`, `:84`) |
| KP | `KP\PlotingController@plotingPembimbing:51` | prodi | `pembimbing` |
| KP | `KP\PlotingController@plotingPenguji:84` | admin super, admin fotokopi, prodi | review `review`, dosen `penguji` (`:64`) |

Beberapa query KP masih membaca `utama` sebagai fallback, misalnya `KP/PendaftaranController.php:196` dan `KP/SeminarController.php:64`. Data lama mungkin masih berstatus `utama`: perlu konfirmasi.

### 4.4 Bimbingan
**TA** (`bimbingans.status`)
| Aksi | Peran | Transisi |
|---|---|---|
| `BimbinganController@store` (web:286, **TERTIMPA**, lihat 3.3) | mahasiswa | buat baru. Syarat ada di `:160-203`: dosen `utama`/`pendamping`, pendaftaran `diterima`, dan bagian sebelumnya sudah diterima |
| `@update:302` (submit ulang) | mahasiswa | ke `review`. Ditolak jika status sudah `review`/`ditolak`/`diterima`, atau jika ada 2 atau lebih yang `review` (`:216-221`) |
| `@accBimbingan:347`, `@revisiBimbingan:390` | dosen | ke `diterima` / `revisi` |
| `@cancelAcc:415`, `@cancelRevisi:425` | dosen | kembali ke `review` |
| `@bimbinganAccManual:740` (GET `/bimbingan/acc-submit-manual/{id}`) | admin super, admin fotokopi, prodi | ke `diterima` |
| `@bimbinganCanceled:669-679` (GET, admin super) | admin | pengajuan dan pendaftaran ke `dibatalkan`. **Dinonaktifkan sengaja** dengan `return` di awal fungsi |

**KP** (`bimbingan_kps.status`; `status_offline` untuk bimbingan offline; `ajuan_bimbingan_manual_kps`)
| Aksi | Peran | Transisi |
|---|---|---|
| `KP\BimbinganController@store:337`, `@update:600` | mahasiswa | ke `review` (online) |
| `@accBimbingan:631`, `@revisiBimbingan:672`, `@cancelAcc:697`, `@cancelRevisi:707` | dosen | `diterima`, `revisi`, `review`, `review` |
| `@accBimbinganProdi:1244`, `@revisiBimbinganProdi:1352` | admin super, admin fotokopi, prodi | `diterima` / `revisi`. Khusus mahasiswa karyawan, `accBimbinganProdi` juga membuat seminar dengan `status_seminar=selesai` dan `is_valid=DITERIMA` (`:1291-1292`). KONTEKS bagian 5.8 mencatatnya sebagai perlu konfirmasi |
| `@storeOffline:1097` | mahasiswa | `status_offline=pending` |
| `@verifyOffline:1124`, `@rejectOffline:1134` | prodi | `verified` / `rejected` |
| `@storeManual:449` | mahasiswa | `status=review`, divalidasi prodi |
| `@submitAccManualStore:1212` | mahasiswa | `review` |
| `KP\BimbinganManualController@store:121-122` | mahasiswa | ajuan `pending`, `status_mahasiswa` `revisi`/`acc` (validasi `:103`) |
| `KP\BimbinganManualController@acc:329-347`, `@revisi:405-424`, `@cancelAcc:468-478` | admin super, admin fotokopi, prodi | ajuan ke `acc`/`ditolak`/`pending`; bimbingan ke status dari input, `revisi`, atau `review` |
| `@bimbinganCanceled:1065-1066` (GET, admin super) | admin | pengajuan dan pendaftaran ke `dibatalkan`. **Dinonaktifkan sengaja** (`return` di `:1019`) |

Masa berlaku bimbingan: `AppHelper::isBimbinganExpiredFromPendaftaran($pendaftaran, 12)` (`AppHelper.php:422`) dan `getBimbinganExpiredDateFromPendaftaran` (`:411`). Durasi default 12 bulan. Titik pemanggilan helper ini belum dipetakan dan akan dipetakan di Tahap 1.

### 4.5 Seminar
**TA**: `seminars.is_valid` (0 review, 1 diterima, 2 revisi; `Seminar.php:12-14`), `review_seminars.status`
| Aksi | Peran | Transisi |
|---|---|---|
| `SeminarController@store:215` | mahasiswa | `is_valid=0` (review) |
| `@accSeminar:358-370` | admin super, admin fotokopi, prodi | `is_valid=1` dan membuat review penguji `review` |
| `ReviewSeminarController@revisiStore:105`, `@reviewAcc:139`, `@reviewCancelAcc:159`, `@reviewNilai:181` | dosen (`reviewAcc` juga prodi lewat `/review/seminar/acc-prodi`) | review `revisi`/`diterima`/`review`/`diterima` (+`is_lulus`) |
| `ReviewSeminarController@update:43` | mahasiswa | review kembali ke `review` |
| `@updateNilai:232` | prodi | review `diterima` |

**KP**: `seminar_kps.status_seminar` (default `menunggu_verifikasi`), `is_valid`, `is_lulus`, `status_nilai`, dan `review_seminar_kps.status`
| Aksi | Peran | Transisi `status_seminar` |
|---|---|---|
| `KP\SeminarController@store:411`, `@update:529` | mahasiswa | ke `menunggu_verifikasi` (`is_valid=REVIEW`) |
| `KP\HimpunanController@seminarAcc:163` | himpunan | ke `diterima` (`is_valid=1`, `is_lulus=1`) |
| `@seminarRevisi:224` | himpunan | ke `revisi` |
| `@seminarBatalAcc:201` | himpunan | kembali ke `menunggu_verifikasi` (route baru di branch ini) |
| `@createSesi:558` | himpunan | ke `dijadwalkan` |
| `@deleteSesi:707` | himpunan | kembali ke `diterima` |
| `KP\PenilaianSeminarController@submit:192-203` | **publik bertoken** | review ke `diterima`, `status_hasil=diterima`, seminar ke `menunggu_validasi_himpunan` |
| `@validasiSelesaiSeminar:651` | himpunan | ke `selesai_seminar` |
| `@validasiRevisiPasca:734` | himpunan | ke `STATUS_REVISI_DISETUJUI`. **Konstanta ini tidak ada** (`defined(...)` mengembalikan `false`). Route `kp.seminar.himpunan.validasi.revisi` (web:725) akan error 500 saat dipanggil |
| `@finalisasiNilai:765` | himpunan | ke `selesai` |
| `KP\SeminarController@uploadNilaiInstansi:964` | mahasiswa | ke `selesai` |
| `KP\ReviewSeminarController@revisiStore:106`, `@reviewAcc:140`, `@reviewCancelAcc:166`, `@reviewNilai:188` | dosen (`reviewAcc` juga prodi) | review `revisi`/`diterima`/`review`/`diterima`. KONTEKS bagian 6 mencatat ini sebagai penyimpangan dan tidak diubah |
| `@storePublic:409-436` | publik bertoken | review `diterima`/`revisi` |
| `@updateNilai:310`, `KP\SeminarController@updateStatus:909` | prodi | `status_nilai=diterima`, teks Lulus/Tidak Lulus |

### 4.6 Ujian (TA), Jilid (TA), dan Pengumpulan Akhir (KP)
| Modul | Aksi | Peran | Status |
|---|---|---|---|
| TA Ujian | `UjianController@store:240` | mahasiswa | `is_valid=REVIEW(3)` (`Ujian.php:12-14`: 1 diterima, 2 revisi, 3 review) |
| TA Ujian | `@accUjian:540-547` | admin super, admin fotokopi, prodi | membuat review penguji `review` |
| TA Ujian | `ReviewUjianController@revisiStore:106`, `@reviewAcc:140`, `@reviewCancelAcc:160`, `@reviewNilai:182`, `@updateNilai:233` | dosen / prodi | review `revisi`/`diterima`/`review`/`diterima` |
| TA Jilid | `JilidController@store:173`, `@update:390` | mahasiswa | `JILID_REVIEW(1)` |
| TA Jilid | `@acc:406` (PUT `/jilid/acc/{id}`) | admin super, admin fotokopi | `status = $request->status` tanpa validasi nilai di `:396-407`. Nilai yang dipakai: 1 review, 2 revisi, 3 valid, 4 selesai (`Jilid.php:12-15`). Dicek di Tahap 1 |
| KP Pengumpulan Akhir | `KP\PengumpulanAkhirController@store:219`, `@update:468` | mahasiswa | `JILID_REVIEW(1)` |
| KP | `KP\PenilaianPembimbingController@store:128` | dosen | `JILID_DRAFT(0)`, hanya nilai |
| KP | `KP\PengumpulanAkhirController@acc:486` | admin super, admin fotokopi | `status = $request->status`, validasi perlu dicek di Tahap 1 |
| KP | `@accProdi:564` | prodi | `VALID(3)` atau `REVISI(2)` (validasi `Rule::in` di `:552`) |

Kolom `jilid_kps.status` bertipe varchar, default `'review'` (dump `unsiq_ekapta_new .sql:11585`), tetapi controller menulis angka 0-4 (`KP/Jilid.php:36-40`). Konstanta string `STATUS_*` di `KP/Jilid.php:29-33` juga ada. Nilai mana yang benar-benar tersimpan di produksi: perlu konfirmasi.

### 4.7 Cetak surat
Semua route cetak memakai `isLogin`, jadi bisa diakses mahasiswa, dosen, prodi, admin super, dan admin fotokopi. Himpunan tidak termasuk. Pembatasan per dokumen atau kepemilikan data ada di dalam controller dan diperiksa di Tahap 1 (IDOR).
| Modul | Route (baris web.php) |
|---|---|
| TA (`CetakController`) | lembar persetujuan pembimbing (538), pernyataan keaslian (539), surat tugas bimbingan (540, 541 `{pendaftaran}`), berita acara ujian proposal (542 `{seminar}`, 543 blank), berita acara pendadaran (544/545 `{ujian}`), riwayat bimbingan (546; 547 `{id}` **METHOD-HILANG**), lembar persetujuan `{type}` (548), lembar pengesahan (549) |
| KP (`KP\CetakController`) | lembar persetujuan (940), pernyataan keaslian (941), surat tugas (942, 943 `{pendaftaran}`), berita acara seminar KP (944 `{seminar}`, 945 blank), surat penolakan `{pengajuan}` (946), riwayat bimbingan (947; 948 `{id}` **METHOD-HILANG**), lembar persetujuan `{type}` (949), lembar pengesahan (950), formulir nilai akhir (951), berita acara serah terima (952) |
| Publik | `/public/riwayat-bimbingan/{id}` (553) dan `/kp/public/riwayat-bimbingan/{id}` (997), tanpa login |

### 4.8 Status mahasiswa KP
`Mahasiswa.php:40-48` mendefinisikan `STATUS_KP_*`: `belum_mulai`, `pengajuan_kerangka`, `pengajuan_judul`, `pendaftaran`, `pembayaran`, `bimbingan`, `seminar`, `pengumpulan_akhir`, `selesai`. Apakah kolom ini ditulis oleh controller: `git grep` tidak menemukan pemakaian `STATUS_KP_` di luar `Models/Mahasiswa.php`, jadi konstanta ini tampaknya belum dipakai. Perlu konfirmasi.

## 5. File yang tampaknya tidak dipakai

Semua file di bawah **hanya didaftarkan, tidak dihapus**. Status "ter-track" berarti file ikut tersimpan di git (`git ls-files`).

### 5.1 File cadangan kode (" old", ".backup", dan variannya)
- `app/Exceptions/Handler.php old`
- `app/Helpers/AppHelper.php old new`
- `app/Helpers/AppHelper_old.php`. Ekstensinya `.php`, jadi bisa ikut di-autoload jika ada classmap. Ini **perlu konfirmasi**.
- `app/Helpers/StorageHelper.php old bs`
- `app/Helpers/StorageHelper.php.backup`
- `app/Http/Controllers/BimbinganController.php old'`
- `app/Http/Controllers/CetakController.php old`
- `app/Http/Controllers/JilidController.php old`
- `app/Http/Controllers/KP/CetakController.php old`
- `app/Http/Controllers/PendaftaranController.php old`
- `app/Http/Controllers/SeminarController.php old`
- `app/Http/Controllers/StorageController.php old`
- `app/Http/Controllers/UjianController.php old`
- `app/Models/Ujian.php old`
- `config/filesystems.php.backup`
- `routes/web.php v1`. File `routes/web.php old` tidak ditemukan di repo lokal.
- `resources/views/kp/pages/cetak/suratTugasBimbingan.blade.php old`
- `resources/views/pages/admin/ujian/review.blade.php old`
- `resources/views/pages/cetak/suratTugasBimbingan.blade.php old`
- `resources/views/pages/fotokopi/dashboard-fotokopi.blade.php old`
- `resources/views/pages/fotokopi/detail.blade.php old`
- `resources/views/pages/mahasiswa/pendaftaran/create.blade.php old`
- `resources/views/pages/mahasiswa/pendaftaran/edit.blade.php old`
- `resources/views/pages/mahasiswa/seminar/create.blade.php old`, `detail.blade.php old`, `edit.blade.php old`
- `resources/views/pages/mahasiswa/ujian/create.blade.php old`, `detail.blade.php old`, `edit.blade.php old`
- `resources/views/partials/sidebarProdi.blade.php old v2`

Daftar lengkap hasil pencarian otomatis ada di `oldfiles.txt` (27 entri). Lokasinya di folder temp lokal, tidak di-commit.

### 5.2 File di `public/` (bisa diakses dari internet)
| Path | Status | Catatan |
|---|---|---|
| `public/setup-links.php` | **tidak ada di repo** (dihapus di commit `0c5abae`, KONTEKS bagian 6) | **Cek hosting.** Jika masih ada di `public_html/.../public/`, hapus lewat File Manager |
| `public/test-symlink` | ada, ter-track | Isinya PHP, tanpa ekstensi `.php`. Komentar di baris 4 menyebut URL `.../test-symlink.php`. Di hosting mungkin bernama `test-symlink.php`: **perlu konfirmasi** |
| `public/lampirans old` | ada | sisa symlink lama (103 byte) |
| `public/images backup/` | 18 file, ter-track | lampiran/gambar yang bisa diakses publik |
| `public/lampirans backup/` | 40 file, ter-track | lampiran mahasiswa yang bisa diakses publik |

### 5.3 Dump dan arsip di repo
| Path | Catatan |
|---|---|
| `unsiq_ekapta_new .sql` | dump produksi berisi data pribadi, ter-track. KONTEKS bagian 8 melarangnya di-commit |
| `deploy.sql` | ter-track |
| `app/Http/Controllers/PendaftaranController.zip` | ter-track |
| `resources/views/pages/mahasiswa/pendaftaran/vcreateeditmhs.zip`, `viewpendaftaranmhs.zip` | ter-track |

## 6. Catatan lain

### 6.1 Route utilitas publik
`/setup/storage-link` (web:1013) dan `/setup/check-images` (web:1088) adalah closure tanpa middleware, dan keduanya juga ada di `origin/new-version`. Ini dianalisis di Tahap 1.

### 6.2 KONTEKS bagian 5.6 tidak cocok dengan router
Router Laravel memakai definisi **terakhir** untuk method+URI yang sama. Hasil `Router::match` untuk `/prodi|mahasiswa|dosen/reset-password/1` jatuh ke controller TA (`ProdiController`, `MahasiswaController`, `DosenController`), bukan ke controller KP.

### 6.3 Selisih `routes/web.php` dengan `origin/new-version`
- Ditambah: `seminar.himpunan.batal-acc` (POST `/kp/himpunan/seminar/batal-acc`), `pengumpulan-akhir.prodi.acc` (PUT), dan `penilaian.seminar.laporan` (GET, bertoken).
- URI `bimbingan.admin.input.ta` dipindah dari `/bimbingan/input` ke `/bimbingan/input-ta`. Namanya sama.

### 6.3a Perbandingan dengan `routes/web.php` di hosting (ditempel pemilik, 12 Nov 2026)
Hosting sudah memuat ketiga perubahan branch ini yang ada di 6.3: `seminar.himpunan.batal-acc`, URI `/kp/bimbingan/input-ta`, dan `kp.penilaian.seminar.laporan`.

Satu-satunya route lokal yang **tidak ada di hosting** adalah `PUT /kp/pengumpulan-akhir-prodi/acc/{id}`, nama `kp.pengumpulan-akhir.prodi.acc`, `KP\PengumpulanAkhirController@accProdi`, `isProdi` (lokal `web.php:931`). View lokal `resources/views/kp/pages/pengumpulan-akhir/prodi-detail.blade.php:252,262` memakai route itu. Jika view versi hosting juga memakainya, halaman detail pengumpulan akhir prodi di hosting akan error. Perlu konfirmasi.

Perbedaan lainnya hanya pada komentar dan emoji. Perbandingan ini dilakukan dengan membaca manual teks yang ditempel, belum dengan `diff` otomatis. Hosting juga memiliki route ganda, method yang hilang, `/setup/*`, dan catch-all `/{filename}` yang sama dengan lokal, jadi matriks 3.4 berlaku untuk hosting kecuali satu route di atas.

### 6.3b Jawaban pemilik
- Admin fotokopi (type 2) yang lolos `isAdminProdi` dan `isLogin` memang **disengaja**.
- `public/setup-links.php` dan `test-symlink*` **sudah tidak ada** di hosting.
- Himpunan **tidak perlu** mencetak dokumen apa pun (berita acara, surat tugas, lembar persetujuan, riwayat, formulir nilai, serah terima).
- Koreksi: `BimbinganController@create:149` dan `@store:161` (TA) langsung `return back();`, jadi view `pages/mahasiswa/bimbingan/create` tidak pernah dirender dan nama `bimbingan.store` yang tertimpa tidak memicu error saat ini.

### 6.4 Perubahan lokal yang belum di-commit (di luar audit)
Fitur KP "Batalkan Bimbingan" (admin) ada di 4 file. Saklar `return` di `KP/BimbinganController.php:1019` tetap aktif.
