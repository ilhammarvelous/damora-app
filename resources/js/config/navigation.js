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
                // Submenu "Kehadiran" (absensi) dan "Lembur" menyusul saat modulnya dibuat
                children: [
                    { title: 'Jadwal Kerja', href: '/jadwal-kerja' },
                    { title: 'Jam Kerja', href: '/jam-kerja' },
                    { title: 'Persetujuan Jadwal', href: '/persetujuan-jadwal' },
                    { title: 'Hari Libur', href: '/hari-libur' },
                ],
            },
        ],
    },
    {
        label: 'Kepegawaian',
        ownerOnly: true,
        items: [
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
        label: 'Penggajian',
        ownerOnly: true,
        items: [
            { title: 'Tarif Gaji', href: '/tarif-gaji', icon: WalletIcon },
            { title: 'Aturan Lembur', href: '/aturan-lembur', icon: TimerIcon },
            { title: 'Aturan Potongan', href: '/aturan-potongan', icon: DeductionIcon },
        ],
    },
];
