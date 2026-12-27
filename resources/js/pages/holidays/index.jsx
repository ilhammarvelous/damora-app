import { Head } from '@inertiajs/react';
import { useState } from 'react';

import { PageHeader } from '@/components/shared/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { HolidayDeleteDialog } from '@/features/holidays/holiday-delete-dialog';
import { HolidayFormDialog } from '@/features/holidays/holiday-form-dialog';
import { HolidayTable } from '@/features/holidays/holiday-table';
import { holidayRoutes } from '@/features/holidays/routes';
import { useTableFilters } from '@/hooks/use-table-filters';
import AppLayout from '@/layouts/app-layout';
import { PlusIcon } from '@/lib/icons';

export default function HolidaysIndex({ holidays, filters, years }) {
    const [values, setFilter] = useTableFilters(holidayRoutes.index, {
        year: String(filters.year),
        search: filters.search ?? '',
    });

    const [form, setForm] = useState({ open: false, holiday: null });
    const [deleteTarget, setDeleteTarget] = useState(null);

    const emptyMessage =
        values.search !== ''
            ? 'Tidak ada hari libur yang cocok dengan pencarian.'
            : `Belum ada hari libur pada tahun ${filters.year}. Klik "Tambah Hari Libur" untuk memulai.`;

    return (
        <>
            <Head title="Hari Libur" />

            <PageHeader
                title="Hari Libur"
                description="Tanggal libur perusahaan. Karyawan dijadwalkan libur pada tanggal ini, kecuali roster menetapkan sebaliknya."
                actions={
                    <Button variant="gradient" onClick={() => setForm({ open: true, holiday: null })}>
                        <PlusIcon />
                        Tambah Hari Libur
                    </Button>
                }
            />

            <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center">
                    <Select value={values.year} onValueChange={(value) => setFilter('year', value)}>
                        <SelectTrigger className="sm:w-36" aria-label="Pilih tahun">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {years.map((year) => (
                                <SelectItem key={year} value={String(year)}>
                                    Tahun {year}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <Input
                        value={values.search}
                        onChange={(e) => setFilter('search', e.target.value)}
                        placeholder="Cari nama hari libur..."
                        className="sm:w-72"
                        aria-label="Cari hari libur"
                    />
                </div>

                <p className="text-sm text-muted-foreground">
                    {holidays.length} hari libur pada tahun {filters.year}
                </p>
            </div>

            <HolidayTable
                holidays={holidays}
                emptyMessage={emptyMessage}
                onEdit={(holiday) => setForm({ open: true, holiday })}
                onDelete={setDeleteTarget}
            />

            <HolidayFormDialog
                open={form.open}
                onOpenChange={(open) => setForm((current) => ({ ...current, open }))}
                holiday={form.holiday}
                defaultDate={`${filters.year}-01-01`}
            />

            <HolidayDeleteDialog
                holiday={deleteTarget}
                open={deleteTarget !== null}
                onOpenChange={(open) => !open && setDeleteTarget(null)}
            />
        </>
    );
}

HolidaysIndex.layout = (page) => <AppLayout title="Hari Libur">{page}</AppLayout>;
