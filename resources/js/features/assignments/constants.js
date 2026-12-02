export const PHASES = {
    akan_datang: { label: 'Akan datang', variant: 'secondary' },
    berjalan: { label: 'Berjalan', variant: 'default' },
    berakhir: { label: 'Berakhir', variant: 'outline' },
    dibatalkan: { label: 'Dibatalkan', variant: 'destructive' },
};

export const EMPLOYEE_STATUS_VARIANTS = {
    ditugaskan: 'outline',
    tiba: 'default',
    selesai: 'secondary',
    terlewat: 'destructive',
};

// Harus sama dengan AssignmentRequest (backend)
export const MAX_EMPLOYEES = 200;

// Tambah hari pada tanggal Y-m-d tanpa bergantung zona waktu peramban
export function addDays(date, days) {
    const result = new Date(`${date}T00:00:00Z`);
    result.setUTCDate(result.getUTCDate() + days);

    return result.toISOString().slice(0, 10);
}

// Usulan awal: 08.00 sampai 17.00, hari ini bila belum lewat jam 08.00, selain itu besok
export function defaultWindow(nowLocal) {
    const [date, time] = nowLocal.split('T');
    const day = time < '08:00' ? date : addDays(date, 1);

    return { start: `${day}T08:00`, end: `${day}T17:00` };
}
