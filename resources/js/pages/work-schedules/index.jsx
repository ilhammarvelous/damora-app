import { Head, Link } from '@inertiajs/react';
import { useState } from 'react';

import { DeleteRecordDialog } from '@/components/shared/delete-record-dialog';
import { PageHeader } from '@/components/shared/page-header';
import { SimplePagination } from '@/components/shared/simple-pagination';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { workScheduleRoutes } from '@/features/work-schedules/routes';
import { WorkScheduleEmployeesDialog } from '@/features/work-schedules/work-schedule-employees-dialog';
import { WorkScheduleFormDialog } from '@/features/work-schedules/work-schedule-form-dialog';
import { WorkScheduleTable } from '@/features/work-schedules/work-schedule-table';
import { useTableFilters } from '@/hooks/use-table-filters';
import AppLayout from '@/layouts/app-layout';
import { AlertIcon, PlusIcon, PreviousIcon } from '@/lib/icons';

export default function WorkSchedulesIndex({ workSchedules, filters, defaults }) {
    const list = workSchedules.data;

    const [values, setFilter] = useTableFilters(workScheduleRoutes.index, { search: filters.search ?? '' });
    const [form, setForm] = useState({ open: false, schedule: null });
    const [employeesId, setEmployeesId] = useState(null);
    const [deleteId, setDeleteId] = useState(null);

    // Dialog membaca data terbaru halaman, jadi jumlah karyawan ikut segar
    const employeesTarget = list.find((schedule) => schedule.id === employeesId) ?? null;
    const deleteTarget = list.find((schedule) => schedule.id === deleteId) ?? null;

    const emptyMessage =
        values.search !== '' ? 'Tidak ada jam kerja yang cocok dengan pencarian.' : 'Belum ada jam kerja. Klik "Tambah Data" untuk memulai.';

    return (
        <>
            <Head title="Jam Kerja" />

            <PageHeader
                title="Jam Kerja"
                description="Master jam kerja karyawan: Office (pola mingguan tetap) atau Shift (dijadwalkan per tanggal)."
                actions={
                    <div className="flex flex-wrap gap-2">
                        <Button asChild variant="outline">
                            <Link href="/jadwal-kerja">
                                <PreviousIcon />
                                Jadwal Kerja
                            </Link>
                        </Button>
                        <Button variant="gradient" onClick={() => setForm({ open: true, schedule: null })}>
                            <PlusIcon />
                            Tambah Data
                        </Button>
                    </div>
                }
            />

            <Alert>
                <AlertIcon />
                <AlertDescription>
                    Satu karyawan memakai satu jam kerja, dipilih lewat tombol Daftar karyawan. Karyawan Office mengikuti pola harinya setiap
                    minggu. Karyawan Shift hanya punya jadwal pada tanggal yang sudah diajukan dan disetujui.
                </AlertDescription>
            </Alert>

            <Input
                value={values.search}
                onChange={(e) => setFilter('search', e.target.value)}
                placeholder="Cari jam kerja..."
                className="sm:max-w-sm"
                aria-label="Cari jam kerja"
            />

            <WorkScheduleTable
                schedules={list}
                from={workSchedules.meta.from ?? 1}
                emptyMessage={emptyMessage}
                onEmployees={(schedule) => setEmployeesId(schedule.id)}
                onEdit={(schedule) => setForm({ open: true, schedule })}
                onDelete={(schedule) => setDeleteId(schedule.id)}
            />

            <SimplePagination meta={workSchedules.meta} links={workSchedules.links} />

            <WorkScheduleFormDialog
                open={form.open}
                onOpenChange={(open) => setForm((current) => ({ ...current, open }))}
                schedule={form.schedule}
                defaults={defaults}
            />

            <WorkScheduleEmployeesDialog
                schedule={employeesTarget}
                open={employeesTarget !== null}
                onOpenChange={(open) => !open && setEmployeesId(null)}
            />

            <DeleteRecordDialog
                record={deleteTarget}
                url={deleteTarget ? workScheduleRoutes.destroy(deleteTarget.id) : ''}
                noun="jam kerja"
                open={deleteTarget !== null}
                onOpenChange={(open) => !open && setDeleteId(null)}
            />
        </>
    );
}

WorkSchedulesIndex.layout = (page) => <AppLayout title="Jam Kerja">{page}</AppLayout>;
