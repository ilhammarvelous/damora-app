import { Head } from '@inertiajs/react';
import { useState } from 'react';

import { PageHeader } from '@/components/shared/page-header';
import { SimplePagination } from '@/components/shared/simple-pagination';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { workScheduleRoutes } from '@/features/work-schedules/routes';
import { WorkScheduleFormDialog } from '@/features/work-schedules/work-schedule-form-dialog';
import { WorkScheduleStatusDialog } from '@/features/work-schedules/work-schedule-status-dialog';
import { WorkScheduleTable } from '@/features/work-schedules/work-schedule-table';
import { useTableFilters } from '@/hooks/use-table-filters';
import AppLayout from '@/layouts/app-layout';
import { PlusIcon } from '@/lib/icons';

export default function WorkSchedulesIndex({ schedules, filters, hasDefault }) {
    const [values, setFilter] = useTableFilters(workScheduleRoutes.index, {
        search: filters.search ?? '',
        status: filters.status ?? 'semua',
    });

    const [form, setForm] = useState({ open: false, schedule: null });
    const [statusTarget, setStatusTarget] = useState(null);

    const hasFilter = values.search !== '' || values.status !== 'semua';
    const emptyMessage = hasFilter
        ? 'Tidak ada shift yang cocok dengan pencarian.'
        : 'Belum ada shift kerja. Klik "Tambah Shift" untuk memulai.';

    return (
        <>
            <Head title="Shift Kerja" />

            <PageHeader
                title="Shift Kerja"
                description="Jam masuk, istirahat, pulang, dan hari kerja yang dipakai untuk menilai absensi."
                actions={
                    <Button onClick={() => setForm({ open: true, schedule: null })}>
                        <PlusIcon />
                        Tambah Shift
                    </Button>
                }
            />

            <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <Input
                    value={values.search}
                    onChange={(e) => setFilter('search', e.target.value)}
                    placeholder="Cari nama atau kode shift..."
                    className="sm:max-w-sm"
                    aria-label="Cari shift kerja"
                />
                <Tabs value={values.status} onValueChange={(value) => setFilter('status', value)}>
                    <TabsList>
                        <TabsTrigger value="semua">Semua</TabsTrigger>
                        <TabsTrigger value="aktif">Aktif</TabsTrigger>
                        <TabsTrigger value="nonaktif">Nonaktif</TabsTrigger>
                    </TabsList>
                </Tabs>
            </div>

            <WorkScheduleTable
                schedules={schedules.data}
                emptyMessage={emptyMessage}
                onEdit={(schedule) => setForm({ open: true, schedule })}
                onToggleStatus={setStatusTarget}
            />

            <SimplePagination meta={schedules.meta} links={schedules.links} />

            <WorkScheduleFormDialog
                open={form.open}
                onOpenChange={(open) => setForm((current) => ({ ...current, open }))}
                schedule={form.schedule}
                hasDefault={hasDefault}
            />

            <WorkScheduleStatusDialog
                schedule={statusTarget}
                open={statusTarget !== null}
                onOpenChange={(open) => !open && setStatusTarget(null)}
            />
        </>
    );
}

WorkSchedulesIndex.layout = (page) => <AppLayout title="Shift Kerja">{page}</AppLayout>;
