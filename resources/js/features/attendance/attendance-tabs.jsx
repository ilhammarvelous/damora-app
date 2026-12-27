import { Link, usePage } from '@inertiajs/react';

import { attendanceRoutes } from '@/features/attendance/routes';
import { CalendarCheckIcon, CalendarIcon, HistoryIcon } from '@/lib/icons';
import { cn } from '@/lib/utils';

const items = [
    { title: 'Kehadiran Harian', href: attendanceRoutes.index, icon: CalendarCheckIcon },
    { title: 'Riwayat', href: attendanceRoutes.history, icon: HistoryIcon },
    { title: 'Rekap Kehadiran', href: attendanceRoutes.recap, icon: CalendarIcon },
];

export function AttendanceTabs() {
    const path = usePage().url.split('?')[0];

    return (
        <nav aria-label="Kehadiran" className="flex gap-1 overflow-x-auto border-b">
            {items.map((item) => (
                <Link
                    key={item.href}
                    href={item.href}
                    className={cn(
                        '-mb-px inline-flex shrink-0 items-center gap-1.5 border-b-2 px-3 py-2 text-xs font-medium sm:text-sm',
                        path === item.href ? 'border-primary text-primary' : 'border-transparent text-muted-foreground hover:text-foreground',
                    )}
                >
                    <item.icon className="size-4" />
                    {item.title}
                </Link>
            ))}
        </nav>
    );
}
