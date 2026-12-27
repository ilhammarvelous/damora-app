import { Head, router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

import { PageHeader } from '@/components/shared/page-header';
import { SimplePagination } from '@/components/shared/simple-pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardFooter, CardHeader } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { AttendanceCardDialog } from '@/features/attendance/attendance-card-dialog';
import { AttendanceDeleteDialog } from '@/features/attendance/attendance-delete-dialog';
import { AttendanceFormDialog } from '@/features/attendance/attendance-form-dialog';
import { AttendanceTabs } from '@/features/attendance/attendance-tabs';
import { clean, formatFullDate, PER_PAGE_OPTIONS } from '@/features/attendance/constants';
import { DailyTable } from '@/features/attendance/daily-table';
import { DateStrip } from '@/features/attendance/date-strip';
import { attendanceRoutes } from '@/features/attendance/routes';
import { useDebouncedValue } from '@/hooks/use-debounced-value';
import AppLayout from '@/layouts/app-layout';
import { CalendarIcon } from '@/lib/icons';

export default function AttendanceIndex({ rows, date, today, filters }) {
    const list = rows.data;
    const meta = rows.meta;

    const [search, setSearch] = useState(filters.search);
    const [form, setForm] = useState({ open: false, row: null, attendanceId: null });
    const [cardTarget, setCardTarget] = useState(null);
    const [deleteTarget, setDeleteTarget] = useState(null);
    const debounced = useDebouncedValue(search, 400);

    const visit = (params) =>
        router.get(attendanceRoutes.index, clean({ date, search: filters.search, per_page: filters.per_page, ...params }), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });

    useEffect(() => {
        if (debounced.trim() !== filters.search) visit({ search: debounced.trim() });
    }, [debounced]);

    // Dialog tambah: karyawan dan kantor penempatannya berasal dari baris yang dipilih
    const row = form.row;
    const employees = row ? [{ id: row.employee.id, full_name: row.employee.full_name, employee_code: row.employee.employee_code, location_ids: row.placed.map((place) => place.id) }] : [];

    const emptyMessage = filters.search !== '' ? 'Tidak ada karyawan yang cocok dengan pencarian.' : 'Tidak ada karyawan yang bekerja pada tanggal ini.';

    return (
        <>
            <Head title="Kehadiran" />

            <PageHeader title="Kehadiran" description="Kehadiran harian karyawan. Pilih tanggal untuk melihat siapa yang sudah dan belum presensi." />

            <AttendanceTabs />

            <Card className="gap-0 py-0">
                <CardHeader className="flex flex-col gap-2 border-b py-3 sm:flex-row sm:items-center sm:justify-between">
                    <div className="flex flex-wrap items-center gap-2">
                        <Button type="button" size="sm" className="h-7 gap-1 px-2 text-xs" disabled={date === today} onClick={() => visit({ date: today })}>
                            <CalendarIcon className="size-3.5" />
                            Hari Ini
                        </Button>
                        <h2 className="text-sm font-semibold sm:text-base">{formatFullDate(date)}</h2>
                        {date === today && <Badge className="bg-amber-400 px-1.5 py-0 text-[10px] text-amber-950 hover:bg-amber-400">Hari Ini</Badge>}
                    </div>
                    <div className="flex items-center gap-2">
                        <Label htmlFor="pick-date" className="text-xs text-muted-foreground">
                            Pilih Tanggal
                        </Label>
                        <Input id="pick-date" type="date" value={date} min="2000-01-01" max="2099-12-31" onChange={(e) => e.target.value && visit({ date: e.target.value })} className="h-8 w-40 text-xs" />
                    </div>
                </CardHeader>
                <CardContent className="py-3">
                    <DateStrip date={date} today={today} onSelect={(day) => visit({ date: day })} />
                </CardContent>
            </Card>

            <Card className="gap-0 overflow-hidden py-0">
                <CardHeader className="flex flex-col gap-2 border-b py-3 sm:flex-row sm:items-center sm:justify-between">
                    <div className="flex items-center gap-2 text-xs">
                        Tampilkan
                        <Select value={String(filters.per_page)} onValueChange={(value) => visit({ per_page: value })}>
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
                    <Input value={search} onChange={(e) => setSearch(e.target.value)} placeholder="Cari nama atau ID karyawan..." className="h-8 text-xs sm:max-w-xs" aria-label="Cari karyawan" />
                </CardHeader>

                <CardContent className="p-0">
                    <DailyTable
                        rows={list}
                        from={meta.from ?? 1}
                        emptyMessage={emptyMessage}
                        onCard={(item) => setCardTarget(item.employee)}
                        onAdd={(item) => setForm({ open: true, row: item, attendanceId: null })}
                        onEdit={(item) => setForm({ open: true, row: item, attendanceId: item.attendance_id })}
                        onDelete={setDeleteTarget}
                    />
                </CardContent>

                <CardFooter className="flex-col items-start justify-between gap-2 border-t py-3 sm:flex-row sm:items-center">
                    <p className="text-xs text-muted-foreground">
                        Menampilkan {meta.from ?? 0} sampai {meta.to ?? 0} dari {meta.total} karyawan
                    </p>
                    <SimplePagination meta={meta} links={rows.links} />
                </CardFooter>
            </Card>

            <AttendanceFormDialog
                open={form.open}
                onOpenChange={(open) => setForm((current) => ({ ...current, open }))}
                attendanceId={form.attendanceId}
                employees={employees}
                locations={row?.placed ?? []}
                defaults={{ employee_id: row?.employee.id ?? '', date }}
            />

            <AttendanceCardDialog employee={cardTarget} open={cardTarget !== null} onOpenChange={(open) => !open && setCardTarget(null)} defaultDate={date} />

            <AttendanceDeleteDialog
                target={deleteTarget ? { id: deleteTarget.attendance_id, name: deleteTarget.employee.full_name, date } : null}
                open={deleteTarget !== null}
                onOpenChange={(open) => !open && setDeleteTarget(null)}
            />
        </>
    );
}

AttendanceIndex.layout = (page) => <AppLayout title="Kehadiran">{page}</AppLayout>;
