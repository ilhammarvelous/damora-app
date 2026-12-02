import { useForm } from '@inertiajs/react';
import { useEffect } from 'react';

import { FormField } from '@/components/shared/form-field';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { assignmentRoutes } from '@/features/schedule-assignments/routes';
import { formatDate } from '@/lib/format';
import { SpinnerIcon } from '@/lib/icons';

// Hari ini, dijepit ke dalam rentang yang diizinkan: tidak sebelum tanggal mulai dan tidak setelah tanggal berakhir lama
function suggestedDate(assignment, today) {
    let date = today < assignment.effective_from ? assignment.effective_from : today;

    if (assignment.effective_until && date > assignment.effective_until) {
        date = assignment.effective_until;
    }

    return date;
}

export function AssignmentEndDialog({ assignment, open, onOpenChange, today }) {
    const form = useForm({ effective_until: '' });

    useEffect(() => {
        if (!open || !assignment) return;

        form.clearErrors();
        form.setData({ effective_until: suggestedDate(assignment, today) });
    }, [open, assignment?.id]);

    if (!assignment) return null;

    const submit = (event) => {
        event.preventDefault();

        form.patch(assignmentRoutes.end(assignment.id), {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Akhiri penerapan shift</DialogTitle>
                    <DialogDescription>
                        {assignment.target_name} memakai {assignment.schedule_name} sejak{' '}
                        {formatDate(assignment.effective_from)}. Setelah tanggal berakhir, jadwalnya kembali mengikuti
                        aturan lain (kelompok atau shift default).
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} noValidate className="grid gap-4">
                    <FormField
                        id="effective_until"
                        label="Berlaku sampai (termasuk tanggal ini)"
                        error={form.errors.effective_until}
                        hint={
                            assignment.effective_until
                                ? `Tanggal berakhir saat ini ${formatDate(assignment.effective_until)}. Hanya bisa dimajukan, tidak diperpanjang.`
                                : 'Tanggal berakhir hanya bisa dimajukan, tidak diperpanjang.'
                        }
                    >
                        <Input
                            id="effective_until"
                            type="date"
                            min={assignment.effective_from}
                            max={assignment.effective_until ?? '2099-12-31'}
                            value={form.data.effective_until}
                            onChange={(e) => form.setData('effective_until', e.target.value)}
                        />
                    </FormField>

                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
                            Batal
                        </Button>
                        <Button type="submit" disabled={form.processing || form.data.effective_until === ''}>
                            {form.processing && <SpinnerIcon className="animate-spin" />}
                            Akhiri penerapan
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
