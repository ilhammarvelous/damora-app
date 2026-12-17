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
import { Switch } from '@/components/ui/switch';
import { employmentStatusRoutes } from '@/features/employment-statuses/routes';
import { SpinnerIcon } from '@/lib/icons';

export function EmploymentStatusFormDialog({ open, onOpenChange, status = null }) {
    const isEdit = status !== null;
    const form = useForm({ name: '', has_end_date: false });

    // Setiap dialog dibuka: isi ulang data dan bersihkan galat sebelumnya
    useEffect(() => {
        if (!open) return;

        form.clearErrors();
        form.setData(isEdit ? { name: status.name, has_end_date: status.has_end_date } : { name: '', has_end_date: false });
    }, [open, status?.id]);

    const submit = (event) => {
        event.preventDefault();

        const options = { preserveScroll: true, onSuccess: () => onOpenChange(false) };

        if (isEdit) {
            form.put(employmentStatusRoutes.update(status.id), options);
        } else {
            form.post(employmentStatusRoutes.store, options);
        }
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{isEdit ? 'Ubah Data' : 'Tambah Data'}</DialogTitle>
                    <DialogDescription>
                        Status yang memiliki tanggal berakhir cocok untuk karyawan kontrak. Tanggalnya diisi di data karyawan.
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} noValidate className="grid gap-4">
                    <FormField id="name" label="Nama" error={form.errors.name}>
                        <Input
                            id="name"
                            value={form.data.name}
                            onChange={(e) => form.setData('name', e.target.value)}
                            placeholder="Contoh: Karyawan Tetap"
                            maxLength={100}
                            autoFocus
                        />
                    </FormField>

                    <div className="flex items-center justify-between gap-4 rounded-lg border p-3">
                        <div className="grid gap-1">
                            <Label htmlFor="has_end_date">Memiliki tanggal berakhir</Label>
                            <p className="text-sm text-muted-foreground">Hidupkan bila status ini punya masa berlaku, misalnya kontrak.</p>
                            {form.errors.has_end_date && <p className="text-sm text-destructive">{form.errors.has_end_date}</p>}
                        </div>
                        <Switch
                            id="has_end_date"
                            checked={form.data.has_end_date}
                            onCheckedChange={(checked) => form.setData('has_end_date', checked)}
                        />
                    </div>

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
