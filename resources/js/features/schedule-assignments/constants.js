import { formatDate } from '@/lib/format';

export const PHASES = {
    berlaku: { label: 'Berlaku', variant: 'default' },
    akan_datang: { label: 'Akan datang', variant: 'secondary' },
    berakhir: { label: 'Berakhir', variant: 'outline' },
};

export const TARGET_TYPES = [
    { value: 'employee', label: 'Karyawan' },
    { value: 'group', label: 'Kelompok' },
];

export const scheduleLabel = (schedule) => `${schedule.name} · ${schedule.clock_in_time}–${schedule.clock_out_time}`;

export function formatPeriod(from, until) {
    return `${formatDate(from)} – ${until ? formatDate(until) : 'seterusnya'}`;
}
