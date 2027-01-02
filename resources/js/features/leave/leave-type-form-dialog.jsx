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
import { leaveRoutes } from '@/features/leave/routes';
import { SpinnerIcon } from '@/lib/icons';

export function LeaveTypeFormDialog({ open, onOpenChange, type = null }) {
    const isEdit = type !== null;
    const form = useForm({ name: '', days: '' });
    const { data, errors } = form;

    useEffect(() => {
        if (!open) return;

        form.clearErrors();
        form.setData(isEdit ? { name: type.name, days: String(type.days) } : { name: '', days: '' });
    }, [open, type?.id]);

    const submit = (event) => {
        event.preventDefault();

        const options = { preserveScroll: true, onSuccess: () => onOpenChange(false) };

        if (isEdit) form.put(leaveRoutes.type(type.id), options);
        else form.post(leaveRoutes.types, options);
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{isEdit ? 'Ubah Data' : 'Tambah Data'}</DialogTitle>
                    <DialogDescription className="text-xs">Jenis cuti yang bisa dipilih saat mengajukan cuti.</DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} noValidate className="grid gap-3">
                    <FormField id="name" label="Nama *" error={errors.name}>
                        <Input id="name" value={data.name} onChange={(e) => form.setData('name', e.target.value)} maxLength={60} placeholder="Nama jenis absensi, contoh: Cuti Tahunan, Cuti Melahirkan" className="h-8 text-xs" autoFocus />
                    </FormField>
                    <FormField id="days" label="Jumlah *" error={errors.days} hint="Batas hari untuk satu pengajuan jenis ini. Melebihinya hanya menampilkan peringatan.">
                        <div className="flex">
                            <Input id="days" type="number" min={1} max={365} inputMode="numeric" value={data.days} onChange={(e) => form.setData('days', e.target.value)} placeholder="Contoh: 12, 90, dll" className="h-8 rounded-r-none text-xs" />
                            <span className="flex items-center rounded-r-md border border-l-0 bg-muted px-3 text-xs text-muted-foreground">Hari</span>
                        </div>
                    </FormField>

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
