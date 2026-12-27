import { Head, Link } from '@inertiajs/react';
import { useState } from 'react';

import { PageHeader } from '@/components/shared/page-header';
import { SimplePagination } from '@/components/shared/simple-pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { EMPTY_MESSAGES, TABS } from '@/features/shift-submissions/constants';
import { shiftSubmissionRoutes } from '@/features/shift-submissions/routes';
import { SubmissionReviewDialog } from '@/features/shift-submissions/submission-review-dialog';
import { SubmissionTable } from '@/features/shift-submissions/submission-table';
import { useTableFilters } from '@/hooks/use-table-filters';
import AppLayout from '@/layouts/app-layout';
import { CalendarPlusIcon, PreviousIcon } from '@/lib/icons';

export default function ShiftSubmissionsIndex({ submissions, filters, counts }) {
    const [values, setFilter] = useTableFilters(shiftSubmissionRoutes.index, {
        search: filters.search ?? '',
        tab: filters.tab ?? 'semua',
    });
    const [reviewId, setReviewId] = useState(null);

    const emptyMessage = values.search !== '' ? 'Tidak ada pengajuan yang cocok dengan pencarian.' : EMPTY_MESSAGES[values.tab] ?? EMPTY_MESSAGES.semua;

    return (
        <>
            <Head title="Persetujuan Jadwal Kerja" />

            <PageHeader
                title="Persetujuan Jadwal Kerja"
                description="Pengajuan jadwal shift karyawan. Jadwal baru berlaku setelah disetujui."
                actions={
                    <div className="flex flex-wrap gap-2">
                        <Button asChild variant="outline">
                            <Link href={shiftSubmissionRoutes.board}>
                                <PreviousIcon />
                                Jadwal Kerja
                            </Link>
                        </Button>
                        <Button variant="gradient" asChild>
                            <Link href={shiftSubmissionRoutes.create}>
                                <CalendarPlusIcon />
                                Buat Jadwal Kerja
                            </Link>
                        </Button>
                    </div>
                }
            />

            <div className="overflow-x-auto">
                <Tabs value={values.tab} onValueChange={(value) => setFilter('tab', value)}>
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

            <Input
                value={values.search}
                onChange={(e) => setFilter('search', e.target.value)}
                placeholder="Cari nama kantor..."
                className="sm:max-w-sm"
                aria-label="Cari kantor"
            />

            <SubmissionTable
                submissions={submissions.data}
                from={submissions.meta.from ?? 1}
                emptyMessage={emptyMessage}
                onReview={(submission) => setReviewId(submission.id)}
            />

            <SimplePagination meta={submissions.meta} links={submissions.links} />

            <SubmissionReviewDialog submissionId={reviewId} open={reviewId !== null} onOpenChange={(open) => !open && setReviewId(null)} />
        </>
    );
}

ShiftSubmissionsIndex.layout = (page) => <AppLayout title="Persetujuan Jadwal Kerja">{page}</AppLayout>;
