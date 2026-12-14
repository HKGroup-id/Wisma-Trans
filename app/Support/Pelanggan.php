<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Data pelanggan dari isian tamu (nama, nomor WhatsApp, email).
 * Tamu dikenali dari nomor HP; akun yang sedang masuk memakai data pelanggannya sendiri.
 * Akun yang belum punya data pelanggan ditautkan ke pelanggan bernomor HP itu, supaya pesanannya tampil
 * di halaman Pesanan saya. Nomor milik akun lain ditolak: pesanan itu akan tampil di akun orang lain.
 *
 * Nomor yang sudah terdaftar: email yang diisi (dan berbeda) menggantikan email tersimpan, supaya bukti pemesanan dan
 * nota terkirim ke alamat yang baru diketik. Nama tersimpan (data CRM) tidak ditimpa; nama yang diisi dicatat di
 * reservasi yang sedang dibuat. Perubahan menunggu dicatat di reservasi lewat perubahanUntuk().
 */
final class Pelanggan
{
    /** @var array<int, list<string>> catatan perubahan per id pelanggan, diambil saat reservasinya dibuat */
    private static array $perubahan = [];

    /**
     * @param  array{name: string, phone: string, email?: ?string}  $data  sudah dinormalisasi dan divalidasi
     */
    public static function dariIsian(array $data, ?User $user, string $kolomHp = 'phone'): Customer
    {
        if ($punya = $user?->customer()->first()) {
            return $punya;
        }

        $customer = Customer::withTrashed()->firstOrNew(['phone' => $data['phone']]);
        if ($user && $customer->user_id !== null && $customer->user_id !== $user->id) {
            throw ValidationException::withMessages([$kolomHp => 'Nomor ini terdaftar di akun lain. Gunakan nomor WhatsApp Anda sendiri.']);
        }
        if ($user && $customer->user_id === null) {
            $customer->user_id = $user->id;
        }
        $catatan = [];
        if (! $customer->exists) {
            $customer->fill(['full_name' => $data['name'], 'email' => $data['email'] ?? null, 'is_active' => true]);
        } else {
            $email = trim((string) ($data['email'] ?? ''));
            $lama = (string) $customer->email;
            if ($email !== '' && strcasecmp($lama, $email) !== 0) {
                $customer->email = $email;
                if ($lama !== '') {
                    $catatan[] = 'Email pemesan diperbarui dari '.self::samarkanEmail($lama).' ke '.self::samarkanEmail($email);
                    Log::info('Email pelanggan diperbarui dari isian', ['pelanggan' => $customer->id, 'lama' => self::samarkanEmail($lama), 'baru' => self::samarkanEmail($email)]);
                }
            }
            $nama = trim((string) ($data['name'] ?? ''));
            if (trim((string) $customer->full_name) === '') {
                $customer->full_name = $nama;
            } elseif ($nama !== '' && mb_strtolower($nama) !== mb_strtolower(trim($customer->full_name))) {
                $catatan[] = "Nama pemesan diisi: {$nama}";
            }
        }
        $customer->save();
        if ($customer->trashed()) {
            $customer->restore();
        }
        if ($catatan !== []) {
            self::$perubahan[$customer->id] = $catatan;
        }

        return $customer;
    }

    /**
     * Catatan perubahan data pemesan dari isian terakhir (email diperbarui, nama yang diisi berbeda), untuk dicatat di
     * reservasi yang sedang dibuat. Diambil sekali: panggilan berikutnya kosong.
     *
     * @return list<string>
     */
    public static function perubahanUntuk(?int $customerId): array
    {
        $catatan = self::$perubahan[$customerId] ?? [];
        unset(self::$perubahan[$customerId]);

        return $catatan;
    }

    /** "rahmat@gmail.com" menjadi "ra***@gmail.com" untuk log dan riwayat. */
    public static function samarkanEmail(string $email): string
    {
        [$nama, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($nama, 0, 2).'***@'.$domain;
    }
}
