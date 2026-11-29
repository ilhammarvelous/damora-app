import { Head } from '@inertiajs/react';
import { useState } from 'react';

import { PageHeader } from '@/components/shared/page-header';
import { SimplePagination } from '@/components/shared/simple-pagination';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { GroupDeleteDialog } from '@/features/employee-groups/group-delete-dialog';
import { GroupFormDialog } from '@/features/employee-groups/group-form-dialog';
import { GroupMembersDialog } from '@/features/employee-groups/group-members-dialog';
import { GroupTable } from '@/features/employee-groups/group-table';
import { groupRoutes } from '@/features/employee-groups/routes';
import { useTableFilters } from '@/hooks/use-table-filters';
import AppLayout from '@/layouts/app-layout';
import { PlusIcon } from '@/lib/icons';

export default function EmployeeGroupsIndex({ groups, filters, employeeOptions }) {
    const [values, setFilter] = useTableFilters(groupRoutes.index, { search: filters.search ?? '' });

    const [form, setForm] = useState({ open: false, group: null });
    const [membersTarget, setMembersTarget] = useState(null);
    const [deleteTarget, setDeleteTarget] = useState(null);

    const emptyMessage =
        values.search !== ''
            ? 'Tidak ada kelompok yang cocok dengan pencarian.'
            : 'Belum ada kelompok. Klik "Tambah Kelompok" untuk memulai.';

    return (
        <>
            <Head title="Kelompok Karyawan" />

            <PageHeader
                title="Kelompok Karyawan"
                description="Kumpulan karyawan untuk menerapkan satu shift sekaligus, misalnya Tim Gudang atau Tim Toko."
                actions={
                    <Button onClick={() => setForm({ open: true, group: null })}>
                        <PlusIcon />
                        Tambah Kelompok
                    </Button>
                }
            />

            <Input
                value={values.search}
                onChange={(e) => setFilter('search', e.target.value)}
                placeholder="Cari nama kelompok..."
                className="sm:max-w-sm"
                aria-label="Cari kelompok"
            />

            <GroupTable
                groups={groups.data}
                emptyMessage={emptyMessage}
                onEdit={(group) => setForm({ open: true, group })}
                onManageMembers={setMembersTarget}
                onDelete={setDeleteTarget}
            />

            <SimplePagination meta={groups.meta} links={groups.links} />

            <GroupFormDialog
                open={form.open}
                onOpenChange={(open) => setForm((current) => ({ ...current, open }))}
                group={form.group}
            />

            <GroupMembersDialog
                group={membersTarget}
                open={membersTarget !== null}
                onOpenChange={(open) => !open && setMembersTarget(null)}
                employeeOptions={employeeOptions}
            />

            <GroupDeleteDialog
                group={deleteTarget}
                open={deleteTarget !== null}
                onOpenChange={(open) => !open && setDeleteTarget(null)}
            />
        </>
    );
}

EmployeeGroupsIndex.layout = (page) => <AppLayout title="Kelompok Karyawan">{page}</AppLayout>;
