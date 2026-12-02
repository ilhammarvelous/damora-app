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
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Textarea } from '@/components/ui/textarea';
import { AttachmentField } from '@/features/leave-requests/attachment-field';
import { formatDays, spanDays } from '@/features/leave-requests/constants';
import { leaveRoutes } from '@/features/leave-requests/routes';
import { AlertIcon, SpinnerIcon } from '@/lib/icons';

const blankForm = (today) => ({
    employee_id: '',
    leave_type_id: '',
    start_date: today,
    end_date: today,
    reason: '',
    attachment: null,
    approve_now: true,
});

export function LeaveRequestFormDialog({ open, onOpenChange, employeeOptions, typeOptions, defaults }) {
    const form = useForm(blankForm(defaults.today));

    useEffect(() => {
        if (!open) return;

        form.clearErrors();
        form.setData(blankForm(defaults.today));
    }, [open]);

    const selectedType = typeOptions.find((type) => String(type.id) === form.data.leave_type_id);
    const requiresAttachment = Boolean(selectedType?.requires_attachment);
    const noType = typeOptions.length === 0;

    const setStart = (value) =>
        form.setData((data) => ({ ...data, start_date: value, end_date: data.end_date < value ? value : data.end_date }));

    const submit = (event) => {
        event.preventDefault();

        const { start_date, end_date, attachment } = form.data;

        if (end_date < start_date) {
            form.setError('end_date', 'Tanggal selesai tidak boleh sebelum tanggal mulai.');
            return;
        }

        if (spanDays(start_date, end_date) > defaults.max_span_days) {
            form.setError('end_date', `Rentang izin maksimal ${defaults.max_span_days} hari.`);
            return;
        }

        if (requiresAttachment && !attachment) {
            form.setError('attachment', 'Lampiran wajib untuk jenis izin ini.');
            return;
        }

        form.transform((data) => ({ ...data, approve_now: data.approve_now ? 1 : 0 }));

        form.post(leaveRoutes.store, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>Catat izin karyawan</DialogTitle>
                    <DialogDescription>
                        Jumlah hari dihitung otomatis dari hari kerja karyawan. Hari libur, hari bukan kerja, dan tanggal
                        di luar masa kerja tidak dihitung.
                    </DialogDescription>
                </DialogHeader>

                {form.errors.leave_request && (
                    <Alert variant="destructive">
                        <AlertIcon />
                        <AlertDescription>{form.errors.leave_request}</AlertDescription>
                    </Alert>
                )}

                <form onSubmit={submit} noValidate className="grid gap-4">
                    <FormField id="employee_id" label="Karyawan" error={form.errors.employee_id}>
                        <Select value={form.data.employee_id} onValueChange={(value) => form.setData('employee_id', value)}>
                            <SelectTrigger id="employee_id" className="w-full">
                                <SelectValue placeholder="Pilih karyawan" />
                            </SelectTrigger>
                            <SelectContent className="max-h-72">
                                {employeeOptions.map((employee) => (
                                    <SelectItem key={employee.id} value={String(employee.id)}>
                                        {employee.employee_code} · {employee.full_name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </FormField>

                    <FormField
                        id="leave_type_id"
                        label="Jenis izin"
                        error={form.errors.leave_type_id}
                        hint={
                            noType
                                ? 'Belum ada jenis izin aktif. Buat dulu di menu Jenis Izin.'
                                : selectedType?.counts_toward_quota
                                  ? `Kuota ${formatDays(selectedType.monthly_quota_days)} per bulan. Kelebihannya dipotong saat penggajian.`
                                  : undefined
                        }
                    >
                        <Select
                            value={form.data.leave_type_id}
                            onValueChange={(value) => form.setData('leave_type_id', value)}
                            disabled={noType}
                        >
                            <SelectTrigger id="leave_type_id" className="w-full">
                                <SelectValue placeholder="Pilih jenis izin" />
                            </SelectTrigger>
                            <SelectContent className="max-h-72">
                                {typeOptions.map((type) => (
                                    <SelectItem key={type.id} value={String(type.id)}>
                                        {type.name} ({type.category_label})
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </FormField>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <FormField id="start_date" label="Tanggal mulai" error={form.errors.start_date}>
                            <Input
                                id="start_date"
                                type="date"
                                min="2000-01-01"
                                max="2099-12-31"
                                value={form.data.start_date}
                                onChange={(e) => setStart(e.target.value)}
                            />
                        </FormField>
                        <FormField id="end_date" label="Tanggal selesai" error={form.errors.end_date}>
                            <Input
                                id="end_date"
                                type="date"
                                min={form.data.start_date || '2000-01-01'}
                                max="2099-12-31"
                                value={form.data.end_date}
                                onChange={(e) => form.setData('end_date', e.target.value)}
                            />
                        </FormField>
                    </div>

                    <FormField id="reason" label="Alasan" error={form.errors.reason}>
                        <Textarea
                            id="reason"
                            value={form.data.reason}
                            onChange={(e) => form.setData('reason', e.target.value)}
                            rows={3}
                            maxLength={1000}
                            placeholder="Contoh: Keperluan keluarga"
                        />
                    </FormField>

                    <AttachmentField
                        id="attachment"
                        file={form.data.attachment}
                        onChange={(file) => form.setData('attachment', file)}
                        error={form.errors.attachment}
                        required={requiresAttachment}
                        maxMb={defaults.max_attachment_mb}
                    />

                    <div className="grid gap-2">
                        <Label>Status pencatatan</Label>
                        <Tabs
                            value={form.data.approve_now ? 'approved' : 'pending'}
                            onValueChange={(value) => form.setData('approve_now', value === 'approved')}
                        >
                            <TabsList>
                                <TabsTrigger value="approved">Langsung disetujui</TabsTrigger>
                                <TabsTrigger value="pending">Menunggu keputusan</TabsTrigger>
                            </TabsList>
                        </Tabs>
                        <p className="text-sm text-muted-foreground">
                            {form.data.approve_now
                                ? 'Hari kerja langsung ditandai sebagai izin pada absensi.'
                                : 'Disimpan dulu dan diputuskan nanti. Penanda izin baru dibuat setelah disetujui.'}
                        </p>
                    </div>

                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
                            Batal
                        </Button>
                        <Button type="submit" disabled={form.processing || noType}>
                            {form.processing && <SpinnerIcon className="animate-spin" />}
                            Simpan
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
