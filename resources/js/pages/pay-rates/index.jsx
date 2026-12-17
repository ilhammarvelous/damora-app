import { Head } from '@inertiajs/react';
import { useState } from 'react';

import { PageHeader } from '@/components/shared/page-header';
import { SimplePagination } from '@/components/shared/simple-pagination';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { PayRateFormDialog } from '@/features/pay-rates/pay-rate-form-dialog';
import { PayRateHistoryDialog } from '@/features/pay-rates/pay-rate-history-dialog';
import { PayRateTable } from '@/features/pay-rates/pay-rate-table';
import { payRateRoutes } from '@/features/pay-rates/routes';
import { DeleteVersionDialog } from '@/features/payroll-settings/delete-version-dialog';
import { PayrollTabs } from '@/features/payroll-settings/payroll-tabs';
import { useTableFilters } from '@/hooks/use-table-filters';
import AppLayout from '@/layouts/app-layout';
import { formatDate, formatRupiah } from '@/lib/format';
import { AlertIcon, UsersIcon } from '@/lib/icons';

const toTarget = (employee) => ({
    id: employee.id,
    full_name: employee.full_name,
    employee_code: employee.employee_code,
    current: employee.current,
});

export default function PayRatesIndex({ employees, filters, missingCount, methods, categories, defaults }) {
    const list = employees.data;

    const [values, setFilter] = useTableFilters(payRateRoutes.index, {
        search: filters.search ?? '',
        status: filters.status ?? 'semua',
        category: filters.category ?? 'semua',
        rate: filters.rate ?? 'semua',
    });

    // Pilihan karyawan tetap ada saat pindah halaman atau mengganti filter
    const [selected, setSelected] = useState(() => new Map());
    const [form, setForm] = useState({ open: false, targets: [] });
    const [historyId, setHistoryId] = useState(null);
    const [deleteTarget, setDeleteTarget] = useState(null);

    const history = list.find((employee) => employee.id === historyId) ?? null;

    const toggle = (employee) =>
        setSelected((current) => {
            const next = new Map(current);

            if (next.has(employee.id)) next.delete(employee.id);
            else next.set(employee.id, toTarget(employee));

            return next;
        });

    const togglePage = () =>
        setSelected((current) => {
            const next = new Map(current);
            const selectable = list.filter((employee) => employee.is_active);
            const allSelected = selectable.every((employee) => next.has(employee.id));

            selectable.forEach((employee) => (allSelected ? next.delete(employee.id) : next.set(employee.id, toTarget(employee))));

            return next;
        });

    const hasFilter = values.search !== '' || values.status !== 'semua' || values.category !== 'semua' || values.rate !== 'semua';
    const emptyMessage = hasFilter ? 'Tidak ada karyawan yang cocok dengan pencarian.' : 'Belum ada karyawan.';

    return (
        <>
            <Head title="Tarif Gaji" />

            <PageHeader
                title="Tarif Gaji"
                description="Gaji dasar dan tarif lembur per karyawan, lengkap dengan riwayat tanggal berlaku. Sistem menghitung gaji tiap periode dari tarif ini."
            />

            <PayrollTabs />

            {missingCount > 0 && values.rate !== 'belum' && (
                <Alert variant="destructive">
                    <AlertIcon />
                    <AlertDescription className="flex flex-wrap items-center gap-x-3 gap-y-1">
                        <span>
                            {missingCount} karyawan aktif belum punya tarif yang berlaku hari ini, sehingga gajinya belum bisa dihitung.
                        </span>
                        <Button type="button" variant="link" className="h-auto p-0" onClick={() => setFilter('rate', 'belum')}>
                            Tampilkan
                        </Button>
                    </AlertDescription>
                </Alert>
            )}

            <div className="flex flex-col gap-3 xl:flex-row xl:items-center xl:justify-between">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center">
                    <Input
                        value={values.search}
                        onChange={(e) => setFilter('search', e.target.value)}
                        placeholder="Cari nama atau kode karyawan..."
                        className="sm:w-72"
                        aria-label="Cari karyawan"
                    />
                    <Select value={values.category} onValueChange={(value) => setFilter('category', value)}>
                        <SelectTrigger className="sm:w-44" aria-label="Filter kategori">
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
                    <Select value={values.rate} onValueChange={(value) => setFilter('rate', value)}>
                        <SelectTrigger className="sm:w-48" aria-label="Filter tarif">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="semua">Semua tarif</SelectItem>
                            <SelectItem value="belum">Belum ada tarif</SelectItem>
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

            {selected.size > 0 && (
                <div className="flex flex-wrap items-center justify-between gap-2 rounded-lg border bg-muted/40 p-3">
                    <span className="text-sm font-medium">{selected.size} karyawan dipilih</span>
                    <div className="flex gap-2">
                        <Button size="sm" onClick={() => setForm({ open: true, targets: [...selected.values()] })}>
                            <UsersIcon />
                            Atur tarif terpilih
                        </Button>
                        <Button size="sm" variant="ghost" onClick={() => setSelected(new Map())}>
                            Kosongkan pilihan
                        </Button>
                    </div>
                </div>
            )}

            <PayRateTable
                employees={list}
                emptyMessage={emptyMessage}
                selected={selected}
                onToggle={toggle}
                onTogglePage={togglePage}
                onSetRate={(employee) => setForm({ open: true, targets: [toTarget(employee)] })}
                onHistory={(employee) => setHistoryId(employee.id)}
            />

            <SimplePagination meta={employees.meta} links={employees.links} />

            <PayRateFormDialog
                open={form.open}
                onOpenChange={(open) => setForm((current) => ({ ...current, open }))}
                targets={form.targets}
                methods={methods}
                defaults={defaults}
                onSaved={() => setSelected(new Map())}
            />

            <PayRateHistoryDialog
                employee={history}
                open={history !== null}
                onOpenChange={(open) => !open && setHistoryId(null)}
                onDelete={(rate, employee) => {
                    setHistoryId(null);
                    setDeleteTarget({ rate, employee });
                }}
            />

            <DeleteVersionDialog
                target={deleteTarget}
                url={deleteTarget ? payRateRoutes.destroy(deleteTarget.rate.id) : ''}
                open={deleteTarget !== null}
                onOpenChange={(open) => !open && setDeleteTarget(null)}
                title="Hapus tarif terakhir?"
                description={
                    deleteTarget
                        ? `Tarif ${formatRupiah(deleteTarget.rate.base_rate)} per ${deleteTarget.rate.unit_label} milik ${deleteTarget.employee.full_name} (mulai ${formatDate(deleteTarget.rate.effective_from)}) akan dihapus. Tarif sebelumnya dibuka kembali bila tadinya diakhiri oleh tarif ini. Tarif yang sudah tercakup periode gaji final tidak bisa dihapus.`
                        : ''
                }
            />
        </>
    );
}

PayRatesIndex.layout = (page) => <AppLayout title="Tarif Gaji">{page}</AppLayout>;
