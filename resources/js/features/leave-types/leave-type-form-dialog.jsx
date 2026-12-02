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
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import { leaveTypeRoutes } from '@/features/leave-types/routes';
import { SpinnerIcon } from '@/lib/icons';

const blankForm = (categories) => ({
    name: '',
    category: categories[0]?.value ?? 'izin',
    counts_toward_quota: false,
    monthly_quota_days: '',
    is_paid: true,
    requires_attachment: false,
});

const formFrom = (type) => ({
    name: type.name,
    category: type.category,
    counts_toward_quota: type.counts_toward_quota,
    monthly_quota_days: type.monthly_quota_days ?? '',
    is_paid: type.is_paid,
    requires_attachment: type.requires_attachment,
});

function SwitchRow({ id, label, description, checked, onChange }) {
    return (
        <div className="flex items-center justify-between gap-4 rounded-lg border p-3">
            <div className="grid gap-1">
                <Label htmlFor={id}>{label}</Label>
                <p className="text-sm text-muted-foreground">{description}</p>
            </div>
            <Switch id={id} checked={checked} onCheckedChange={onChange} />
        </div>
    );
}

export function LeaveTypeFormDialog({ open, onOpenChange, leaveType = null, categories }) {
    const isEdit = leaveType !== null;
    const form = useForm(blankForm(categories));

    // Setiap dialog dibuka: isi ulang data dan bersihkan galat sebelumnya
    useEffect(() => {
        if (!open) return;

        form.clearErrors();
        form.setData(isEdit ? formFrom(leaveType) : blankForm(categories));
    }, [open, leaveType?.id]);

    const submit = (event) => {
        event.preventDefault();

        // Kuota hanya dikirim bila dihitung ke kuota; selain itu harus kosong (aturan server)
        form.transform((data) => ({
            ...data,
            monthly_quota_days: data.counts_toward_quota && data.monthly_quota_days !== '' ? Number(data.monthly_quota_days) : null,
        }));

        const options = { preserveScroll: true, onSuccess: () => onOpenChange(false) };

        if (isEdit) {
            form.put(leaveTypeRoutes.update(leaveType.id), options);
        } else {
            form.post(leaveTypeRoutes.store, options);
        }
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>{isEdit ? 'Ubah jenis izin' : 'Tambah jenis izin'}</DialogTitle>
                    <DialogDescription>
                        {isEdit
                            ? 'Perubahan hanya berlaku untuk pengajuan berikutnya. Pengajuan yang sudah disetujui tidak dihitung ulang.'
                            : 'Jenis izin menentukan kuota, status berbayar, dan kewajiban lampiran pada pengajuan.'}
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} noValidate className="grid gap-4">
                    <FormField id="name" label="Nama jenis izin" error={form.errors.name}>
                        <Input
                            id="name"
                            value={form.data.name}
                            onChange={(e) => form.setData('name', e.target.value)}
                            placeholder="Contoh: Izin, Sakit, Cuti Tahunan"
                            maxLength={60}
                            autoFocus
                        />
                    </FormField>

                    <FormField id="category" label="Kategori" error={form.errors.category}>
                        <Select value={form.data.category} onValueChange={(value) => form.setData('category', value)}>
                            <SelectTrigger id="category" className="w-full">
                                <SelectValue placeholder="Pilih kategori" />
                            </SelectTrigger>
                            <SelectContent>
                                {categories.map((category) => (
                                    <SelectItem key={category.value} value={category.value}>
                                        {category.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </FormField>

                    <SwitchRow
                        id="counts_toward_quota"
                        label="Dihitung ke kuota bulanan"
                        description="Hari yang melebihi kuota dalam satu bulan kalender dipotong saat penggajian. Pengajuan tetap bisa dibuat."
                        checked={form.data.counts_toward_quota}
                        onChange={(checked) => form.setData('counts_toward_quota', checked)}
                    />

                    {form.data.counts_toward_quota && (
                        <FormField
                            id="monthly_quota_days"
                            label="Kuota hari per bulan"
                            error={form.errors.monthly_quota_days}
                            hint="Antara 0 dan 31, kelipatan 0,5."
                        >
                            <Input
                                id="monthly_quota_days"
                                type="number"
                                min={0}
                                max={31}
                                step={0.5}
                                value={form.data.monthly_quota_days}
                                onChange={(e) => form.setData('monthly_quota_days', e.target.value)}
                                className="sm:max-w-40"
                            />
                        </FormField>
                    )}

                    <SwitchRow
                        id="is_paid"
                        label="Berbayar"
                        description="Hari izin berbayar tidak mengurangi gaji."
                        checked={form.data.is_paid}
                        onChange={(checked) => form.setData('is_paid', checked)}
                    />

                    <SwitchRow
                        id="requires_attachment"
                        label="Wajib lampiran"
                        description="Pengajuan harus menyertakan berkas, misalnya surat dokter."
                        checked={form.data.requires_attachment}
                        onChange={(checked) => form.setData('requires_attachment', checked)}
                    />

                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
                            Batal
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            {form.processing && <SpinnerIcon className="animate-spin" />}
                            Simpan
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
