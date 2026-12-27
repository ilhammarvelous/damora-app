export const STATUS = {
    hadir: { label: 'Hadir', className: 'bg-green-600 text-white hover:bg-green-600' },
    pulang_cepat: { label: 'Pulang Cepat', className: 'bg-orange-500 text-white hover:bg-orange-500' },
    izin: { label: 'Izin', className: 'bg-sky-600 text-white hover:bg-sky-600' },
    alpa: { label: 'Alpa', className: 'bg-red-600 text-white hover:bg-red-600' },
    belum_presensi: { label: 'Belum Presensi', className: 'bg-slate-200 text-slate-700 hover:bg-slate-200 dark:bg-slate-700 dark:text-slate-100' },
    libur: { label: 'Libur', className: 'bg-slate-100 text-slate-500 hover:bg-slate-100 dark:bg-slate-800 dark:text-slate-300' },
};

export const PER_PAGE_OPTIONS = [10, 25, 50, 100];
export const WEEKDAY_SHORT = ['MIN', 'SEN', 'SEL', 'RAB', 'KAM', 'JUM', 'SAB'];
export const MONTH_SHORT = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

const utc = (ymd) => new Date(`${ymd}T00:00:00Z`);
const fullDate = new Intl.DateTimeFormat('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' });

export const weekdayOf = (ymd) => utc(ymd).getUTCDay(); // 0 = Minggu
export const formatFullDate = (ymd) => fullDate.format(utc(ymd));

// 556 menjadi "09:16"
export const hm = (minutes) => (minutes == null ? '-' : `${String(Math.floor(minutes / 60)).padStart(2, '0')}:${String(minutes % 60).padStart(2, '0')}`);

// 167 jam 2 mnt; nol menjadi "-"
export const duration = (minutes) => (!minutes ? '-' : `${Math.floor(minutes / 60)} jam ${minutes % 60} mnt`);

export const clean = (params) => Object.fromEntries(Object.entries(params).filter(([, value]) => value !== '' && value != null && !(Array.isArray(value) && value.length === 0)));

export const WEEKDAY_ABBR = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];

// "2026-12-22" menjadi "22-12-2026"
export const dmyDash = (ymd) => ymd.split('-').reverse().join('-');

// Kode kotak rekap mingguan dari backend (AttendancePresenter::recapKey)
export const RECAP = {
    lengkap: { label: 'Hadir (Lengkap)', dot: 'bg-green-500' },
    tanpa_pulang: { label: 'Hadir (Tanpa Pulang)', dot: 'bg-amber-400' },
    tidak_hadir: { label: 'Tidak Hadir (Terjadwal)', dot: 'bg-red-500' },
    izin: { label: 'Cuti / Izin', dot: 'bg-orange-500' },
    belum: { label: 'Belum Presensi (Terjadwal)', dot: 'border-2 border-slate-400 bg-transparent' },
    libur: { label: 'Libur / Tidak Terjadwal', dot: 'bg-slate-300 dark:bg-slate-600' },
};

export const RECAP_TYPES = [
    { value: 'semua', label: 'Semua' },
    { value: 'office', label: 'Office' },
    { value: 'shift', label: 'Shift' },
];
