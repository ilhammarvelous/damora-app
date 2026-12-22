export const TABS = [
    { value: 'menunggu', label: 'Pengajuan (Pending)' },
    { value: 'disetujui', label: 'Disetujui' },
    { value: 'ditolak', label: 'Ditolak' },
    { value: 'semua', label: 'Semua Data' },
];

export const EMPTY_MESSAGES = {
    menunggu: 'Tidak ada pengajuan lembur yang menunggu keputusan pada filter ini.',
    disetujui: 'Belum ada lembur yang disetujui pada filter ini.',
    ditolak: 'Belum ada lembur yang ditolak pada filter ini.',
    semua: 'Belum ada data lembur pada filter ini. Klik "Tambah Pengajuan Lembur" untuk memulai.',
};

export const STATUS_STYLES = {
    menunggu: 'bg-amber-100 text-amber-900 hover:bg-amber-100 dark:bg-amber-950 dark:text-amber-100',
    disetujui: 'bg-green-600 text-white hover:bg-green-600',
    ditolak: 'bg-destructive text-white hover:bg-destructive',
};

// Nilai pilihan "semua" pada Select (Select tidak menerima nilai kosong)
export const ALL = 'semua';

// Harus sama dengan batas di backend
export const ATTACHMENT_TYPES = ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'];
export const ATTACHMENT_MAX_BYTES = 2048 * 1024;

// 240 menjadi "4 Jam 0 Menit"
export const durationLabel = (minutes) => `${Math.floor(minutes / 60)} Jam ${minutes % 60} Menit`;

const DATETIME = /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/;

// Menit antara dua isian datetime-local; null bila belum lengkap
export function minutesBetween(start, end) {
    if (!DATETIME.test(start) || !DATETIME.test(end)) return null;

    const diff = (Date.parse(end) - Date.parse(start)) / 60000;

    return Number.isFinite(diff) ? Math.round(diff) : null;
}
