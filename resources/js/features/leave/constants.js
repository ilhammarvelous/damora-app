import { CheckIcon, ClockIcon, XIcon } from '@/lib/icons';

export const PER_PAGE_OPTIONS = [10, 25, 50, 100];

export const TABS = [
    { value: 'menunggu', label: 'Diajukan', icon: ClockIcon },
    { value: 'disetujui', label: 'Disetujui', icon: CheckIcon },
    { value: 'ditolak', label: 'Ditolak', icon: XIcon },
];

export const EMPTY_MESSAGES = {
    menunggu: 'Tidak ada pengajuan yang menunggu keputusan.',
    disetujui: 'Belum ada pengajuan yang disetujui.',
    ditolak: 'Belum ada pengajuan yang ditolak atau dibatalkan.',
};

export const STATUS = {
    menunggu: 'bg-amber-400 text-amber-950 hover:bg-amber-400',
    disetujui: 'bg-green-600 text-white hover:bg-green-600',
    ditolak: 'bg-red-600 text-white hover:bg-red-600',
    dibatalkan: 'bg-orange-500 text-white hover:bg-orange-500',
};

export const KIND = {
    cuti: 'bg-blue-600 text-white hover:bg-blue-600',
    izin: 'bg-teal-600 text-white hover:bg-teal-600',
};

export const EVENT_STYLES = {
    submit: 'bg-teal-600 text-white hover:bg-teal-600',
    updated: 'bg-slate-500 text-white hover:bg-slate-500',
    approved: 'bg-green-600 text-white hover:bg-green-600',
    rejected: 'bg-red-600 text-white hover:bg-red-600',
    cancelled: 'bg-orange-500 text-white hover:bg-orange-500',
};

export const TONES = {
    detail: 'border-slate-500 bg-slate-500 text-white hover:bg-slate-600 hover:text-white',
    approve: 'border-green-600 bg-green-600 text-white hover:bg-green-700 hover:text-white',
    reject: 'border-red-600 bg-red-600 text-white hover:bg-red-700 hover:text-white',
    edit: 'border-sky-600 bg-sky-600 text-white hover:bg-sky-700 hover:text-white',
    delete: 'border-red-600 bg-red-600 text-white hover:bg-red-700 hover:text-white',
    cancel: 'border-orange-500 bg-orange-500 text-white hover:bg-orange-600 hover:text-white',
};

// Arah urut berikutnya: kolom baru mulai naik, kolom yang sama berbalik arah
export const nextDir = (currentSort, key, dir) => (currentSort === key && dir === 'asc' ? 'desc' : 'asc');

// "5" menjadi "5", "2.5" menjadi "2,5"
export const days = (value) => String(Number(value)).replace('.', ',');
