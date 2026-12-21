<?php

namespace App\Models\KP;

use App\Models\Mahasiswa;
use App\Models\KP\Bagian;
use App\Models\Dosen;
use App\Models\KP\RevisiBimbingan;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Model Bimbingan untuk Kerja Praktek
 * Tabel: bimbingan_kps (dengan suffix _kp)
 */
class Bimbingan extends Model
{
    use HasFactory;

    protected $table = 'bimbingan_kps';

    public const DITERIMA = 'diterima';
    public const REVIEW = 'review';
    public const REVISI = 'revisi';

    protected $fillable = [
        'keterangan',
        'lampiran',
        'status',
        'mahasiswa_id',
        'bagian_id',
        'tanggal_bimbingan',
        'tanggal_acc',
        'pembimbing',
        'bukti_bimbingan_offline',
        'tipe',
        'status_offline',
        'lampiran_acc',
        'tanggal_manual_acc',
    ];

    protected $casts = [
        'tanggal_bimbingan' => 'datetime',
        'tanggal_acc' => 'datetime',
        'tanggal_manual_acc' => 'datetime',
    ];

    public function mahasiswa()
    {
        return $this->belongsTo(Mahasiswa::class);
    }

    public function bagian()
    {
        return $this->belongsTo(Bagian::class);
    }

    public function revisis()
    {
        return $this->hasMany(RevisiBimbingan::class, 'bimbingan_id');
    }

    public function dosens()
    {
        return $this->belongsToMany(Dosen::class, 'dosen_bimbingan_kps', 'bimbingan_id', 'dosen_id')
            ->withTimestamps();
    }

    /**
     * Ambil bimbingan KP milik dosen berdasarkan status.
     * Dipakai bersama oleh Dashboard Dosen & Review Bimbingan KP agar hitungan selalu sinkron.
     */
    public static function forDosenByStatus(Dosen $dosen, string $status, array $with = [])
    {
        $applyFilters = function ($query) use ($status, $with) {
            if (!empty($with)) {
                $query->with($with);
            }

            $query->where('bimbingan_kps.status', $status)
                ->whereHas('mahasiswa.pengajuansKP', function ($q) {
                    $q->where('status', 'diterima');
                });

            // Status review yang menunggu validasi Prodi selalu memiliki lampiran_acc + tanggal_manual_acc.
            // Bimbingan online yang sempat kena bug tanggal_manual_acc lama (lampiran_acc null) tetap tampil untuk Dosen.
            if ($status === self::REVIEW) {
                $query->where(function ($q) {
                    $q->whereNull('bimbingan_kps.tanggal_manual_acc')
                        ->orWhereNull('bimbingan_kps.lampiran_acc');
                });
            }
        };

        $pivotQuery = $dosen->bimbingansKP();
        $applyFilters($pivotQuery);
        $results = $pivotQuery->orderBy('bimbingan_kps.tanggal_bimbingan', 'desc')->get();

        // Fallback data lama tanpa pivot dosen_bimbingan_kps
        if ($results->isEmpty()) {
            $mahasiswaIds = $dosen->mahasiswasKP()
                ->wherePivotIn('status', ['pembimbing', 'utama'])
                ->pluck('mahasiswas.id');

            if ($mahasiswaIds->isNotEmpty()) {
                $fallbackQuery = self::whereIn('mahasiswa_id', $mahasiswaIds)
                    ->whereDoesntHave('dosens');
                $applyFilters($fallbackQuery);
                $results = $fallbackQuery->orderBy('bimbingan_kps.tanggal_bimbingan', 'desc')->get();
            }
        }

        return $results;
    }

    protected static function boot()
    {
        parent::boot();

        static::deleting(function ($bimbingan) {
            $bimbingan->revisis()->delete();
        });
    }
}
