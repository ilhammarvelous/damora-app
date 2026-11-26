import { DashboardIcon, MapPinIcon, ClockIcon } from '@/lib/icons';

export const navigation = [
    {
        label: 'Utama',
        items: [{ title: 'Dashboard', href: '/', icon: DashboardIcon }],
    },
    {
        label: 'Master',
        ownerOnly: true,
        items: [
            { title: 'Lokasi Kantor', href: '/lokasi-kantor', icon: MapPinIcon },
            { title: 'Shift Kerja', href: '/shift-kerja', icon: ClockIcon },
        ],
    },
];
