import { Head, Link, router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

import { PageHeader } from '@/components/shared/page-header';
import { SimplePagination } from '@/components/shared/simple-pagination';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { BalanceTable } from '@/features/leave/balance-table';
import { nextDir, PER_PAGE_OPTIONS } from '@/features/leave/constants';
import { EntitlementDialog } from '@/features/leave/entitlement-dialog';
import { leaveRoutes } from '@/features/leave/routes';
import { useDebouncedValue } from '@/hooks/use-debounced-value';
import AppLayout from '@/layouts/app-layout';
import { ClipboardListIcon, PreviousIcon } from '@/lib/icons';
import { clean } from '@/lib/query';

export default function LeaveBalance({ rows, filters, default_entitlement: defaultEntitlement, years }) {
    const meta = rows.meta;
    const [search, setSearch] = useState(filters.search);
    const [editId, setEditId] = useState(null);
    const debounced = useDebouncedValue(search, 400);

    // Dialog membaca data terbaru halaman
    const editTarget = rows.data.find((row) => row.id === editId) ?? null;

    const visit = (params) =>
        router.get(
            leaveRoutes.balance,
            clean({ year: filters.year, search: filters.search, sort: filters.sort, dir: filters.dir, per_page: filters.per_page, ...params }),
            { preserveState: true, preserveScroll: true, replace: true },
        );

    useEffect(() => {
        if (debounced.trim() !== filters.search) visit({ search: debounced.trim(), page: '' });
    }, [debounced]);

    return (
        <>
            <Head title="Lihat Sisa Cuti" />

            <PageHeader
                title="Lihat Sisa Cuti"
                description="Hak, pemakaian, dan sisa cuti karyawan pada satu tahun kalender."
                actions={
                    <Button asChild size="sm" variant="default">
                        <Link href={leaveRoutes.index}>
                            <PreviousIcon />
                            Izin & Cuti
                        </Link>
                    </Button>
                }
            />

            <Card className="gap-0 overflow-hidden py-0">
                <CardHeader className="gap-3 border-b py-3 sm:flex-row sm:items-center sm:justify-between">
                    <div className="grid gap-1">
                        <CardTitle className="flex items-center gap-2 text-sm">
                            <ClipboardListIcon className="size-4 text-blue-600" />
                            Daftar Sisa Cuti Karyawan
                        </CardTitle>
                        <CardDescription className="text-xs">
                            {/* Hak cuti bawaan perusahaan {defaultEntitlement} hari per tahun dan bisa diatur khusus per karyawan. Cuti di atas hak (misalnya cuti melahirkan) menjadi cuti tambahan. */}
                            Hak cuti bawaan perusahaan {defaultEntitlement} hari per tahun dan bisa diatur khusus per karyawan. Cuti dihitung penuh pada tahun tanggal mulainya, dan sisa cuti menjadi negatif bila melebihi hak.
                        </CardDescription>
                    </div>
                    <div className="flex items-center gap-2 text-xs">
                        Tahun
                        <Select value={String(filters.year)} onValueChange={(value) => visit({ year: value, page: '' })}>
                            <SelectTrigger className="h-8 w-24 text-xs" aria-label="Tahun">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {years.map((year) => (
                                    <SelectItem key={year} value={String(year)}>
                                        {year}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                </CardHeader>

                <CardContent className="p-0">
                    <div className="flex flex-col gap-2 border-b px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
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
                        <Input value={search} onChange={(e) => setSearch(e.target.value)} placeholder="Cari nama atau ID karyawan..." className="h-8 text-xs sm:max-w-xs" aria-label="Cari karyawan" />
                    </div>

                    <div className="overflow-x-auto">
                        <BalanceTable
                            rows={rows.data}
                            from={meta.from ?? 1}
                            sort={filters.sort}
                            dir={filters.dir}
                            onSort={(key) => visit({ sort: key, dir: nextDir(filters.sort, key, filters.dir), page: '' })}
                            emptyMessage={filters.search !== '' ? 'Tidak ada karyawan yang cocok dengan pencarian.' : 'Belum ada karyawan.'}
                            onEdit={(row) => setEditId(row.id)}
                        />
                    </div>
                </CardContent>

                <CardFooter className="flex-col items-start justify-between gap-2 border-t py-3 sm:flex-row sm:items-center">
                    <p className="text-xs text-muted-foreground">
                        Menampilkan {meta.from ?? 0} sampai {meta.to ?? 0} dari {meta.total} karyawan
                    </p>
                    <SimplePagination meta={meta} links={rows.links} />
                </CardFooter>
            </Card>

            <EntitlementDialog employee={editTarget} defaultEntitlement={defaultEntitlement} open={editTarget !== null} onOpenChange={(open) => !open && setEditId(null)} />
        </>
    );
}

LeaveBalance.layout = (page) => <AppLayout title="Lihat Sisa Cuti">{page}</AppLayout>;
