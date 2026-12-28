<?php

namespace App\Http\Controllers\KP;

use App\Helpers\AppHelper;
use App\Helpers\StorageHelper;

// Import KP Models
use App\Models\KP\Jilid;
use App\Models\KP\Pendaftaran;
use App\Models\KP\RevisiJilid;

// Import Shared Models
use App\Models\Admin;
use App\Models\Dosen;
use App\Models\Mahasiswa;
use App\Models\Prodi;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class PengumpulanAkhirController extends \App\Http\Controllers\Controller
{
    public function index()
    {
        // Import TA Jilid Model
        $JilidTA = \App\Models\Jilid::class;
        
        // Ambil data KP
        if (Auth::guard('admin')->user()->type == Admin::TYPE_SUPER_ADMIN) {
            $jilids_kp = Jilid::where('status', '!=', Jilid::JILID_DRAFT)
                ->orderBy('created_at','desc')
                ->get();
        } else {
            $jilids_kp = Jilid::where('status', '!=', Jilid::JILID_DRAFT)
                ->whereIn('status', [Jilid::JILID_VALID, Jilid::JILID_SELESAI])
                ->orderBy('created_at','desc')
                ->get();
        }
        
        // Ambil data TA
        if (Auth::guard('admin')->user()->type == Admin::TYPE_SUPER_ADMIN) {
            $jilids_ta = $JilidTA::orderBy('created_at','desc')->get();
        } else {
            $jilids_ta = $JilidTA::orderBy('created_at','desc')
                ->whereIn('status', ['terkumpul', 'selesai'])
                ->get();
        }

        return view('kp.pages.pengumpulan-akhir.admin-index', [
            'title' => 'Pengumpulan Akhir KP',
            'active' => 'pengumpulan-akhir-kp',
            'sidebar' => Auth::guard('admin')->user()->type == Admin::TYPE_SUPER_ADMIN ? 'partials.sidebarAdmin' : null,
            'jilids' => $jilids_kp, // Backward compatibility
            'jilids_kp' => $jilids_kp,
            'jilids_ta' => $jilids_ta,
        ]);
    }

    /**
     * Halaman index pengumpulan akhir untuk mahasiswa
     * Syarat: Seminar KP sudah selesai
     */
    public function mahasiswaIndex()
    {
        $mahasiswa = Mahasiswa::with(['jilidKP', 'seminarKP'])->findOrFail(Auth::guard('mahasiswa')->user()->id);

        // Cek tahapan: Seminar harus selesai dulu
        if (!AppHelper::canAccessPengumpulanAkhir($mahasiswa)) {
            // Karyawan: syaratnya bimbingan ACC, redirect ke bimbingan (bukan seminar) agar tidak loop
            if (AppHelper::isKaryawanKP($mahasiswa)) {
                return redirect()->route('kp.bimbingan.mahasiswa')->with('warning', 'Selesaikan semua Bimbingan KP (ACC oleh Dosen Pembimbing) terlebih dahulu untuk mengakses Pengumpulan Akhir.');
            }
            return redirect()->route('kp.seminar.mahasiswa')->with('warning', 'Selesaikan tahap Seminar KP terlebih dahulu. Anda harus lulus seminar untuk mengakses Pengumpulan Akhir.');
        }

        return view('kp.pages.pengumpulan-akhir.index', [
            'title' => 'Pengumpulan Akhir KP',
            'active' => 'pengumpulan-akhir-kp',
            'jilids' => $mahasiswa->jilidKP && !$mahasiswa->jilidKP->isDraft() ? [$mahasiswa->jilidKP] : [],
            'jilid' => $mahasiswa->jilidKP,
        ]);
    }

    /**
     * Form Pengumpulan Akhir KP
     * Syarat: Seminar KP sudah selesai (is_lulus = 1)
     */
    public function create()
    {
        $mahasiswa = Mahasiswa::with(['seminarKP','pendaftaransKP','jilidKP'])->findOrFail(Auth::guard('mahasiswa')->user()->id);
        $pendaftaran = $mahasiswa->pendaftaransKP()->where('status', Pendaftaran::DITERIMA)->first();

        // Cek tahapan: Seminar harus selesai dulu
        if (!AppHelper::canAccessPengumpulanAkhir($mahasiswa)) {
            // Karyawan: syaratnya bimbingan ACC, redirect ke bimbingan (bukan seminar) agar tidak loop
            if (AppHelper::isKaryawanKP($mahasiswa)) {
                return redirect()->route('kp.bimbingan.mahasiswa')->with('warning', 'Selesaikan semua Bimbingan KP (ACC oleh Dosen Pembimbing) terlebih dahulu untuk mengakses Pengumpulan Akhir.');
            }
            return redirect()->route('kp.seminar.mahasiswa')->with('warning', 'Selesaikan tahap Seminar KP terlebih dahulu. Anda harus lulus seminar untuk mengakses Pengumpulan Akhir.');
        }

        // Jika sudah ada jilid dan bukan draft, redirect
        if ($mahasiswa->jilidKP && !$mahasiswa->jilidKP->isDraft()) {
            return redirect()->route('kp.pengumpulan-akhir.mahasiswa')->with('warning','Sudah melakukan pengajuan pengumpulan akhir KP. Tunggu validasi oleh Admin');
        }

        // Hitung Waktu Pelaksanaan
        // Mulai: Saat Pendaftaran KP di-ACC
        // Selesai: Saat Bimbingan Terakhir di-ACC
        $latestBimbingan = $mahasiswa->bimbingansKP()
            ->where('status', \App\Models\KP\Bimbingan::DITERIMA)
            ->latest('tanggal_acc')
            ->first();

        $dateStart = $pendaftaran && $pendaftaran->tanggal_acc ? \Carbon\Carbon::parse($pendaftaran->tanggal_acc) : null;
        $dateEnd = $latestBimbingan && $latestBimbingan->tanggal_acc ? \Carbon\Carbon::parse($latestBimbingan->tanggal_acc) : null;

        $waktu_pelaksanaan = '-';
        if ($dateStart && $dateEnd) {
             // Format: 1 Januari 2023 s/d 1 Februari 2023
             $waktu_pelaksanaan = AppHelper::parse_date_short_surat($dateStart) . ' s/d ' . AppHelper::parse_date_short_surat($dateEnd);
        } elseif ($dateStart) {
             $waktu_pelaksanaan = AppHelper::parse_date_short_surat($dateStart) . ' s/d -';
        }

        return view('kp.pages.pengumpulan-akhir.create', [
            'title' => 'Submit Pengumpulan Akhir KP',
            'active' => 'pengumpulan-akhir-kp',
            'mahasiswa' => $mahasiswa,
            'pendaftaran' => $pendaftaran,
            'waktu_pelaksanaan' => $waktu_pelaksanaan,
            'jilid' => $mahasiswa->jilidKP, // Pass jilid draft jika ada
        ]);
    }

    public function store(Request $request)
    {
        $mahasiswa = Auth::guard('mahasiswa')->user();
        
        // Cek apakah ada jilid draft (hanya nilai dari dosen)
        $jilidDraft = $mahasiswa->jilidKP && $mahasiswa->jilidKP->isDraft() ? $mahasiswa->jilidKP : null;
        
        // Jika sudah ada jilid yang bukan draft, redirect
        if ($mahasiswa->jilidKP && !$mahasiswa->jilidKP->isDraft()) {
            return back();
        }
        
        // Log request untuk debug
        \Log::info('Jilid KP store attempt', [
            'mahasiswa_id' => $mahasiswa->id,
            'has_files' => $request->hasFile('lembar_pengesahan'),
            'all_files' => array_keys($request->allFiles()),
        ]);
        
        try {
            $validatedData = $request->validate([
                // lokasi_kp dan waktu_pelaksanaan_kp tidak disimpan ke database (hanya untuk display)
                 'laporan_pdf' => [Rule::requiredIf(function() use($request){
                     return !empty($request->laporan_pdf);
                 }), 'mimes:pdf', 'max:10000'],
                 'laporan_word' => [Rule::requiredIf(function() use($request){
                     return !empty($request->laporan_word);
                 }), $this->docxRule(), 'max:10000'],
                 'lembar_pengesahan' => ['required', 'mimes:pdf', 'max:5000'], // 5MB
                  'lembar_bimbingan' => ['required', 'mimes:pdf', 'max:5000'], // 5MB
                  'lembar_revisi' => ['required', 'mimes:pdf', 'max:5000'], // 5MB
                  'file_project' => ['nullable', 'mimes:zip,rar', 'max:30720'], // 30MB (Opsional)
                  'form_nilai_kp' => ['required', 'mimes:pdf,jpg,jpeg,png', 'max:5000'],
                  'berita_acara' => ['nullable', 'mimes:pdf,jpg,jpeg,png', 'max:5000'],
                  'panduan' => [Rule::requiredIf(function() use($request){
                      return !empty($request->panduan);
                  }), $this->docxRule(), 'max:10000'],
                  'bukti_nilai_instansi' => ['nullable', 'mimes:pdf,jpg,jpeg,png', 'max:5000'],
                  'lampiran' => ['nullable', 'mimes:pdf', 'max:5000'],
                  'link_project' => ['nullable', 'url', 'max:2048'],
            ]);
            
            \Log::info('Validation passed');
        } catch (\Illuminate\Validation\ValidationException $e) {
            \Log::error('Validation failed for jilid KP', [
                'errors' => $e->errors(),
                'mahasiswa_id' => $mahasiswa->id
            ]);
            throw $e;
        }

        try {
            if ($request->laporan_pdf) {
                $validatedData['laporan_pdf'] = StorageHelper::storeKpFile($request->laporan_pdf, $mahasiswa->nim, 'pengumpulan_akhir');
            } else {
                $validatedData['laporan_pdf'] = $request->laporan_link_pdf;
            }
            if ($request->laporan_word) {
                $validatedData['laporan_word'] = StorageHelper::storeKpFile($request->laporan_word, $mahasiswa->nim, 'pengumpulan_akhir');
            } else {
                $validatedData['laporan_word'] = $request->laporan_link;
            }
            $validatedData['lembar_pengesahan'] = StorageHelper::storeKpFile($request->lembar_pengesahan, $mahasiswa->nim, 'pengumpulan_akhir');
            $validatedData['lembar_bimbingan'] = StorageHelper::storeKpFile($request->lembar_bimbingan, $mahasiswa->nim, 'pengumpulan_akhir');
            $validatedData['lembar_revisi'] = StorageHelper::storeKpFile($request->lembar_revisi, $mahasiswa->nim, 'pengumpulan_akhir');
            if ($request->hasFile('file_project')) {
                $validatedData['file_project'] = StorageHelper::storeKpFile($request->file_project, $mahasiswa->nim, 'pengumpulan_akhir');
            } else {
                $validatedData['file_project'] = null;
            }
            $validatedData['form_nilai_kp'] = StorageHelper::storeKpFile($request->form_nilai_kp, $mahasiswa->nim, 'pengumpulan_akhir');
            if ($request->hasFile('berita_acara')) {
                $validatedData['berita_acara'] = StorageHelper::storeKpFile($request->berita_acara, $mahasiswa->nim, 'pengumpulan_akhir');
            } else {
                $validatedData['berita_acara'] = null;
            }
            if ($request->panduan) {
                $validatedData['panduan'] = StorageHelper::storeKpFile($request->panduan, $mahasiswa->nim, 'pengumpulan_akhir');
            } else {
                $validatedData['panduan'] = $request->panduan_link;
            }
            if ($request->bukti_nilai_instansi) {
                $validatedData['bukti_nilai_instansi'] = StorageHelper::storeKpFile($request->bukti_nilai_instansi, $mahasiswa->nim, 'pengumpulan_akhir');
            }
            if ($request->lampiran) {
                $validatedData['lampiran'] = StorageHelper::storeKpFile($request->lampiran, $mahasiswa->nim, 'pengumpulan_akhir');
            }
            $validatedData['mahasiswa_id'] = $mahasiswa->id;
            $validatedData['status'] = Jilid::JILID_REVIEW;
            $validatedData['link_project'] = $request->link_project;

            \Log::info('Files stored, creating/updating jilid', [
                'has_lembar_pengesahan' => !empty($validatedData['lembar_pengesahan']),
                'has_lembar_bimbingan' => !empty($validatedData['lembar_bimbingan']),
                'is_draft_update' => $jilidDraft ? true : false,
            ]);

            // Jika ada jilid draft, update dengan dokumen
            if ($jilidDraft) {
                $jilidDraft->update($validatedData);
                $jilid = $jilidDraft;
                \Log::info('Jilid KP updated from draft', [
                    'jilid_id' => $jilid->id,
                    'mahasiswa_id' => $mahasiswa->id,
                ]);
            } else {
                // Buat jilid baru
                $jilid = Jilid::create($validatedData);
                \Log::info('Jilid KP created', [
                    'jilid_id' => $jilid->id,
                    'mahasiswa_id' => $mahasiswa->id,
                ]);
            }
            
            \Log::info('Jilid KP created successfully', [
                'jilid_id' => $jilid->id,
                'mahasiswa_id' => $mahasiswa->id,
                'has_documents' => !empty($validatedData['lembar_pengesahan'])
            ]);
        } catch (\Exception $e) {
            \Log::error('Error storing jilid KP', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            return back()->with('error', 'Gagal menyimpan data: ' . $e->getMessage());
        }
        
        return redirect()->route('kp.pengumpulan-akhir.mahasiswa')->with('success', 'Pengajuan pengumpulan akhir berhasil. Silahkan tunggu validasi dari Admin');
    }

    public function detail($id)
    {
        $jilid = Jilid::with(['mahasiswa','revisis'])->findOrFail($id);
        $mahasiswa = $jilid->mahasiswa()->with(['bimbingans', 'seminarKP.sesiSeminar.dosenPenguji', 'seminarKP.dosenPenguji', 'jilidKP'])->first();
        // Cari prodi berdasarkan kode ATAU namaprodi untuk backward compatibility
        $prodi = Prodi::where('kode', $mahasiswa->prodi)
            ->orWhere('namaprodi', $mahasiswa->prodi)
            ->first();

        // Hitung Waktu Pelaksanaan
        $pendaftaran = $mahasiswa->pendaftaransKP()->where('status', \App\Models\KP\Pendaftaran::DITERIMA)->first();
        $latestBimbingan = $mahasiswa->bimbingansKP()
            ->where('status', \App\Models\KP\Bimbingan::DITERIMA)
            ->latest('tanggal_acc')
            ->first();

        $dateStart = $pendaftaran && $pendaftaran->tanggal_acc ? \Carbon\Carbon::parse($pendaftaran->tanggal_acc) : null;
        $dateEnd = $latestBimbingan && $latestBimbingan->tanggal_acc ? \Carbon\Carbon::parse($latestBimbingan->tanggal_acc) : null;

        $waktu_pelaksanaan = '-';
        if ($dateStart && $dateEnd) {
             $waktu_pelaksanaan = AppHelper::parse_date_short_surat($dateStart) . ' s/d ' . AppHelper::parse_date_short_surat($dateEnd);
        } elseif ($dateStart) {
             $waktu_pelaksanaan = AppHelper::parse_date_short_surat($dateStart) . ' s/d -';
        }

        return view('kp.pages.pengumpulan-akhir.detail', [
            'title' => 'Detail Pengumpulan Akhir KP',
            'sidebar' => Auth::guard('admin')->user()->type == Admin::TYPE_SUPER_ADMIN ? 'partials.sidebarAdmin' : null,
            'active' => Auth::guard('admin')->user()->type == Admin::TYPE_SUPER_ADMIN ? 'pengumpulan-akhir' : null,
            'jilid' => $jilid,
            'mahasiswa' => $mahasiswa,
            'prodi' => $prodi,
            'is_admin' => true,
            'revisis' => $jilid->revisis()->paginate(5),
            'waktu_pelaksanaan' => $waktu_pelaksanaan,
        ]);
    }

    public function detailMahasiswa($id)
    {
        $jilid = Jilid::with(['mahasiswa','revisis'])->findOrFail($id);
        $mahasiswa = $jilid->mahasiswa()->with(['bimbingans', 'seminarKP.sesiSeminar.dosenPenguji', 'seminarKP.dosenPenguji', 'jilidKP'])->first();
        // Cari prodi berdasarkan kode ATAU namaprodi untuk backward compatibility
        $prodi = Prodi::where('kode', $mahasiswa->prodi)
            ->orWhere('namaprodi', $mahasiswa->prodi)
            ->first();

        if (Auth::guard('mahasiswa')->user()->id != $mahasiswa->id) {
            return back();
        }

        // Hitung Waktu Pelaksanaan
        $pendaftaran = $mahasiswa->pendaftaransKP()->where('status', \App\Models\KP\Pendaftaran::DITERIMA)->first();
        $latestBimbingan = $mahasiswa->bimbingansKP()
            ->where('status', \App\Models\KP\Bimbingan::DITERIMA)
            ->latest('tanggal_acc')
            ->first();

        $dateStart = $pendaftaran && $pendaftaran->tanggal_acc ? \Carbon\Carbon::parse($pendaftaran->tanggal_acc) : null;
        $dateEnd = $latestBimbingan && $latestBimbingan->tanggal_acc ? \Carbon\Carbon::parse($latestBimbingan->tanggal_acc) : null;

        $waktu_pelaksanaan = '-';
        if ($dateStart && $dateEnd) {
             $waktu_pelaksanaan = AppHelper::parse_date_short_surat($dateStart) . ' s/d ' . AppHelper::parse_date_short_surat($dateEnd);
        } elseif ($dateStart) {
             $waktu_pelaksanaan = AppHelper::parse_date_short_surat($dateStart) . ' s/d -';
        }

        return view('kp.pages.pengumpulan-akhir.detail', [
            'title' => 'Detail Pengumpulan Akhir KP',
            'active' => 'pengumpulan-akhir-kp',
            'jilid' => $jilid,
            'mahasiswa' => $mahasiswa,
            'prodi' => $prodi,
            'is_admin' => false,
            'revisis' => $jilid->revisis()->paginate(5),
            'waktu_pelaksanaan' => $waktu_pelaksanaan,
        ]);
    }

    public function edit($id)
    {
        $jilid = Jilid::with(['mahasiswa','revisis'])->findOrFail($id);

        if ($jilid->status != Jilid::JILID_REVISI) {
            return back();
        } elseif (Auth::guard('mahasiswa')->user()->id != $jilid->mahasiswa->id) {
            return back();
        }

        // Hitung Waktu Pelaksanaan
        $mahasiswa = $jilid->mahasiswa;
        $pendaftaran = $mahasiswa->pendaftaransKP()->where('status', \App\Models\KP\Pendaftaran::DITERIMA)->first();
        $latestBimbingan = $mahasiswa->bimbingansKP()
            ->where('status', \App\Models\KP\Bimbingan::DITERIMA)
            ->latest('tanggal_acc')
            ->first();

        $dateStart = $pendaftaran && $pendaftaran->tanggal_acc ? \Carbon\Carbon::parse($pendaftaran->tanggal_acc) : null;
        $dateEnd = $latestBimbingan && $latestBimbingan->tanggal_acc ? \Carbon\Carbon::parse($latestBimbingan->tanggal_acc) : null;

        $waktu_pelaksanaan = '-';
        if ($dateStart && $dateEnd) {
             $waktu_pelaksanaan = AppHelper::parse_date_short_surat($dateStart) . ' s/d ' . AppHelper::parse_date_short_surat($dateEnd);
        } elseif ($dateStart) {
             $waktu_pelaksanaan = AppHelper::parse_date_short_surat($dateStart) . ' s/d -';
        }

        return view('kp.pages.pengumpulan-akhir.edit', [
            'title' => 'Revisi Pengumpulan Akhir KP',
            'active' => 'pengumpulan-akhir-kp',
            'jilid' => $jilid,
            'pendaftaran' => $pendaftaran,
            'revisis' => $jilid->revisis,
            'waktu_pelaksanaan' => $waktu_pelaksanaan,
        ]);
    }


    /**
     * Validasi file .docx yang tidak bergantung pada finfo MIME hosting
     * (finfo di shared hosting sering mendeteksi .docx sebagai application/zip).
     */
    private function docxRule(): \Closure
    {
        return function ($attribute, $value, $fail) {
            $label = str_replace('_', ' ', $attribute);
            if (!$value instanceof \Illuminate\Http\UploadedFile || !$value->isValid()) {
                $fail("The {$label} must be a file of type: docx.");
                return;
            }
            if (strtolower($value->getClientOriginalExtension()) !== 'docx') {
                $fail("The {$label} must be a file of type: docx.");
                return;
            }
            $mime = $value->getMimeType();
            $allowedMimes = [
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'application/zip',
                'application/x-zip-compressed',
                'application/octet-stream',
            ];
            if (!in_array($mime, $allowedMimes, true)) {
                $fail("The {$label} must be a file of type: docx.");
                return;
            }
            if (class_exists(\ZipArchive::class)) {
                $zip = new \ZipArchive();
                if ($zip->open($value->getRealPath()) === true) {
                    $isDocx = $zip->locateName('word/document.xml') !== false;
                    $zip->close();
                    if (!$isDocx) {
                        $fail("The {$label} must be a valid docx document.");
                    }
                } else {
                    $fail("The {$label} must be a valid docx document.");
                }
            }
        };
    }

    public function update(Request $request, $id)
    {
        $jilid = Jilid::with(['mahasiswa'])->findOrFail($id);
        if ($jilid->mahasiswa_id != Auth::guard('mahasiswa')->user()->id) {
            abort(403);
        }
        if ($jilid->status != Jilid::JILID_REVISI) {
            return redirect()->route('kp.pengumpulan-akhir.mahasiswa')->with('warning', 'Pengajuan tidak sedang berstatus revisi.');
        }

        $validatedData = $request->validate([
            // lokasi_kp dan waktu_pelaksanaan_kp tidak disimpan ke database (hanya untuk display)
            // Batas ukuran disamakan dengan store() (create form menjanjikan 5MB PDF, 10MB laporan)
            'laporan_pdf' => [Rule::requiredIf(fn() => !empty($request->laporan_pdf)), 'mimes:pdf', 'max:10000'],
            'laporan_word' => [Rule::requiredIf(fn() => !empty($request->laporan_word)), $this->docxRule(), 'max:10000'],
            'lembar_pengesahan' => [Rule::requiredIf(fn() => !empty($request->lembar_pengesahan)), 'mimes:pdf', 'max:5000'],
            'lembar_bimbingan' => [Rule::requiredIf(fn() => !empty($request->lembar_bimbingan)), 'mimes:pdf', 'max:5000'],
            'lembar_revisi' => [Rule::requiredIf(fn() => !empty($request->lembar_revisi)), 'mimes:pdf', 'max:5000'],
            'berita_acara' => [Rule::requiredIf(fn() => !empty($request->berita_acara)), 'mimes:pdf,jpg,jpeg,png', 'max:5000'],
            'panduan' => [Rule::requiredIf(fn() => !empty($request->panduan)), $this->docxRule(), 'max:10000'],
            'bukti_nilai_instansi' => [Rule::requiredIf(fn() => !empty($request->bukti_nilai_instansi)), 'mimes:pdf,jpg,jpeg,png', 'max:5000'],
            'lampiran' => [Rule::requiredIf(fn() => !empty($request->lampiran)), 'mimes:pdf', 'max:5000'],
            'link_project' => ['nullable', 'url', 'max:2048'],
            'file_project' => [Rule::requiredIf(fn() => !empty($request->file_project)), 'mimes:zip,rar', 'max:30720'],
            'form_nilai_kp' => [Rule::requiredIf(fn() => !empty($request->form_nilai_kp)), 'mimes:pdf,jpg,jpeg,png', 'max:5000'],
        ]);

        $mahasiswa = $jilid->mahasiswa;

        if ($request->laporan_pdf) {
            StorageHelper::deleteKpFile($jilid->laporan_pdf);
            $validatedData['laporan_pdf'] = StorageHelper::storeKpFile($request->laporan_pdf, $mahasiswa->nim, 'pengumpulan_akhir');
        } elseif ($request->laporan_link_pdf) {
            StorageHelper::deleteKpFile($jilid->laporan_pdf);
            $validatedData['laporan_pdf'] = $request->laporan_link_pdf;
        }
        if ($request->laporan_word) {
            StorageHelper::deleteKpFile($jilid->laporan_word);
            $validatedData['laporan_word'] = StorageHelper::storeKpFile($request->laporan_word, $mahasiswa->nim, 'pengumpulan_akhir');
        } elseif ($request->laporan_link) {
            StorageHelper::deleteKpFile($jilid->laporan_word);
            $validatedData['laporan_word'] = $request->laporan_link;
        }
        if ($request->lembar_pengesahan) {
            StorageHelper::deleteKpFile($jilid->lembar_pengesahan);
            $validatedData['lembar_pengesahan'] = StorageHelper::storeKpFile($request->lembar_pengesahan, $mahasiswa->nim, 'pengumpulan_akhir');
        }
         if ($request->lembar_bimbingan) {
            StorageHelper::deleteKpFile($jilid->lembar_bimbingan);
            $validatedData['lembar_bimbingan'] = StorageHelper::storeKpFile($request->lembar_bimbingan, $mahasiswa->nim, 'pengumpulan_akhir');
        }
        if ($request->lembar_revisi) {
            StorageHelper::deleteKpFile($jilid->lembar_revisi);
            $validatedData['lembar_revisi'] = StorageHelper::storeKpFile($request->lembar_revisi, $mahasiswa->nim, 'pengumpulan_akhir');
        }
          if ($request->berita_acara) {
              StorageHelper::deleteKpFile($jilid->berita_acara);
              $validatedData['berita_acara'] = StorageHelper::storeKpFile($request->berita_acara, $mahasiswa->nim, 'pengumpulan_akhir');
          }
          if ($request->panduan) {
             StorageHelper::deleteKpFile($jilid->panduan);
             $validatedData['panduan'] = StorageHelper::storeKpFile($request->panduan, $mahasiswa->nim, 'pengumpulan_akhir');
         } elseif ($request->panduan_link) {
             $validatedData['panduan'] = $request->panduan_link;
         }
         if ($request->bukti_nilai_instansi) {
             StorageHelper::deleteKpFile($jilid->bukti_nilai_instansi);
             $validatedData['bukti_nilai_instansi'] = StorageHelper::storeKpFile($request->bukti_nilai_instansi, $mahasiswa->nim, 'pengumpulan_akhir');
         }
         if ($request->lampiran) {
             StorageHelper::deleteKpFile($jilid->lampiran);
             $validatedData['lampiran'] = StorageHelper::storeKpFile($request->lampiran, $mahasiswa->nim, 'pengumpulan_akhir');
         }
        if ($request->file_project) {
            StorageHelper::deleteKpFile($jilid->file_project);
            $validatedData['file_project'] = StorageHelper::storeKpFile($request->file_project, $mahasiswa->nim, 'pengumpulan_akhir');
        }
         if ($request->form_nilai_kp) {
             StorageHelper::deleteKpFile($jilid->form_nilai_kp);
             $validatedData['form_nilai_kp'] = StorageHelper::storeKpFile($request->form_nilai_kp, $mahasiswa->nim, 'pengumpulan_akhir');
         }

         // Update link_project jika ada
         if ($request->filled('link_project')) {
             $validatedData['link_project'] = $request->link_project;
         }

         $validatedData['status'] = Jilid::JILID_REVIEW;
        $jilid->update($validatedData);

        return redirect()->route('kp.pengumpulan-akhir.mahasiswa')->with('success', 'Pengajuan pengumpulan akhir berhasil. Silahkan tunggu validasi dari Admin');
    }

    public function acc(Request $request, $id)
    {
        $jilid = Jilid::findOrFail($id);

        if ($request->status == Jilid::JILID_REVISI && $request->catatan) {
            $revisi = new RevisiJilid;
            $revisi->catatan = $request->catatan;
            $revisi->jilid_id = $jilid->id;
            $jilid->revisis()->save($revisi);
        }

        $updateData = [
            'status' => $request->status,
            'reviewed_by' => Auth::guard('admin')->user()->id,
            'reviewer_type' => 'admin',
            'tanggal_review' => now(),
        ];

        // Tambahkan total_pembayaran jika ada (dari fotokopian)
        if ($request->total_pembayaran) {
            $updateData['total_pembayaran'] = $request->total_pembayaran;
        }

        $jilid->update($updateData);

        if ($request->status == Jilid::JILID_SELESAI && config('kp.tahap_jilid_perpus_aktif')) {
            $message = 'Pengumpulan Akhir KP Anda Berstatus SELESAI. Selamat!';
            if ($request->total_pembayaran) {
                $message .= ' Silahkan ambil di FOTOKOPIAN FASTIKOM dan lakukan pembayaran sebesar Rp ' . number_format($request->total_pembayaran, 0, ',', '.');
            }
            AppHelper::instance()->send_mail([
                'mail' => $jilid->mahasiswa->email,
                'subject' => 'Pengumpulan Akhir KP',
                'title' => 'EKAPTA',
                'message' => $message,
            ]);
        } elseif ($request->status == Jilid::JILID_VALID) {
            $emailMessage = 'Dokumen Kerja Praktek sudah dikonfirmasi oleh admin';
            if (config('kp.tahap_jilid_perpus_aktif')) {
                $emailMessage .= ' dan siap untuk dijilid. Silahkan konfirmasi dan melakukan pembayaran ke Fotocopy Fastikom dengan membawa dokumen-dokumen asli.';
            } else {
                $emailMessage .= '. Proses pengumpulan akhir KP Anda telah selesai.';
            }
            AppHelper::instance()->send_mail([
                'mail' => $jilid->mahasiswa->email,
                'subject' => 'Pengumpulan Akhir KP',
                'title' => 'EKAPTA',
                'message' => $emailMessage,
            ]);
        } elseif ($request->status == Jilid::JILID_REVISI) {
            AppHelper::instance()->send_mail([
                'mail' => $jilid->mahasiswa->email,
                'subject' => 'Pengumpulan Akhir KP',
                'title' => 'EKAPTA',
                'message' => 'Dokumen Kerja Praktek Berstatus REVISI. Silahkan submit ulang! <br>Ket: '. $request->catatan,
            ]);
        }

        return redirect()->route('kp.pengumpulan-akhir.index')->with('success', 'Pengajuan pengumpulan akhir berhasil di update');
    }

    public function accProdi(Request $request, $id)
    {
        $jilid = Jilid::findOrFail($id);

        // Scope: jilid harus milik mahasiswa prodi ini
        $userProdi = Auth::guard('prodi')->user();
        $mahasiswa = $jilid->mahasiswa;
        if (!($mahasiswa->prodi_id == $userProdi->id || $mahasiswa->prodi == $userProdi->kode || $mahasiswa->prodi == $userProdi->namaprodi)) {
            abort(403, 'Unauthorized action.');
        }

        // Hanya bisa ACC/Revisi saat status REVIEW
        if ($jilid->status != Jilid::JILID_REVIEW) {
            return back()->with('warning', 'Pengajuan sudah divalidasi');
        }

        $request->validate([
            'status' => ['required', Rule::in([Jilid::JILID_VALID, Jilid::JILID_REVISI])],
            'catatan' => ['nullable', 'string'],
        ]);

        if ($request->status == Jilid::JILID_REVISI && $request->catatan) {
            $revisi = new RevisiJilid;
            $revisi->catatan = $request->catatan;
            $revisi->jilid_id = $jilid->id;
            $jilid->revisis()->save($revisi);
        }

        $updateData = [
            'status' => $request->status,
            'reviewed_by' => Auth::guard('prodi')->user()->id,
            'reviewer_type' => 'prodi',
            'tanggal_review' => now(),
        ];

        // Tambahkan total_pembayaran jika ada (dari fotokopian)
        if ($request->total_pembayaran) {
            $updateData['total_pembayaran'] = $request->total_pembayaran;
        }

        $jilid->update($updateData);

        if ($request->status == Jilid::JILID_VALID) {
            AppHelper::instance()->send_mail([
                'mail' => $jilid->mahasiswa->email,
                'subject' => 'Pengumpulan Akhir KP',
                'title' => 'EKAPTA',
                'message' => 'Dokumen Kerja Praktek sudah dikonfirmasi oleh prodi. Silahkan lanjutkan ke tahap berikutnya.',
            ]);
        } elseif ($request->status == Jilid::JILID_REVISI) {
            AppHelper::instance()->send_mail([
                'mail' => $jilid->mahasiswa->email,
                'subject' => 'Pengumpulan Akhir KP',
                'title' => 'EKAPTA',
                'message' => 'Dokumen Kerja Praktek Berstatus REVISI. Silahkan submit ulang! <br>Ket: '. $request->catatan,
            ]);
        }

        return redirect()->route('kp.pengumpulan-akhir.prodi.index')->with('success', 'Pengajuan pengumpulan akhir berhasil di update');
    }

    public function confirmCompleted($id)
    {
        if (!config('kp.tahap_jilid_perpus_aktif')) {
            return back()->with('error', 'Fitur setor perpustakaan tidak aktif');
        }

        $jilid = Jilid::findOrFail($id);

        if ($jilid->status != Jilid::JILID_SELESAI) {
            return back();
        }

        $jilid->update([
            'is_completed' => Jilid::JILID_COMPLETED,
        ]);

        return redirect()->route('kp.pengumpulan-akhir.index')->with('success', 'Konfirmasi setor ke perpus berhasil disimpan');
    }

    public function indexProdi()
    {
        $userProdi = Auth::guard('prodi')->user();

        // Ambil data KP filter by prodi (exclude draft)
        $jilids_kp = Jilid::with('mahasiswa')
            ->whereIn('status', [Jilid::JILID_REVIEW, Jilid::JILID_REVISI, Jilid::JILID_VALID, Jilid::JILID_SELESAI])
            ->whereHas('mahasiswa', function($q) use ($userProdi) {
                $q->where('prodi_id', $userProdi->id)
                  ->orWhereRaw('LOWER(mahasiswas.prodi) = ?', [strtolower($userProdi->kode)])
                  ->orWhereRaw('LOWER(mahasiswas.prodi) = ?', [strtolower($userProdi->namaprodi)]);
            })
            ->orderBy('created_at','desc')
            ->get();

        return view('kp.pages.pengumpulan-akhir.prodi-index', [
            'sidebar' => 'kp.partials.sidebarProdi',
            'title' => 'Data Pengumpulan Akhir KP',
            'active' => 'pengumpulan-akhir-kp',
            'jilids_kp' => $jilids_kp,
        ]);
    }

    public function detailProdi($id)
    {
        $jilid = Jilid::with(['mahasiswa','revisis'])->findOrFail($id);
        $mahasiswa = $jilid->mahasiswa()->with(['bimbingansKP', 'seminarKP.sesiSeminar.dosenPenguji', 'seminarKP.dosenPenguji', 'jilidKP'])->first();
        
        // Relasi prodi
        $prodi = $mahasiswa->prodiRelation;

        // Hitung Waktu Pelaksanaan
        $pendaftaran = $mahasiswa->pendaftaransKP()->where('status', \App\Models\KP\Pendaftaran::DITERIMA)->first();
        $latestBimbingan = $mahasiswa->bimbingansKP()
            ->where('status', \App\Models\KP\Bimbingan::DITERIMA)
            ->latest('tanggal_acc')
            ->first();

        $dateStart = $pendaftaran && $pendaftaran->tanggal_acc ? \Carbon\Carbon::parse($pendaftaran->tanggal_acc) : null;
        $dateEnd = $latestBimbingan && $latestBimbingan->tanggal_acc ? \Carbon\Carbon::parse($latestBimbingan->tanggal_acc) : null;

        $waktu_pelaksanaan = '-';
        if ($dateStart && $dateEnd) {
             $waktu_pelaksanaan = \App\Helpers\AppHelper::parse_date_short_surat($dateStart) . ' s/d ' . \App\Helpers\AppHelper::parse_date_short_surat($dateEnd);
        } elseif ($dateStart) {
             $waktu_pelaksanaan = \App\Helpers\AppHelper::parse_date_short_surat($dateStart) . ' s/d -';
        }

        // Cek apakah karyawan (Pakai helper yang sudah dibuat)
        $is_karyawan = \App\Helpers\AppHelper::isKaryawanKP($mahasiswa);

        return view('kp.pages.pengumpulan-akhir.prodi-detail', [
            'sidebar' => 'kp.partials.sidebarProdi',
            'title' => 'Detail Pengumpulan Akhir KP',
            'active' => 'pengumpulan-akhir-kp',
            'jilid' => $jilid,
            'mahasiswa' => $mahasiswa,
            'prodi' => $prodi,
            'revisis' => $jilid->revisis()->paginate(5),
            'waktu_pelaksanaan' => $waktu_pelaksanaan,
            'is_karyawan' => $is_karyawan,
        ]);
    }

    public function updateNilai(Request $request, $id)
    {
        $jilid = Jilid::findOrFail($id);
        
        $request->validate([
            'nilai_pembimbing' => 'required|numeric|min:0|max:100',
            'nilai_penguji' => 'nullable|numeric|min:0|max:100',
            'nilai_instansi' => 'required|numeric|min:0|max:100',
        ]);

        // Jika nilai penguji kosong (opsional), set 0 atau samakan dengan pembimbing (tergantung kebijakan)
        // Disini kita set 0 jika null, tapi nanti perhitungan nilai akhir pakai bobot
        $nilai_penguji = $request->nilai_penguji ?? 0;

        $jilid->update([
            'nilai_pembimbing' => $request->nilai_pembimbing,
            'nilai_penguji' => $nilai_penguji,
            'nilai_instansi' => $request->nilai_instansi,
        ]);

        // Hitung nilai akhir otomatis (method di Model Jilid)
        $jilid->hitungNilaiAkhir();

        return back()->with('success', 'Nilai Kerja Praktek berhasil disimpan.');
    }

    /**
     * Detail Jilid TA untuk Admin
     * Menampilkan dokumen pengumpulan akhir TA
     */
    public function detailTA($id)
    {
        $jilid = \App\Models\Jilid::with(['mahasiswa','revisis'])->findOrFail($id);
        $mahasiswa = $jilid->mahasiswa()->with(['bimbingans'])->first();
        $prodi = Prodi::where('kode', $mahasiswa->prodi)
            ->orWhere('namaprodi', $mahasiswa->prodi)
            ->first();

        return view('kp.pages.pengumpulan-akhir.detail-ta', [
            'title' => 'Detail Jilid TA',
            'sidebar' => Auth::guard('admin')->user()->type == Admin::TYPE_SUPER_ADMIN ? 'partials.sidebarAdmin' : null,
            'active' => 'pengumpulan-akhir',
            'jilid' => $jilid,
            'mahasiswa' => $mahasiswa,
            'prodi' => $prodi,
            'is_admin' => true,
            'revisis' => $jilid->revisis()->paginate(5),
        ]);
    }

    /**
     * Detail Jilid TA untuk Prodi
     * Menampilkan dokumen pengumpulan akhir TA
     */
    public function detailProdiTA($id)
    {
        $jilid = \App\Models\Jilid::with(['mahasiswa','revisis'])->findOrFail($id);
        $mahasiswa = $jilid->mahasiswa()->with(['bimbingans'])->first();
        $prodi = Prodi::where('kode', $mahasiswa->prodi)
            ->orWhere('namaprodi', $mahasiswa->prodi)
            ->first();

        return view('kp.pages.pengumpulan-akhir.prodi-detail-ta', [
            'sidebar' => 'kp.partials.sidebarProdi',
            'title' => 'Detail Jilid TA',
            'active' => 'pengumpulan-akhir-kp',
            'jilid' => $jilid,
            'mahasiswa' => $mahasiswa,
            'prodi' => $prodi,
            'revisis' => $jilid->revisis()->paginate(5),
        ]);
    }
}




