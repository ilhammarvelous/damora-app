import { useForm } from '@inertiajs/react';
import { useEffect } from 'react';

import { FormField } from '@/components/shared/form-field';
import { PhotoUpload } from '@/components/shared/photo-upload';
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
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import {
    isValidEmail,
    PHOTO_HINT,
    PHOTO_MAX_MB,
    PHOTO_MAX_SIDE,
    PHOTO_MIN_SIDE,
    PHOTO_TYPES,
} from '@/features/employees/constants';
import { employeeRoutes } from '@/features/employees/routes';
import { SpinnerIcon } from '@/lib/icons';

const today = () => new Date().toLocaleDateString('en-CA'); // format tahun-bulan-tanggal

const blankForm = (categories) => ({
    employee_code: '',
    full_name: '',
    email: '',
    phone: '',
    job_title: '',
    category: categories[0]?.value ?? '',
    start_date: today(),
    face_photo: null,
});

const formFrom = (employee) => ({
    employee_code: employee.employee_code,
    full_name: employee.full_name,
    email: employee.email,
    phone: employee.phone ?? '',
    job_title: employee.job_title ?? '',
    category: employee.category,
    start_date: employee.start_date,
});

export function EmployeeFormDialog({ open, onOpenChange, employee = null, categories, defaults }) {
    const isEdit = employee !== null;
    const form = useForm(blankForm(categories));

    // Setiap dialog dibuka: isi ulang data dan bersihkan galat sebelumnya
    useEffect(() => {
        if (!open) return;

        form.clearErrors();
        form.setData(isEdit ? formFrom(employee) : blankForm(categories));
    }, [open, employee?.id]);

    const submit = (event) => {
        event.preventDefault();

        if (!isValidEmail(form.data.email)) {
            form.setError('email', 'Format email tidak valid. Contoh: nama@perusahaan.com.');
            return;
        }

        const options = { preserveScroll: true, onSuccess: () => onOpenChange(false) };

        if (isEdit) {
            form.put(employeeRoutes.update(employee.id), options);
        } else {
            form.post(employeeRoutes.store, { ...options, forceFormData: true });
        }
    };

    const set = (key) => (event) => form.setData(key, event.target.value);

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>{isEdit ? 'Ubah data karyawan' : 'Tambah karyawan'}</DialogTitle>
                    <DialogDescription>
                        {isEdit
                            ? 'Foto wajah diganti lewat menu "Ganti foto wajah" pada baris karyawan.'
                            : 'Akun login karyawan dibuat otomatis, dengan kata sandi sementara yang tampil satu kali setelah disimpan.'}
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} noValidate className="grid gap-4">
                    {!isEdit && (
                        <PhotoUpload
                            id="face_photo"
                            label="Foto wajah (referensi absensi)"
                            hint={PHOTO_HINT}
                            file={form.data.face_photo}
                            onChange={(file) => form.setData('face_photo', file)}
                            error={form.errors.face_photo}
                            types={PHOTO_TYPES}
                            maxMb={PHOTO_MAX_MB}
                            minSide={PHOTO_MIN_SIDE}
                            maxSide={PHOTO_MAX_SIDE}
                        />
                    )}

                    <div className="grid gap-4 sm:grid-cols-2">
                        <FormField id="full_name" label="Nama lengkap" error={form.errors.full_name}>
                            <Input id="full_name" value={form.data.full_name} onChange={set('full_name')} autoFocus />
                        </FormField>

                        <FormField
                            id="email"
                            label="Email (untuk login)"
                            error={form.errors.email}
                            hint={isEdit ? 'Mengubah email juga mengubah email login karyawan.' : undefined}
                        >
                            <Input id="email" type="email" value={form.data.email} onChange={set('email')} />
                        </FormField>

                        <FormField id="phone" label="Nomor HP (opsional)" error={form.errors.phone}>
                            <Input id="phone" type="tel" inputMode="tel" value={form.data.phone} onChange={set('phone')} />
                        </FormField>

                        <FormField id="job_title" label="Jabatan (opsional)" error={form.errors.job_title}>
                            <Input id="job_title" value={form.data.job_title} onChange={set('job_title')} />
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

                        <FormField id="start_date" label="Tanggal mulai bekerja" error={form.errors.start_date}>
                            <Input id="start_date" type="date" value={form.data.start_date} onChange={set('start_date')} />
                        </FormField>

                        <div className="sm:col-span-2">
                            <FormField
                                id="employee_code"
                                label="Kode karyawan"
                                error={form.errors.employee_code}
                                hint={
                                    isEdit
                                        ? 'Boleh diubah, harus unik di perusahaan Anda. Dikosongkan berarti kode lama tetap dipakai.'
                                        : `Kosongkan agar dibuat otomatis (berikutnya: ${defaults?.next_code ?? '-'}).`
                                }
                            >
                                <Input
                                    id="employee_code"
                                    value={form.data.employee_code}
                                    onChange={(event) => form.setData('employee_code', event.target.value.toUpperCase())}
                                    placeholder={isEdit ? undefined : defaults?.next_code}
                                    className="sm:max-w-xs"
                                />
                            </FormField>
                        </div>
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
