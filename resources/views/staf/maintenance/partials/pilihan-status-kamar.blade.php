{{-- Pilihan status kamar setelah perbaikan (form Selesai dan jalur cepat di Penanganan). Bawaan Kosong kotor. --}}
@php use App\Services\Maintenance\MaintenanceService; @endphp
<div class="grid gap-2 sm:grid-cols-2">
    @foreach (MaintenanceService::PILIHAN_STATUS_KAMAR as $v => $l)
        <label class="flex cursor-pointer items-start gap-2.5 rounded-md border border-cream-300 bg-cream-50 p-3 has-[:checked]:border-clay-500 has-[:checked]:bg-[rgba(181,113,74,.06)]">
            <input type="radio" name="status_kamar" value="{{ $v }}" @checked($v === MaintenanceService::STATUS_KAMAR_BAWAAN) class="mt-0.5 accent-clay-500" @change="hapus('status_kamar')">
            <span class="text-[13px] font-semibold">{{ $l }}</span>
        </label>
    @endforeach
</div>
