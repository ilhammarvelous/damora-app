import { Head, router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

import { PageHeader } from '@/components/shared/page-header';
import { SimplePagination } from '@/components/shared/simple-pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { durationLabel, EMPTY_MESSAGES, TABS } from '@/features/overtime/constants';
import { OvertimeDeleteDialog } from '@/features/overtime/overtime-delete-dialog';
import { OvertimeFilterCard } from '@/features/overtime/overtime-filter-card';
import { OvertimeFormDialog } from '@/features/overtime/overtime-form-dialog';
import { OvertimeReviewDialog } from '@/features/overtime/overtime-review-dialog';
import { OvertimeTable } from '@/features/overtime/overtime-table';
import { overtimeRoutes } from '@/features/overtime/routes';
import { useDebouncedValue } from '@/hooks/use-debounced-value';
import AppLayout from '@/layouts/app-layout';
import { monthRange } from '@/lib/date';
import { PlusIcon } from '@/lib/icons';

export default function OvertimeIndex({ records, filters, counts, approvedMinutes, options, defaults }) {
    const list = records.data;

    // Filter di kartu baru berlaku setelah Cari; tab dan pencarian langsung berlaku
    const [draft, setDraft] = useState({ from: filters.from, to: filters.to, division_id: filters.division_id, location_id: filters.location_id });
    const [search, setSearch] = useState(filters.search);
    const [formOpen, setFormOpen] = useState(false);
    const [reviewId, setReviewId] = useState(null);
    const [deleteId, setDeleteId] = useState(null);

    // Dialog membaca data terbaru halaman
    const reviewTarget = list.find((record) => record.id === reviewId) ?? null;
    const deleteTarget = list.find((record) => record.id === deleteId) ?? null;

    const visit = (params) => {
        const next = { ...filters, ...params };
        const query = Object.fromEntries(Object.entries(next).filter(([, value]) => value !== '' && value != null));

        router.get(overtimeRoutes.index, query, { preserveState: true, preserveScroll: true, replace: true });
    };

    const debouncedSearch = useDebouncedValue(search, 400);

    useEffect(() => {
        if (debouncedSearch.trim() !== filters.search) visit({ search: debouncedSearch.trim() });
    }, [debouncedSearch]);

    const reset = () => {
        const period = monthRange(defaults.today);
        const cleared = { ...period, division_id: '', location_id: '' };

        setDraft(cleared);
        setSearch('');
        visit({ ...cleared, search: '' });
    };

    const emptyMessage = filters.search !== '' ? 'Tidak ada lembur yang cocok dengan pencarian.' : EMPTY_MESSAGES[filters.tab];

    return (
        <>
            <Head title="Lembur" />

            <PageHeader
                title="Lembur"
                description="Pengajuan lembur karyawan. Durasi dihitung tepat per menit, tanpa pembulatan."
                actions={
                    <Button variant="gradient" onClick={() => setFormOpen(true)}>
                        <PlusIcon />
                        Tambah Pengajuan Lembur
                    </Button>
                }
            />

            <div className="overflow-x-auto">
                <Tabs value={filters.tab} onValueChange={(tab) => visit({ tab })}>
                    <TabsList>
                        {TABS.map((tab) => (
                            <TabsTrigger key={tab.value} value={tab.value} className="gap-1.5">
                                {tab.label}
                                <Badge variant={tab.value === 'menunggu' && counts.menunggu > 0 ? 'destructive' : 'secondary'}>{counts[tab.value]}</Badge>
                            </TabsTrigger>
                        ))}
                    </TabsList>
                </Tabs>
            </div>

            <OvertimeFilterCard
                draft={draft}
                onChange={setDraft}
                today={defaults.today}
                divisions={options.divisions}
                locations={options.locations}
                onSearch={() => visit({ ...draft })}
                onReset={reset}
            />

            <Card className="gap-0 overflow-hidden py-0">
                <CardHeader className="gap-3 border-b py-4 sm:flex-row sm:items-center sm:justify-between">
                    <div className="grid gap-1">
                        <CardTitle>Daftar Lembur</CardTitle>
                        <CardDescription>
                            {records.meta.total} pengajuan pada tab ini • Lembur disetujui pada filter ini: <span className="font-medium text-foreground">{durationLabel(approvedMinutes)}</span>
                        </CardDescription>
                    </div>
                    <Input
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        placeholder="Cari karyawan atau alasan..."
                        className="sm:max-w-xs"
                        aria-label="Cari lembur"
                    />
                </CardHeader>

                <CardContent className="p-0">
                    <OvertimeTable
                        records={list}
                        from={records.meta.from ?? 1}
                        emptyMessage={emptyMessage}
                        onReview={(record) => setReviewId(record.id)}
                        onDelete={(record) => setDeleteId(record.id)}
                    />
                </CardContent>

                <CardFooter className="justify-between gap-3 border-t py-3">
                    <p className="text-sm text-muted-foreground">
                        Menampilkan {records.meta.from ?? 0} sampai {records.meta.to ?? 0} dari {records.meta.total} data
                    </p>
                    <SimplePagination meta={records.meta} links={records.links} />
                </CardFooter>
            </Card>

            <OvertimeFormDialog open={formOpen} onOpenChange={setFormOpen} employees={options.employees} defaults={defaults} />

            <OvertimeReviewDialog record={reviewTarget} open={reviewTarget !== null} onOpenChange={(open) => !open && setReviewId(null)} />

            <OvertimeDeleteDialog record={deleteTarget} open={deleteTarget !== null} onOpenChange={(open) => !open && setDeleteId(null)} />
        </>
    );
}

OvertimeIndex.layout = (page) => <AppLayout title="Lembur">{page}</AppLayout>;
