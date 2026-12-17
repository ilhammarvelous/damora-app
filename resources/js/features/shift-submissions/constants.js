export const OFF = 'off';

// Kunci draf: satu sel = satu karyawan pada satu tanggal
export const key = (employeeId, date) => `${employeeId}|${date}`;

export const TABS = [
    { value: 'semua', label: 'Semua' },
    { value: 'menunggu', label: 'Pengajuan' },
    { value: 'disetujui', label: 'Disetujui' },
    { value: 'ditolak', label: 'Ditolak' },
];

export const EMPTY_MESSAGES = {
    semua: 'Belum ada pengajuan jadwal shift. Klik "Buat Jadwal Kerja" untuk mengajukan.',
    menunggu: 'Tidak ada pengajuan yang menunggu keputusan.',
    disetujui: 'Belum ada pengajuan yang disetujui.',
    ditolak: 'Belum ada pengajuan yang ditolak.',
};

export const STATUS_STYLES = {
    menunggu: 'bg-amber-100 text-amber-900 hover:bg-amber-100 dark:bg-amber-950 dark:text-amber-100',
    disetujui: 'bg-green-600 text-white hover:bg-green-600',
    ditolak: 'bg-destructive text-white hover:bg-destructive',
};

export const daysBetween = (from, to) => Math.round((Date.parse(`${to}T00:00:00Z`) - Date.parse(`${from}T00:00:00Z`)) / 86400000);

// Daftar isian dari server menjadi peta kunci sel => nilai ("off" atau id shift)
export const toValueMap = (list) =>
    Object.fromEntries(list.map((entry) => [key(entry.employee_id, entry.work_date), entry.work_schedule_id === null ? OFF : String(entry.work_schedule_id)]));

export function cellText(value, shifts) {
    if (value === '') return '-';
    if (value === OFF) return 'Libur / Off';

    return shifts.find((shift) => String(shift.id) === value)?.name ?? 'Shift nonaktif';
}
