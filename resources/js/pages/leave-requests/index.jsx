import { Head, Link } from '@inertiajs/react';
import { useState } from 'react';

import { PageHeader } from '@/components/shared/page-header';
import { SimplePagination } from '@/components/shared/simple-pagination';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { LeaveCancelDialog } from '@/features/leave-requests/leave-cancel-dialog';
import { LeaveDecisionDialog } from '@/features/leave-requests/leave-decision-dialog';
import { LeaveRequestDetailDialog } from '@/features/leave-requests/leave-request-detail-dialog';
import { LeaveRequestFormDialog } from '@/features/leave-requests/leave-request-form-dialog';
import { LeaveRequestTable } from '@/features/leave-requests/leave-request-table';
import { leaveRoutes } from '@/features/leave-requests/routes';
import { useTableFilters } from '@/hooks/use-table-filters';
import AppLayout from '@/layouts/app-layout';
import { AlertIcon, PlusIcon } from '@/lib/icons';

export default function LeaveRequestsIndex({ leaveRequests, filters, employeeOptions, typeOptions, pendingCount, defaults }) {
    const list = leaveRequests.data;

    const [values, setFilter] = useTableFilters(leaveRoutes.index, {
        search: filters.search ?? '',
        status: filters.status ?? 'semua',
        type: filters.type ?? 'semua',
    });

    const [formOpen, setFormOpen] = useState(false);
    const [detailId, setDetailId] = useState(null);
    const [decision, setDecision] = useState({ id: null, mode: 'approve' });
    const [cancelId, setCancelId] = useState(null);

    // Dialog membaca data terbaru dari halaman, jadi ikut segar setelah ada perubahan
    const detail = list.find((leave) => leave.id === detailId) ?? null;
    const decisionTarget = list.find((leave) => leave.id === decision.id) ?? null;
    const cancelTarget = list.find((leave) => leave.id === cancelId) ?? null;

    const hasFilter = values.search !== '' || values.status !== 'semua' || values.type !== 'semua';
    const emptyMessage = hasFilter
        ? 'Tidak ada pengajuan yang cocok dengan pencarian.'
        : 'Belum ada pengajuan izin. Klik "Catat Izin" untuk memulai.';

    // Dialog detail ditutup dulu sebelum dialog lain dibuka, supaya tidak saling menumpuk
    const openDecision = (leave, mode) => {
        setDetailId(null);
        setDecision({ id: leave.id, mode });
    };

    const openCancel = (leave) => {
        setDetailId(null);
        setCancelId(leave.id);
    };

    return (
        <>
            <Head title="Pengajuan Izin" />

            <PageHeader
                title="Pengajuan Izin"
                description="Izin, sakit, dan cuti karyawan. Hari yang disetujui ditandai sebagai izin pada absensi sehingga tidak dianggap alpa."
                actions={
                    <Button onClick={() => setFormOpen(true)}>
                        <PlusIcon />
                        Catat Izin
                    </Button>
                }
            />

            {pendingCount > 0 && values.status !== 'menunggu' && (
                <Alert>
                    <AlertIcon />
                    <AlertDescription className="flex flex-wrap items-center gap-x-3 gap-y-1">
                        <span>{pendingCount} pengajuan menunggu keputusan.</span>
                        <Button type="button" variant="link" className="h-auto p-0" onClick={() => setFilter('status', 'menunggu')}>
                            Tampilkan
                        </Button>
                    </AlertDescription>
                </Alert>
            )}

            {typeOptions.length === 0 && (
                <Alert variant="destructive">
                    <AlertIcon />
                    <AlertDescription>
                        Belum ada jenis izin aktif, sehingga izin belum bisa dicatat.{' '}
                        <Link href="/jenis-izin" className="font-medium underline">
                            Buat di menu Jenis Izin
                        </Link>
                        .
                    </AlertDescription>
                </Alert>
            )}

            <div className="flex flex-col gap-3 xl:flex-row xl:items-center xl:justify-between">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center">
                    <Input
                        value={values.search}
                        onChange={(e) => setFilter('search', e.target.value)}
                        placeholder="Cari karyawan, kode, atau jenis izin..."
                        className="sm:w-80"
                        aria-label="Cari pengajuan izin"
                    />
                    <Select value={values.type} onValueChange={(value) => setFilter('type', value)}>
                        <SelectTrigger className="sm:w-48" aria-label="Filter jenis izin">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="semua">Semua jenis</SelectItem>
                            {typeOptions.map((type) => (
                                <SelectItem key={type.id} value={String(type.id)}>
                                    {type.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>

                <div className="overflow-x-auto">
                    <Tabs value={values.status} onValueChange={(value) => setFilter('status', value)}>
                        <TabsList>
                            <TabsTrigger value="semua">Semua</TabsTrigger>
                            <TabsTrigger value="menunggu" className="gap-1.5">
                                Menunggu
                                {pendingCount > 0 && <Badge variant="secondary">{pendingCount}</Badge>}
                            </TabsTrigger>
                            <TabsTrigger value="disetujui">Disetujui</TabsTrigger>
                            <TabsTrigger value="ditolak">Ditolak</TabsTrigger>
                            <TabsTrigger value="dibatalkan">Dibatalkan</TabsTrigger>
                        </TabsList>
                    </Tabs>
                </div>
            </div>

            <LeaveRequestTable
                leaveRequests={list}
                emptyMessage={emptyMessage}
                onDetail={(leave) => setDetailId(leave.id)}
                onApprove={(leave) => openDecision(leave, 'approve')}
                onReject={(leave) => openDecision(leave, 'reject')}
                onCancel={openCancel}
            />

            <SimplePagination meta={leaveRequests.meta} links={leaveRequests.links} />

            <LeaveRequestFormDialog
                open={formOpen}
                onOpenChange={setFormOpen}
                employeeOptions={employeeOptions}
                typeOptions={typeOptions}
                defaults={defaults}
            />

            <LeaveRequestDetailDialog
                leave={detail}
                open={detail !== null}
                onOpenChange={(open) => !open && setDetailId(null)}
                onApprove={(leave) => openDecision(leave, 'approve')}
                onReject={(leave) => openDecision(leave, 'reject')}
                onCancel={openCancel}
            />

            <LeaveDecisionDialog
                leave={decisionTarget}
                mode={decision.mode}
                open={decisionTarget !== null}
                onOpenChange={(open) => !open && setDecision((current) => ({ ...current, id: null }))}
            />

            <LeaveCancelDialog
                leave={cancelTarget}
                open={cancelTarget !== null}
                onOpenChange={(open) => !open && setCancelId(null)}
            />
        </>
    );
}

LeaveRequestsIndex.layout = (page) => <AppLayout title="Pengajuan Izin">{page}</AppLayout>;
