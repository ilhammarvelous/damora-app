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
import { assignmentRoutes } from '@/features/assignments/routes';
import { AlertIcon, SpinnerIcon } from '@/lib/icons';

export function AssignmentCancelDialog({ assignment, open, onOpenChange }) {
    const form = useForm({ reason: '' });

    useEffect(() => {
        if (!open) return;

        form.reset();
        form.clearErrors();
    }, [open, assignment?.id]);

    if (!assignment) return null;

    const submit = (event) => {
        event.preventDefault();

        form.patch(assignmentRoutes.cancel(assignment.id), {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Batalkan penugasan?</DialogTitle>
                    <DialogDescription>
                        "{assignment.title}" akan dibatalkan dan sales tidak bisa lagi absen di titik ini. Absensi yang sudah
                        tercatat tetap tersimpan sebagai bukti. Pembatalan tidak bisa diurungkan.
                    </DialogDescription>
                </DialogHeader>

                {form.errors.assignment && (
                    <Alert variant="destructive">
                        <AlertIcon />
                        <AlertDescription>{form.errors.assignment}</AlertDescription>
                    </Alert>
                )}

                <form onSubmit={submit} noValidate className="grid gap-4">
                    <FormField id="cancel_reason" label="Alasan pembatalan" error={form.errors.reason}>
                        <Textarea
                            id="cancel_reason"
                            value={form.data.reason}
                            onChange={(e) => form.setData('reason', e.target.value)}
                            rows={3}
                            maxLength={500}
                            placeholder="Contoh: Klien membatalkan kunjungan"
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
