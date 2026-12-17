export const DAY_SHORT = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];

export const MONTHS = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

export const PER_PAGE_OPTIONS = [10, 25, 50, 100];

const shortDate = new Intl.DateTimeFormat('id-ID', { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' });
const weekdayName = new Intl.DateTimeFormat('id-ID', { weekday: 'long', timeZone: 'UTC' });

const utc = (date) => new Date(`${date}T00:00:00Z`);

export const formatShortDate = (date) => shortDate.format(utc(date));
export const formatWeekday = (date) => weekdayName.format(utc(date));

// Tanggal 1 pada bulan dan tahun terpilih; server memakai Senin dari minggu yang memuatnya
export const monthStart = (year, month) => `${year}-${String(month).padStart(2, '0')}-01`;

export const TONES = {
    office: 'border-sky-300 bg-sky-50 text-sky-900 dark:border-sky-800 dark:bg-sky-950/40 dark:text-sky-100',
    shift: 'border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-100',
    off: 'border-rose-300 bg-rose-50 text-rose-800 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-100',
    none: 'border-dashed bg-muted/40 text-muted-foreground',
};

// Teks dan warna satu sel jadwal
export function cellView(cell) {
    if (cell.status === 'shift') {
        const office = cell.source === 'office';

        return {
            tone: office ? 'office' : 'shift',
            title: `[${office ? 'O' : 'S'}] ${cell.schedule_name}`,
            subtitle: `${cell.detail.start_time} - ${cell.detail.end_time}`,
        };
    }

    if (cell.status === 'day_off') {
        return { tone: 'off', title: 'Jadwal Libur', subtitle: cell.holiday ?? cell.reason_label ?? '-' };
    }

    return { tone: 'none', title: cell.reason === 'not_employed' ? 'Di luar masa kerja' : 'Belum dijadwalkan', subtitle: '-' };
}
