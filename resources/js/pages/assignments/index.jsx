import { Head, Link } from '@inertiajs/react';
import { useState } from 'react';

import { PageHeader } from '@/components/shared/page-header';
import { SimplePagination } from '@/components/shared/simple-pagination';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { AssignmentCancelDialog } from '@/features/assignments/assignment-cancel-dialog';
import { AssignmentDetailDialog } from '@/features/assignments/assignment-detail-dialog';
import { AssignmentFormDialog } from '@/features/assignments/assignment-form-dialog';
import { AssignmentTable } from '@/features/assignments/assignment-table';
import { assignmentRoutes } from '@/features/assignments/routes';
import { useTableFilters } from '@/hooks/use-table-filters';
import AppLayout from '@/layouts/app-layout';
import { AlertIcon, PlusIcon } from '@/lib/icons';

export default function AssignmentsIndex({ assignments, filters, salesOptions, defaults }) {
    const list = assignments.data;

    const [values, setFilter] = useTableFilters(assignmentRoutes.index, {
        search: filters.search ?? '',
        status: filters.status ?? 'semua',
    });

    const [form, setForm] = useState({ open: false, assignment: null });
    const [detailId, setDetailId] = useState(null);
    const [cancelId, setCancelId] = useState(null);

    // Detail dan pembatalan dibaca dari data terbaru halaman, jadi ikut segar setelah ada perubahan
    const detail = list.find((assignment) => assignment.id === detailId) ?? null;
    const cancelTarget = list.find((assignment) => assignment.id === cancelId) ?? null;

    const hasFilter = values.search !== '' || values.status !== 'semua';
    const emptyMessage = hasFilter
        ? 'Tidak ada penugasan yang cocok dengan pencarian.'
        : 'Belum ada penugasan. Klik "Tambah Penugasan" untuk memulai.';

    return (
        <>
            <Head title="Penugasan Lapangan" />

            <PageHeader
                title="Penugasan Lapangan"
                description="Tugaskan sales lapangan ke titik lokasi tertentu. Sales absen di titik tugas, bukan di kantor."
                actions={
                    <Button onClick={() => setForm({ open: true, assignment: null })} disabled={salesOptions.length === 0}>
                        <PlusIcon />
                        Tambah Penugasan
                    </Button>
                }
            />

            {salesOptions.length === 0 && (
                <Alert>
                    <AlertIcon />
                    <AlertDescription>
                        Belum ada karyawan aktif berkategori Sales Lapangan, jadi belum ada yang bisa ditugaskan.{' '}
                        <Link href="/karyawan" className="font-medium underline">
                            Tambah atau ubah kategori karyawan
                        </Link>
                        .
                    </AlertDescription>
                </Alert>
            )}

            <div className="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                <Input
                    value={values.search}
                    onChange={(e) => setFilter('search', e.target.value)}
                    placeholder="Cari judul, alamat, atau sales..."
                    className="lg:w-80"
                    aria-label="Cari penugasan"
                />

                <div className="overflow-x-auto">
                    <Tabs value={values.status} onValueChange={(value) => setFilter('status', value)}>
                        <TabsList>
                            <TabsTrigger value="semua">Semua</TabsTrigger>
                            <TabsTrigger value="akan_datang">Akan datang</TabsTrigger>
                            <TabsTrigger value="berjalan">Berjalan</TabsTrigger>
                            <TabsTrigger value="berakhir">Berakhir</TabsTrigger>
                            <TabsTrigger value="dibatalkan">Dibatalkan</TabsTrigger>
                        </TabsList>
                    </Tabs>
                </div>
            </div>

            <AssignmentTable
                assignments={list}
                emptyMessage={emptyMessage}
                onDetail={(assignment) => setDetailId(assignment.id)}
                onEdit={(assignment) => setForm({ open: true, assignment })}
                onCancel={(assignment) => setCancelId(assignment.id)}
            />

            <SimplePagination meta={assignments.meta} links={assignments.links} />

            <AssignmentFormDialog
                open={form.open}
                onOpenChange={(open) => setForm((current) => ({ ...current, open }))}
                assignment={form.assignment}
                salesOptions={salesOptions}
                defaults={defaults}
            />

            <AssignmentDetailDialog
                assignment={detail}
                open={detail !== null}
                onOpenChange={(open) => !open && setDetailId(null)}
                onEdit={(assignment) => {
                    setDetailId(null);
                    setForm({ open: true, assignment });
                }}
                onCancel={(assignment) => {
                    setDetailId(null);
                    setCancelId(assignment.id);
                }}
            />

            <AssignmentCancelDialog
                assignment={cancelTarget}
                open={cancelTarget !== null}
                onOpenChange={(open) => !open && setCancelId(null)}
            />
        </>
    );
}

AssignmentsIndex.layout = (page) => <AppLayout title="Penugasan Lapangan">{page}</AppLayout>;
