import { Head, Link, router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

import { PageHeader } from '@/components/shared/page-header';
import { SimplePagination } from '@/components/shared/simple-pagination';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardFooter, CardHeader } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { AttendanceTabs } from '@/features/attendance/attendance-tabs';
import { clean, PER_PAGE_OPTIONS, RECAP_TYPES } from '@/features/attendance/constants';
import { RecapLegend } from '@/features/attendance/recap-legend';
import { RecapTable } from '@/features/attendance/recap-table';
import { attendanceRoutes } from '@/features/attendance/routes';
import { WeekNavigator } from '@/features/attendance/week-navigator';
import { useDebouncedValue } from '@/hooks/use-debounced-value';
import AppLayout from '@/layouts/app-layout';
import { AlertIcon, CalendarXIcon } from '@/lib/icons';

export default function AttendanceRecap({ rows, week, type, counts, filters, unscheduledCount }) {
    const meta = rows.meta;
    const [search, setSearch] = useState(filters.search);
    const debounced = useDebouncedValue(search, 400);

    const visit = (params) =>
        router.get(
            attendanceRoutes.recap,
            clean({ week: week.start, type: type === 'semua' ? '' : type, search: filters.search, per_page: filters.per_page, ...params }),
            { preserveState: true, preserveScroll: true, replace: true },
        );

    useEffect(() => {
        if (debounced.trim() !== filters.search) visit({ search: debounced.trim() });
    }, [debounced]);

    const scope = { office: 'dengan jadwal office ', shift: 'dengan jadwal shift ' }[type] ?? 'berjadwal ';
    const emptyMessage = filters.search !== '' ? 'Tidak ada karyawan yang cocok dengan pencarian.' : (
        <span className="grid justify-items-center gap-2">
            <CalendarXIcon className="size-9 text-amber-500" />
            Tidak ada karyawan {scope}di minggu ini.
        </span>
    );

    return (
        <>
            <Head title="Rekap Kehadiran" />

            <PageHeader title="Kehadiran" description="Rekap kehadiran mingguan karyawan Office dan Shift" />

            <AttendanceTabs />

            {unscheduledCount > 0 && (
                <Alert>
                    <AlertIcon />
                    <AlertDescription>
                        {unscheduledCount} karyawan aktif belum punya jam kerja sehingga tidak muncul di rekap.{' '}
                        <Link href="/jam-kerja" className="font-medium underline">
                            Atur jam kerja
                        </Link>
                        .
                    </AlertDescription>
                </Alert>
            )}

            <Card className="gap-3 py-3">
                <CardContent className="grid gap-3 px-4">
                    <WeekNavigator week={week} onWeek={(date) => visit({ week: date, page: '' })} />
                    <div className="border-t pt-3">
                        <RecapLegend />
                    </div>
                </CardContent>
            </Card>

            <Card className="gap-0 overflow-hidden py-0">
                <CardHeader className="flex flex-col gap-2 border-b py-3 lg:flex-row lg:items-center lg:justify-between">
                    <Tabs value={type} onValueChange={(value) => visit({ type: value === 'semua' ? '' : value, page: '' })}>
                        <TabsList className="h-8">
                            {RECAP_TYPES.map((item) => (
                                <TabsTrigger key={item.value} value={item.value} className="gap-1.5 px-2.5 text-xs">
                                    {item.label}
                                    <Badge variant="secondary" className="px-1.5 py-0 text-[10px]">
                                        {counts[item.value]}
                                    </Badge>
                                </TabsTrigger>
                            ))}
                        </TabsList>
                    </Tabs>

                    <div className="flex flex-col gap-2 sm:flex-row sm:items-center">
                        <div className="flex items-center gap-2 text-xs">
                            Tampilkan
                            <Select value={String(filters.per_page)} onValueChange={(value) => visit({ per_page: value, page: '' })}>
                                <SelectTrigger className="h-8 w-[72px] text-xs" aria-label="Jumlah data per halaman">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {PER_PAGE_OPTIONS.map((n) => (
                                        <SelectItem key={n} value={String(n)}>
                                            {n}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            data
                        </div>
                        <Input value={search} onChange={(e) => setSearch(e.target.value)} placeholder="Cari nama atau ID karyawan..." className="h-8 text-xs sm:w-64" aria-label="Cari karyawan" />
                    </div>
                </CardHeader>

                <CardContent className="overflow-x-auto p-0">
                    <RecapTable days={week.days} rows={rows.data} from={meta.from ?? 1} emptyMessage={emptyMessage} />
                </CardContent>

                <CardFooter className="flex-col items-start justify-between gap-2 border-t py-3 sm:flex-row sm:items-center">
                    <p className="text-xs text-muted-foreground">
                        Menampilkan {meta.from ?? 0} sampai {meta.to ?? 0} dari {meta.total} karyawan
                    </p>
                    <SimplePagination meta={meta} links={rows.links} />
                </CardFooter>
            </Card>
        </>
    );
}

AttendanceRecap.layout = (page) => <AppLayout title="Rekap Kehadiran">{page}</AppLayout>;
