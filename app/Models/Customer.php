<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'user_id', 'institution_id', 'full_name', 'phone', 'email',
        'gender', 'date_of_birth', 'is_active',
        'pic_confirmed_at', 'pic_confirmed_by', 'pic_confirmed_institution_id', 'pic_confirmation_note',
    ];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'is_active' => 'boolean',
            'pic_confirmed_at' => 'datetime',
        ];
    }

    /**
     * Penanggung jawab sudah dikonfirmasi Manager sebagai pegawai instansi $i (database/sql/struktur.sql).
     * Konfirmasi hanya berlaku untuk instansi yang dikonfirmasi; PIC yang pindah instansi perlu dikonfirmasi lagi.
     */
    public function picDikonfirmasiUntuk(?Institution $i): bool
    {
        return $i !== null && $this->pic_confirmed_at !== null && (int) $this->pic_confirmed_institution_id === (int) $i->id;
    }

    public function picConfirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pic_confirmed_by');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }
}
