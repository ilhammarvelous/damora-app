// Contoh: "Senin, 17 Agustus 2026". Jam ditambahkan agar tanggal tidak bergeser oleh zona waktu peramban.
export function formatLongDate(iso) {
    if (!iso) return '-';

    return new Date(`${iso}T00:00:00`).toLocaleDateString('id-ID', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    });
}
