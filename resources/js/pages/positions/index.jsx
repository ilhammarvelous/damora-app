import { Head } from '@inertiajs/react';
import { useState } from 'react';

import { DeleteRecordDialog } from '@/components/shared/delete-record-dialog';
import { PageHeader } from '@/components/shared/page-header';
import { SimplePagination } from '@/components/shared/simple-pagination';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PositionEmployeesDialog } from '@/features/positions/position-employees-dialog';
import { PositionFormDialog } from '@/features/positions/position-form-dialog';
import { PositionTable } from '@/features/positions/position-table';
import { positionRoutes } from '@/features/positions/routes';
import { useTableFilters } from '@/hooks/use-table-filters';
import AppLayout from '@/layouts/app-layout';
import { PlusIcon } from '@/lib/icons';

export default function PositionsIndex({ positions, filters }) {
    const list = positions.data;

    const [values, setFilter] = useTableFilters(positionRoutes.index, { search: filters.search ?? '' });
    const [form, setForm] = useState({ open: false, position: null });
    const [employeesId, setEmployeesId] = useState(null);
    const [deleteId, setDeleteId] = useState(null);

    // Dialog membaca data terbaru halaman, jadi jumlah karyawan ikut segar setelah ada perubahan
    const employeesTarget = list.find((position) => position.id === employeesId) ?? null;
    const deleteTarget = list.find((position) => position.id === deleteId) ?? null;

    const emptyMessage =
        values.search !== ''
            ? 'Tidak ada jabatan yang cocok dengan pencarian.'
            : 'Belum ada jabatan. Klik "Tambah Data" untuk memulai.';

    return (
        <>
            <Head title="Jabatan" />

            <PageHeader
                title="Jabatan"
                description="Daftar jabatan. Gunakan tombol Daftar karyawan untuk menentukan siapa yang memegang jabatan."
                actions={
                    <Button variant="gradient" onClick={() => setForm({ open: true, position: null })}>
                        <PlusIcon />
                        Tambah Data
                    </Button>
                }
            />

            <Input
                value={values.search}
                onChange={(e) => setFilter('search', e.target.value)}
                placeholder="Cari nama atau deskripsi..."
                className="sm:max-w-sm"
                aria-label="Cari jabatan"
            />

            <PositionTable
                positions={list}
                from={positions.meta.from ?? 1}
                emptyMessage={emptyMessage}
                onEmployees={(position) => setEmployeesId(position.id)}
                onEdit={(position) => setForm({ open: true, position })}
                onDelete={(position) => setDeleteId(position.id)}
            />

            <SimplePagination meta={positions.meta} links={positions.links} />

            <PositionFormDialog
                open={form.open}
                onOpenChange={(open) => setForm((current) => ({ ...current, open }))}
                position={form.position}
            />

            <PositionEmployeesDialog
                position={employeesTarget}
                open={employeesTarget !== null}
                onOpenChange={(open) => !open && setEmployeesId(null)}
            />

            <DeleteRecordDialog
                record={deleteTarget}
                url={deleteTarget ? positionRoutes.destroy(deleteTarget.id) : ''}
                noun="jabatan"
                open={deleteTarget !== null}
                onOpenChange={(open) => !open && setDeleteId(null)}
            />
        </>
    );
}

PositionsIndex.layout = (page) => <AppLayout title="Jabatan">{page}</AppLayout>;
