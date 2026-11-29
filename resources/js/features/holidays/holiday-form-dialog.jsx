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
import { holidayRoutes } from '@/features/holidays/routes';
import { SpinnerIcon } from '@/lib/icons';

export function HolidayFormDialog({ open, onOpenChange, holiday = null, defaultDate }) {
    const isEdit = holiday !== null;
    const form = useForm({ holiday_date: '', name: '' });

    // Setiap dialog dibuka: isi ulang data dan bersihkan galat sebelumnya
    useEffect(() => {
        if (!open) return;

        form.clearErrors();
        form.setData(isEdit ? { holiday_date: holiday.holiday_date, name: holiday.name } : { holiday_date: defaultDate, name: '' });
    }, [open, holiday?.id]);

    const submit = (event) => {
        event.preventDefault();

        const options = { preserveScroll: true, onSuccess: () => onOpenChange(false) };

        if (isEdit) {
            form.put(holidayRoutes.update(holiday.id), options);
        } else {
            form.post(holidayRoutes.store, options);
        }
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{isEdit ? 'Ubah hari libur' : 'Tambah hari libur'}</DialogTitle>
                    <DialogDescription>
                        Pada tanggal ini karyawan dijadwalkan libur, kecuali ada roster yang menetapkan sebaliknya.
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} noValidate className="grid gap-4">
                    <FormField id="holiday_date" label="Tanggal" error={form.errors.holiday_date}>
                        <Input
                            id="holiday_date"
                            type="date"
                            min="2000-01-01"
                            max="2099-12-31"
                            value={form.data.holiday_date}
                            onChange={(e) => form.setData('holiday_date', e.target.value)}
                        />
                    </FormField>

                    <FormField id="name" label="Nama hari libur" error={form.errors.name}>
                        <Input
                            id="name"
                            value={form.data.name}
                            onChange={(e) => form.setData('name', e.target.value)}
                            placeholder="Contoh: Hari Kemerdekaan"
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
