export const STATUS_VARIANTS = {
    menunggu: 'secondary',
    disetujui: 'default',
    ditolak: 'destructive',
    dibatalkan: 'outline',
};

export const CATEGORY_VARIANTS = {
    izin: 'secondary',
    sakit: 'outline',
    cuti: 'default',
};

// Harus sama dengan batas di backend (LeaveAttachmentPreparer dan StoreLeaveRequestRequest)
export const ATTACHMENT_TYPES = ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'];
export const ATTACHMENT_ACCEPT = ATTACHMENT_TYPES.join(',');

// Contoh: 2 menjadi "2 hari", 2.5 menjadi "2,5 hari"
export const formatDays = (value) => `${String(value).replace('.', ',')} hari`;

// Jumlah hari kalender pada rentang (inklusif), tanpa bergantung zona waktu peramban
export function spanDays(from, to) {
    if (!from || !to) return 0;

    return Math.round((Date.parse(`${to}T00:00:00Z`) - Date.parse(`${from}T00:00:00Z`)) / 86400000) + 1;
}
