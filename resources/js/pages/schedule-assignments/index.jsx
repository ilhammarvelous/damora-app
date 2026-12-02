import { Head, Link } from '@inertiajs/react';
import { useState } from 'react';

import { PageHeader } from '@/components/shared/page-header';
import { SimplePagination } from '@/components/shared/simple-pagination';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { AssignmentDeleteDialog } from '@/features/schedule-assignments/assignment-delete-dialog';
import { AssignmentEndDialog } from '@/features/schedule-assignments/assignment-end-dialog';
import { AssignmentFormDialog } from '@/features/schedule-assignments/assignment-form-dialog';
import { AssignmentTable } from '@/features/schedule-assignments/assignment-table';
import { assignmentRoutes } from '@/features/schedule-assignments/routes';
import { useTableFilters } from '@/hooks/use-table-filters';
import AppLayout from '@/layouts/app-layout';
import { AlertIcon, PlusIcon } from '@/lib/icons';

export default function ScheduleAssignmentsIndex({
    assignments,
    filters,
    employeeOptions,
    groupOptions,
    scheduleOptions,
    defaults,
    hasDefault,
}) {
    const [values, setFilter] = useTableFilters(assignmentRoutes.index, {
        search: filters.search ?? '',
        target: filters.target ?? 'semua',
        status: filters.status ?? 'semua',
    });

    const [formOpen, setFormOpen] = useState(false);
    const [endTarget, setEndTarget] = useState(null);
    const [deleteTarget, setDeleteTarget] = useState(null);

    const hasFilter = values.search !== '' || values.target !== 'semua' || values.status !== 'semua';
    const emptyMessage = hasFilter
        ? 'Tidak ada penerapan yang cocok dengan pencarian.'
        : 'Belum ada penerapan shift. Karyawan memakai shift default perusahaan.';

    return (
        <>
            <Head title="Penerapan Shift" />

            <PageHeader
                title="Penerapan Shift"
                description="Shift yang berlaku untuk karyawan atau kelompok pada rentang tanggal tertentu. Urutan prioritas: roster, penerapan individu, penerapan kelompok, lalu shift default."
                actions={
                    <Button onClick={() => setFormOpen(true)}>
                        <PlusIcon />
                        Tambah Penerapan Shift
                    </Button>
                }
            />

            {!hasDefault && (
                <Alert variant="destructive">
                    <AlertIcon />
                    <AlertDescription>
                        Perusahaan belum punya shift default, sehingga karyawan tanpa penerapan shift tidak punya jadwal.{' '}
                        <Link href="/shift-kerja" className="font-medium underline underline-offset-4">
                            Buat shift di halaman Shift Kerja
                        </Link>
                        .
                    </AlertDescription>
                </Alert>
            )}

            <div className="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center">
                    <Input
                        value={values.search}
                        onChange={(e) => setFilter('search', e.target.value)}
                        placeholder="Cari karyawan, kelompok, atau shift..."
                        className="sm:w-80"
                        aria-label="Cari penerapan shift"
                    />
                    <Select value={values.target} onValueChange={(value) => setFilter('target', value)}>
                        <SelectTrigger className="sm:w-44" aria-label="Filter sasaran">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="semua">Semua sasaran</SelectItem>
                            <SelectItem value="employee">Karyawan</SelectItem>
                            <SelectItem value="group">Kelompok</SelectItem>
                        </SelectContent>
                    </Select>
                </div>

                <Tabs value={values.status} onValueChange={(value) => setFilter('status', value)}>
                    <TabsList>
                        <TabsTrigger value="semua">Semua</TabsTrigger>
                        <TabsTrigger value="berlaku">Berlaku</TabsTrigger>
                        <TabsTrigger value="akan_datang">Akan datang</TabsTrigger>
                        <TabsTrigger value="berakhir">Berakhir</TabsTrigger>
                    </TabsList>
                </Tabs>
            </div>

            <AssignmentTable
                assignments={assignments.data}
                emptyMessage={emptyMessage}
                onEnd={setEndTarget}
                onDelete={setDeleteTarget}
            />

            <SimplePagination meta={assignments.meta} links={assignments.links} />

            <AssignmentFormDialog
                open={formOpen}
                onOpenChange={setFormOpen}
                employeeOptions={employeeOptions}
                groupOptions={groupOptions}
                scheduleOptions={scheduleOptions}
                defaultDate={defaults.today}
            />

            <AssignmentEndDialog
                assignment={endTarget}
                open={endTarget !== null}
                onOpenChange={(open) => !open && setEndTarget(null)}
                today={defaults.today}
            />

            <AssignmentDeleteDialog
                assignment={deleteTarget}
                open={deleteTarget !== null}
                onOpenChange={(open) => !open && setDeleteTarget(null)}
            />
        </>
    );
}

ScheduleAssignmentsIndex.layout = (page) => <AppLayout title="Penerapan Shift">{page}</AppLayout>;
