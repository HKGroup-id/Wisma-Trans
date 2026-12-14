<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Kehadiran staf Housekeeping pada satu tanggal. Tanpa baris = hadir. Batas beban selalu otomatis (BatasBebanStaf).
 * Tugas rangkap tidak disimpan di sini: dibaca dari peran staf (user_roles), lihat BatasBebanStaf.
 */
class StaffAvailability extends Model
{
    protected $fillable = ['user_id', 'work_date', 'is_available', 'note'];

    protected function casts(): array
    {
        return ['work_date' => 'date', 'is_available' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
