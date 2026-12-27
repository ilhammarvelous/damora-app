import { Head, Link } from '@inertiajs/react';
import { useState } from 'react';

import { PageHeader } from '@/components/shared/page-header';
import { SimplePagination } from '@/components/shared/simple-pagination';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { formatShortDate, monthStart, MONTHS, PER_PAGE_OPTIONS, TONES } from '@/features/schedule-board/constants';
import { ScheduleBoardTable } from '@/features/schedule-board/schedule-board-table';
import { ScheduleCellDialog } from '@/features/schedule-board/schedule-cell-dialog';
import { scheduleBoardRoutes } from '@/features/schedule-board/routes';
import { useTableFilters } from '@/hooks/use-table-filters';
import AppLayout from '@/layouts/app-layout';
import { AlertIcon, ApprovalIcon, BuildingIcon, CalendarPlusIcon, NextIcon, PreviousIcon, SettingsIcon } from '@/lib/icons';
import { cn } from '@/lib/utils';

export default function ScheduleBoardIndex({ locations, location, tab, filters, week, unscheduledCount, counts, employees, totals }) {
    const [values, setFilter] = useTableFilters(scheduleBoardRoutes.index, {
        search: filters.search ?? '',
        tab,
        location_id: location ? String(location.id) : '',
        week: week.start,
        per_page: String(filters.per_page),
    });
    const [cellTarget, setCellTarget] = useState(null);

    const year = Number(week.start.slice(0, 4));
    const month = Number(week.start.slice(5, 7));
    const years = Array.from({ length: 7 }, (_, i) => year - 3 + i).filter((y) => y >= 2000 && y <= 2099);

    const createUrl = location ? `${scheduleBoardRoutes.create}?location_id=${location.id}&week=${week.start}` : scheduleBoardRoutes.create;
    const meta = employees.meta;

    const emptyMessage =
        values.search !== ''
            ? 'Tidak ada karyawan yang cocok dengan pencarian.'
            : tab === 'shift'
              ? 'Tidak ada karyawan Shift di kantor ini. Terapkan jam kerja Shift lewat Master Jam Kerja.'
              : 'Tidak ada data karyawan pada kategori ini.';

    return (
        <>
            <Head title="Jadwal Kerja" />

            <PageHeader
                title="Jadwal Kerja"
                description="Jadwal kerja karyawan per minggu. Klik kotak jadwal untuk melihat rincian jam masuk, pulang, istirahat, dan toleransi presensi."
                actions={
                    <div className="flex flex-wrap gap-2">
                        <Button variant="gradient" asChild>
                            <Link href={createUrl}>
                                <CalendarPlusIcon />
                                Buat Jadwal Kerja
                            </Link>
                        </Button>
                        <Button asChild variant="gradient-green">
                            <Link href={scheduleBoardRoutes.approvals}>
                                <ApprovalIcon />
                                Persetujuan Jadwal Kerja
                            </Link>
                        </Button>
                        <Button asChild variant="gradient-red">
                            <Link href={scheduleBoardRoutes.workSchedules}>
                                <SettingsIcon />
                                Master Jam Kerja
                            </Link>
                        </Button>
                    </div>
                }
            />

            {unscheduledCount > 0 && (
                <Alert>
                    <AlertIcon />
                    <AlertDescription>
                        {unscheduledCount} karyawan aktif belum punya jam kerja sehingga belum muncul di papan dan belum bisa absen.{' '}
                        <Link href={scheduleBoardRoutes.workSchedules} className="font-medium underline">
                            Atur jam kerja
                        </Link>
                        .
                    </AlertDescription>
                </Alert>
            )}

            {location === null ? (
                <Alert>
                    <AlertIcon />
                    <AlertDescription>Belum ada kantor. Buat kantor lebih dulu di Master Data, Kantor.</AlertDescription>
                </Alert>
            ) : (
                <>
                    <div className="grid gap-3 rounded-lg border p-4 sm:grid-cols-[minmax(0,22rem)_1fr] sm:items-end">
                        <div className="grid gap-1.5">
                            <Label className="flex items-center gap-1.5 text-xs uppercase text-muted-foreground">
                                <BuildingIcon className="size-3.5" />
                                Kantor
                            </Label>
                            <Select value={values.location_id} onValueChange={(value) => setFilter('location_id', value)}>
                                <SelectTrigger className="w-full font-semibold" aria-label="Pilih kantor">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {locations.map((item) => (
                                        <SelectItem key={item.id} value={String(item.id)}>
                                            {item.name}
                                            {!item.is_active && ' (nonaktif)'}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                        <p className="text-sm text-muted-foreground sm:text-right">
                            Total Karyawan Kantor: <span className="font-bold text-foreground">{counts.total}</span> (Office: {counts.office} • Shift: {counts.shift})
                        </p>
                    </div>

                    <Tabs value={values.tab} onValueChange={(value) => setFilter('tab', value)}>
                        <TabsList>
                            <TabsTrigger value="office" className="gap-1.5">
                                Office <Badge variant="secondary">{counts.office}</Badge>
                            </TabsTrigger>
                            <TabsTrigger value="shift" className="gap-1.5">
                                Shift <Badge variant="secondary">{counts.shift}</Badge>
                            </TabsTrigger>
                        </TabsList>
                    </Tabs>

                    <div className="flex flex-col gap-3 rounded-lg border bg-muted/30 p-3 lg:flex-row lg:items-center lg:justify-between">
                        <div className="flex flex-wrap items-center gap-2">
                            <div className="flex overflow-hidden rounded-md border bg-background">
                                <Button type="button" variant="ghost" size="sm" className="rounded-none" onClick={() => setFilter('week', week.previous)}>
                                    <PreviousIcon />
                                    Sebelumnya
                                </Button>
                                <Button type="button" variant="ghost" size="sm" className="rounded-none border-x" disabled={week.is_current} onClick={() => setFilter('week', week.current)}>
                                    Minggu Ini
                                </Button>
                                <Button type="button" variant="ghost" size="sm" className="rounded-none" onClick={() => setFilter('week', week.next)}>
                                    Berikutnya
                                    <NextIcon />
                                </Button>
                            </div>
                            <span className="text-sm font-semibold text-primary">
                                {formatShortDate(week.start)} — {formatShortDate(week.end)}
                            </span>
                        </div>

                        <div className="flex gap-2">
                            <Select value={String(month)} onValueChange={(value) => setFilter('week', monthStart(year, Number(value)))}>
                                <SelectTrigger className="w-40 bg-background" aria-label="Pilih bulan">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {MONTHS.map((name, i) => (
                                        <SelectItem key={name} value={String(i + 1)}>
                                            {name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <Select value={String(year)} onValueChange={(value) => setFilter('week', monthStart(Number(value), month))}>
                                <SelectTrigger className="w-28 bg-background" aria-label="Pilih tahun">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {years.map((y) => (
                                        <SelectItem key={y} value={String(y)}>
                                            {y}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                    </div>

                    <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div className="flex items-center gap-2 text-sm">
                            Tampilkan
                            <Select value={values.per_page} onValueChange={(value) => setFilter('per_page', value)}>
                                <SelectTrigger className="w-20" aria-label="Jumlah data per halaman">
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
                        <Input
                            value={values.search}
                            onChange={(e) => setFilter('search', e.target.value)}
                            placeholder="Cari nama atau ID karyawan..."
                            className="sm:max-w-xs"
                            aria-label="Cari karyawan"
                        />
                    </div>

                    <ScheduleBoardTable
                        days={week.days}
                        rows={employees.data}
                        totals={totals}
                        from={meta.from ?? 1}
                        emptyMessage={emptyMessage}
                        onCell={(row, cell) => setCellTarget({ row, cell })}
                    />

                    <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                        <p className="text-sm text-muted-foreground">
                            Menampilkan {meta.from ?? 0} sampai {meta.to ?? 0} dari {meta.total} karyawan
                        </p>
                        <SimplePagination meta={meta} links={employees.links} />
                    </div>

                    <div className="flex flex-wrap items-center gap-x-4 gap-y-2 rounded-lg border bg-muted/30 p-3 text-xs text-muted-foreground">
                        <span className="font-semibold text-foreground">Keterangan:</span>
                        <span className="flex items-center gap-1.5">
                            <span className={cn('rounded border px-1.5 py-0.5 font-bold', TONES.office)}>[O] Office</span> Jadwal tetap berkelanjutan
                        </span>
                        <span className="flex items-center gap-1.5">
                            <span className={cn('rounded border px-1.5 py-0.5 font-bold', TONES.shift)}>[S] Shift</span> Jadwal per tanggal dari pengajuan yang disetujui
                        </span>
                        <span className="flex items-center gap-1.5">
                            <span className={cn('rounded border px-1.5 py-0.5 font-bold', TONES.off)}>Jadwal Libur</span> Hari libur / Off
                        </span>
                        <span className="flex items-center gap-1.5">
                            <span className={cn('rounded border px-1.5 py-0.5 font-bold', TONES.none)}>Belum dijadwalkan</span> Karyawan Shift tanpa jadwal
                        </span>
                    </div>
                </>
            )}

            <ScheduleCellDialog target={cellTarget} open={cellTarget !== null} onOpenChange={(open) => !open && setCellTarget(null)} />
        </>
    );
}

ScheduleBoardIndex.layout = (page) => <AppLayout title="Jadwal Kerja">{page}</AppLayout>;
