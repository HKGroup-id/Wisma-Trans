/*
 * Tombol "Pindai QR" di Check-in staf: kamera lewat html5-qrcode (dimuat hanya saat tombol ditekan, supaya bundel halaman
 * lain tidak membesar). Teks hasil pindai (URL QR reservasi) diisikan ke kolom cari Livewire, lalu diproses
 * CheckIn::updatedCari (kode dan token dicocokkan di server). Pemindai barcode USB yang mengetik URL cukup memakai kolom cari.
 */
export const KAMERA_TIDAK_ADA = 'Kamera tidak tersedia, ketik kode reservasi.';

export function pindaiQr() {
    return {
        buka: false,
        pesan: '',
        pemindai: null,
        async mulai() {
            this.pesan = '';
            if (!window.isSecureContext && location.hostname !== 'localhost' && location.hostname !== '127.0.0.1') {
                this.pesan = KAMERA_TIDAK_ADA;
                return;
            }
            if (!navigator.mediaDevices?.getUserMedia) {
                this.pesan = KAMERA_TIDAK_ADA;
                return;
            }
            this.buka = true;
            await this.$nextTick();
            try {
                const { Html5Qrcode } = await import('html5-qrcode');
                this.pemindai = new Html5Qrcode(this.$refs.kamera.id, { verbose: false });
                await this.pemindai.start({ facingMode: 'environment' }, { fps: 10, qrbox: { width: 220, height: 220 } }, (teks) => this.selesai(teks), () => {});
            } catch {
                this.pesan = KAMERA_TIDAK_ADA;
                await this.tutup();
            }
        },
        async selesai(teks) {
            await this.tutup();
            this.$wire.set('cari', String(teks || '').trim());
        },
        async tutup() {
            try {
                if (this.pemindai?.isScanning) await this.pemindai.stop();
                this.pemindai?.clear();
            } catch { /* kamera sudah berhenti */ }
            this.pemindai = null;
            this.buka = false;
        },
    };
}
