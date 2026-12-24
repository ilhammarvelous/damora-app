import { Head } from '@inertiajs/react';
import { useState } from 'react';

import { DeleteRecordDialog } from '@/components/shared/delete-record-dialog';
import { PageHeader } from '@/components/shared/page-header';
import { SimplePagination } from '@/components/shared/simple-pagination';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { EmploymentStatusFormDialog } from '@/features/employment-statuses/employment-status-form-dialog';
import { EmploymentStatusTable } from '@/features/employment-statuses/employment-status-table';
import { employmentStatusRoutes } from '@/features/employment-statuses/routes';
import { useTableFilters } from '@/hooks/use-table-filters';
import AppLayout from '@/layouts/app-layout';
import { PlusIcon } from '@/lib/icons';

export default function EmploymentStatusesIndex({ employmentStatuses, filters }) {
    const list = employmentStatuses.data;

    const [values, setFilter] = useTableFilters(employmentStatusRoutes.index, { search: filters.search ?? '' });
    const [form, setForm] = useState({ open: false, status: null });
    const [deleteId, setDeleteId] = useState(null);

    const deleteTarget = list.find((status) => status.id === deleteId) ?? null;

    const emptyMessage =
        values.search !== ''
            ? 'Tidak ada status karyawan yang cocok dengan pencarian.'
            : 'Belum ada status karyawan. Klik "Tambah Data" untuk memulai.';

    return (
        <>
            <Head title="Status Karyawan" />

            <PageHeader
                title="Status Karyawan"
                description="Status hubungan kerja, misalnya karyawan tetap atau kontrak."
                actions={
                    <Button variant="gradient" onClick={() => setForm({ open: true, status: null })}>
                        <PlusIcon />
                        Tambah Data
                    </Button>
                }
            />

            <Input
                value={values.search}
                onChange={(e) => setFilter('search', e.target.value)}
                placeholder="Cari status karyawan..."
                className="sm:max-w-sm"
                aria-label="Cari status karyawan"
            />

            <EmploymentStatusTable
                statuses={list}
                from={employmentStatuses.meta.from ?? 1}
                emptyMessage={emptyMessage}
                onEdit={(status) => setForm({ open: true, status })}
                onDelete={(status) => setDeleteId(status.id)}
            />

            <SimplePagination meta={employmentStatuses.meta} links={employmentStatuses.links} />

            <EmploymentStatusFormDialog
                open={form.open}
                onOpenChange={(open) => setForm((current) => ({ ...current, open }))}
                status={form.status}
            />

            <DeleteRecordDialog
                record={deleteTarget}
                url={deleteTarget ? employmentStatusRoutes.destroy(deleteTarget.id) : ''}
                noun="status karyawan"
                open={deleteTarget !== null}
                onOpenChange={(open) => !open && setDeleteId(null)}
            />
        </>
    );
}

EmploymentStatusesIndex.layout = (page) => <AppLayout title="Status Karyawan">{page}</AppLayout>;
