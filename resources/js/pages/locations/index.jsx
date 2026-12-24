import { Head, Link } from '@inertiajs/react';
import { useState } from 'react';

import { PageHeader } from '@/components/shared/page-header';
import { SimplePagination } from '@/components/shared/simple-pagination';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { LocationDeleteDialog } from '@/features/locations/location-delete-dialog';
import { LocationEmployeesDialog } from '@/features/locations/location-employees-dialog';
import { LocationFormDialog } from '@/features/locations/location-form-dialog';
import { LocationStatusDialog } from '@/features/locations/location-status-dialog';
import { LocationTable } from '@/features/locations/location-table';
import { locationRoutes } from '@/features/locations/routes';
import { useTableFilters } from '@/hooks/use-table-filters';
import AppLayout from '@/layouts/app-layout';
import { AlertIcon, PlusIcon } from '@/lib/icons';

export default function LocationsIndex({ locations, filters, defaults, unassignedCount }) {
    const list = locations.data;

    const [values, setFilter] = useTableFilters(locationRoutes.index, {
        search: filters.search ?? '',
        status: filters.status ?? 'semua',
    });

    const [form, setForm] = useState({ open: false, location: null });
    const [statusTarget, setStatusTarget] = useState(null);
    const [employeesId, setEmployeesId] = useState(null);
    const [deleteId, setDeleteId] = useState(null);

    // Dialog membaca data terbaru halaman, jadi jumlah karyawan ikut segar setelah ada perubahan
    const employeesTarget = list.find((location) => location.id === employeesId) ?? null;
    const deleteTarget = list.find((location) => location.id === deleteId) ?? null;

    const hasFilter = values.search !== '' || values.status !== 'semua';
    const emptyMessage = hasFilter
        ? 'Tidak ada kantor yang cocok dengan pencarian.'
        : 'Belum ada kantor. Klik "Tambah Data" untuk memulai.';

    return (
        <>
            <Head title="Lokasi Kantor" />

            <PageHeader
                title="Lokasi Kantor"
                description="Kantor tempat karyawan absen, beserta karyawan yang ditempatkan di tiap kantor."
                actions={
                    <Button variant="gradient" onClick={() => setForm({ open: true, location: null })}>
                        <PlusIcon />
                        Tambah Data
                    </Button>
                }
            />

            {unassignedCount > 0 && (
                <Alert>
                    <AlertIcon />
                    <AlertDescription>
                        {unassignedCount} karyawan aktif belum ditempatkan di kantor mana pun, sehingga belum bisa absen di kantor.
                        Sales lapangan yang hanya bertugas di lapangan tidak perlu ditempatkan.{' '}
                        <Link href="/karyawan" className="font-medium underline">
                            Lihat daftar karyawan
                        </Link>
                        .
                    </AlertDescription>
                </Alert>
            )}

            <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <Input
                    value={values.search}
                    onChange={(e) => setFilter('search', e.target.value)}
                    placeholder="Cari nama, patokan, atau alamat..."
                    className="sm:max-w-sm"
                    aria-label="Cari kantor"
                />
                <Tabs value={values.status} onValueChange={(value) => setFilter('status', value)}>
                    <TabsList>
                        <TabsTrigger value="semua">Semua</TabsTrigger>
                        <TabsTrigger value="aktif">Aktif</TabsTrigger>
                        <TabsTrigger value="nonaktif">Nonaktif</TabsTrigger>
                    </TabsList>
                </Tabs>
            </div>

            <LocationTable
                locations={list}
                from={locations.meta.from ?? 1}
                emptyMessage={emptyMessage}
                onEmployees={(location) => setEmployeesId(location.id)}
                onEdit={(location) => setForm({ open: true, location })}
                onToggleStatus={setStatusTarget}
                onDelete={(location) => setDeleteId(location.id)}
            />

            <SimplePagination meta={locations.meta} links={locations.links} />

            <LocationFormDialog
                open={form.open}
                onOpenChange={(open) => setForm((current) => ({ ...current, open }))}
                location={form.location}
                defaults={defaults}
            />

            <LocationStatusDialog
                location={statusTarget}
                open={statusTarget !== null}
                onOpenChange={(open) => !open && setStatusTarget(null)}
            />

            <LocationEmployeesDialog
                location={employeesTarget}
                open={employeesTarget !== null}
                onOpenChange={(open) => !open && setEmployeesId(null)}
            />

            <LocationDeleteDialog
                location={deleteTarget}
                open={deleteTarget !== null}
                onOpenChange={(open) => !open && setDeleteId(null)}
            />
        </>
    );
}

// Layout menetap: sidebar tidak dimuat ulang saat berpindah halaman
LocationsIndex.layout = (page) => <AppLayout title="Lokasi Kantor">{page}</AppLayout>;
