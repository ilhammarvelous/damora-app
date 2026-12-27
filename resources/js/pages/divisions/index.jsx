import { Head } from '@inertiajs/react';
import { useState } from 'react';

import { DeleteRecordDialog } from '@/components/shared/delete-record-dialog';
import { PageHeader } from '@/components/shared/page-header';
import { SimplePagination } from '@/components/shared/simple-pagination';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { DivisionFormDialog } from '@/features/divisions/division-form-dialog';
import { DivisionTable } from '@/features/divisions/division-table';
import { divisionRoutes } from '@/features/divisions/routes';
import { useTableFilters } from '@/hooks/use-table-filters';
import AppLayout from '@/layouts/app-layout';
import { PlusIcon } from '@/lib/icons';

export default function DivisionsIndex({ divisions, filters }) {
    const list = divisions.data;

    const [values, setFilter] = useTableFilters(divisionRoutes.index, { search: filters.search ?? '' });
    const [form, setForm] = useState({ open: false, division: null });
    const [deleteId, setDeleteId] = useState(null);

    const deleteTarget = list.find((division) => division.id === deleteId) ?? null;

    const emptyMessage =
        values.search !== ''
            ? 'Tidak ada divisi yang cocok dengan pencarian.'
            : 'Belum ada divisi. Klik "Tambah Data" untuk memulai.';

    return (
        <>
            <Head title="Divisi" />

            <PageHeader
                title="Divisi"
                description="Daftar divisi di perusahaan. Dipilih saat mengisi data karyawan."
                actions={
                    <Button variant="gradient" onClick={() => setForm({ open: true, division: null })}>
                        <PlusIcon />
                        Tambah Data
                    </Button>
                }
            />

            <Input
                value={values.search}
                onChange={(e) => setFilter('search', e.target.value)}
                placeholder="Cari divisi..."
                className="sm:max-w-sm"
                aria-label="Cari divisi"
            />

            <DivisionTable
                divisions={list}
                from={divisions.meta.from ?? 1}
                emptyMessage={emptyMessage}
                onEdit={(division) => setForm({ open: true, division })}
                onDelete={(division) => setDeleteId(division.id)}
            />

            <SimplePagination meta={divisions.meta} links={divisions.links} />

            <DivisionFormDialog
                open={form.open}
                onOpenChange={(open) => setForm((current) => ({ ...current, open }))}
                division={form.division}
            />

            <DeleteRecordDialog
                record={deleteTarget}
                url={deleteTarget ? divisionRoutes.destroy(deleteTarget.id) : ''}
                noun="divisi"
                open={deleteTarget !== null}
                onOpenChange={(open) => !open && setDeleteId(null)}
            />
        </>
    );
}

DivisionsIndex.layout = (page) => <AppLayout title="Divisi">{page}</AppLayout>;
