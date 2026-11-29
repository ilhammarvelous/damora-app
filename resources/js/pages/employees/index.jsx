import { Head, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';

import { PageHeader } from '@/components/shared/page-header';
import { SimplePagination } from '@/components/shared/simple-pagination';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { CredentialsDialog } from '@/features/employees/credentials-dialog';
import { EmployeeFaceDialog } from '@/features/employees/employee-face-dialog';
import { EmployeeFormDialog } from '@/features/employees/employee-form-dialog';
import { EmployeePasswordDialog } from '@/features/employees/employee-password-dialog';
import { EmployeeStatusDialog } from '@/features/employees/employee-status-dialog';
import { EmployeeTable } from '@/features/employees/employee-table';
import { employeeRoutes } from '@/features/employees/routes';
import { useTableFilters } from '@/hooks/use-table-filters';
import AppLayout from '@/layouts/app-layout';
import { PlusIcon } from '@/lib/icons';

export default function EmployeesIndex({ employees, filters, categories, defaults }) {
    const { flash } = usePage().props;

    const [values, setFilter] = useTableFilters(employeeRoutes.index, {
        search: filters.search ?? '',
        status: filters.status ?? 'semua',
        category: filters.category ?? 'semua',
    });

    const [form, setForm] = useState({ open: false, employee: null });
    const [faceTarget, setFaceTarget] = useState(null);
    const [statusTarget, setStatusTarget] = useState(null);
    const [passwordTarget, setPasswordTarget] = useState(null);
    const [credentials, setCredentials] = useState(null);

    // Kata sandi sementara dikirim server sekali lewat flash; simpan hanya selama dialog terbuka
    useEffect(() => {
        if (flash?.credentials) setCredentials(flash.credentials);
    }, [flash?.credentials]);

    const hasFilter = values.search !== '' || values.status !== 'semua' || values.category !== 'semua';
    const emptyMessage = hasFilter
        ? 'Tidak ada karyawan yang cocok dengan pencarian.'
        : 'Belum ada karyawan. Klik "Tambah Karyawan" untuk memulai.';

    return (
        <>
            <Head title="Karyawan" />

            <PageHeader
                title="Karyawan"
                description="Data karyawan beserta foto wajah referensi untuk verifikasi absensi."
                actions={
                    <Button onClick={() => setForm({ open: true, employee: null })}>
                        <PlusIcon />
                        Tambah Karyawan
                    </Button>
                }
            />

            <div className="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center">
                    <Input
                        value={values.search}
                        onChange={(e) => setFilter('search', e.target.value)}
                        placeholder="Cari nama, kode, email, atau nomor HP..."
                        className="sm:w-80"
                        aria-label="Cari karyawan"
                    />
                    <Select value={values.category} onValueChange={(value) => setFilter('category', value)}>
                        <SelectTrigger className="sm:w-48" aria-label="Filter kategori">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="semua">Semua kategori</SelectItem>
                            {categories.map((category) => (
                                <SelectItem key={category.value} value={category.value}>
                                    {category.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>

                <Tabs value={values.status} onValueChange={(value) => setFilter('status', value)}>
                    <TabsList>
                        <TabsTrigger value="semua">Semua</TabsTrigger>
                        <TabsTrigger value="aktif">Aktif</TabsTrigger>
                        <TabsTrigger value="nonaktif">Nonaktif</TabsTrigger>
                    </TabsList>
                </Tabs>
            </div>

            <EmployeeTable
                employees={employees.data}
                emptyMessage={emptyMessage}
                onEdit={(employee) => setForm({ open: true, employee })}
                onChangeFace={setFaceTarget}
                onResetPassword={setPasswordTarget}
                onToggleStatus={setStatusTarget}
            />

            <SimplePagination meta={employees.meta} links={employees.links} />

            <EmployeeFormDialog
                open={form.open}
                onOpenChange={(open) => setForm((current) => ({ ...current, open }))}
                employee={form.employee}
                categories={categories}
                defaults={defaults}
            />

            <EmployeeFaceDialog
                employee={faceTarget}
                open={faceTarget !== null}
                onOpenChange={(open) => !open && setFaceTarget(null)}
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

            <CredentialsDialog credentials={credentials} onClose={() => setCredentials(null)} />
        </>
    );
}

EmployeesIndex.layout = (page) => <AppLayout title="Karyawan">{page}</AppLayout>;
