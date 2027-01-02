import { useEffect, useState } from 'react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Skeleton } from '@/components/ui/skeleton';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { days, EVENT_STYLES, KIND, STATUS } from '@/features/leave/constants';
import { leaveRoutes } from '@/features/leave/routes';
import { formatDate } from '@/lib/format';
import { getJson } from '@/lib/http';
import { HistoryIcon, InfoIcon, PaperclipIcon } from '@/lib/icons';
import { cn } from '@/lib/utils';

function Row({ label, children }) {
    return (
        <div className="grid gap-0.5 sm:grid-cols-[9rem_1fr] sm:gap-3">
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="font-medium">{children}</dd>
        </div>
    );
}

export function LeaveDetailDialog({ leaveId, open, onOpenChange }) {
    const [data, setData] = useState(null);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState('');

    useEffect(() => {
        if (!open || !leaveId) return;

        const controller = new AbortController();
        setData(null);
        setError('');
        setLoading(true);

        getJson(leaveRoutes.show(leaveId), controller.signal)
            .then((result) => {
                setData(result);
                setLoading(false);
            })
            .catch((e) => {
                if (e.name === 'AbortError') return;

                setError('Detail gagal dimuat. Tutup dialog lalu coba lagi.');
                setLoading(false);
            });

        return () => controller.abort();
    }, [open, leaveId]);

    if (!leaveId) return null;

    const leave = data?.leave;

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-3xl">
                <DialogHeader>
                    <DialogTitle className="flex items-center gap-2 text-base">
                        <InfoIcon className="size-5 text-blue-600" />
                        Detail & Riwayat Persetujuan
                    </DialogTitle>
                    <DialogDescription className="text-xs">Rincian pengajuan beserta jejak keputusannya.</DialogDescription>
                </DialogHeader>

                {error ? (
                    <p role="alert" className="py-8 text-center text-sm text-destructive">
                        {error}
                    </p>
                ) : loading || !data ? (
                    <div className="grid gap-3">
                        <Skeleton className="h-32 w-full" />
                        <Skeleton className="h-24 w-full" />
                    </div>
                ) : (
                    <div className="grid gap-4 text-xs">
                        <dl className="grid gap-2 rounded-lg border bg-muted/30 p-3">
                            <Row label="Karyawan">
                                {leave.employee?.full_name} <span className="font-normal text-muted-foreground">({leave.employee?.employee_code})</span>
                            </Row>
                            <Row label="Keterangan Absensi">
                                <Badge className={cn('px-1.5 py-0 text-[10px]', KIND[leave.kind])}>{leave.kind_label}</Badge> {leave.absence_label}
                            </Row>
                            <Row label="Periode">
                                {formatDate(leave.start_date)} - {formatDate(leave.end_date)} <span className="font-normal text-muted-foreground">({days(leave.total_days)} hari kerja)</span>
                            </Row>
                            <Row label="Catatan">
                                <span className="whitespace-pre-line font-normal">{leave.reason ?? '-'}</span>
                            </Row>
                            <Row label="Lampiran">
                                {leave.attachment_url ? (
                                    <Button asChild variant="outline" size="sm" className="h-7 text-xs">
                                        <a href={leave.attachment_url} target="_blank" rel="noopener noreferrer">
                                            <PaperclipIcon />
                                            {leave.attachment_type === 'pdf' ? 'Unduh PDF' : 'Lihat gambar'}
                                        </a>
                                    </Button>
                                ) : (
                                    <span className="font-normal text-muted-foreground">Tidak ada</span>
                                )}
                            </Row>
                            <Row label="Status">
                                <Badge className={cn('px-1.5 py-0 text-[10px]', STATUS[leave.status])}>{leave.status_label}</Badge>
                            </Row>
                        </dl>

                        <div>
                            <h3 className="mb-2 flex items-center gap-1.5 text-sm font-semibold">
                                <HistoryIcon className="size-4" />
                                Riwayat Persetujuan
                            </h3>
                            <div className="overflow-x-auto rounded-lg border">
                                <Table className="text-xs">
                                    <TableHeader>
                                        <TableRow className="[&>th]:h-9">
                                            <TableHead className="w-[150px]">Waktu</TableHead>
                                            <TableHead className="w-[130px]">Oleh</TableHead>
                                            <TableHead className="w-[100px]">Aksi</TableHead>
                                            <TableHead>Catatan</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {data.events.map((event, index) => (
                                            <TableRow key={index}>
                                                <TableCell className="whitespace-nowrap tabular-nums">{event.at}</TableCell>
                                                <TableCell className="max-w-[130px] truncate">{event.by}</TableCell>
                                                <TableCell>
                                                    <Badge className={cn('px-1.5 py-0 text-[10px]', EVENT_STYLES[event.action])}>{event.action_label}</Badge>
                                                </TableCell>
                                                <TableCell>{event.note ?? '-'}</TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </div>
                        </div>
                    </div>
                )}

                <DialogFooter>
                    <Button type="button" variant="outline" size="sm" onClick={() => onOpenChange(false)}>
                        Tutup
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
