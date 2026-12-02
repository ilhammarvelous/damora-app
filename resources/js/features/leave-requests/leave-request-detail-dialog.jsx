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
import { CATEGORY_VARIANTS, formatDays, STATUS_VARIANTS } from '@/features/leave-requests/constants';
import { formatDateRange, formatDateTime } from '@/lib/format';
import { PaperclipIcon } from '@/lib/icons';

function Row({ label, children }) {
    return (
        <div className="grid gap-0.5 sm:grid-cols-3 sm:gap-3">
            <dt className="text-sm font-medium">{label}</dt>
            <dd className="text-sm text-muted-foreground sm:col-span-2">{children}</dd>
        </div>
    );
}

export function LeaveRequestDetailDialog({ leave, open, onOpenChange, onApprove, onReject, onCancel }) {
    if (!leave) return null;

    const type = leave.leave_type;

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-xl">
                <DialogHeader>
                    <div className="flex items-center gap-2">
                        <DialogTitle>Pengajuan {type?.name ?? 'izin'}</DialogTitle>
                        <Badge variant={STATUS_VARIANTS[leave.status]}>{leave.status_label}</Badge>
                    </div>
                    <DialogDescription>
                        {leave.employee?.full_name} ({leave.employee?.employee_code})
                    </DialogDescription>
                </DialogHeader>

                <dl className="grid gap-3">
                    <Row label="Jenis">
                        <span className="inline-flex flex-wrap items-center gap-1.5">
                            <Badge variant={CATEGORY_VARIANTS[type?.category]}>{type?.category_label}</Badge>
                            <Badge variant="outline">{type?.is_paid ? 'Berbayar' : 'Tidak berbayar'}</Badge>
                            {type?.counts_toward_quota && <Badge variant="outline">Dihitung ke kuota</Badge>}
                        </span>
                    </Row>
                    <Row label="Tanggal">{formatDateRange(leave.start_date, leave.end_date)}</Row>
                    <Row label="Hari kerja">
                        {formatDays(leave.total_days)}
                        {leave.status === 'menunggu' && ' (dihitung ulang saat disetujui)'}
                    </Row>
                    <Row label="Alasan">
                        <span className="whitespace-pre-line">{leave.reason}</span>
                    </Row>
                    <Row label="Lampiran">
                        {leave.attachment ? (
                            <Button asChild variant="outline" size="sm">
                                <a href={leave.attachment.url} target="_blank" rel="noopener noreferrer">
                                    <PaperclipIcon />
                                    {leave.attachment.is_pdf ? 'Unduh lampiran (PDF)' : 'Buka lampiran'}
                                </a>
                            </Button>
                        ) : (
                            '-'
                        )}
                    </Row>
                    <Row label="Diajukan">
                        {leave.requested_by_self ? 'Diajukan sendiri oleh karyawan' : `Dicatat oleh ${leave.requester_email ?? '-'}`}
                        {leave.created_at && <span className="block">{formatDateTime(leave.created_at)}</span>}
                    </Row>
                    {leave.decided_at && (
                        <Row label="Keputusan">
                            {leave.status_label} oleh {leave.decider_email ?? '-'}
                            <span className="block">{formatDateTime(leave.decided_at)}</span>
                            {leave.decision_note && <span className="block whitespace-pre-line">Catatan: {leave.decision_note}</span>}
                        </Row>
                    )}
                </dl>

                <DialogFooter className="gap-2">
                    {leave.can_decide && (
                        <>
                            <Button type="button" variant="outline" className="text-destructive" onClick={() => onReject(leave)}>
                                Tolak
                            </Button>
                            <Button type="button" onClick={() => onApprove(leave)}>
                                Setujui
                            </Button>
                        </>
                    )}
                    {leave.can_cancel && (
                        <Button type="button" variant="outline" className="text-destructive" onClick={() => onCancel(leave)}>
                            Batalkan pengajuan
                        </Button>
                    )}
                    <Button type="button" variant={leave.can_decide ? 'outline' : 'default'} onClick={() => onOpenChange(false)}>
                        Tutup
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
