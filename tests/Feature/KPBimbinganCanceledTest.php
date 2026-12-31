<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Dosen;
use App\Models\KP\Bimbingan;
use App\Models\KP\BimbinganCanceled;
use App\Models\KP\Jilid;
use App\Models\KP\Pendaftaran;
use App\Models\KP\Pengajuan;
use App\Models\KP\Seminar;
use App\Models\KP\SeminarCanceled;
use App\Models\Mahasiswa;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class KPBimbinganCanceledTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Config::set('database.default', 'sqlite');
        Config::set('database.connections.sqlite.database', ':memory:');
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        $this->createProductionMatchingSchema();
    }

    protected function createProductionMatchingSchema(): void
    {
        Schema::create('admins', function (Blueprint $table) {
            $table->id();
            $table->string('kode')->nullable();
            $table->string('nik')->nullable();
            $table->string('nama');
            $table->string('email')->nullable();
            $table->string('password');
            $table->integer('type')->default(Admin::TYPE_SUPER_ADMIN);
            $table->timestamps();
        });

        Schema::create('prodis', function (Blueprint $table) {
            $table->id();
            $table->string('kode');
            $table->string('namaprodi');
            $table->timestamps();
        });

        Schema::create('mahasiswas', function (Blueprint $table) {
            $table->id();
            $table->string('nim');
            $table->string('nama');
            $table->string('prodi')->nullable();
            $table->unsignedBigInteger('prodi_id')->nullable();
            $table->string('hp')->nullable();
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->timestamps();
        });

        Schema::create('dosens', function (Blueprint $table) {
            $table->id();
            $table->string('nidn')->nullable();
            $table->string('nama');
            $table->string('gelar')->nullable();
            $table->timestamps();
        });

        Schema::create('dosen_mahasiswas', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('dosen_id');
            $table->unsignedBigInteger('mahasiswa_id');
            $table->string('status');
            $table->string('lampiran')->nullable();
            $table->timestamps();
        });

        Schema::create('pengajuan_kps', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('mahasiswa_id');
            $table->unsignedBigInteger('prodi_id');
            $table->string('judul');
            $table->string('status')->default('review');
            $table->timestamps();
        });

        Schema::create('revisi_pengajuan_kps', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pengajuan_id');
            $table->text('catatan')->nullable();
            $table->string('lampiran')->nullable();
            $table->timestamps();
        });

        Schema::create('pendaftaran_kps', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pengajuan_id');
            $table->unsignedBigInteger('mahasiswa_id');
            $table->string('status')->default('review');
            $table->timestamps();
        });

        Schema::create('bagian_kps', function (Blueprint $table) {
            $table->id();
            $table->string('bagian');
            $table->unsignedBigInteger('prodi_id')->nullable();
            $table->timestamps();
        });

        Schema::create('bimbingan_kps', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('mahasiswa_id');
            $table->unsignedBigInteger('bagian_id');
            $table->text('keterangan')->nullable();
            $table->string('status')->nullable();
            $table->date('tanggal_bimbingan')->nullable();
            $table->timestamps();
        });

        Schema::create('dosen_bimbingan_kps', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('dosen_id');
            $table->unsignedBigInteger('bimbingan_id');
            $table->timestamps();
        });

        Schema::create('revisi_bimbingan_kps', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('bimbingan_id');
            $table->text('catatan')->nullable();
            $table->timestamps();
        });

        Schema::create('ajuan_bimbingan_manual_kps', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('bimbingan_id');
            $table->unsignedBigInteger('mahasiswa_id');
            $table->string('foto_lembar_bimbingan')->nullable();
            $table->date('tanggal_bimbingan')->nullable();
            $table->string('status')->default('pending');
            $table->timestamps();
        });

        // Exact production schema: ONLY id, pengajuan_id, mahasiswa_id, alasan, timestamps
        Schema::create('bimbingan_canceled_kps', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pengajuan_id');
            $table->unsignedBigInteger('mahasiswa_id');
            $table->text('alasan');
            $table->timestamps();
        });

        Schema::create('seminar_kps', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pengajuan_id');
            $table->unsignedBigInteger('mahasiswa_id');
            $table->timestamps();
        });

        Schema::create('revisi_seminar_kps', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('seminar_id');
            $table->text('catatan')->nullable();
            $table->timestamps();
        });

        Schema::create('review_seminar_kps', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('seminar_id');
            $table->unsignedBigInteger('dosen_id');
            $table->string('dosen_status')->nullable();
            $table->string('status')->default('review');
            $table->timestamps();
        });

        Schema::create('revisi_review_seminar_kps', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('review_seminar_id');
            $table->text('catatan')->nullable();
            $table->timestamps();
        });

        // Exact production schema: ONLY id, pengajuan_id, mahasiswa_id, alasan, timestamps
        Schema::create('seminar_canceled_kps', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pengajuan_id');
            $table->unsignedBigInteger('mahasiswa_id');
            $table->text('alasan');
            $table->timestamps();
        });

        Schema::create('jilid_kps', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('mahasiswa_id');
            $table->string('status')->default('0');
            $table->integer('is_completed')->default(0);
            $table->timestamps();
        });
    }

    public function test_super_admin_can_cancel_kp_bimbingan_without_touching_ta_pembimbing(): void
    {
        $admin = Admin::create([
            'nama' => 'Super Admin',
            'email' => 'admin@example.test',
            'password' => bcrypt('secret'),
            'type' => Admin::TYPE_SUPER_ADMIN,
        ]);

        $prodiId = DB::table('prodis')->insertGetId([
            'kode' => 'TI',
            'namaprodi' => 'Teknik Informatika',
        ]);

        $mahasiswa = Mahasiswa::create([
            'nim' => '2022150001',
            'nama' => 'Budi Santoso',
            'prodi' => 'TI',
            'prodi_id' => $prodiId,
            'hp' => '6281234567890',
            'email' => 'budi@example.test',
        ]);

        $dosenKP = Dosen::create(['nama' => 'Dr. Andi', 'gelar' => 'M.Kom']);
        $dosenTA = Dosen::create(['nama' => 'Dr. Siti', 'gelar' => 'M.T']);

        DB::table('dosen_mahasiswas')->insert([
            ['dosen_id' => $dosenKP->id, 'mahasiswa_id' => $mahasiswa->id, 'status' => 'pembimbing'],
            ['dosen_id' => $dosenTA->id, 'mahasiswa_id' => $mahasiswa->id, 'status' => 'utama'],
        ]);

        $pengajuan = Pengajuan::create([
            'mahasiswa_id' => $mahasiswa->id,
            'prodi_id' => $prodiId,
            'judul' => 'Sistem Informasi KP',
            'status' => Pengajuan::DITERIMA,
        ]);

        // Simulate duplicate active pendaftarans as seen in production
        Pendaftaran::create([
            'pengajuan_id' => $pengajuan->id,
            'mahasiswa_id' => $mahasiswa->id,
            'status' => Pendaftaran::DITERIMA,
        ]);
        Pendaftaran::create([
            'pengajuan_id' => $pengajuan->id,
            'mahasiswa_id' => $mahasiswa->id,
            'status' => Pendaftaran::DITERIMA,
        ]);

        $bagianId = DB::table('bagian_kps')->insertGetId([
            'bagian' => 'BAB I',
            'prodi_id' => $prodiId,
        ]);

        $bimbingan = Bimbingan::create([
            'mahasiswa_id' => $mahasiswa->id,
            'bagian_id' => $bagianId,
            'keterangan' => 'Draft BAB I',
            'status' => Bimbingan::REVIEW,
        ]);

        DB::table('dosen_bimbingan_kps')->insert([
            'dosen_id' => $dosenKP->id,
            'bimbingan_id' => $bimbingan->id,
        ]);
        DB::table('revisi_bimbingan_kps')->insert([
            'bimbingan_id' => $bimbingan->id,
            'catatan' => 'Perbaiki latar belakang',
        ]);
        DB::table('ajuan_bimbingan_manual_kps')->insert([
            'bimbingan_id' => $bimbingan->id,
            'mahasiswa_id' => $mahasiswa->id,
            'foto_lembar_bimbingan' => 'foto.jpg',
            'tanggal_bimbingan' => '2026-10-01',
            'status' => 'pending',
        ]);

        $seminar = Seminar::create([
            'pengajuan_id' => $pengajuan->id,
            'mahasiswa_id' => $mahasiswa->id,
        ]);
        DB::table('revisi_seminar_kps')->insert([
            'seminar_id' => $seminar->id,
            'catatan' => 'Revisi berkas',
        ]);
        $reviewId = DB::table('review_seminar_kps')->insertGetId([
            'seminar_id' => $seminar->id,
            'dosen_id' => $dosenKP->id,
            'dosen_status' => 'penguji',
            'status' => 'review',
        ]);
        DB::table('revisi_review_seminar_kps')->insert([
            'review_seminar_id' => $reviewId,
            'catatan' => 'Revisi review',
        ]);

        // Draft jilid (created when pembimbing inputs grade before dokumen)
        Jilid::create([
            'mahasiswa_id' => $mahasiswa->id,
            'status' => Jilid::JILID_DRAFT,
        ]);

        $response = $this->actingAs($admin, 'admin')
            ->from('/kp/bimbingan-admin')
            ->get(route('kp.bimbingan.canceled', $mahasiswa->id));

        $response->assertRedirect('/kp/bimbingan-admin');
        $response->assertSessionHas('success', 'Bimbingan KP berhasil dibatalkan');

        $this->assertEquals('dibatalkan', $pengajuan->fresh()->status);
        $this->assertEquals(0, Pendaftaran::where('mahasiswa_id', $mahasiswa->id)->where('status', 'diterima')->count());
        $this->assertEquals(2, Pendaftaran::where('mahasiswa_id', $mahasiswa->id)->where('status', 'dibatalkan')->count());

        $this->assertEquals(0, Bimbingan::where('mahasiswa_id', $mahasiswa->id)->count());
        $this->assertEquals(0, DB::table('dosen_bimbingan_kps')->count());
        $this->assertEquals(0, DB::table('revisi_bimbingan_kps')->count());
        $this->assertEquals(0, DB::table('ajuan_bimbingan_manual_kps')->count());

        $this->assertEquals(0, Seminar::where('mahasiswa_id', $mahasiswa->id)->count());
        $this->assertEquals(0, DB::table('revisi_seminar_kps')->count());
        $this->assertEquals(0, DB::table('review_seminar_kps')->count());
        $this->assertEquals(0, DB::table('revisi_review_seminar_kps')->count());
        $this->assertEquals(0, Jilid::where('mahasiswa_id', $mahasiswa->id)->count());

        // Canceled history archived with real production schema
        $canceledBimbingan = BimbinganCanceled::where('mahasiswa_id', $mahasiswa->id)->first();
        $this->assertNotNull($canceledBimbingan);
        $this->assertEquals($pengajuan->id, $canceledBimbingan->pengajuan_id);
        $this->assertStringContainsString('Dr. Andi, M.Kom', $canceledBimbingan->alasan);

        $canceledSeminar = SeminarCanceled::where('mahasiswa_id', $mahasiswa->id)->first();
        $this->assertNotNull($canceledSeminar);
        $this->assertEquals($pengajuan->id, $canceledSeminar->pengajuan_id);

        // KP pembimbing detached, TA pembimbing preserved
        $this->assertEquals(0, DB::table('dosen_mahasiswas')->where('mahasiswa_id', $mahasiswa->id)->where('status', 'pembimbing')->count());
        $this->assertEquals(1, DB::table('dosen_mahasiswas')->where('mahasiswa_id', $mahasiswa->id)->where('status', 'utama')->count());

        // Repeat cancel returns warning and does not duplicate history
        $repeatResponse = $this->actingAs($admin, 'admin')
            ->from('/kp/bimbingan-admin')
            ->get(route('kp.bimbingan.canceled', $mahasiswa->id));

        $repeatResponse->assertRedirect('/kp/bimbingan-admin');
        $repeatResponse->assertSessionHas('warning', 'Tidak ada pengajuan KP aktif yang bisa dibatalkan.');
        $this->assertEquals(1, BimbinganCanceled::where('mahasiswa_id', $mahasiswa->id)->count());
    }

    public function test_cancel_is_blocked_when_student_has_non_draft_pengumpulan_akhir(): void
    {
        $admin = Admin::create([
            'nama' => 'Super Admin',
            'email' => 'admin@example.test',
            'password' => bcrypt('secret'),
            'type' => Admin::TYPE_SUPER_ADMIN,
        ]);

        $prodiId = DB::table('prodis')->insertGetId([
            'kode' => 'TI',
            'namaprodi' => 'Teknik Informatika',
        ]);

        $mahasiswa = Mahasiswa::create([
            'nim' => '2022150002',
            'nama' => 'Ani Wijaya',
            'prodi' => 'TI',
            'prodi_id' => $prodiId,
        ]);

        $pengajuan = Pengajuan::create([
            'mahasiswa_id' => $mahasiswa->id,
            'prodi_id' => $prodiId,
            'judul' => 'Aplikasi KP Final',
            'status' => Pengajuan::DITERIMA,
        ]);

        Jilid::create([
            'mahasiswa_id' => $mahasiswa->id,
            'status' => Jilid::JILID_VALID,
        ]);

        $response = $this->actingAs($admin, 'admin')
            ->from('/kp/bimbingan-admin')
            ->get(route('kp.bimbingan.canceled', $mahasiswa->id));

        $response->assertRedirect('/kp/bimbingan-admin');
        $response->assertSessionHas('warning', 'Tidak bisa dibatalkan. Mahasiswa sudah melakukan pengumpulan akhir KP.');
        $this->assertEquals(Pengajuan::DITERIMA, $pengajuan->fresh()->status);
        $this->assertEquals(0, BimbinganCanceled::count());
    }

    public function test_non_super_admin_cannot_cancel_kp_bimbingan(): void
    {
        $fotokopiAdmin = Admin::create([
            'nama' => 'Admin Fotokopi',
            'email' => 'fc@example.test',
            'password' => bcrypt('secret'),
            'type' => Admin::TYPE_ADMIN_FOTOCOPY,
        ]);

        $response = $this->actingAs($fotokopiAdmin, 'admin')
            ->get(route('kp.bimbingan.canceled', 1));

        $response->assertStatus(403);
    }

    public function test_canceled_pengajuan_detail_view_renders_without_error(): void
    {
        $prodiId = DB::table('prodis')->insertGetId([
            'kode' => 'TI',
            'namaprodi' => 'Teknik Informatika',
        ]);

        $mahasiswa = Mahasiswa::create([
            'nim' => '2022150003',
            'nama' => 'Citra',
            'prodi' => 'TI',
            'prodi_id' => $prodiId,
        ]);

        $pengajuan = Pengajuan::create([
            'mahasiswa_id' => $mahasiswa->id,
            'prodi_id' => $prodiId,
            'judul' => 'Judul Dibatalkan',
            'status' => 'dibatalkan',
        ]);

        BimbinganCanceled::create([
            'pengajuan_id' => $pengajuan->id,
            'mahasiswa_id' => $mahasiswa->id,
            'alasan' => 'Bimbingan KP dibatalkan oleh admin (Pembimbing: Dr. Andi, M.Kom)',
        ]);

        $response = $this->actingAs($mahasiswa, 'mahasiswa')
            ->get(route('kp.pengajuan.detail', $pengajuan->id));

        $response->assertStatus(200);
        $response->assertSee('Bimbingan KP dibatalkan oleh admin (Pembimbing: Dr. Andi, M.Kom)');
    }

    public function test_admin_bimbingan_view_renders_canceled_student_in_tab_2(): void
    {
        $admin = Admin::create([
            'nama' => 'Super Admin',
            'email' => 'admin@example.test',
            'password' => bcrypt('secret'),
            'type' => Admin::TYPE_SUPER_ADMIN,
        ]);

        $prodiId = DB::table('prodis')->insertGetId([
            'kode' => 'TI',
            'namaprodi' => 'Teknik Informatika',
        ]);

        $mahasiswa = Mahasiswa::create([
            'nim' => '2022150004',
            'nama' => 'Dedi',
            'prodi' => 'TI',
            'prodi_id' => $prodiId,
            'hp' => '6281234567890',
        ]);

        $pengajuan = Pengajuan::create([
            'mahasiswa_id' => $mahasiswa->id,
            'prodi_id' => $prodiId,
            'judul' => 'Judul KP Canceled Tab 2',
            'status' => 'dibatalkan',
        ]);

        BimbinganCanceled::create([
            'pengajuan_id' => $pengajuan->id,
            'mahasiswa_id' => $mahasiswa->id,
            'alasan' => 'Bimbingan KP dibatalkan oleh admin (Pembimbing: Dr. Andi, M.Kom)',
        ]);

        $response = $this->actingAs($admin, 'admin')->get(route('kp.bimbingan.admin'));
        $response->assertStatus(200);
        $response->assertSee('Judul KP Canceled Tab 2');
        $response->assertSee('DIBATALKAN');
        $response->assertSee('Bimbingan KP dibatalkan oleh admin (Pembimbing: Dr. Andi, M.Kom)');
    }
}
