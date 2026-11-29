import { router } from '@inertiajs/react';
import { useState } from 'react';

import { ConfirmDialog } from '@/components/shared/confirm-dialog';
import { employeeRoutes } from '@/features/employees/routes';

export function EmployeePasswordDialog({ employee, open, onOpenChange }) {
    const [processing, setProcessing] = useState(false);

    if (!employee) return null;

    const confirm = () =>
        router.post(
            employeeRoutes.password(employee.id),
            {},
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onSuccess: () => onOpenChange(false),
            },
        );

    return (
        <ConfirmDialog
            open={open}
            onOpenChange={onOpenChange}
            processing={processing}
            title="Buat kata sandi sementara baru?"
            description={`Kata sandi lama ${employee.full_name} tidak akan berlaku lagi. Kata sandi sementara yang baru tampil satu kali, dan karyawan wajib menggantinya sendiri saat masuk.`}
            confirmLabel="Ya, buat baru"
            onConfirm={confirm}
        />
    );
}
