<?php

namespace App\Http\Controllers\KP;

use App\Models\KP\Bagian;
use App\Models\KP\Bimbingan;
use App\Models\Mahasiswa;
use App\Models\Prodi;
use App\Models\KP\RevisiBimbingan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use App\Helpers\AppHelper;
use App\Helpers\StorageHelper;
use App\Models\KP\BimbinganCanceled;
use App\Models\Dosen;
use App\Models\KP\Jilid;
use App\Models\KP\Pendaftaran;
use App\Models\KP\Pengajuan;
use App\Models\KP\Seminar;
use App\Models\KP\SeminarCanceled;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class BimbinganController extends \App\Http\Controllers\Controller
{

    public function bimbinganProdi()
    {
        $prodi = Auth::guard('prodi')->user();

        // Ambil mahasiswa berdasarkan prodi_id atau kode prodi
        // HANYA tampilkan mahasiswa yang sudah melakukan pengajuan judul (status diterima)
        $mahasiswas = Mahasiswa::with(['bimbingansKP', 'pengajuansKP', 'pendaftaransKP', 'dosens', 'jilidKP', 'seminarKP', 'bimbingan_canceledsKP'])
            ->where(function($query) use ($prodi) {
                $query->where('prodi', $prodi->namaprodi)
                      ->orWhere('prodi', $prodi->kode)
                      ->orWhere('prodi_id', $prodi->id);
            })
            ->whereHas('pengajuansKP', function($query) {
                $query->where('status', 'diterima');
            })
            ->get();

        return view('kp.pages.admin.bimbingan.bimbingan', [
            'title' => 'Bimbingan Kerja Praktek',
            'active' => 'bimbingan-kp',
            'sidebar' => 'kp.partials.sidebarProdi',
            'module' => 'kp',
            'reviewRoute' => 'kp.bimbingan.review.prodi',
            'canCancelBimbingan' => false,
            'mahasiswas' => $mahasiswas,
        ]);
    }

    public function bimbinganDosen()
    {
        $dosen = Dosen::findOrFail(Auth::guard('dosen')->user()->id);
        $relations = ['mahasiswa', 'bagian.prodi'];

        $bimbingans = Bimbingan::forDosenByStatus($dosen, Bimbingan::REVIEW, $relations);
        $bimbingans_diterima = Bimbingan::forDosenByStatus($dosen, Bimbingan::DITERIMA, $relations);
        $bimbingans_revisi = Bimbingan::forDosenByStatus($dosen, Bimbingan::REVISI, $relations);

        return view('kp.pages.dosen.bimbingan.bimbingan', [
            'title' => 'Bimbingan Kerja Praktek',
            'active' => 'bimbingan-kp',
            'sidebar' => 'kp.partials.sidebarDosen',
            'module' => 'kp',
            'bimbingans' => $bimbingans,
            'bimbingans_diterima' => $bimbingans_diterima,
            'bimbingans_revisi' => $bimbingans_revisi,
        ]);
    }

    /**
     * Halaman Bimbingan KP untuk Mahasiswa
     * Masa aktif bimbingan KP mengikuti tanggal pembayaran pendaftaran.
     */
    public function bimbinganMahasiswa()
    {
        $mahasiswa = Mahasiswa::with(['bimbingansKP'])->findOrFail(Auth::guard('mahasiswa')->user()->id);
        if($mahasiswa->email == '-'){
            return redirect()->route('kp.profile');
        }

        // Cek tahapan: Pendaftaran harus ACC dulu
        $pendaftaran_acc = Pendaftaran::orderBy('created_at', 'desc')
            ->where('mahasiswa_id', Auth::guard('mahasiswa')->user()->id)
            ->where('status', 'diterima')
            ->first();

        if (!$pendaftaran_acc) {
            return redirect()->route('kp.pendaftaran.mahasiswa')->with('warning', 'Selesaikan tahap Pendaftaran KP terlebih dahulu. Pendaftaran harus sudah di-ACC oleh Admin.');
        }

        // KP menggunakan single dosen pembimbing
        $dosenPembimbing = $mahasiswa->dosens()->where('status', 'pembimbing')->first();
        // Fallback untuk data lama (utama/pendamping)
        if (!$dosenPembimbing) {
            $dosenPembimbing = $mahasiswa->dosens()->where('status', 'utama')->first();
        }

        // Cari prodi berdasarkan kode ATAU namaprodi untuk backward compatibility
        $prodi = Prodi::where('kode', Auth::guard('mahasiswa')->user()->prodi)
            ->orWhere('namaprodi', Auth::guard('mahasiswa')->user()->prodi)
            ->first();

        // Cek syarat seminar: semua bab yang diperlukan sudah di-ACC
        $bagians_is_seminar = $prodi ? $prodi->bagiansKP()->where("tahun_masuk", "LIKE", "%" . $mahasiswa->thmasuk . "%")->where('is_seminar', 1)->get() : collect();
        $bimbingans_is_acc_seminar = $mahasiswa->bimbingansKP()->where('status', Bimbingan::DITERIMA)
            ->whereHas('bagian', function($query) {
                $query->where('is_seminar', 1);
            })->get();

        // Syarat seminar terpenuhi jika semua bagian sudah di-ACC
        $is_seminar = false;
        if (count($bimbingans_is_acc_seminar) >= count($bagians_is_seminar)) {
            $is_seminar = true;
        }

        $date_expired = AppHelper::getBimbinganExpiredDateFromPendaftaran($pendaftaran_acc, 6);
        $is_expired = AppHelper::isBimbinganExpiredFromPendaftaran($pendaftaran_acc, 6);

        // Ambil semua bagian berdasarkan tahun masuk mahasiswa
        $bagians = $prodi->bagiansKP()
            ->where(function($query) use ($mahasiswa) {
                $query->where("tahun_masuk", "LIKE", "%" . $mahasiswa->thmasuk . "%")
                      ->orWhereNull("tahun_masuk")
                      ->orWhere("tahun_masuk", "");
            })
            ->orderBy('id')
            ->get();

        // Buat array bimbingan per bagian untuk ditampilkan di view
        $bimbinganPerBagian = [];
        foreach ($bagians as $bagian) {
            // Ambil bimbingan terbaru untuk bagian ini
            $bimbingan = $mahasiswa->bimbingansKP()
                ->where('bagian_id', $bagian->id)
                ->where(function($q) {
                    $q->where('tipe', 'online')->orWhereNull('tipe');
                })
                ->orderBy('id', 'desc')
                ->first();
            $bimbinganPerBagian[] = [
                'bagian' => $bagian,
                'bimbingan' => $bimbingan,
            ];
        }

        // Ambil bimbingan offline
        $bimbinganOffline = $mahasiswa->bimbingansKP()
            ->where('tipe', 'offline')
            ->orderBy('tanggal_bimbingan', 'desc')
            ->get();

        return view('kp.pages.mahasiswa.bimbingan.bimbingan', [
            'title' => 'Bimbingan Kerja Praktek',
            'active' => 'bimbingan-kp',
            'bimbingans_utama' => $mahasiswa->bimbingansKP()->get(), // Semua bimbingan (KP: single pembimbing)
            'bimbingans_pendamping' => collect([]), // Kosong untuk KP
            'bimbingan_per_bagian' => $bimbinganPerBagian, // Data baru untuk tampilan per bagian
            'bimbingan_offline' => $bimbinganOffline, // Data bimbingan offline
            'dosen_utama' => $dosenPembimbing, // Untuk kompatibilitas view
            'dosen_pendamping' => null,
            'dosen_pembimbing' => $dosenPembimbing,
            'date_expired' => $date_expired,
            'is_seminar' => $is_seminar,
            'is_ujian' => false,
            'is_expired' => $is_expired,
            'pendaftaran_acc' => $pendaftaran_acc,
            'mahasiswa' => $mahasiswa,
            'jilid' => $mahasiswa->jilidKP,
            'check_ujian_has_done' => AppHelper::check_ujian_has_done(),
        ]);
    }

    public function create()
    {
        $mahasiswa = Mahasiswa::findOrFail(Auth::guard('mahasiswa')->user()->id);

        // Cek apakah mahasiswa boleh submit bimbingan
        if (!AppHelper::canSubmitBimbinganKP($mahasiswa)) {
            return redirect()->route('kp.bimbingan.mahasiswa')->with('warning', 'Masa bimbingan anda sudah habis, silahkan lakukan perpanjangan KP');
        }

        // Ambil bagian_id dari URL
        $bagian_id = request()->get('bagian_id');
        if (!$bagian_id) {
            return redirect()->route('kp.bimbingan.mahasiswa')->with('warning', 'Pilih bagian bimbingan terlebih dahulu');
        }

        $bagian = Bagian::findOrFail($bagian_id);

        // Cek apakah bagian sudah di-ACC atau sedang review
        $existingBimbingan = $mahasiswa->bimbingansKP()->where('bagian_id', $bagian_id)->first();
        if ($existingBimbingan && $existingBimbingan->status == 'diterima') {
            return redirect()->route('kp.bimbingan.mahasiswa')->with('warning', 'Bagian ini sudah di-ACC');
        }
        if ($existingBimbingan && in_array($existingBimbingan->status, ['review', 'revisi'])) {
            return redirect()->route('kp.bimbingan.mahasiswa')->with('warning', 'Bagian ini sedang dalam proses review');
        }

        return view('kp.pages.mahasiswa.bimbingan.create', [
            'title' => 'Form Bimbingan Kerja Praktek',
            'active' => 'bimbingan-kp',
            'bagian' => $bagian,
        ]);
    }

    /**
     * Store bimbingan KP
     * KP: single dosen pembimbing
     */
    public function store(Request $request)
    {
        $mahasiswa = Mahasiswa::findOrFail(Auth::guard('mahasiswa')->user()->id);

        // Cek apakah mahasiswa boleh submit bimbingan
        if (!AppHelper::canSubmitBimbinganKP($mahasiswa)) {
            return redirect()->route('kp.bimbingan.mahasiswa')->with('warning', 'Masa bimbingan anda sudah habis, silahkan lakukan perpanjangan KP');
        }

        // Cek apakah bagian ini sudah pernah dibuat dan statusnya review/revisi
        $bimbinganPending = Bimbingan::where('mahasiswa_id', $mahasiswa->id)
            ->where('bagian_id', $request->bagian_id)
            ->whereIn('status', ['review', 'revisi'])
            ->first();

        // Cek apakah bagian ini sudah di-ACC
        $bimbinganAcc = Bimbingan::where('mahasiswa_id', $mahasiswa->id)
            ->where('bagian_id', $request->bagian_id)
            ->where('status', 'diterima')
            ->first();

        Bagian::findOrFail($request->bagian_id);

        // KP: single dosen pembimbing
        $dosenPembimbing = $mahasiswa->dosens()->where('status', 'pembimbing')->first();
        // Fallback untuk data lama
        if (!$dosenPembimbing) {
            $dosenPembimbing = $mahasiswa->dosens()->where('status', 'utama')->first();
        }

        // Jika bagian ini sudah di-ACC, tidak bisa submit lagi
        if ($bimbinganAcc) {
            return back()->with('warning', 'Bimbingan dengan bagian ini sudah di-ACC');
        }

        // Jika bagian ini sedang review/revisi, tidak bisa submit lagi
        if ($bimbinganPending) {
            return back()->with('warning', 'Bimbingan dengan bagian ini sedang dalam proses review. Silahkan tunggu review dari dosen pembimbing');
        }

        $request->validate([
            'lampiran' => ['required', 'mimes:pdf', 'max:5000'],
            'bukti_bimbingan_offline' => ['nullable', 'mimes:pdf,jpg,jpeg,png', 'max:5000'],
            'bagian_id' => 'required',
            'keterangan' => 'nullable|string|max:1000',
        ]);

        $bimbingan = new Bimbingan;
        $bimbingan->lampiran = StorageHelper::storeKpFile($request->lampiran, $mahasiswa->nim, 'bimbingan');
        if ($request->bukti_bimbingan_offline) {
            $bimbingan->bukti_bimbingan_offline = StorageHelper::storeKpFile($request->bukti_bimbingan_offline, $mahasiswa->nim, 'bimbingan');
        }
        $bimbingan->keterangan = $request->keterangan;
        $bimbingan->bagian_id = $request->bagian_id;
        $bimbingan->tanggal_bimbingan = now();
        $bimbingan->status = 'review';

        $mahasiswa->bimbingansKP()->save($bimbingan);

        // Attach dosen pembimbing (single for KP)
        if ($dosenPembimbing) {
            $bimbingan->dosens()->attach([$dosenPembimbing->id]);
        }

        return redirect()->route('kp.bimbingan.mahasiswa')->with('success', 'Bimbingan berhasil dibuat. Silahkan tunggu review dari dosen pembimbing');
    }

    /**
     * Form input bimbingan manual (untuk dosen is_manual = true)
     * Mahasiswa langsung input bukti ACC dari dosen offline
     */
    public function createManual()
    {
        $mahasiswa = Mahasiswa::findOrFail(Auth::guard('mahasiswa')->user()->id);

        // Cek apakah mahasiswa boleh submit bimbingan
        if (!AppHelper::canSubmitBimbinganKP($mahasiswa)) {
            return redirect()->route('kp.bimbingan.mahasiswa')->with('warning', 'Masa bimbingan anda sudah habis, silahkan lakukan perpanjangan KP');
        }

        // Cek apakah dosen is_manual
        $dosenPembimbing = $mahasiswa->dosens()->where('status', 'pembimbing')->first();
        if (!$dosenPembimbing) {
            $dosenPembimbing = $mahasiswa->dosens()->where('status', 'utama')->first();
        }

        if (!$dosenPembimbing || !$dosenPembimbing->is_manual) {
            return redirect()->route('kp.bimbingan.mahasiswa')->with('warning', 'Fitur ini hanya untuk dosen dengan mode bimbingan offline');
        }

        // Ambil bagian_id dari URL
        $bagian_id = request()->get('bagian_id');
        if (!$bagian_id) {
            return redirect()->route('kp.bimbingan.mahasiswa')->with('warning', 'Pilih bagian bimbingan terlebih dahulu');
        }

        $bagian = Bagian::findOrFail($bagian_id);

        // Cek apakah bagian sudah di-ACC atau sedang review
        $existingBimbingan = $mahasiswa->bimbingansKP()->where('bagian_id', $bagian_id)->first();
        if ($existingBimbingan && $existingBimbingan->status == 'diterima') {
            return redirect()->route('kp.bimbingan.mahasiswa')->with('warning', 'Bagian ini sudah di-ACC');
        }
        if ($existingBimbingan && in_array($existingBimbingan->status, ['review', 'revisi'])) {
            return redirect()->route('kp.bimbingan.mahasiswa')->with('warning', 'Bagian ini sedang dalam proses review');
        }

        return view('kp.pages.mahasiswa.bimbingan.create-manual', [
            'title' => 'Input Acc Manual Bimbingan',
            'active' => 'bimbingan-kp',
            'bagian' => $bagian,
            'dosen' => $dosenPembimbing,
        ]);
    }

    /**
     * Store bimbingan manual (untuk dosen is_manual = true)
     * Status review dulu, nanti di-ACC oleh prodi
     */
    public function storeManual(Request $request)
    {
        $mahasiswa = Mahasiswa::findOrFail(Auth::guard('mahasiswa')->user()->id);

        // Cek apakah mahasiswa boleh submit bimbingan
        if (!AppHelper::canSubmitBimbinganKP($mahasiswa)) {
            return redirect()->route('kp.bimbingan.mahasiswa')->with('warning', 'Masa bimbingan anda sudah habis, silahkan lakukan perpanjangan KP');
        }

        // Cek apakah dosen is_manual
        $dosenPembimbing = $mahasiswa->dosens()->where('status', 'pembimbing')->first();
        if (!$dosenPembimbing) {
            $dosenPembimbing = $mahasiswa->dosens()->where('status', 'utama')->first();
        }

        if (!$dosenPembimbing || !$dosenPembimbing->is_manual) {
            return back()->with('warning', 'Fitur ini hanya untuk dosen dengan mode bimbingan offline');
        }

        // Cek apakah bagian ini sudah ada (review/diterima)
        $bimbinganExist = Bimbingan::where('mahasiswa_id', $mahasiswa->id)
            ->where('bagian_id', $request->bagian_id)
            ->whereIn('status', ['review', 'diterima'])
            ->first();

        if ($bimbinganExist) {
            return back()->with('warning', 'Bimbingan dengan bagian ini sudah ada');
        }

        $request->validate([
            'lampiran_acc' => 'required|mimes:pdf,jpg,jpeg,png|max:5000',
            'tanggal_acc' => 'required|date',
            'bagian_id' => 'required',
        ]);

        // Gabungkan tanggal dengan jam sekarang
        $tanggalBimbingan = \Carbon\Carbon::parse($request->tanggal_acc)->setTime(
            now()->hour,
            now()->minute,
            now()->second
        );

        $bimbingan = new Bimbingan;
        $bimbingan->lampiran_acc = StorageHelper::storeKpFile($request->lampiran_acc, $mahasiswa->nim, 'bimbingan');
        $bimbingan->keterangan = $request->keterangan;
        $bimbingan->bagian_id = $request->bagian_id;
        $bimbingan->tanggal_bimbingan = $tanggalBimbingan;
        $bimbingan->tanggal_manual_acc = $tanggalBimbingan;
        $bimbingan->status = 'review'; // Review dulu, nanti di-ACC oleh prodi

        $mahasiswa->bimbingansKP()->save($bimbingan);

        // Attach dosen pembimbing
        if ($dosenPembimbing) {
            $bimbingan->dosens()->attach([$dosenPembimbing->id]);
        }

        return redirect()->route('kp.bimbingan.mahasiswa')->with('success', 'Bimbingan berhasil disubmit. Menunggu validasi dari Prodi.');
    }

    public function edit($id)
    {
        $mahasiswa = Mahasiswa::with(['bimbingansKP'])->findOrFail(Auth::guard('mahasiswa')->user()->id);
        // Cari prodi berdasarkan kode ATAU namaprodi untuk backward compatibility
        $prodi = Prodi::where('kode', $mahasiswa->prodi)
            ->orWhere('namaprodi', $mahasiswa->prodi)
            ->first();
        $pendaftaran = Pendaftaran::orderBy('created_at', 'desc')->where('mahasiswa_id', $mahasiswa->id)->where('status', 'diterima')->first();
        $bagians_is_seminar = $prodi
            ? $prodi->bagiansKP()
                ->where(function ($query) use ($mahasiswa) {
                    $query->where("tahun_masuk", "LIKE", "%" . $mahasiswa->thmasuk . "%")
                        ->orWhereNull("tahun_masuk")
                        ->orWhere("tahun_masuk", "");
                })
                ->where('is_seminar', 1)
                ->get()
            : collect();
        $bimbingans_is_acc_seminar = $mahasiswa->bimbingansKP()->where('status', Bimbingan::DITERIMA)
        ->whereHas('bagian', function($query) {
            $query->where('is_seminar', 1);
        })->get();

        if (!AppHelper::canSubmitBimbinganKP($mahasiswa)) {
            return redirect()->route('kp.bimbingan.mahasiswa')->with('warning', 'Masa aktif bimbingan anda sudah berakhir, silahkan lakukan pendaftaran ulang');
        }

        $bimbingan = Bimbingan::with(['dosens'])->findOrFail($id);

        if ($mahasiswa->id != $bimbingan->mahasiswa->id) {
            abort(404);
        } elseif ($bimbingan->status == 'review' || $bimbingan->status == 'diterima') {
            return back()->with('warning', 'Bimbingan tidak dapat disubmit');
        } elseif (
            count($bimbingans_is_acc_seminar) < count($bagians_is_seminar)
            && $bimbingan->bagian->is_pendadaran == 1
        ) {
            return back()->with(
                'warning',
                'Selesaikan semua bagian bimbingan seminar terlebih dahulu sebelum submit ulang bagian pendadaran.'
            );
        }

        return view('kp.pages.mahasiswa.bimbingan.edit', [
            'title' => 'Form Submit Bimbingan Kerja Praktek',
            'bimbingan' => $bimbingan,
            'active' => 'bimbingan-kp',
            'bagians' => $prodi ? $prodi->bagiansKP : collect(),
            'dosen' => $bimbingan->dosens()->first(),
        ]);
    }

    public function bimbinganDetail($id)
    {
        $bimbingan = Bimbingan::with(['revisis','mahasiswa', 'bagian', 'dosens'])->findOrFail($id);
        if ($bimbingan->mahasiswa->id != Auth::guard('mahasiswa')->user()->id) {
            return back()->with('warning', 'Bimbingan tidak ditemukan');
        }
        if ($bimbingan->status == null) {
            return back()->with('warning', 'Harap edit Bimbingan terlebih dahulu');
        }

        $mahasiswa = $bimbingan->mahasiswa;

        // Ambil dosen pembimbing
        $dosen_pembimbing = $mahasiswa->dosens()->where('status', 'pembimbing')->first();
        if (!$dosen_pembimbing) {
            $dosen_pembimbing = $mahasiswa->dosens()->where('status', 'utama')->first();
        }

        // Ambil pengajuan untuk judul KP
        $pengajuan = Pengajuan::where('mahasiswa_id', $mahasiswa->id)
            ->where('status', 'diterima')
            ->first();

        return view('kp.pages.mahasiswa.bimbingan.detail', [
            'title' => 'Detail Bimbingan Kerja Praktek',
            'bimbingan' => $bimbingan,
            'active' => 'bimbingan-kp',
            'revisis' => $bimbingan->revisis()->orderBy('created_at', 'desc')->paginate(5),
            'dosen_pembimbing' => $dosen_pembimbing,
            'pengajuan' => $pengajuan,
        ]);
    }

    public function bimbinganReview($id)
    {
        $bimbingan = Bimbingan::with(['revisis'])->findOrFail($id);
        $mahasiswa = Mahasiswa::with(['bimbingansKP','pengajuansKP'])->find($bimbingan->mahasiswa->id);
        // Cari prodi berdasarkan kode ATAU namaprodi
        $prodi = Prodi::with(['bagiansKP'])->where('kode', $mahasiswa->prodi)
            ->orWhere('namaprodi', $mahasiswa->prodi)
            ->first();
        $pengajuan = $mahasiswa->pengajuansKP()->where('status', 'diterima')->first();

        $bimbingans_acc = $mahasiswa->bimbingansKP()->where('status', 'diterima')->get();

        return view('kp.pages.dosen.bimbingan.review', [
            'title' => 'Review Bimbingan Kerja Praktek',
            'bimbingan' => $bimbingan,
            'active' => 'bimbingan-kp',
            'sidebar' => 'kp.partials.sidebarDosen',
            'module' => 'kp',
            'revisis' => $bimbingan->revisis()->orderBy('created_at', 'desc')->paginate(5),
            'bagians' => $prodi ? $prodi->bagiansKP : collect(),
            'bimbingans_acc' => $bimbingans_acc,
            'mahasiswa' => $mahasiswa,
            'pengajuan' => $pengajuan,
        ]);
    }

    public function update(Request $request)
    {
        $mahasiswa = Auth::guard('mahasiswa')->user();
        $bimbingan = Bimbingan::findOrFail($request->id);
        $cekBimbingan = Bimbingan::where('mahasiswa_id', $mahasiswa->id)->where('status', 'review')->get();

        $pendaftaran = Pendaftaran::orderBy('created_at', 'desc')->where('mahasiswa_id', $mahasiswa->id)->where('status', 'diterima')->first();

        if (!AppHelper::canSubmitBimbinganKP($mahasiswa)) {
            return redirect()->route('kp.bimbingan.mahasiswa')->with('warning', 'Masa aktif bimbingan anda sudah berakhir, silahkan lakukan pendaftaran ulang');
        }

        if ($bimbingan->status == 'diterima' || $bimbingan->status == 'review') {
            return redirect()->route('kp.bimbingan.mahasiswa')->with('warning', 'Bimbingan tidak bisa diedit');
        }

        $validatedData = $request->validate([
            'lampiran' => ['required', 'mimes:pdf', 'max:5000'],
            'keterangan' => 'nullable|string|max:1000',
        ]);
        if ($request->file('lampiran')) {

            $mahasiswa = Mahasiswa::findOrFail(Auth::guard('mahasiswa')->user()->id);
            $validatedData['lampiran'] = StorageHelper::storeKpFile($request->lampiran, $mahasiswa->nim, 'bimbingan');
        }
        if ($bimbingan->status == null) {
            $validatedData['tanggal_bimbingan'] = now();
        }
        $validatedData['status'] = 'review';
        $validatedData['tanggal_bimbingan'] = Carbon::now();
        $validatedData['tanggal_manual_acc'] = null;
        $bimbingan->update($validatedData);
        return redirect()->route('kp.bimbingan.mahasiswa')->with('success', 'Bimbingan berhasil diupdate. Silahkan tunggu review dari dosen pembimbing');
    }

    public function delete(Request $request)
    {
        return back();
    }

    public function accBimbingan(Request $request)
    {
        $bimbingan = Bimbingan::findOrFail($request->id);
        if ($bimbingan->status == 'diterima') {
            return redirect()->route('kp.bimbingan.dosen')->with('warning', 'Bimbingan sudah di Acc');
        }
        $revisi = new RevisiBimbingan;
        $request->validate([
            'catatan' => 'required',
            'lampiran' => [Rule::requiredIf(function () use($request) {
                if (empty($request->lampiran)) {
                    return false;
                }
                return true;
            }), 'mimes:pdf,docx', 'max:5000']
        ]);
        $revisi->catatan = $request->catatan;
        $revisi->lampiran = $bimbingan->lampiran;
        $revisi->dosen_id = Auth::guard('dosen')->user()->id;
        $bimbingan->update([
            'status' => 'diterima',
            'tanggal_acc' => now(),
        ]);
        $bimbingan->revisis()->save($revisi);
        if ($bimbingan->mahasiswa->email != '-') {
            AppHelper::instance()->send_mail([
                'mail' => $bimbingan->mahasiswa->email,
                'subject' => 'Bimbingan Kerja Praktek',
                'title' => 'EKAPTA',
                'message' => 'Selamat Bimbingan Kerja Praktek Anda <b>'.$bimbingan->bagian->bagian.'</b> Berstatus DITERIMA. Silahkan lanjutkan ke bab berikutnya. Catatan: '.$request->catatan,
            ]);
        }
        return redirect()->route('kp.bimbingan.dosen')->with('success', 'Bimbingan berhasil di Acc');
    }

    public function revisiBimbingan(Request $request)
    {
        $bimbingan = Bimbingan::findOrFail($request->id);
        if ($bimbingan->status == 'diterima' || $bimbingan->status == 'revisi') {
            return redirect()->route('kp.bimbingan.dosen')->with('warning', 'Bimbingan tidak bisa direvisi');
        }

        $revisi = new RevisiBimbingan;
        $request->validate([
            'catatan' => 'required',
            'lampiran' => [Rule::requiredIf(function () use($request) {
                if (empty($request->lampiran)) {
                    return false;
                }
                return true;
            }), 'mimes:pdf,docx', 'max:5000']
        ]);

        if($request->lampiran){
            $revisi->lampiran_revisi = StorageHelper::storeKpFile($request->lampiran, $bimbingan->mahasiswa->nim, 'bimbingan');
        }
        $revisi->catatan = $request->catatan;
        $revisi->lampiran = $bimbingan->lampiran;
        $revisi->dosen_id = Auth::guard('dosen')->user()->id;
        $bimbingan->revisis()->save($revisi);
        $bimbingan->update([
            'status' => 'revisi',
        ]);
        if ($bimbingan->mahasiswa->email != '-') {
            AppHelper::instance()->send_mail([
                'mail' => $bimbingan->mahasiswa->email,
                'subject' => 'Bimbingan Kerja Praktek',
                'title' => 'EKAPTA',
                'message' => 'From: <b>'.Auth::guard('dosen')->user()->nama.', '.Auth::guard('dosen')->user()->gelar.'</b><br>Bimbingan Kerja Praktek Anda <b>'.$bimbingan->bagian->bagian.'</b> Berstatus REVISI. Silahkan perbaiki kemudian submit ulang. <br><br> Catatan revisi : '. $request->catatan,
            ]);
        }
        return redirect()->route('kp.bimbingan.dosen')->with('success', 'Bimbingan berhasil direvisi');
    }

    public function deleteRevisiBimbingan(Request $request)
    {
        $revisi = RevisiBimbingan::findOrFail($request->id);
        StorageHelper::deleteKpFile($revisi->lampiran);
        $revisi->delete();
        return back()->with('success', 'Revisi berhasil dihapus');
    }

    public function cancelAcc(Request $request)
    {
        $bimbingan = Bimbingan::findOrFail($request->id);
        $bimbingan->update([
            'status' => 'review',
            'tanggal_acc' => null,
        ]);
        return back()->with('success', 'Acc bimbingan berhasil dibatalkan');
    }

    public function cancelRevisi(Request $request)
    {
        $bimbingan = Bimbingan::findOrFail($request->id);
        $bimbingan->update([
            'status' => 'review',
        ]);
        return back()->with('success', 'Revisi bimbingan berhasil dibatalkan');
    }

    public function reviewProdi($id)
    {
        $bimbingan = Bimbingan::with(['mahasiswa', 'bagian', 'revisis'])->findOrFail($id);
        $mahasiswa = $bimbingan->mahasiswa;
        $pengajuan = $mahasiswa->pengajuansKP()->where('status', 'diterima')->first();

        // KP: single dosen pembimbing
        $dosen_pembimbing = $mahasiswa->dosens()->where('status', 'pembimbing')->first();
        // Fallback untuk data lama
        if (!$dosen_pembimbing) {
            $dosen_pembimbing = $mahasiswa->dosens()->where('status', 'utama')->first();
        }

        $data = [
            'title' => 'Review Bimbingan KP',
            'active' => 'bimbingan-input-kp',
            'sidebar' => 'kp.partials.sidebarProdi',
            'module' => 'kp',
            'bimbingan' => $bimbingan,
            'pengajuan' => $pengajuan,
            'dosen_pembimbing' => $dosen_pembimbing,
            'mahasiswa' => $mahasiswa,
            'revisis' => $bimbingan->revisis()->orderBy('created_at', 'desc')->paginate(10),
        ];

        return view('kp.pages.prodi.bimbingan.review', $data);
    }

    public function bimbinganAdmin()
    {
        $mahasiswas = Mahasiswa::with(['bimbingansKP', 'pendaftaransKP', 'dosens', 'seminarKP', 'pengajuansKP', 'jilidKP', 'bimbingan_canceledsKP'])->get();
        return view('kp.pages.admin.bimbingan.bimbingan', [
            'title' => 'Laporan Bimbingan Kerja Praktek',
            'active' => 'bimbingan-kp',
            'sidebar' => 'kp.partials.sidebarAdmin',
            'module' => 'kp',
            'reviewRoute' => 'kp.bimbingan.review.admin',
            'canCancelBimbingan' => true,
            'mahasiswas' => $mahasiswas,
        ]);
    }

    public function reviewAdmin($id)
    {
        $pengajuan = Pengajuan::findOrFail($id);

        // KP: single dosen pembimbing
        $dosen_pembimbing = $pengajuan->mahasiswa->dosens()->where('status', 'pembimbing')->first();
        // Fallback untuk data lama
        if (!$dosen_pembimbing) {
            $dosen_pembimbing = $pengajuan->mahasiswa->dosens()->where('status', 'utama')->first();
        }

        $data = [
            'title' => 'Detail Bimbingan Kerja Praktek',
            'active' => 'bimbingan-kp',
            'sidebar' => 'kp.partials.sidebarAdmin',
            'module' => 'kp',
            'pengajuan' => $pengajuan,
            'dosen_pembimbing' => $dosen_pembimbing,
            'mahasiswa' => $pengajuan->mahasiswa,
        ];

        return view('kp.pages.admin.bimbingan.detail', $data);
    }

    public function bimbinganDosenProgress()
    {
        $dosen = Dosen::findOrFail(Auth::guard('dosen')->user()->id);

        $mahasiswas = $dosen->mahasiswasKP()
            ->with(['bimbingansKP.bagian', 'pengajuansKP', 'pendaftaransKP'])
            ->whereHas('pengajuansKP', function ($query) {
                $query->where('status', Pengajuan::DITERIMA);
            })
            ->where(function ($query) use ($dosen) {
                $query->where('dosen_mahasiswas.status', 'pembimbing')
                    ->orWhereHas('bimbingansKP.dosens', function ($query) use ($dosen) {
                        $query->where('dosens.id', $dosen->id);
                    });
            })
            ->get();

        return view('kp.pages.dosen.bimbingan.bimbingan-progress', [
            'title' => 'Bimbingan Kerja Praktek',
            'active' => 'bimbingan-progress-kp',
            'sidebar' => 'kp.partials.sidebarDosen',
            'module' => 'kp',
            'mahasiswas' => $mahasiswas,
        ]);
    }

    public function rekapDosen()
    {
        $prodi =  Prodi::with(['dosens'])->findOrFail(Auth::guard('prodi')->user()->id);
        $dosens = $prodi->dosens()->with(['mahasiswasKP'])->get();

        return view('kp.pages.prodi.bimbingan.rekap-dosen', [
            'title' => 'Rekap Bimbingan Dosen',
            'sidebar' => 'kp.partials.sidebarProdi',
            'module' => 'kp',
            'active' => 'dashboard',
            'dosens' => $dosens,
        ]);
    }

    public function bimbinganAdminInput()
    {
        // Cek HANYA berdasarkan route name untuk menentukan sidebar
        // JANGAN pakai Auth::guard karena bisa confusing (session berbagi)
        $routeName = request()->route()->getName();

        $isProdi = false;
        $prodi = null;

        // Cek apakah route mengandung 'prodi' (bukan 'admin')
        if (str_contains($routeName, 'prodi') && !str_contains($routeName, 'admin')) {
            $prodi = Prodi::findOrFail(Auth::guard('prodi')->user()->id);
            $sidebar = 'kp.partials.sidebarProdi';
            $isProdi = true;
        } else {
            // Default ke admin
            $sidebar = 'kp.partials.sidebarAdmin';
            $isProdi = false;
        }

        // ============ KHUSUS BIMBINGAN MANUAL SAJA ============
        // Tab Aktif: Mahasiswa yang punya Ajuan Bimbingan Manual PENDING
        $queryManualPending = \App\Models\KP\AjuanBimbinganManualKP::where('status', 'pending');
        if ($isProdi) {
            $queryManualPending->whereHas('mahasiswa', function($q) use ($prodi) {
                $q->where('prodi_id', $prodi->id)
                  ->orWhere('prodi', $prodi->kode)
                  ->orWhere('prodi', $prodi->namaprodi);
            });
        }
        $idsAktif = $queryManualPending->pluck('mahasiswa_id')->unique()->toArray();
        $mahasiswas_aktif = Mahasiswa::whereIn('id', $idsAktif)
            ->with(['dosens', 'prodiRelation', 'bimbingansKP'])
            ->get();

        // ============ Tab Selesai: Mahasiswa yang punya Bimbingan Manual ACC ============
        $queryManualAcc = \App\Models\KP\AjuanBimbinganManualKP::where('status', 'acc');
        if ($isProdi) {
            $queryManualAcc->whereHas('mahasiswa', function($q) use ($prodi) {
                $q->where('prodi_id', $prodi->id)
                  ->orWhere('prodi', $prodi->kode)
                  ->orWhere('prodi', $prodi->namaprodi);
            });
        }
        $idsSelesai = $queryManualAcc->pluck('mahasiswa_id')->unique()->toArray();
        $mahasiswas_selesai = Mahasiswa::whereIn('id', $idsSelesai)
            ->with(['dosens', 'prodiRelation', 'bimbingansKP'])
            ->get();

        return view('kp.pages.admin.bimbingan.bimbingan-input', [
            'title' => 'Validasi Bimbingan KP',
            'sidebar' => $sidebar,
            'active' => 'bimbingan-input-kp',
            'mahasiswas_aktif' => $mahasiswas_aktif,
            'mahasiswas_selesai' => $mahasiswas_selesai,
            'createRoute' => $isProdi ? 'kp.bimbingan.prodi.input.create' : 'kp.bimbingan.admin.input.create',
        ]);
    }

    public function bimbinganAdminInputCreate($dosen_id, $mahasiswa_id)
    {
        // Cek HANYA berdasarkan route name untuk menentukan sidebar
        // JANGAN pakai Auth::guard karena bisa confusing (session berbagi)
        $routeName = request()->route()->getName();

        // Cek apakah route mengandung 'prodi' (bukan 'admin')
        // ATAU cek dari referrer URL
        $referer = request()->headers->get('referer');
        $isProdi = false;

        if (str_contains($routeName, 'prodi') && !str_contains($routeName, 'admin')) {
            $sidebar = 'kp.partials.sidebarProdi';
            $route = 'kp.bimbingan.prodi.input';
            $isProdi = true;
        } elseif ($referer && str_contains($referer, 'prodi')) {
            // Jika datang dari halaman prodi
            $sidebar = 'kp.partials.sidebarProdi';
            $route = 'kp.bimbingan.prodi.input';
            $isProdi = true;
        } elseif (Auth::guard('prodi')->check() && !Auth::guard('admin')->check()) {
            // Fallback: cek guard HANYA jika prodi login dan admin TIDAK login
            $sidebar = 'kp.partials.sidebarProdi';
            $route = 'kp.bimbingan.prodi.input';
            $isProdi = true;
        } else {
            // Default ke admin
            $sidebar = 'kp.partials.sidebarAdmin';
            $route = 'kp.bimbingan.admin.input';
            $isProdi = false;
        }

        $dosen = Dosen::findOrFail($dosen_id);
        $mahasiswa = Mahasiswa::findOrFail($mahasiswa_id);

        // Cari prodi berdasarkan kode ATAU namaprodi untuk backward compatibility
        $prodi = Prodi::where('kode', $mahasiswa->prodi)
            ->orWhere('namaprodi', $mahasiswa->prodi)
            ->first();
        $bagians = $prodi ? $prodi->bagiansKP()->where("tahun_masuk", "LIKE", "%" . $mahasiswa->thmasuk . "%")->orderBy('id')->get() : collect();

        // Buat array bimbingan per bagian
        $bimbingan_per_bagian = [];
        foreach ($bagians as $bagian) {
            $bimbingan = $mahasiswa->bimbingansKP()->where('bagian_id', $bagian->id)->first();
            $bimbingan_per_bagian[] = [
                'bagian' => $bagian,
                'bimbingan' => $bimbingan,
            ];
        }

        // NEW: Ambil Ajuan Bimbingan Manual
        $ajuan_manuals = \App\Models\KP\AjuanBimbinganManualKP::where('mahasiswa_id', $mahasiswa->id)
            ->orderBy('created_at', 'desc')->get();

        return view('kp.pages.admin.bimbingan.bimbingan-store', [
            'title' => 'Validasi Bimbingan KP',
            'sidebar' => $sidebar,
            'active' => 'bimbingan-input-kp',
            'dosen' => $dosen,
            'mahasiswa' => $mahasiswa,
            'bimbingan_per_bagian' => $bimbingan_per_bagian,
            'dosen_mahasiswa' => DB::table('dosen_mahasiswas')->where('mahasiswa_id', $mahasiswa->id)->where('dosen_id', $dosen->id)->first(),
            'route' => $route,
            'ajuan_manuals' => $ajuan_manuals,
        ]);
    }

    public function bimbinganAdminInputStore(Request $request)
    {
        $request->validate([
            'lampiran' => [Rule::requiredIf(function() use($request) {
                if (empty($request->lampiran)) {
                    return false;
                }
                return true;
            }) ,'mimes:pdf', 'max:5000'],
        ]);
        if($request->lampiran){
            $mahasiswa = Mahasiswa::findOrFail($request->mahasiswa_id);
            $lampiran = StorageHelper::storeKpFile($request->lampiran, $mahasiswa->nim, 'bimbingan');
            DB::table('dosen_mahasiswas')->where('mahasiswa_id', $request->mahasiswa_id)->where('dosen_id', $request->dosen_id)->update(['lampiran' => $lampiran]);
        }
        $dates = $request->dates ?? [];
        $ids = $request->ids ?? [];
        for ($i = 0; $i < count($dates); $i++) {
            if ($dates[$i] != null && isset($ids[$i]) && !empty($ids[$i])) {
                $bimbingan = Bimbingan::findOrFail($ids[$i]);
                // Hanya ACC jika status masih review
                if ($bimbingan->status == 'review') {
                    $bimbingan->update([
                        "status" => "diterima",
                        "tanggal_acc" => $dates[$i],
                    ]);
                    if ($bimbingan->mahasiswa->email != '-') {
                        AppHelper::instance()->send_mail([
                            'mail' => $bimbingan->mahasiswa->email,
                            'subject' => 'Bimbingan Kerja Praktek',
                            'title' => 'EKAPTA',
                            'message' => 'Selamat Bimbingan Kerja Praktek Anda <b>'.$bimbingan->bagian->bagian.'</b> Berstatus DITERIMA. Silahkan lanjutkan ke bab berikutnya.',
                        ]);
                    }
                }
            }
        }
        return back()->with('success', 'Berhasil disimpan');
    }

    public function public($id)
    {
        $mahasiswa = Mahasiswa::with(['bimbingansKP'])->where('id', base64_decode($id))->first();
        if (!$mahasiswa) {
            abort(404);
        }
        $pengajuan = $mahasiswa->pengajuansKP()->where('status', Pengajuan::DITERIMA)->first();
        // Cari prodi berdasarkan kode ATAU namaprodi untuk backward compatibility
        $prodi = Prodi::where('kode', $mahasiswa->prodi)
            ->orWhere('namaprodi', $mahasiswa->prodi)
            ->first();

        // KP: single dosen pembimbing
        $dosen_pembimbing = $mahasiswa->dosens()->where('status', 'pembimbing')->first();
        // Fallback untuk data lama
        if (!$dosen_pembimbing) {
            $dosen_pembimbing = $mahasiswa->dosens()->where('status', 'utama')->first();
        }

        $pendaftaran_acc = Pendaftaran::orderBy('created_at', 'desc')->where('mahasiswa_id', $mahasiswa->id)->where('status', 'diterima')->first();
        return view('kp.pages.public.detail', [
            'title' => 'Riwayat Bimbingan Mahasiswa',
            'mahasiswa' => $mahasiswa,
            'prodi' => $prodi,
            'dosen_pembimbing' => $dosen_pembimbing,
            'date_expired' => AppHelper::getBimbinganExpiredDateFromPendaftaran($pendaftaran_acc, 6),
            'is_expired' => AppHelper::isBimbinganExpiredFromPendaftaran($pendaftaran_acc, 6),
            'pengajuan' => $pengajuan ? $pengajuan : null,
            'pendaftaran' => $pendaftaran_acc ? $pendaftaran_acc : null,
        ]);
    }

    public function bimbinganCanceled($id)
    {
        // Comment jika ingin aktifkan pembatalan bimbingan, un-comment jika ingin non-aktifkan pembatalan bimbingan
        // return back()->with('warning', 'Mohon maaf, saat ini fitur sedang di non-aktifkan');

        $result = DB::transaction(function () use ($id) {
            $mahasiswa = Mahasiswa::where('id', $id)->lockForUpdate()->firstOrFail();

            $jilids = Jilid::where('mahasiswa_id', $mahasiswa->id)->lockForUpdate()->get();
            foreach ($jilids as $jilid) {
                if (!$jilid->isDraft()) {
                    return ['status' => 'blocked_jilid'];
                }
            }

            $pengajuan = $mahasiswa->pengajuansKP()
                ->where('status', Pengajuan::DITERIMA)
                ->lockForUpdate()
                ->first();

            if (!$pengajuan) {
                return ['status' => 'no_pengajuan'];
            }

            foreach ($jilids as $jilid) {
                $jilid->delete();
            }

            $seminars = Seminar::with(['reviews.revisis', 'revisis'])
                ->where('mahasiswa_id', $mahasiswa->id)
                ->where('pengajuan_id', $pengajuan->id)
                ->lockForUpdate()
                ->get();

            $seminarIds = $seminars->pluck('id')->all();

            foreach ($seminars as $seminar) {
                foreach ($seminar->revisis as $revisi) {
                    $revisi->delete();
                }

                foreach ($seminar->reviews as $review) {
                    $review->revisis()->delete();
                    $review->delete();
                }

                $seminarCanceled = new SeminarCanceled();
                $seminarCanceled->pengajuan_id = $pengajuan->id;
                $seminarCanceled->mahasiswa_id = $mahasiswa->id;
                $seminarCanceled->alasan = 'Seminar KP dibatalkan bersamaan dengan pembatalan bimbingan oleh admin';
                $seminarCanceled->save();

                $seminar->delete();
            }

            $mahasiswa->pengajuansKP()
                ->where('status', Pengajuan::DITERIMA)
                ->update(['status' => 'dibatalkan']);

            $mahasiswa->pendaftaransKP()
                ->whereIn('status', [Pendaftaran::DITERIMA, Pendaftaran::REVIEW, Pendaftaran::REVISI])
                ->update(['status' => 'dibatalkan']);

            $dosenPembimbing = $mahasiswa->dosens()->wherePivot('status', 'pembimbing')->first();
            $alasan = 'Bimbingan KP dibatalkan oleh admin';
            if ($dosenPembimbing) {
                $namaDosen = trim($dosenPembimbing->nama . ($dosenPembimbing->gelar ? ', ' . $dosenPembimbing->gelar : ''));
                $alasan .= ' (Pembimbing: ' . $namaDosen . ')';
            }

            $bimbinganCanceled = new BimbinganCanceled();
            $bimbinganCanceled->pengajuan_id = $pengajuan->id;
            $bimbinganCanceled->mahasiswa_id = $mahasiswa->id;
            $bimbinganCanceled->alasan = $alasan;
            $bimbinganCanceled->save();

            $bimbinganIds = Bimbingan::where('mahasiswa_id', $mahasiswa->id)
                ->lockForUpdate()
                ->pluck('id');

            if ($bimbinganIds->isNotEmpty()) {
                DB::table('dosen_bimbingan_kps')->whereIn('bimbingan_id', $bimbinganIds)->delete();
                DB::table('ajuan_bimbingan_manual_kps')->whereIn('bimbingan_id', $bimbinganIds)->delete();
                DB::table('revisi_bimbingan_kps')->whereIn('bimbingan_id', $bimbinganIds)->delete();
                Bimbingan::whereIn('id', $bimbinganIds)->delete();
            }

            // Hanya lepas pembimbing KP (status 'pembimbing'), jangan sentuh pembimbing TA ('utama'/'pendamping')
            DB::table('dosen_mahasiswas')
                ->where('mahasiswa_id', $mahasiswa->id)
                ->where('status', 'pembimbing')
                ->delete();

            return [
                'status' => 'ok',
                'mahasiswa_id' => $mahasiswa->id,
                'pengajuan_id' => $pengajuan->id,
                'bimbingan_ids' => $bimbinganIds->all(),
                'seminar_ids' => $seminarIds,
            ];
        });

        if ($result['status'] === 'blocked_jilid') {
            return back()->with('warning', 'Tidak bisa dibatalkan. Mahasiswa sudah melakukan pengumpulan akhir KP.');
        }

        if ($result['status'] === 'no_pengajuan') {
            return back()->with('warning', 'Tidak ada pengajuan KP aktif yang bisa dibatalkan.');
        }

        Log::info('Bimbingan KP dibatalkan oleh admin', [
            'admin_id' => Auth::guard('admin')->id(),
            'ip' => request()->ip(),
            'mahasiswa_id' => $result['mahasiswa_id'],
            'pengajuan_id' => $result['pengajuan_id'],
            'bimbingan_ids' => $result['bimbingan_ids'],
            'seminar_ids' => $result['seminar_ids'],
        ]);

        return back()->with('success', 'Bimbingan KP berhasil dibatalkan');
    }

    // ==================== BIMBINGAN OFFLINE ====================

    public function createOffline()
    {
        return view('kp.pages.mahasiswa.bimbingan.create-offline', [
            'title' => 'Input Bimbingan Offline',
            'active' => 'bimbingan-kp',
        ]);
    }

    public function storeOffline(Request $request)
    {
        $mahasiswa = Mahasiswa::findOrFail(Auth::guard('mahasiswa')->user()->id);

        $request->validate([
            'tanggal_bimbingan' => 'required|date',
            'keterangan' => 'required',
            'bukti_bimbingan_offline' => 'required|mimes:pdf,jpg,jpeg,png|max:5000',
        ]);

        $bimbingan = new Bimbingan;
        $bimbingan->tanggal_bimbingan = $request->tanggal_bimbingan;
        $bimbingan->keterangan = $request->keterangan;
        $bimbingan->bukti_bimbingan_offline = StorageHelper::storeKpFile($request->bukti_bimbingan_offline, $mahasiswa->nim, 'bimbingan-offline');
        $bimbingan->tipe = 'offline';
        $bimbingan->status_offline = 'pending';
        $bimbingan->mahasiswa_id = $mahasiswa->id;

        $bimbingan->save();

        return redirect()->route('kp.bimbingan.mahasiswa')->with('success', 'Bimbingan offline berhasil disubmit. Menunggu verifikasi dari prodi.');
    }

    public function detailOffline($id)
    {
        $bimbingan = Bimbingan::findOrFail($id);

        if ($bimbingan->mahasiswa_id != Auth::guard('mahasiswa')->user()->id) {
            return back()->with('warning', 'Bimbingan tidak ditemukan');
        }

        return view('kp.pages.mahasiswa.bimbingan.detail-offline', [
            'title' => 'Detail Bimbingan Offline',
            'active' => 'bimbingan-kp',
            'bimbingan' => $bimbingan,
        ]);
    }

    public function verifyOffline(Request $request)
    {
        $bimbingan = Bimbingan::findOrFail($request->id);
        $bimbingan->update([
            'status_offline' => 'verified',
        ]);

        return back()->with('success', 'Bimbingan offline berhasil diverifikasi');
    }

    public function rejectOffline(Request $request)
    {
        $bimbingan = Bimbingan::findOrFail($request->id);
        $bimbingan->update([
            'status_offline' => 'rejected',
        ]);

        return back()->with('success', 'Bimbingan offline ditolak');
    }

    // ==================== SUBMIT ACC MANUAL (untuk dosen is_manual) ====================

    /**
     * Form input acc manual untuk mahasiswa
     * Digunakan ketika dosen pembimbing is_manual = true
     */
    public function submitAccManual($id)
    {
        $bimbingan = Bimbingan::with(['bagian', 'mahasiswa'])->findOrFail($id);
        $mahasiswa = Mahasiswa::findOrFail(Auth::guard('mahasiswa')->user()->id);

        // Pastikan bimbingan milik mahasiswa yang login
        if ($bimbingan->mahasiswa_id != $mahasiswa->id) {
            return back()->with('warning', 'Bimbingan tidak ditemukan');
        }

        // Pastikan status review atau revisi
        if (!in_array($bimbingan->status, ['review', 'revisi'])) {
            return back()->with('warning', 'Bimbingan tidak dapat disubmit');
        }

        // Ambil dosen pembimbing
        $dosen = $mahasiswa->dosens()->where('status', 'pembimbing')->first();
        if (!$dosen) {
            $dosen = $mahasiswa->dosens()->where('status', 'utama')->first();
        }

        // Pastikan dosen is_manual
        if (!$dosen || !$dosen->is_manual) {
            return back()->with('warning', 'Fitur ini hanya untuk dosen dengan mode bimbingan offline');
        }

        return view('kp.pages.mahasiswa.bimbingan.submit-acc-manual', [
            'title' => 'Input Acc Manual Bimbingan',
            'active' => 'bimbingan-kp',
            'bimbingan' => $bimbingan,
            'dosen' => $dosen,
        ]);
    }

    /**
     * Store acc manual dari mahasiswa
     */
    public function submitAccManualStore(Request $request)
    {
        $bimbingan = Bimbingan::findOrFail($request->id);
        $mahasiswa = Mahasiswa::findOrFail(Auth::guard('mahasiswa')->user()->id);

        // Pastikan bimbingan milik mahasiswa yang login
        if ($bimbingan->mahasiswa_id != $mahasiswa->id) {
            return back()->with('warning', 'Bimbingan tidak ditemukan');
        }

        $request->validate([
            'lampiran_acc' => 'required|mimes:pdf,jpg,jpeg,png|max:5000',
            'tanggal_manual_acc' => 'required|date',
        ]);

        // Upload lampiran acc
        $lampiran_acc = StorageHelper::storeKpFile($request->lampiran_acc, $mahasiswa->nim, 'bimbingan');

        // Gabungkan tanggal dengan jam sekarang
        $tanggalManualAcc = \Carbon\Carbon::parse($request->tanggal_manual_acc)->setTime(
            now()->hour,
            now()->minute,
            now()->second
        );

        $bimbingan->update([
            'lampiran_acc' => $lampiran_acc,
            'tanggal_manual_acc' => $tanggalManualAcc,
            'tanggal_bimbingan' => $tanggalManualAcc, // Update tanggal bimbingan juga
            'status' => 'review', // Ubah status ke review untuk validasi prodi
            'catatan' => null, // Hapus catatan revisi
        ]);

        return redirect()->route('kp.bimbingan.mahasiswa')->with('success', 'Lembar acc bimbingan berhasil diupload. Silahkan tunggu validasi dari prodi.');
    }

    // ==================== ACC & REVISI BIMBINGAN UNTUK PRODI ====================

    /**
     * ACC Bimbingan oleh Prodi/Admin
     */
    public function accBimbinganProdi(Request $request)
    {
        $bimbingan = Bimbingan::findOrFail($request->id);

        if ($bimbingan->status == 'diterima') {
            return back()->with('warning', 'Bimbingan sudah di ACC');
        }

        $request->validate([
            'tanggal_acc' => 'required|date',
        ]);

        // Gabungkan tanggal dengan jam sekarang
        $tanggalAcc = \Carbon\Carbon::parse($request->tanggal_acc)->setTime(
            now()->hour,
            now()->minute,
            now()->second
        );

        $bimbingan->update([
            'status' => 'diterima',
            'tanggal_acc' => $tanggalAcc,
            'tanggal_bimbingan' => $bimbingan->tanggal_bimbingan ?? $tanggalAcc,
        ]);

        // Simpan catatan jika ada
        if ($request->catatan) {
            $revisi = new RevisiBimbingan;
            $revisi->catatan = $request->catatan;
            $revisi->lampiran = $bimbingan->lampiran;
            $bimbingan->revisis()->save($revisi);
        }

        // Cek apakah mahasiswa karyawan
        $mahasiswa = $bimbingan->mahasiswa;
        $is_karyawan = \App\Helpers\AppHelper::isKaryawanKP($mahasiswa);

        // Jika mahasiswa karyawan, cek apakah semua bimbingan sudah ACC
        if ($is_karyawan) {
            // Ambil prodi mahasiswa
            $prodi = \App\Models\Prodi::where('kode', $mahasiswa->prodi)
                ->orWhere('namaprodi', $mahasiswa->prodi)
                ->first();
            
            // Hitung total bagian yang harus dibimbing
            $bagians_is_seminar = $prodi ? $prodi->bagiansKP()
                ->where("tahun_masuk", "LIKE", "%" . $mahasiswa->thmasuk . "%")
                ->where('is_seminar', 1)
                ->count() : 0;
            
            // Hitung bimbingan yang sudah ACC
            $bimbingans_acc_count = $mahasiswa->bimbingansKP()
                ->where('status', Bimbingan::DITERIMA)
                ->whereHas('bagian', function ($query) {
                    $query->where('is_seminar', 1);
                })
                ->count();
            
            // Jika semua bimbingan sudah ACC dan belum ada seminar
            if ($bimbingans_acc_count >= $bagians_is_seminar && !$mahasiswa->seminarKP) {
                // Auto-create seminar entry dengan status selesai
                $pengajuan = $mahasiswa->pengajuansKP()->where('status', 'diterima')->first();
                
                if ($pengajuan) {
                    $seminar = new \App\Models\KP\Seminar();
                    $seminar->mahasiswa_id = $mahasiswa->id;
                    $seminar->pengajuan_id = $pengajuan->id;
                    $seminar->status_seminar = 'selesai'; // Langsung selesai untuk karyawan
                    $seminar->is_valid = \App\Models\KP\Seminar::DITERIMA;
                    $seminar->save();
                    
                    \Log::info('Auto-created seminar for karyawan', [
                        'mahasiswa_id' => $mahasiswa->id,
                        'seminar_id' => $seminar->id
                    ]);
                }
            }
        }

        // Kirim email notifikasi
        if ($bimbingan->mahasiswa->email != '-') {
            AppHelper::instance()->send_mail([
                'mail' => $bimbingan->mahasiswa->email,
                'subject' => 'Bimbingan Kerja Praktek',
                'title' => 'EKAPTA',
                'message' => 'Selamat Bimbingan Kerja Praktek Anda <b>'.$bimbingan->bagian->bagian.'</b> Berstatus DITERIMA. Silahkan lanjutkan ke bab berikutnya.',
            ]);
        }

        return back()->with('success', 'Bimbingan '.$bimbingan->bagian->bagian.' berhasil di ACC');
    }

    /**
     * Revisi Bimbingan oleh Prodi/Admin
     */
    public function revisiBimbinganProdi(Request $request)
    {
        $bimbingan = Bimbingan::findOrFail($request->id);

        if ($bimbingan->status == 'diterima') {
            return back()->with('warning', 'Bimbingan sudah di ACC, tidak bisa direvisi');
        }

        $request->validate([
            'catatan' => 'required',
        ]);

        // Ambil dosen pembimbing mahasiswa
        $dosen = $bimbingan->mahasiswa->dosens()->where('status', 'pembimbing')->first();
        if (!$dosen) {
            $dosen = $bimbingan->mahasiswa->dosens()->where('status', 'utama')->first();
        }

        // Pastikan ada dosen
        if (!$dosen) {
            return back()->with('warning', 'Mahasiswa belum memiliki dosen pembimbing');
        }

        // Simpan catatan revisi
        $revisi = new RevisiBimbingan;
        $revisi->catatan = $request->catatan;
        $revisi->lampiran = $bimbingan->lampiran;
        $revisi->dosen_id = $dosen->id;
        $revisi->reviewer_type = 'prodi';
        $revisi->prodi_id = auth('prodi')->user()->id; // Fix: gunakan ->user()->id untuk mendapatkan ID integer
        $bimbingan->revisis()->save($revisi);

        // Update status dan hapus lampiran_acc jika ada (untuk bimbingan manual)
        $updateData = ['status' => 'revisi'];

        // Jika bimbingan manual (ada lampiran_acc), hapus lampiran_acc dan tanggal_manual_acc
        if ($bimbingan->lampiran_acc) {
            $updateData['lampiran_acc'] = null;
            $updateData['tanggal_manual_acc'] = null;
        }

        $bimbingan->update($updateData);

        // Kirim email notifikasi
        if ($bimbingan->mahasiswa->email != '-') {
            AppHelper::instance()->send_mail([
                'mail' => $bimbingan->mahasiswa->email,
                'subject' => 'Bimbingan Kerja Praktek',
                'title' => 'EKAPTA',
                'message' => 'Bimbingan Kerja Praktek Anda <b>'.$bimbingan->bagian->bagian.'</b> Berstatus REVISI. Silahkan perbaiki dan submit ulang. Catatan: '.$request->catatan,
            ]);
        }

        return back()->with('success', 'Bimbingan '.$bimbingan->bagian->bagian.' berhasil direvisi');
    }

}



