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
import { departmentRoutes } from '@/features/departments/routes';
import { SpinnerIcon } from '@/lib/icons';

export function DepartmentFormDialog({ open, onOpenChange, department = null }) {
    const isEdit = department !== null;
    const form = useForm({ name: '' });

    // Setiap dialog dibuka: isi ulang data dan bersihkan galat sebelumnya
    useEffect(() => {
        if (!open) return;

        form.clearErrors();
        form.setData({ name: isEdit ? department.name : '' });
    }, [open, department?.id]);

    const submit = (event) => {
        event.preventDefault();

        const options = { preserveScroll: true, onSuccess: () => onOpenChange(false) };

        if (isEdit) {
            form.put(departmentRoutes.update(department.id), options);
        } else {
            form.post(departmentRoutes.store, options);
        }
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{isEdit ? 'Ubah Data' : 'Tambah Data'}</DialogTitle>
                    <DialogDescription>Nama departemen harus unik di perusahaan Anda.</DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} noValidate className="grid gap-4">
                    <FormField id="name" label="Nama" error={form.errors.name}>
                        <Input
                            id="name"
                            value={form.data.name}
                            onChange={(e) => form.setData('name', e.target.value)}
                            placeholder="Contoh: Keuangan"
                            maxLength={100}
                            autoFocus
                        />
                    </FormField>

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
