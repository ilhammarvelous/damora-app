import { Head, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';

import { PageHeader } from '@/components/shared/page-header';
import { SimplePagination } from '@/components/shared/simple-pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { CredentialsDialog } from '@/features/employees/credentials-dialog';
import { EmployeeDeleteDialog } from '@/features/employees/employee-delete-dialog';
import { EmployeeFormDialog } from '@/features/employees/employee-form-dialog';
import { EmployeePasswordDialog } from '@/features/employees/employee-password-dialog';
import { EmployeeScheduleDialog } from '@/features/employees/employee-schedule-dialog';
import { EmployeeStatusDialog } from '@/features/employees/employee-status-dialog';
import { EmployeeTable } from '@/features/employees/employee-table';
import { employeeRoutes } from '@/features/employees/routes';
import { useTableFilters } from '@/hooks/use-table-filters';
import AppLayout from '@/layouts/app-layout';
import { PlusIcon } from '@/lib/icons';

const TABS = [
    { value: 'aktif', label: 'Aktif' },
    { value: 'nonaktif', label: 'Tidak Aktif' },
    { value: 'baru', label: 'Baru' },
    { value: 'akan_berakhir', label: 'Akan Berakhir' },
];

const EMPTY_MESSAGES = {
    aktif: 'Belum ada karyawan aktif. Klik "Tambah Data" untuk memulai.',
    nonaktif: 'Tidak ada karyawan yang nonaktif.',
    baru: 'Tidak ada karyawan yang bergabung dalam 30 hari terakhir.',
    akan_berakhir: 'Tidak ada kontrak karyawan yang berakhir dalam 30 hari ke depan.',
};

export default function EmployeesIndex({ employees, filters, counts, options, defaults }) {
    const { flash } = usePage().props;
    const list = employees.data;

    const [values, setFilter] = useTableFilters(employeeRoutes.index, {
        search: filters.search ?? '',
        tab: filters.tab ?? 'aktif',
    });

    const [form, setForm] = useState({ open: false, employee: null });
    const [scheduleTarget, setScheduleTarget] = useState(null);
    const [statusTarget, setStatusTarget] = useState(null);
    const [passwordTarget, setPasswordTarget] = useState(null);
    const [deleteTarget, setDeleteTarget] = useState(null);
    const [credentials, setCredentials] = useState(null);

    // Kata sandi sementara dikirim server sekali lewat flash; simpan hanya selama dialog terbuka
    useEffect(() => {
        if (flash?.credentials) setCredentials(flash.credentials);
    }, [flash?.credentials]);

    const emptyMessage = values.search !== '' ? 'Tidak ada karyawan yang cocok dengan pencarian.' : EMPTY_MESSAGES[values.tab];

    return (
        <>
            <Head title="Karyawan" />

            <PageHeader
                title="Karyawan"
                description="Data karyawan, penempatan kantor, dan jadwal kerjanya."
                actions={
                    <Button variant="gradient" onClick={() => setForm({ open: true, employee: null })}>
                        <PlusIcon />
                        Tambah Data
                    </Button>
                }
            />

            <div className="overflow-x-auto">
                <Tabs value={values.tab} onValueChange={(value) => setFilter('tab', value)}>
                    <TabsList>
                        {TABS.map((tab) => (
                            <TabsTrigger key={tab.value} value={tab.value} className="gap-1.5">
                                {tab.label}
                                <Badge variant={tab.value === 'akan_berakhir' && counts[tab.value] > 0 ? 'destructive' : 'secondary'}>
                                    {counts[tab.value]}
                                </Badge>
                            </TabsTrigger>
                        ))}
                    </TabsList>
                </Tabs>
            </div>

            <Input
                value={values.search}
                onChange={(e) => setFilter('search', e.target.value)}
                placeholder="Cari nama, ID, email, atau nomor telepon..."
                className="sm:max-w-md"
                aria-label="Cari karyawan"
            />

            <EmployeeTable
                employees={list}
                from={employees.meta.from ?? 1}
                emptyMessage={emptyMessage}
                onSchedule={setScheduleTarget}
                onEdit={(employee) => setForm({ open: true, employee })}
                onToggleStatus={setStatusTarget}
                onResetPassword={setPasswordTarget}
                onDelete={setDeleteTarget}
            />

            <SimplePagination meta={employees.meta} links={employees.links} />

            <EmployeeFormDialog
                open={form.open}
                onOpenChange={(open) => setForm((current) => ({ ...current, open }))}
                employee={form.employee}
                options={options}
                defaults={defaults}
            />

            <EmployeeScheduleDialog
                employee={scheduleTarget}
                open={scheduleTarget !== null}
                onOpenChange={(open) => !open && setScheduleTarget(null)}
            />

            <EmployeeStatusDialog
                employee={statusTarget}
                open={statusTarget !== null}
                onOpenChange={(open) => !open && setStatusTarget(null)}
            />

            <EmployeePasswordDialog
                employee={passwordTarget}
                open={passwordTarget !== null}
                onOpenChange={(open) => !open && setPasswordTarget(null)}
            />

            <EmployeeDeleteDialog
                employee={deleteTarget}
                open={deleteTarget !== null}
                onOpenChange={(open) => !open && setDeleteTarget(null)}
            />

            <CredentialsDialog credentials={credentials} onClose={() => setCredentials(null)} />
        </>
    );
}

EmployeesIndex.layout = (page) => <AppLayout title="Karyawan">{page}</AppLayout>;
