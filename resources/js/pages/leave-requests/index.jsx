import { Head, Link, router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

import { PageHeader } from '@/components/shared/page-header';
import { SimplePagination } from '@/components/shared/simple-pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardFooter, CardHeader } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { EMPTY_MESSAGES, nextDir, PER_PAGE_OPTIONS, TABS } from '@/features/leave/constants';
import { LeaveDecisionDialog } from '@/features/leave/leave-decision-dialog';
import { LeaveDeleteDialog } from '@/features/leave/leave-delete-dialog';
import { LeaveDetailDialog } from '@/features/leave/leave-detail-dialog';
import { LeaveFormDialog } from '@/features/leave/leave-form-dialog';
import { LeaveTable } from '@/features/leave/leave-table';
import { leaveRoutes } from '@/features/leave/routes';
import { useDebouncedValue } from '@/hooks/use-debounced-value';
import AppLayout from '@/layouts/app-layout';
import { ClipboardListIcon, PlusIcon, SettingsIcon } from '@/lib/icons';
import { clean } from '@/lib/query';

export default function LeaveIndex({ records, filters, counts, options, defaults }) {
    const list = records.data;
    const meta = records.meta;

    const [search, setSearch] = useState(filters.search);
    const [form, setForm] = useState({ open: false, kind: 'cuti', leave: null });
    const [detailId, setDetailId] = useState(null);
    const [decision, setDecision] = useState(null); // { mode, leave }
    const [deleteId, setDeleteId] = useState(null);
    const debounced = useDebouncedValue(search, 400);

    const deleteTarget = list.find((leave) => leave.id === deleteId) ?? null;

    const visit = (params) =>
        router.get(
            leaveRoutes.index,
            clean({ tab: filters.tab, search: filters.search, sort: filters.sort, dir: filters.dir, per_page: filters.per_page, ...params }),
            { preserveState: true, preserveScroll: true, replace: true },
        );

    useEffect(() => {
        if (debounced.trim() !== filters.search) visit({ search: debounced.trim(), page: '' });
    }, [debounced]);

    const onSort = (key) => visit({ sort: key, dir: nextDir(filters.sort, key, filters.dir), page: '' });
    const emptyMessage = filters.search !== '' ? 'Tidak ada pengajuan yang cocok dengan pencarian.' : EMPTY_MESSAGES[filters.tab];

    return (
        <>
            <Head title="Izin & Cuti" />

            <PageHeader title="Izin & Cuti" description="Pengajuan cuti dan izin karyawan. Yang disetujui langsung tercatat di kehadiran." />

            <Card className="gap-0 overflow-hidden py-0">
                <CardHeader className="gap-3 border-b py-3">
                    <Tabs value={filters.tab} onValueChange={(tab) => visit({ tab, page: '' })} className="overflow-x-auto">
                        <TabsList className="h-9">
                            {TABS.map((tab) => (
                                <TabsTrigger key={tab.value} value={tab.value} className="gap-1.5 px-3 text-xs">
                                    <tab.icon className="size-3.5" />
                                    {tab.label}
                                    <Badge variant={tab.value === 'menunggu' && counts.menunggu > 0 ? 'destructive' : 'secondary'} className="px-1.5 py-0 text-[10px]">
                                        {counts[tab.value]}
                                    </Badge>
                                </TabsTrigger>
                            ))}
                        </TabsList>
                    </Tabs>

                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div className="flex flex-wrap gap-2">
                            <Button size="sm" className="h-8 bg-blue-600 text-xs hover:bg-blue-700" onClick={() => setForm({ open: true, kind: 'cuti', leave: null })}>
                                <PlusIcon />
                                Tambah Cuti
                            </Button>
                            <Button size="sm" className="h-8 bg-teal-600 text-xs hover:bg-teal-700" onClick={() => setForm({ open: true, kind: 'izin', leave: null })}>
                                <PlusIcon />
                                Tambah Izin
                            </Button>
                            <Button asChild size="sm" variant="outline" className="h-8 text-xs">
                                <Link href={leaveRoutes.balance}>
                                    <ClipboardListIcon />
                                    Lihat Sisa Cuti
                                </Link>
                            </Button>
                        </div>
                        <Button asChild size="sm" variant="secondary" className="h-8 text-xs">
                            <Link href={leaveRoutes.settings}>
                                <SettingsIcon />
                                Pengaturan
                            </Link>
                        </Button>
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
                        <Input value={search} onChange={(e) => setSearch(e.target.value)} placeholder="Cari karyawan atau jenis absen..." className="h-8 text-xs sm:max-w-xs" aria-label="Cari pengajuan" />
                    </div>

                    <div className="overflow-x-auto">
                        <LeaveTable
                            rows={list}
                            from={meta.from ?? 1}
                            sort={filters.sort}
                            dir={filters.dir}
                            onSort={onSort}
                            emptyMessage={emptyMessage}
                            onDetail={(leave) => setDetailId(leave.id)}
                            onDecide={(mode, leave) => setDecision({ mode, leave })}
                            onEdit={(leave) => setForm({ open: true, kind: leave.kind, leave })}
                            onDelete={(leave) => setDeleteId(leave.id)}
                        />
                    </div>
                </CardContent>

                <CardFooter className="flex-col items-start justify-between gap-2 border-t py-3 sm:flex-row sm:items-center">
                    <p className="text-xs text-muted-foreground">
                        Menampilkan {meta.from ?? 0} sampai {meta.to ?? 0} dari {meta.total} data
                    </p>
                    <SimplePagination meta={meta} links={records.links} />
                </CardFooter>
            </Card>

            <LeaveFormDialog
                open={form.open}
                onOpenChange={(open) => setForm((current) => ({ ...current, open }))}
                kind={form.kind}
                leave={form.leave}
                employees={options.employees}
                leaveTypes={options.leave_types}
                defaults={defaults}
            />

            <LeaveDetailDialog leaveId={detailId} open={detailId !== null} onOpenChange={(open) => !open && setDetailId(null)} />

            <LeaveDecisionDialog target={decision} open={decision !== null} onOpenChange={(open) => !open && setDecision(null)} />

            <LeaveDeleteDialog leave={deleteTarget} open={deleteTarget !== null} onOpenChange={(open) => !open && setDeleteId(null)} />
        </>
    );
}

LeaveIndex.layout = (page) => <AppLayout title="Izin & Cuti">{page}</AppLayout>;
