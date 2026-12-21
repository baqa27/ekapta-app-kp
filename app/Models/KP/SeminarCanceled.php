<?php

namespace App\Models\KP;

use App\Models\Mahasiswa;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Model SeminarCanceled untuk Kerja Praktek
 * Tabel: seminar_canceled_kps (dengan suffix _kp)
 */
class SeminarCanceled extends Model
{
    use HasFactory;

    protected $table = 'seminar_canceled_kps';

    protected $fillable = [
        'pengajuan_id',
        'mahasiswa_id',
        'alasan',
    ];

    public function mahasiswa()
    {
        return $this->belongsTo(Mahasiswa::class);
    }

    public function pengajuan()
    {
        return $this->belongsTo(Pengajuan::class);
    }
}
