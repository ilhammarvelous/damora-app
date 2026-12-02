// Harus sama dengan batas di SaveShiftRosterRequest (backend)
export const MAX_ENTRIES = 1000;

// Tiap shift mendapat warna tetap menurut urutan ID-nya
const SHIFT_COLORS = [
    'bg-blue-100 text-blue-900 dark:bg-blue-950 dark:text-blue-100',
    'bg-emerald-100 text-emerald-900 dark:bg-emerald-950 dark:text-emerald-100',
    'bg-amber-100 text-amber-900 dark:bg-amber-950 dark:text-amber-100',
    'bg-violet-100 text-violet-900 dark:bg-violet-950 dark:text-violet-100',
    'bg-rose-100 text-rose-900 dark:bg-rose-950 dark:text-rose-100',
    'bg-cyan-100 text-cyan-900 dark:bg-cyan-950 dark:text-cyan-100',
    'bg-lime-100 text-lime-900 dark:bg-lime-950 dark:text-lime-100',
    'bg-orange-100 text-orange-900 dark:bg-orange-950 dark:text-orange-100',
];

export const SOURCE_LABELS = {
    roster: 'roster',
    individual: 'penerapan individu',
    group: 'penerapan kelompok',
    default: 'shift default',
};

export const REASON_LABELS = {
    roster: 'Libur (roster)',
    holiday: 'Hari libur',
    non_work_day: 'Bukan hari kerja',
    not_employed: 'Di luar masa kerja',
    no_schedule: 'Belum ada jadwal',
};

export const cellKey = (employeeId, date) => `${employeeId}|${date}`;

// Peta ID shift menjadi { label, className }
export function buildShiftStyles(schedules) {
    const ordered = [...schedules].sort((a, b) => a.id - b.id);
    const styles = {};

    ordered.forEach((schedule, index) => {
        styles[schedule.id] = {
            label: (schedule.shift_code || schedule.name).slice(0, 3).toUpperCase(),
            className: SHIFT_COLORS[index % SHIFT_COLORS.length],
        };
    });

    return styles;
}

// "shift:12" menjadi { mode: 'shift', schedule_id: 12 }; "off" dan "clear" tanpa shift
export function parseMode(value) {
    if (value === 'off' || value === 'clear') return { mode: value, schedule_id: null };

    if (value.startsWith('shift:')) {
        const id = Number(value.slice(6));

        return Number.isInteger(id) && id > 0 ? { mode: 'shift', schedule_id: id } : null;
    }

    return null;
}

// Apakah perubahan yang dipilih sama dengan kondisi roster yang tersimpan (tidak perlu disimpan)
export function matchesStoredRoster(cell, { mode, schedule_id }) {
    if (mode === 'clear') return cell.source !== 'roster';
    if (mode === 'off') return cell.source === 'roster' && cell.status === 'day_off';

    return cell.source === 'roster' && cell.status === 'shift' && cell.schedule_id === schedule_id;
}
