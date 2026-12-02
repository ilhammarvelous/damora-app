import { useForm } from '@inertiajs/react';
import { useEffect } from 'react';

import { FormField } from '@/components/shared/form-field';
import { Alert, AlertDescription } from '@/components/ui/alert';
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
import { formatDays } from '@/features/leave-requests/constants';
import { leaveRoutes } from '@/features/leave-requests/routes';
import { formatDateRange } from '@/lib/format';
import { AlertIcon, SpinnerIcon } from '@/lib/icons';

export function LeaveDecisionDialog({ leave, mode, open, onOpenChange }) {
    const form = useForm({ decision: 'approve', note: '' });

    useEffect(() => {
        if (!open) return;

        form.clearErrors();
        form.setData({ decision: mode, note: '' });
    }, [open, leave?.id, mode]);

    if (!leave) return null;

    const rejecting = mode === 'reject';

    const submit = (event) => {
        event.preventDefault();

        form.patch(leaveRoutes.decide(leave.id), {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{rejecting ? 'Tolak pengajuan izin?' : 'Setujui pengajuan izin?'}</DialogTitle>
                    <DialogDescription>
                        {leave.employee?.full_name} · {leave.leave_type?.name} ·{' '}
                        {formatDateRange(leave.start_date, leave.end_date)} ({formatDays(leave.total_days)}).{' '}
                        {rejecting
                            ? 'Karyawan akan melihat alasan penolakan.'
                            : 'Jumlah hari kerja dihitung ulang, lalu hari tersebut ditandai sebagai izin pada absensi.'}
                    </DialogDescription>
                </DialogHeader>

                {form.errors.leave_request && (
                    <Alert variant="destructive">
                        <AlertIcon />
                        <AlertDescription>{form.errors.leave_request}</AlertDescription>
                    </Alert>
                )}

                <form onSubmit={submit} noValidate className="grid gap-4">
                    <FormField
                        id="decision_note"
                        label={rejecting ? 'Alasan penolakan' : 'Catatan (opsional)'}
                        error={form.errors.note ?? form.errors.decision}
                    >
                        <Textarea
                            id="decision_note"
                            value={form.data.note}
                            onChange={(e) => form.setData('note', e.target.value)}
                            rows={3}
                            maxLength={500}
                            placeholder={rejecting ? 'Contoh: Jadwal sedang padat' : 'Contoh: Silakan, semoga lekas sembuh'}
                            autoFocus
                        />
                    </FormField>

                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
                            Kembali
                        </Button>
                        <Button type="submit" variant={rejecting ? 'destructive' : 'default'} disabled={form.processing}>
                            {form.processing && <SpinnerIcon className="animate-spin" />}
                            {rejecting ? 'Ya, tolak' : 'Ya, setujui'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
