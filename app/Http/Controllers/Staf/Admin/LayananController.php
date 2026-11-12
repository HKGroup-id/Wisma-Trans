<?php

namespace App\Http\Controllers\Staf\Admin;

use App\Models\Service;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Layanan dan menu: makanan-minuman, laundry, dan perlengkapan seperti extra bed.
 * Harga kosong berarti "sesuai ukuran" dan diisi staf di kasir.
 * Mengubah harga di sini tidak mengubah pesanan lama karena harga disalin saat transaksi.
 */
class LayananController extends MasterController
{
    /** Bukan kelompok menu lagi: rekomendasi chef memakai penanda services.is_recommended (tab Menu Rekomendasi). */
    public const BUKAN_KELOMPOK = ['rekomendasi', 'rekomendasi chef'];

    public function index(Request $request): View
    {
        return view('staf.admin.layanan', [
            'layanan' => Service::orderBy('category')->orderByDesc('is_active')->orderBy('menu_group')->orderBy('name')->get(),
            'kelompok' => Service::whereNotNull('menu_group')->distinct()->orderBy('menu_group')->pluck('menu_group')
                ->reject(fn ($g) => in_array(mb_strtolower($g), self::BUKAN_KELOMPOK, true))->values(),
            'satuan' => Service::distinct()->orderBy('unit')->pluck('unit'),
            // Tab Menu Rekomendasi: menu F&B aktif per kelompok (urutan menu cetak)
            'adaRekomendasi' => Service::adaPenandaRekomendasi(),
            'menuRekomendasi' => Service::kelompokkan(Service::menuKafe()->orderBy('id')->get()),
            'tabAwal' => $request->query('tab') === 'rekomendasi' ? 'rekomendasi' : 'semua',
        ]);
    }

    /** Sakelar di tab Menu Rekomendasi: langsung tersimpan (fetch), hanya untuk menu F&B aktif. */
    public function rekomendasi(Request $request, Service $layanan): JsonResponse
    {
        abort_unless(Service::adaPenandaRekomendasi(), 404);
        $data = $request->validate(['rekomendasi' => ['required', 'boolean']]);
        if ($layanan->category !== 'fnb' || ! $layanan->is_active || in_array($layanan->code, Service::KODE_TAMBAHAN_KAMAR, true)) {
            return response()->json(['pesan' => 'Hanya menu makanan dan minuman yang aktif yang bisa direkomendasikan.'], 422);
        }
        $layanan->update(['is_recommended' => (bool) $data['rekomendasi']]);

        return response()->json([
            'rekomendasi' => $layanan->is_recommended,
            'jumlah' => Service::menuKafe()->rekomendasi()->count(),
            'pesan' => 'Disimpan',
        ]);
    }

    public function create(): View
    {
        return $this->formulir(null);
    }

    public function edit(Service $layanan): View
    {
        return $this->formulir($layanan);
    }

    private function formulir(?Service $s): View
    {
        $semua = Service::orderBy('id')->get();
        // Kelompok menu makanan & minuman, urut seperti menu cetak (rekomendasi bukan kelompok menu)
        $grupMenu = Service::kelompokkan($semua->where('category', 'fnb')->filter(fn ($x) => filled($x->menu_group)))->keys()
            ->reject(fn ($g) => in_array(mb_strtolower($g), self::BUKAN_KELOMPOK, true))->mapWithKeys(fn ($g) => [$g => $g])->all();
        $foto = $s?->photo && str_contains($s->photo, '/') && Storage::disk('public')->exists($s->photo) ? asset('storage/'.$s->photo) : null;

        return view('staf.admin.form.layanan', [
            'layanan' => $s,
            'isi' => $s ? [
                'code' => $s->code, 'name' => $s->name, 'description' => $s->description ?? '', 'category' => $s->category,
                'menu_group' => $s->menu_group ?? '', 'department' => $s->department, 'unit' => $s->unit,
                'price' => $s->price === null ? '' : (int) $s->price,
                'fotoUrl' => $foto, 'fotoBaru' => null, 'hapus_foto' => false, 'is_recommended' => $s->direkomendasikan(),
            ] : ['code' => '', 'name' => '', 'description' => '', 'category' => 'fnb', 'menu_group' => '', 'department' => 'fnb', 'unit' => 'porsi', 'price' => '',
                'fotoUrl' => null, 'fotoBaru' => null, 'hapus_foto' => false, 'is_recommended' => false],
            'grupMenu' => $grupMenu,
            'kelompok' => Service::whereNotNull('menu_group')->distinct()->orderBy('menu_group')->pluck('menu_group')
                ->reject(fn ($g) => in_array(mb_strtolower($g), self::BUKAN_KELOMPOK, true))->values(),
            'satuan' => Service::distinct()->orderBy('unit')->pluck('unit'),
            'adaRekomendasi' => Service::adaPenandaRekomendasi(),
        ]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $data = $this->validasi($request);
        $data['photo'] = $request->file('foto')?->store('layanan', 'public');
        $layanan = Service::create($data + ['is_active' => true]);

        return $this->selesai($request, "{$data['name']} ditambahkan.", route('staf.layanan.index'), $layanan->id);
    }

    public function update(Request $request, Service $layanan): JsonResponse|RedirectResponse
    {
        $data = $this->validasi($request, $layanan);

        if ($request->hasFile('foto') || $request->boolean('hapus_foto')) {
            if ($layanan->photo && str_contains($layanan->photo, '/')) {
                Storage::disk('public')->delete($layanan->photo);
            }
            $data['photo'] = $request->file('foto')?->store('layanan', 'public');
        }
        $layanan->update($data);

        return $this->selesai($request, "{$data['name']} disimpan.", route('staf.layanan.index'), $layanan->id);
    }

    public function toggle(Service $layanan): JsonResponse|RedirectResponse
    {
        return $this->balikAktif($layanan, $layanan->name);
    }

    private function validasi(Request $request, ?Service $layanan = null): array
    {
        $request->merge([
            'code' => Str::upper(trim((string) $request->input('code'))),
            'price' => filled($request->input('price')) ? $request->input('price') : null,
        ]);

        $data = $request->validate([
            'code' => ['required', 'alpha_dash', 'max:20', Rule::unique('services', 'code')->ignore($layanan)],
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:255'],
            'category' => ['required', Rule::in(array_keys(Service::CATEGORIES))],
            'menu_group' => ['nullable', 'string', 'max:50', function ($attr, $nilai, $gagal) {
                if (in_array(mb_strtolower(trim((string) $nilai)), self::BUKAN_KELOMPOK, true)) {
                    $gagal('Rekomendasi bukan kelompok menu. Centang "Tampilkan sebagai rekomendasi chef" dan pilih kelompok aslinya.');
                }
            }],
            'is_recommended' => ['nullable', 'boolean'],
            'department' => ['required', Rule::in(array_keys(Service::DEPARTMENTS))],
            'unit' => ['required', 'string', 'max:20'],
            'price' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'foto' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ], [
            'foto.mimes' => 'Foto harus JPG, PNG, atau WEBP.',
            'foto.max' => 'Ukuran foto maksimal 4 MB.',
        ]);
        unset($data['foto'], $data['is_recommended']);
        // Rekomendasi chef hanya untuk menu makanan dan minuman (kotak centang di formulir)
        if (Service::adaPenandaRekomendasi()) {
            $data['is_recommended'] = $data['category'] === 'fnb' && $request->boolean('is_recommended');
        }

        return $data;
    }
}
