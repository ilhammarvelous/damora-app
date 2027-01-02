import { useForm } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

import { FormField } from '@/components/shared/form-field';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { leaveRoutes } from '@/features/leave/routes';
import { ATTACHMENT_MAX_BYTES, ATTACHMENT_TYPES } from '@/features/overtime/constants';
import { EmployeePicker } from '@/features/overtime/employee-picker';
import { PaperclipIcon, SpinnerIcon } from '@/lib/icons';

const compact = 'h-8 text-xs';

const blank = (kind, defaults) => ({
    employee_id: '',
    leave_type_id: '',
    absence_label: '',
    start_date: defaults.today,
    end_date: defaults.today,
    reason: '',
    attachment: null,
    remove_attachment: false,
});

const fromLeave = (leave) => ({
    ...blank(leave.kind, { today: leave.start_date }),
    employee_id: leave.employee.id,
    leave_type_id: leave.leave_type_id ? String(leave.leave_type_id) : '',
    absence_label: leave.kind === 'izin' ? leave.absence_label : '',
    start_date: leave.start_date,
    end_date: leave.end_date,
    reason: leave.reason ?? '',
});

// kind: cuti atau izin. leave: pengajuan yang diubah, kosong untuk pengajuan baru.
export function LeaveFormDialog({ open, onOpenChange, kind, leave = null, employees, leaveTypes, defaults }) {
    const isEdit = leave !== null;
    const cuti = kind === 'cuti';
    const word = cuti ? 'Cuti' : 'Izin';
    const form = useForm(blank(kind, defaults));
    const { data, errors } = form;
    const fileRef = useRef(null);
    const [fileError, setFileError] = useState('');

    // Setiap dialog dibuka: isi ulang data dan bersihkan galat sebelumnya
    useEffect(() => {
        if (!open) return;

        form.clearErrors();
        form.setData(isEdit ? fromLeave(leave) : blank(kind, defaults));
        setFileError('');
        if (fileRef.current) fileRef.current.value = '';
    }, [open, leave?.id, kind]);

    const setStart = (event) => {
        const value = event.target.value;

        form.setData((current) => ({ ...current, start_date: value, end_date: current.end_date < value ? value : current.end_date }));
    };

    const pickFile = (event) => {
        const file = event.target.files?.[0] ?? null;

        setFileError('');
        if (!file) {
            form.setData('attachment', null);
            return;
        }

        if (!ATTACHMENT_TYPES.includes(file.type)) setFileError('Lampiran harus berformat PDF, JPG, PNG, atau WebP.');
        else if (file.size > ATTACHMENT_MAX_BYTES) setFileError('Ukuran lampiran maksimal 2 MB.');
        else {
            form.setData((current) => ({ ...current, attachment: file, remove_attachment: false }));
            return;
        }

        event.target.value = '';
        form.setData('attachment', null);
    };

    const submit = (event) => {
        event.preventDefault();

        form.transform(({ attachment, remove_attachment, employee_id, ...rest }) => {
            const out = { ...rest };

            if (cuti) delete out.absence_label;
            else delete out.leave_type_id;

            if (attachment) out.attachment = attachment;

            if (isEdit) {
                out._method = 'put'; // berkas hanya bisa dikirim lewat POST
                out.remove_attachment = remove_attachment ? 1 : 0;
            } else {
                out.kind = kind;
                out.employee_id = employee_id;
            }

            return out;
        });

        form.post(isEdit ? leaveRoutes.update(leave.id) : leaveRoutes.store, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>{isEdit ? `Ubah Pengajuan ${word}` : `Pengajuan ${word}`}</DialogTitle>
                    <DialogDescription className="text-xs">
                        {cuti ? 'Hari yang dihitung hanya hari kerja terjadwal karyawan.' : 'Jenis izin diketik bebas, misalnya Sakit atau Keperluan Keluarga.'} Pengajuan baru berstatus Diajukan sampai disetujui atau ditolak.
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} noValidate className="grid gap-3">
                    {errors.leave_request && (
                        <p role="alert" className="rounded-md border border-destructive/40 bg-destructive/10 px-3 py-2 text-xs text-destructive">
                            {errors.leave_request}
                        </p>
                    )}

                    <div className="grid gap-3 sm:grid-cols-2">
                        {isEdit ? (
                            <FormField id="employee_name" label="Karyawan">
                                <Input id="employee_name" value={`${leave.employee.full_name} (${leave.employee.employee_code})`} readOnly disabled className={compact} />
                            </FormField>
                        ) : (
                            <FormField id="employee_id" label="Karyawan" error={errors.employee_id}>
                                <EmployeePicker id="employee_id" employees={employees} value={data.employee_id === '' ? '' : Number(data.employee_id)} onChange={(id) => form.setData('employee_id', id)} invalid={Boolean(errors.employee_id)} />
                            </FormField>
                        )}

                        {cuti ? (
                            <FormField id="leave_type_id" label="Jenis Cuti" error={errors.leave_type_id}>
                                <Select value={String(data.leave_type_id)} onValueChange={(value) => form.setData('leave_type_id', value)}>
                                    <SelectTrigger id="leave_type_id" className={`w-full ${compact}`}>
                                        <SelectValue placeholder="-- Pilih Jenis Cuti --" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {leaveTypes.map((type) => (
                                            <SelectItem key={type.id} value={String(type.id)}>
                                                {type.name} ({type.days} hari)
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </FormField>
                        ) : (
                            <FormField id="absence_label" label="Jenis Izin" error={errors.absence_label}>
                                <Input id="absence_label" value={data.absence_label} onChange={(e) => form.setData('absence_label', e.target.value)} maxLength={100} placeholder="Contoh: Sakit, Keperluan Keluarga, dll" className={compact} />
                            </FormField>
                        )}

                        <FormField id="start_date" label="Tanggal Mulai" error={errors.start_date}>
                            <Input id="start_date" type="date" value={data.start_date} min="2000-01-01" max="2099-12-31" onChange={setStart} className={compact} />
                        </FormField>
                        <FormField id="end_date" label="Tanggal Akhir" error={errors.end_date}>
                            <Input id="end_date" type="date" value={data.end_date} min={data.start_date || '2000-01-01'} max="2099-12-31" onChange={(e) => form.setData('end_date', e.target.value)} className={compact} />
                        </FormField>
                    </div>

                    {cuti && leaveTypes.length === 0 && (
                        <p className="text-[11px] text-destructive">Belum ada jenis cuti. Tambahkan lebih dulu lewat tombol Pengaturan.</p>
                    )}

                    <FormField id="reason" label="Catatan" error={errors.reason}>
                        <Textarea id="reason" value={data.reason} onChange={(e) => form.setData('reason', e.target.value)} rows={3} maxLength={1000} placeholder={`Keterangan pengajuan ${word.toLowerCase()}...`} className="text-xs" />
                    </FormField>

                    <FormField id="attachment" label="Lampiran" error={fileError || errors.attachment} hint="Ukuran maks. 2MB | Format: jpg, jpeg, png, pdf">
                        <Input id="attachment" ref={fileRef} type="file" accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/jpeg,image/png,image/webp" onChange={pickFile} className={compact} />
                    </FormField>

                    {isEdit && leave.attachment_url && (
                        <div className="flex flex-wrap items-center gap-3 rounded-md border bg-muted/30 px-3 py-2 text-xs">
                            <a href={leave.attachment_url} target="_blank" rel="noopener noreferrer" className="flex items-center gap-1.5 font-medium text-primary hover:underline">
                                <PaperclipIcon className="size-3.5" />
                                Lampiran saat ini
                            </a>
                            <label className="flex items-center gap-2">
                                <Checkbox checked={data.remove_attachment} disabled={Boolean(data.attachment)} onCheckedChange={(state) => form.setData('remove_attachment', state === true)} />
                                Hapus lampiran
                            </label>
                        </div>
                    )}

                    <DialogFooter>
                        <Button type="button" variant="outline" size="sm" onClick={() => onOpenChange(false)}>
                            Batal
                        </Button>
                        <Button type="submit" size="sm" disabled={form.processing}>
                            {form.processing && <SpinnerIcon className="animate-spin" />}
                            Simpan
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
