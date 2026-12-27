import { Head, router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

import { PageHeader } from '@/components/shared/page-header';
import { SimplePagination } from '@/components/shared/simple-pagination';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardFooter, CardHeader } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { AttendanceCardDialog } from '@/features/attendance/attendance-card-dialog';
import { AttendanceDeleteDialog } from '@/features/attendance/attendance-delete-dialog';
import { AttendanceFormDialog } from '@/features/attendance/attendance-form-dialog';
import { AttendanceTabs } from '@/features/attendance/attendance-tabs';
import { clean, PER_PAGE_OPTIONS } from '@/features/attendance/constants';
import { HistoryFilterCard } from '@/features/attendance/history-filter-card';
import { HistoryTable } from '@/features/attendance/history-table';
import { attendanceRoutes } from '@/features/attendance/routes';
import { useDebouncedValue } from '@/hooks/use-debounced-value';
import AppLayout from '@/layouts/app-layout';
import { monthRange } from '@/lib/date';
import { PlusIcon } from '@/lib/icons';

export default function AttendanceHistory({ rows, filters, options, today }) {
    const list = rows.data;
    const meta = rows.meta;

    // Filter di kartu baru berlaku setelah Cari; pencarian dan jumlah per halaman langsung berlaku
    const [draft, setDraft] = useState({
        from: filters.from,
        to: filters.to,
        division_id: filters.division_id,
        location_id: filters.location_id,
        employee_ids: filters.employee_ids,
    });
    const [search, setSearch] = useState(filters.search);
    const [form, setForm] = useState({ open: false, attendanceId: null });
    const [cardTarget, setCardTarget] = useState(null);
    const [deleteTarget, setDeleteTarget] = useState(null);
    const debounced = useDebouncedValue(search, 400);

    const visit = (params) =>
        router.get(attendanceRoutes.history, clean({ ...filters, ...params }), { preserveState: true, preserveScroll: true, replace: true });

    useEffect(() => {
        if (debounced.trim() !== filters.search) visit({ search: debounced.trim() });
    }, [debounced]);

    const reset = () => {
        const cleared = { ...monthRange(today), division_id: '', location_id: '', employee_ids: [] };

        setDraft(cleared);
        setSearch('');
        visit({ ...cleared, search: '' });
    };

    const hasFilter = filters.search !== '' || filters.division_id !== '' || filters.location_id !== '' || filters.employee_ids.length > 0;
    const emptyMessage = hasFilter ? 'Tidak ada kehadiran yang cocok dengan filter.' : 'Belum ada kehadiran pada rentang tanggal ini.';

    return (
        <>
            <Head title="Riwayat Kehadiran" />

            <PageHeader
                title="Kehadiran"
                description="Riwayat semua kehadiran karyawan. Owner dapat menambah, mengubah, atau menghapus data."
                actions={
                    <Button variant="gradient" size="sm" onClick={() => setForm({ open: true, attendanceId: null })}>
                        <PlusIcon />
                        Tambah Data
                    </Button>
                }
            />

            <AttendanceTabs />

            <HistoryFilterCard
                draft={draft}
                onChange={setDraft}
                today={today}
                divisions={options.divisions}
                locations={options.locations}
                employees={options.employees}
                onSearch={() => visit({ ...draft })}
                onReset={reset}
            />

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
                    <Input value={search} onChange={(e) => setSearch(e.target.value)} placeholder="Cari nama atau ID karyawan..." className="h-8 text-xs sm:max-w-xs" aria-label="Cari kehadiran" />
                </CardHeader>

                <CardContent className="overflow-x-auto p-0">
                    <HistoryTable
                        rows={list}
                        from={meta.from ?? 1}
                        emptyMessage={emptyMessage}
                        onCard={(row) => setCardTarget(row)}
                        onEdit={(row) => setForm({ open: true, attendanceId: row.id })}
                        onDelete={setDeleteTarget}
                    />
                </CardContent>

                <CardFooter className="flex-col items-start justify-between gap-2 border-t py-3 sm:flex-row sm:items-center">
                    <p className="text-xs text-muted-foreground">
                        Menampilkan {meta.from ?? 0} sampai {meta.to ?? 0} dari {meta.total} data
                    </p>
                    <SimplePagination meta={meta} links={rows.links} />
                </CardFooter>
            </Card>

            <AttendanceFormDialog
                open={form.open}
                onOpenChange={(open) => setForm((current) => ({ ...current, open }))}
                attendanceId={form.attendanceId}
                employees={options.employees}
                locations={options.locations}
                defaults={{ employee_id: '', date: today }}
            />

            <AttendanceCardDialog employee={cardTarget?.employee ?? null} open={cardTarget !== null} onOpenChange={(open) => !open && setCardTarget(null)} defaultDate={cardTarget?.date ?? today} />

            <AttendanceDeleteDialog
                target={deleteTarget ? { id: deleteTarget.id, name: deleteTarget.employee.full_name, date: deleteTarget.date } : null}
                open={deleteTarget !== null}
                onOpenChange={(open) => !open && setDeleteTarget(null)}
            />
        </>
    );
}

AttendanceHistory.layout = (page) => <AppLayout title="Riwayat Kehadiran">{page}</AppLayout>;
