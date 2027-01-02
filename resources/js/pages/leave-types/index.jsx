import { Head, Link, router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

import { DeleteRecordDialog } from '@/components/shared/delete-record-dialog';
import { PageHeader } from '@/components/shared/page-header';
import { SimplePagination } from '@/components/shared/simple-pagination';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardFooter, CardHeader } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { nextDir, PER_PAGE_OPTIONS } from '@/features/leave/constants';
import { LeaveSettingsCard } from '@/features/leave/leave-settings-card';
import { LeaveTypeFormDialog } from '@/features/leave/leave-type-form-dialog';
import { LeaveTypeTable } from '@/features/leave/leave-type-table';
import { leaveRoutes } from '@/features/leave/routes';
import { useDebouncedValue } from '@/hooks/use-debounced-value';
import AppLayout from '@/layouts/app-layout';
import { PlusIcon, PreviousIcon } from '@/lib/icons';
import { clean } from '@/lib/query';

export default function LeaveTypesIndex({ types, filters, settings }) {
    const list = types.data;
    const meta = types.meta;

    const [search, setSearch] = useState(filters.search);
    const [form, setForm] = useState({ open: false, type: null });
    const [deleteId, setDeleteId] = useState(null);
    const debounced = useDebouncedValue(search, 400);

    const deleteTarget = list.find((type) => type.id === deleteId) ?? null;

    const visit = (params) =>
        router.get(leaveRoutes.settings, clean({ search: filters.search, sort: filters.sort, dir: filters.dir, per_page: filters.per_page, ...params }), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });

    useEffect(() => {
        if (debounced.trim() !== filters.search) visit({ search: debounced.trim(), page: '' });
    }, [debounced]);

    return (
        <>
            <Head title="Jenis Absensi" />

            <PageHeader
                title="Jenis Absensi"
                description="Master jenis cuti serta hak cuti dan kuota izin perusahaan."
                actions={
                    <Button asChild size="sm" variant="outline">
                        <Link href={leaveRoutes.index}>
                            <PreviousIcon />
                            Izin & Cuti
                        </Link>
                    </Button>
                }
            />

            <LeaveSettingsCard settings={settings} />

            <Card className="gap-0 overflow-hidden py-0">
                <CardHeader className="gap-3 border-b py-3 sm:flex-row sm:items-center sm:justify-between">
                    <Button variant="gradient" size="sm" className="h-8 w-fit text-sm" onClick={() => setForm({ open: true, type: null })}>
                        <PlusIcon />
                        Tambah Data
                    </Button>
                    <div className="flex flex-col gap-2 sm:flex-row sm:items-center">
                        <div className="flex items-center gap-2 text-sm">
                            Tampilkan
                            <Select value={String(filters.per_page)} onValueChange={(value) => visit({ per_page: value, page: '' })}>
                                <SelectTrigger className="h-8 w-[72px] text-xs" aria-label="Jumlah data per halaman">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {PER_PAGE_OPTIONS.map((n) => (
                                        <SelectItem key={n} value={String(n)}>
                                            {n}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            data
                        </div>
                        <Input value={search} onChange={(e) => setSearch(e.target.value)} placeholder="Cari jenis cuti..." className="h-8 text-xs sm:w-56" aria-label="Cari jenis cuti" />
                    </div>
                </CardHeader>

                <CardContent className="overflow-x-auto p-0">
                    <LeaveTypeTable
                        rows={list}
                        from={meta.from ?? 1}
                        sort={filters.sort}
                        dir={filters.dir}
                        onSort={(key) => visit({ sort: key, dir: nextDir(filters.sort, key, filters.dir), page: '' })}
                        emptyMessage={filters.search !== '' ? 'Tidak ada jenis cuti yang cocok dengan pencarian.' : 'Belum ada jenis cuti. Klik "Tambah Data" untuk memulai.'}
                        onEdit={(type) => setForm({ open: true, type })}
                        onDelete={(type) => setDeleteId(type.id)}
                    />
                </CardContent>

                <CardFooter className="flex-col items-start justify-between gap-2 border-t py-3 sm:flex-row sm:items-center">
                    <p className="text-xs text-muted-foreground">
                        Menampilkan {meta.from ?? 0} sampai {meta.to ?? 0} dari {meta.total} data
                    </p>
                    <SimplePagination meta={meta} links={types.links} />
                </CardFooter>
            </Card>

            <LeaveTypeFormDialog open={form.open} onOpenChange={(open) => setForm((current) => ({ ...current, open }))} type={form.type} />

            <DeleteRecordDialog
                record={deleteTarget}
                url={deleteTarget ? leaveRoutes.type(deleteTarget.id) : ''}
                noun="jenis cuti"
                open={deleteTarget !== null}
                onOpenChange={(open) => !open && setDeleteId(null)}
            />
        </>
    );
}

LeaveTypesIndex.layout = (page) => <AppLayout title="Jenis Absensi">{page}</AppLayout>;
