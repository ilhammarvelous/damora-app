import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

import { FormField } from '@/components/shared/form-field';
import { Alert, AlertDescription } from '@/components/ui/alert';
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
import { Textarea } from '@/components/ui/textarea';
import { DAY_SHORT, TONES } from '@/features/schedule-board/constants';
import { STATUS_STYLES } from '@/features/shift-submissions/constants';
import { shiftSubmissionRoutes } from '@/features/shift-submissions/routes';
import { formatDate } from '@/lib/format';
import { getJson } from '@/lib/http';
import { AlertIcon, CheckIcon, SpinnerIcon, XIcon } from '@/lib/icons';
import { cn } from '@/lib/utils';

// Isian pengajuan pada satu tanggal; tanggal yang tidak ada berarti tidak diubah
function EntryCell({ cell }) {
    if (!cell) return <span className="text-muted-foreground">-</span>;

    return (
        <span className={cn('inline-block rounded border px-1.5 py-0.5 text-[11px] font-semibold', cell.schedule_id === null ? TONES.off : TONES.shift)}>
            {cell.schedule_id === null ? 'Off' : (cell.schedule_name ?? 'Shift')}
        </span>
    );
}

export function SubmissionReviewDialog({ submissionId, open, onOpenChange }) {
    const [data, setData] = useState(null);
    const [loading, setLoading] = useState(false);
    const [loadError, setLoadError] = useState('');
    const [note, setNote] = useState('');
    const [errors, setErrors] = useState([]);
    const [processing, setProcessing] = useState(false);

    useEffect(() => {
        if (!open || !submissionId) return;

        const controller = new AbortController();
        setData(null);
        setLoadError('');
        setNote('');
        setErrors([]);
        setLoading(true);

        getJson(shiftSubmissionRoutes.show(submissionId), controller.signal)
            .then((result) => {
                setData(result);
                setLoading(false);
            })
            .catch((e) => {
                if (e.name === 'AbortError') return;

                setLoadError('Pengajuan gagal dimuat. Tutup dialog lalu coba lagi.');
                setLoading(false);
            });

        return () => controller.abort();
    }, [open, submissionId]);

    if (!submissionId) return null;

    const submission = data?.submission;

    const decide = (kind) => {
        if (kind === 'reject' && note.trim() === '') {
            setErrors(['Alasan penolakan wajib diisi.']);
            return;
        }

        router.post(
            kind === 'approve' ? shiftSubmissionRoutes.approve(submissionId) : shiftSubmissionRoutes.reject(submissionId),
            { decision_note: note },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => {
                    setProcessing(true);
                    setErrors([]);
                },
                onFinish: () => setProcessing(false),
                onError: (bag) => setErrors([...new Set(Object.values(bag))]),
                onSuccess: () => onOpenChange(false),
            },
        );
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-5xl">
                <DialogHeader>
                    <DialogTitle>Tinjau Pengajuan Jadwal Shift</DialogTitle>
                    <DialogDescription>Periksa jadwal yang diajukan sebelum diputuskan. Yang disetujui langsung berlaku.</DialogDescription>
                </DialogHeader>

                {loadError ? (
                    <p role="alert" className="py-8 text-center text-destructive">
                        {loadError}
                    </p>
                ) : loading || !data ? (
                    <div className="grid gap-3">
                        <Skeleton className="h-24 w-full" />
                        <Skeleton className="h-48 w-full" />
                    </div>
                ) : (
                    <div className="grid gap-4">
                        <div className="grid gap-x-6 gap-y-3 rounded-lg border bg-muted/30 p-4 text-sm sm:grid-cols-4">
                            <div>
                                <p className="text-muted-foreground">Kantor</p>
                                <p className="font-bold">{submission.location_name}</p>
                            </div>
                            <div>
                                <p className="text-muted-foreground">Periode</p>
                                <p className="font-semibold">
                                    {formatDate(submission.start_date)} — {formatDate(submission.end_date)}
                                </p>
                            </div>
                            <div>
                                <p className="text-muted-foreground">Manpower</p>
                                <p className="font-bold tabular-nums">{submission.manpower} karyawan</p>
                            </div>
                            <div>
                                <p className="text-muted-foreground">Status</p>
                                <Badge className={cn(STATUS_STYLES[submission.status])}>{submission.status_label}</Badge>
                            </div>
                            <div className="sm:col-span-2">
                                <p className="text-muted-foreground">Diajukan oleh</p>
                                <p>{submission.submitted_by ?? '-'}</p>
                            </div>
                            {!submission.is_pending && (
                                <div className="sm:col-span-2">
                                    <p className="text-muted-foreground">Diputuskan oleh</p>
                                    <p>
                                        {submission.decided_by ?? '-'}
                                        {submission.decided_at && ` • ${new Date(submission.decided_at).toLocaleString('id-ID')}`}
                                    </p>
                                    {submission.decision_note && <p className="mt-1 text-muted-foreground">Catatan: {submission.decision_note}</p>}
                                </div>
                            )}
                        </div>

                        {submission.is_pending && data.overwrites > 0 && (
                            <Alert>
                                <AlertIcon />
                                <AlertDescription>
                                    {data.overwrites} sel di pengajuan ini akan menimpa jadwal yang sudah berlaku pada tanggal yang sama bila disetujui.
                                </AlertDescription>
                            </Alert>
                        )}

                        <div className="overflow-x-auto rounded-lg border">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead className="min-w-44">Karyawan</TableHead>
                                        {data.days.map((day) => (
                                            <TableHead key={day.date} className={cn('min-w-20 text-center', day.weekday >= 6 && 'bg-amber-50 dark:bg-amber-950/30')}>
                                                <div>{DAY_SHORT[day.weekday - 1]}</div>
                                                <div className="tabular-nums text-xs font-normal text-muted-foreground">{String(day.day).padStart(2, '0')}</div>
                                            </TableHead>
                                        ))}
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {data.rows.map((row) => (
                                        <TableRow key={row.employee_id}>
                                            <TableCell>
                                                <div className="font-semibold">{row.full_name}</div>
                                                <div className="text-xs text-muted-foreground">{row.employee_code}</div>
                                            </TableCell>
                                            {data.days.map((day) => (
                                                <TableCell key={day.date} className={cn('text-center', day.weekday >= 6 && 'bg-amber-50 dark:bg-amber-950/30')}>
                                                    <EntryCell cell={row.cells[day.date]} />
                                                </TableCell>
                                            ))}
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>

                        {submission.is_pending && (
                            <FormField id="decision_note" label="Catatan keputusan" hint="Opsional saat menyetujui, wajib diisi saat menolak.">
                                <Textarea id="decision_note" value={note} onChange={(e) => setNote(e.target.value)} rows={2} maxLength={500} />
                            </FormField>
                        )}

                        {errors.length > 0 && (
                            <Alert variant="destructive">
                                <AlertIcon />
                                <AlertDescription>{errors.join(' ')}</AlertDescription>
                            </Alert>
                        )}
                    </div>
                )}

                <DialogFooter>
                    <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
                        Tutup
                    </Button>
                    {submission?.is_pending && (
                        <>
                            <Button type="button" variant="destructive" disabled={processing} onClick={() => decide('reject')}>
                                <XIcon />
                                Tolak
                            </Button>
                            <Button type="button" disabled={processing} onClick={() => decide('approve')}>
                                {processing ? <SpinnerIcon className="animate-spin" /> : <CheckIcon />}
                                Setujui
                            </Button>
                        </>
                    )}
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
