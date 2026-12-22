import { useForm } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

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
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { ATTACHMENT_MAX_BYTES, ATTACHMENT_TYPES, durationLabel, minutesBetween } from '@/features/overtime/constants';
import { EmployeePicker } from '@/features/overtime/employee-picker';
import { overtimeRoutes } from '@/features/overtime/routes';
import { SpinnerIcon } from '@/lib/icons';
import { cn } from '@/lib/utils';

// Isian awal: hari ini, setelah jam kantor. Mudah diubah.
const blank = (defaults) => ({
    employee_id: '',
    starts_at: `${defaults.today}T17:00`,
    ends_at: `${defaults.today}T19:00`,
    reason: '',
    attachment: null,
});

export function OvertimeFormDialog({ open, onOpenChange, employees, defaults }) {
    const form = useForm(blank(defaults));
    const fileRef = useRef(null);
    const [fileError, setFileError] = useState('');
    const { data, errors } = form;

    // Setiap dialog dibuka: isi ulang data dan bersihkan galat sebelumnya
    useEffect(() => {
        if (!open) return;

        form.clearErrors();
        form.setData(blank(defaults));
        setFileError('');
        if (fileRef.current) fileRef.current.value = '';
    }, [open]);

    const minutes = minutesBetween(data.starts_at, data.ends_at);
    const tooLong = minutes !== null && minutes > defaults.max_minutes;
    const invalid = minutes === null || minutes <= 0 || tooLong;

    const estimate =
        minutes === null
            ? { text: '-', tone: 'text-muted-foreground' }
            : minutes <= 0
              ? { text: 'Waktu selesai harus setelah waktu mulai.', tone: 'text-sm text-destructive' }
              : tooLong
                ? { text: 'Durasi lembur maksimal 24 jam.', tone: 'text-sm text-destructive' }
                : { text: `${durationLabel(minutes)} (${minutes} menit)`, tone: 'font-semibold text-primary' };

    const pickFile = (event) => {
        const file = event.target.files?.[0] ?? null;

        setFileError('');
        if (!file) {
            form.setData('attachment', null);
            return;
        }

        if (!ATTACHMENT_TYPES.includes(file.type)) {
            setFileError('Lampiran harus berformat PDF, JPG, PNG, atau WebP.');
        } else if (file.size > ATTACHMENT_MAX_BYTES) {
            setFileError('Ukuran lampiran maksimal 2 MB.');
        } else {
            form.setData('attachment', file);
            return;
        }

        event.target.value = '';
        form.setData('attachment', null);
    };

    const submit = (event) => {
        event.preventDefault();

        form.transform(({ attachment, ...rest }) => (attachment ? { ...rest, attachment } : rest));
        form.post(overtimeRoutes.store, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>Tambah Pengajuan Lembur</DialogTitle>
                    <DialogDescription>Pengajuan baru berstatus menunggu sampai disetujui atau ditolak.</DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} noValidate className="grid gap-4">
                    <FormField id="employee_id" label="Nama Karyawan" error={errors.employee_id}>
                        <EmployeePicker id="employee_id" employees={employees} value={data.employee_id} onChange={(id) => form.setData('employee_id', id)} invalid={Boolean(errors.employee_id)} />
                    </FormField>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <FormField id="starts_at" label="Waktu Mulai Lembur" error={errors.starts_at}>
                            <Input id="starts_at" type="datetime-local" value={data.starts_at} onChange={(e) => form.setData('starts_at', e.target.value)} />
                        </FormField>
                        <FormField id="ends_at" label="Waktu Selesai Lembur" error={errors.ends_at}>
                            <Input id="ends_at" type="datetime-local" value={data.ends_at} onChange={(e) => form.setData('ends_at', e.target.value)} />
                        </FormField>
                    </div>

                    <div className="grid gap-1.5">
                        <Label>Estimasi Durasi Lembur</Label>
                        <p className={cn('min-h-6 pt-1', estimate.tone)} aria-live="polite">
                            {estimate.text}
                        </p>
                    </div>

                    <FormField id="reason" label="Tugas / Alasan Lembur" error={errors.reason}>
                        <Textarea
                            id="reason"
                            value={data.reason}
                            onChange={(e) => form.setData('reason', e.target.value)}
                            placeholder="Masukkan alasan atau uraian pekerjaan lembur..."
                            rows={4}
                            maxLength={1000}
                        />
                    </FormField>

                    <FormField
                        id="attachment"
                        label="Lampiran (opsional)"
                        error={fileError || errors.attachment}
                        hint="Ukuran maks. 2 MB (format: JPG, PNG, WebP, PDF)."
                    >
                        <Input id="attachment" ref={fileRef} type="file" accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/jpeg,image/png,image/webp" onChange={pickFile} />
                    </FormField>

                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
                            Batal
                        </Button>
                        <Button type="submit" disabled={form.processing || invalid}>
                            {form.processing && <SpinnerIcon className="animate-spin" />}
                            Simpan
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
