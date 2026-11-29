import { useForm } from '@inertiajs/react';
import { useEffect } from 'react';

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
import {
    PHOTO_HINT,
    PHOTO_MAX_MB,
    PHOTO_MAX_SIDE,
    PHOTO_MIN_SIDE,
    PHOTO_TYPES,
} from '@/features/employees/constants';
import { employeeRoutes } from '@/features/employees/routes';
import { SpinnerIcon } from '@/lib/icons';

export function EmployeeFaceDialog({ employee, open, onOpenChange }) {
    const form = useForm({ face_photo: null });

    useEffect(() => {
        if (!open) return;

        form.reset();
        form.clearErrors();
    }, [open, employee?.id]);

    if (!employee) return null;

    const submit = (event) => {
        event.preventDefault();

        form.post(employeeRoutes.face(employee.id), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>{employee.has_face ? 'Ganti foto wajah' : 'Unggah foto wajah'}</DialogTitle>
                    <DialogDescription>
                        {employee.full_name} ({employee.employee_code}). Foto lama tetap tersimpan sebagai bukti riwayat
                        absensi sampai masa simpannya habis, tetapi tidak dipakai lagi untuk verifikasi.
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} className="grid gap-4">
                    {employee.has_face && employee.photo_url && (
                        <div className="grid gap-2">
                            <p className="text-sm font-medium">Foto saat ini</p>
                            <img
                                src={employee.photo_url}
                                alt={`Foto wajah ${employee.full_name}`}
                                className="size-32 rounded-lg border object-cover"
                            />
                        </div>
                    )}

                    <PhotoUpload
                        id="replace_face_photo"
                        label="Foto wajah baru"
                        hint={PHOTO_HINT}
                        file={form.data.face_photo}
                        onChange={(file) => form.setData('face_photo', file)}
                        error={form.errors.face_photo}
                        types={PHOTO_TYPES}
                        maxMb={PHOTO_MAX_MB}
                        minSide={PHOTO_MIN_SIDE}
                        maxSide={PHOTO_MAX_SIDE}
                    />

                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
                            Batal
                        </Button>
                        <Button type="submit" disabled={form.processing || !form.data.face_photo}>
                            {form.processing && <SpinnerIcon className="animate-spin" />}
                            Simpan foto
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
