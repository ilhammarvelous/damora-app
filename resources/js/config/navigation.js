import {
    AssignmentIcon,
    CalendarIcon,
    ClockIcon,
    DashboardIcon,
    LeaveIcon,
    MapPinIcon,
    RosterIcon,
    ScheduleIcon,
    TagsIcon,
    UsersIcon,
} from '@/lib/icons';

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
            { title: 'Penugasan Lapangan', href: '/penugasan', icon: AssignmentIcon },
        ],
    },
    {
        label: 'Perizinan',
        ownerOnly: true,
        items: [
            { title: 'Pengajuan Izin', href: '/izin', icon: LeaveIcon },
            { title: 'Jenis Izin', href: '/jenis-izin', icon: TagsIcon },
        ],
    },
    {
        label: 'Jadwal',
        ownerOnly: true,
        items: [
            { title: 'Roster', href: '/roster', icon: RosterIcon },
            { title: 'Penerapan Shift', href: '/penerapan-shift', icon: ScheduleIcon },
            { title: 'Shift Kerja', href: '/shift-kerja', icon: ClockIcon },
            { title: 'Hari Libur', href: '/hari-libur', icon: CalendarIcon },
        ],
    },
    {
        label: 'Pengaturan',
        ownerOnly: true,
        items: [
            { title: 'Lokasi Kantor', href: '/lokasi-kantor', icon: MapPinIcon },
        ],
    },
];
