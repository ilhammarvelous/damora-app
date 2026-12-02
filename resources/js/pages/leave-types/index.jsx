import { Head } from '@inertiajs/react';
import { useState } from 'react';

import { PageHeader } from '@/components/shared/page-header';
import { Button } from '@/components/ui/button';
import { LeaveTypeFormDialog } from '@/features/leave-types/leave-type-form-dialog';
import { LeaveTypeStatusDialog } from '@/features/leave-types/leave-type-status-dialog';
import { LeaveTypeTable } from '@/features/leave-types/leave-type-table';
import AppLayout from '@/layouts/app-layout';
import { PlusIcon } from '@/lib/icons';

export default function LeaveTypesIndex({ leaveTypes, categories }) {
    const [form, setForm] = useState({ open: false, leaveType: null });
    const [statusTarget, setStatusTarget] = useState(null);

    return (
        <>
            <Head title="Jenis Izin" />

            <PageHeader
                title="Jenis Izin"
                description="Jenis izin, sakit, dan cuti beserta kuota bulanan, status berbayar, dan kewajiban lampiran."
                actions={
                    <Button onClick={() => setForm({ open: true, leaveType: null })}>
                        <PlusIcon />
                        Tambah Jenis Izin
                    </Button>
                }
            />

            <LeaveTypeTable
                leaveTypes={leaveTypes}
                emptyMessage='Belum ada jenis izin. Klik "Tambah Jenis Izin" untuk memulai.'
                onEdit={(leaveType) => setForm({ open: true, leaveType })}
                onToggleStatus={setStatusTarget}
            />

            <LeaveTypeFormDialog
                open={form.open}
                onOpenChange={(open) => setForm((current) => ({ ...current, open }))}
                leaveType={form.leaveType}
                categories={categories}
            />

            <LeaveTypeStatusDialog
                leaveType={statusTarget}
                open={statusTarget !== null}
                onOpenChange={(open) => !open && setStatusTarget(null)}
            />
        </>
    );
}

LeaveTypesIndex.layout = (page) => <AppLayout title="Jenis Izin">{page}</AppLayout>;
