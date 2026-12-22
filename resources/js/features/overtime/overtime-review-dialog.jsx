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
import { Textarea } from '@/components/ui/textarea';
import { STATUS_STYLES } from '@/features/overtime/constants';
import { overtimeRoutes } from '@/features/overtime/routes';
import { formatDate } from '@/lib/format';
import { AlertIcon, CheckIcon, PaperclipIcon, SpinnerIcon, XIcon } from '@/lib/icons';
import { cn } from '@/lib/utils';

function Row({ label, children }) {
    return (
        <div className="grid gap-0.5 sm:grid-cols-[9rem_1fr] sm:gap-3">
            <dt className="text-sm text-muted-foreground">{label}</dt>
            <dd className="text-sm font-medium">{children}</dd>
        </div>
    );
}

export function OvertimeReviewDialog({ record, open, onOpenChange }) {
    const [note, setNote] = useState('');
    const [errors, setErrors] = useState([]);
    const [processing, setProcessing] = useState(false);

    useEffect(() => {
        if (open) {
            setNote('');
            setErrors([]);
        }
    }, [open, record?.id]);

    if (!record) return null;

    const decide = (kind) => {
        if (kind === 'reject' && note.trim() === '') {
            setErrors(['Alasan penolakan wajib diisi.']);
            return;
        }

        router.post(
            kind === 'approve' ? overtimeRoutes.approve(record.id) : overtimeRoutes.reject(record.id),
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
            <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Rincian Pengajuan Lembur</DialogTitle>
                    <DialogDescription className="font-mono">{record.number}</DialogDescription>
                </DialogHeader>

                <dl className="grid gap-3 rounded-lg border bg-muted/30 p-4">
                    <Row label="Karyawan">
                        {record.employee?.full_name} <span className="font-normal text-muted-foreground">({record.employee?.employee_code})</span>
                    </Row>
                    <Row label="Tanggal">{formatDate(record.date)}</Row>
                    <Row label="Waktu">
                        {record.start_time} - {record.end_time}
                        {record.end_date && <span className="font-normal text-muted-foreground"> (selesai {formatDate(record.end_date)})</span>}
                    </Row>
                    <Row label="Durasi">
                        <span className="text-primary">{record.duration_label}</span> <span className="font-normal text-muted-foreground">({record.duration_minutes} menit)</span>
                    </Row>
                    <Row label="Tugas / alasan">
                        <span className="whitespace-pre-line font-normal">{record.reason}</span>
                    </Row>
                    <Row label="Lampiran">
                        {record.attachment_url ? (
                            <Button asChild variant="outline" size="sm">
                                <a href={record.attachment_url} target="_blank" rel="noopener noreferrer">
                                    <PaperclipIcon />
                                    {record.attachment_type === 'pdf' ? 'Unduh PDF' : 'Lihat gambar'}
                                </a>
                            </Button>
                        ) : (
                            <span className="font-normal text-muted-foreground">Tidak ada</span>
                        )}
                    </Row>
                    <Row label="Diajukan oleh">{record.requested_by ?? '-'}</Row>
                    <Row label="Status">
                        <Badge className={cn(STATUS_STYLES[record.status])}>{record.status_label}</Badge>
                    </Row>
                    {!record.is_pending && (
                        <Row label="Diputuskan oleh">
                            {record.decided_by ?? '-'}
                            {record.decided_at && <span className="font-normal text-muted-foreground"> • {new Date(record.decided_at).toLocaleString('id-ID')}</span>}
                            {record.decision_note && <div className="mt-1 font-normal text-muted-foreground">Catatan: {record.decision_note}</div>}
                        </Row>
                    )}
                </dl>

                {record.is_pending && (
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

                <DialogFooter>
                    <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
                        Tutup
                    </Button>
                    {record.is_pending && (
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

