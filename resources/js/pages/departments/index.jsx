import { Head } from '@inertiajs/react';
import { useState } from 'react';

import { DeleteRecordDialog } from '@/components/shared/delete-record-dialog';
import { PageHeader } from '@/components/shared/page-header';
import { SimplePagination } from '@/components/shared/simple-pagination';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { DepartmentFormDialog } from '@/features/departments/department-form-dialog';
import { DepartmentTable } from '@/features/departments/department-table';
import { departmentRoutes } from '@/features/departments/routes';
import { useTableFilters } from '@/hooks/use-table-filters';
import AppLayout from '@/layouts/app-layout';
import { PlusIcon } from '@/lib/icons';

export default function DepartmentsIndex({ departments, filters }) {
    const list = departments.data;

    const [values, setFilter] = useTableFilters(departmentRoutes.index, { search: filters.search ?? '' });
    const [form, setForm] = useState({ open: false, department: null });
    const [deleteId, setDeleteId] = useState(null);

    // Dialog hapus membaca data terbaru halaman
    const deleteTarget = list.find((department) => department.id === deleteId) ?? null;

    const emptyMessage =
        values.search !== ''
            ? 'Tidak ada departemen yang cocok dengan pencarian.'
            : 'Belum ada departemen. Klik "Tambah Data" untuk memulai.';

    return (
        <>
            <Head title="Departemen" />

            <PageHeader
                title="Departemen"
                description="Daftar departemen di perusahaan. Dipilih saat mengisi data karyawan."
                actions={
                    <Button variant="gradient" onClick={() => setForm({ open: true, department: null })}>
                        <PlusIcon />
                        Tambah Data
                    </Button>
                }
            />

            <Input
                value={values.search}
                onChange={(e) => setFilter('search', e.target.value)}
                placeholder="Cari departemen..."
                className="sm:max-w-sm"
                aria-label="Cari departemen"
            />

            <DepartmentTable
                departments={list}
                from={departments.meta.from ?? 1}
                emptyMessage={emptyMessage}
                onEdit={(department) => setForm({ open: true, department })}
                onDelete={(department) => setDeleteId(department.id)}
            />

            <SimplePagination meta={departments.meta} links={departments.links} />

            <DepartmentFormDialog
                open={form.open}
                onOpenChange={(open) => setForm((current) => ({ ...current, open }))}
                department={form.department}
            />

            <DeleteRecordDialog
                record={deleteTarget}
                url={deleteTarget ? departmentRoutes.destroy(deleteTarget.id) : ''}
                noun="departemen"
                open={deleteTarget !== null}
                onOpenChange={(open) => !open && setDeleteId(null)}
            />
        </>
    );
}

DepartmentsIndex.layout = (page) => <AppLayout title="Departemen">{page}</AppLayout>;
