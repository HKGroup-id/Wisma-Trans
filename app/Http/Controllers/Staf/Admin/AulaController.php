<?php

namespace App\Http\Controllers\Staf\Admin;

use App\Models\Hall;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AulaController extends MasterController
{
    public function index(): View
    {
        return view('staf.admin.aula', ['aula' => Hall::orderByDesc('is_active')->orderBy('name')->get()]);
    }

    public function create(): View
    {
        return view('staf.admin.form.aula', ['aula' => null, 'isi' => ['name' => '', 'capacity' => '', 'description' => '', 'foto' => []]]);
    }

    public function edit(Hall $aula): View
    {
        return view('staf.admin.form.aula', ['aula' => $aula, 'isi' => [
            'name' => $aula->name, 'capacity' => $aula->capacity, 'description' => $aula->description ?? '',
            'foto' => array_map(fn ($f) => $f + ['jenis' => 'lama'], self::daftarFoto($aula->photos)),
        ]]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $data = $this->validasi($request);
        $aula = Hall::create($data + ['photos' => $this->susunFoto($request, [], 'aula'), 'is_active' => true]);

        return $this->selesai($request, "{$data['name']} ditambahkan.", route('staf.aula.index'), $aula->id);
    }

    public function update(Request $request, Hall $aula): JsonResponse|RedirectResponse
    {
        $data = $this->validasi($request, $aula);
        $aula->update($data + ['photos' => $this->susunFoto($request, $aula->photos ?? [], 'aula')]);

        return $this->selesai($request, "{$data['name']} disimpan.", route('staf.aula.index'), $aula->id);
    }

    public function toggle(Hall $aula): JsonResponse|RedirectResponse
    {
        return $this->balikAktif($aula, $aula->name);
    }

    private function validasi(Request $request, ?Hall $aula = null): array
    {
        $request->merge(['name' => trim((string) $request->input('name'))]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('halls', 'name')->ignore($aula)],
            'capacity' => ['required', 'integer', 'min:1', 'max:5000'],
            'description' => ['nullable', 'string', 'max:2000'],
            ...$this->aturanFoto(),
        ], $this->pesanFoto());

        return collect($data)->only(['name', 'capacity', 'description'])->all();
    }
}
