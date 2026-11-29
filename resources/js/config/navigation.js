import { DashboardIcon, MapPinIcon, ClockIcon, UsersIcon, CalendarIcon } from '@/lib/icons';

export const navigation = [
    {
        label: 'Utama',
        items: [{ title: 'Dashboard', href: '/', icon: DashboardIcon }],
    },
    {
        label: 'Kepegawaian',
        ownerOnly: true,
        items: [
            { title: 'Karyawan', href: '/karyawan', icon: UsersIcon },
            { title: 'Kelompok Karyawan', href: '/kelompok-karyawan', icon: UsersIcon },
        ],
    },
    {
        label: 'Pengaturan',
        ownerOnly: true,
        items: [
            { title: 'Lokasi Kantor', href: '/lokasi-kantor', icon: MapPinIcon },
            { title: 'Shift Kerja', href: '/shift-kerja', icon: ClockIcon },
            { title: 'Hari Libur', href: '/hari-libur', icon: CalendarIcon },
        ],
    },
];
