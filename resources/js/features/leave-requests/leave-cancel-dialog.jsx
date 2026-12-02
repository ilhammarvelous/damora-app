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
import { leaveRoutes } from '@/features/leave-requests/routes';
import { AlertIcon, SpinnerIcon } from '@/lib/icons';

export function LeaveCancelDialog({ leave, open, onOpenChange }) {
    const form = useForm({ reason: '' });

    useEffect(() => {
        if (!open) return;

        form.reset();
        form.clearErrors();
    }, [open, leave?.id]);

    if (!leave) return null;

    const approved = leave.status === 'disetujui';

    const submit = (event) => {
        event.preventDefault();

        form.patch(leaveRoutes.cancel(leave.id), {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Batalkan pengajuan izin?</DialogTitle>
                    <DialogDescription>
                        {leave.employee?.full_name} · {leave.leave_type?.name}.{' '}
                        {approved
                            ? 'Penanda izin pada absensi dibersihkan: hari yang sudah lewat kembali menjadi alpa, dan hari mendatang kembali normal.'
                            : 'Pengajuan ini belum disetujui, jadi tidak ada penanda absensi yang berubah.'}{' '}
                        Pembatalan tidak bisa diurungkan.
                    </DialogDescription>
                </DialogHeader>

                {form.errors.leave_request && (
                    <Alert variant="destructive">
                        <AlertIcon />
                        <AlertDescription>{form.errors.leave_request}</AlertDescription>
                    </Alert>
                )}

                <form onSubmit={submit} noValidate className="grid gap-4">
                    <FormField id="leave_cancel_reason" label="Alasan pembatalan" error={form.errors.reason}>
                        <Textarea
                            id="leave_cancel_reason"
                            value={form.data.reason}
                            onChange={(e) => form.setData('reason', e.target.value)}
                            rows={3}
                            maxLength={500}
                            placeholder="Contoh: Salah memilih tanggal"
                            autoFocus
                        />
                    </FormField>

                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
                            Kembali
                        </Button>
                        <Button type="submit" variant="destructive" disabled={form.processing}>
                            {form.processing && <SpinnerIcon className="animate-spin" />}
                            Ya, batalkan
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
