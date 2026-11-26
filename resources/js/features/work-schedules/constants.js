export const DAYS = [
    { value: 1, label: 'Senin', short: 'Sen' },
    { value: 2, label: 'Selasa', short: 'Sel' },
    { value: 3, label: 'Rabu', short: 'Rab' },
    { value: 4, label: 'Kamis', short: 'Kam' },
    { value: 5, label: 'Jumat', short: 'Jum' },
    { value: 6, label: 'Sabtu', short: 'Sab' },
    { value: 7, label: 'Minggu', short: 'Min' },
];

export const DEFAULT_WORK_DAYS = [1, 2, 3, 4, 5];

// Harus sama dengan batas di WorkScheduleRequest (backend)
export const MAX_TOLERANCE_MINUTES = 120;
export const MAX_OPEN_MINUTES = 240;

// [1,2,3,4,5] menjadi "Sen–Jum", [1,3,5] menjadi "Sen, Rab, Jum"
export function formatWorkDays(days) {
    const sorted = [...days].sort((a, b) => a - b);

    if (sorted.length === 0) return '-';
    if (sorted.length === 7) return 'Setiap hari';

    const label = (day) => DAYS[day - 1].short;
    const parts = [];
    let start = sorted[0];
    let prev = sorted[0];

    const flush = () => {
        if (prev - start >= 2) {
            parts.push(`${label(start)}–${label(prev)}`);
        } else {
            for (let day = start; day <= prev; day++) parts.push(label(day));
        }
    };

    for (const day of sorted.slice(1)) {
        if (day === prev + 1) {
            prev = day;
            continue;
        }
        flush();
        start = day;
        prev = day;
    }
    flush();

    return parts.join(', ');
}
