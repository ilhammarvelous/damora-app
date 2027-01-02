import {
    AssignmentIcon,
    CalendarIcon,
    ClockIcon,
    DashboardIcon,
    DeductionIcon,
    LeaveIcon,
    MasterDataIcon,
    RosterIcon,
    ScheduleIcon,
    TagsIcon,
    TimerIcon,
    UsersIcon,
    WalletIcon,
} from '@/lib/icons';

export const navigation = [
    {
        label: 'Utama',
        items: [
            { title: 'Dashboard', href: '/', icon: DashboardIcon },
            {
                title: 'Master Data',
                icon: MasterDataIcon,
                ownerOnly: true,
                children: [
                    { title: 'Kantor', href: '/lokasi-kantor' },
                    { title: 'Departemen', href: '/departemen' },
                    { title: 'Jabatan', href: '/jabatan' },
                    { title: 'Status Karyawan', href: '/status-karyawan' },
                    { title: 'Divisi', href: '/divisi' },
                ],
            },
            {
                title: 'Personalia',
                icon: UsersIcon,
                ownerOnly: true,
                children: [{ title: 'Karyawan', href: '/karyawan' }],
            },
            {
                title: 'Kehadiran',
                icon: ScheduleIcon,
                ownerOnly: true,
                children: [
                    { title: 'Kehadiran Harian', href: '/kehadiran' },
                    { title: 'Jadwal Kerja', href: '/jadwal-kerja' },
                    { title: 'Jam Kerja', href: '/jam-kerja' },
                    { title: 'Izin & Cuti', href: '/izin' },
                    { title: 'Lembur', href: '/lembur' },
                    { title: 'Persetujuan Jadwal', href: '/persetujuan-jadwal' },
                    { title: 'Hari Libur', href: '/hari-libur' },
                ],
            },
        ],
    },
    {
        label: 'Penggajian',
        ownerOnly: true,
        items: [
            { title: 'Tarif Gaji', href: '/tarif-gaji', icon: WalletIcon },
            { title: 'Aturan Potongan', href: '/aturan-potongan', icon: DeductionIcon },
        ],
    },
];
