import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

import { ConfirmDialog } from '@/components/shared/confirm-dialog';
import { employeeRoutes } from '@/features/employees/routes';

export function EmployeeDeleteDialog({ employee, open, onOpenChange }) {
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState('');

    useEffect(() => {
        if (open) setError('');
    }, [open, employee?.id]);

    if (!employee) return null;

    const confirm = () =>
        router.delete(employeeRoutes.destroy(employee.id), {
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onError: (errors) => setError(Object.values(errors)[0] ?? 'Terjadi kesalahan. Coba lagi.'),
            onSuccess: () => onOpenChange(false),
        });

    return (
        <ConfirmDialog
            open={open}
            onOpenChange={onOpenChange}
            processing={processing}
            error={error}
            destructive
            title="Hapus karyawan?"
            description={`${employee.full_name} (${employee.employee_code}), akun login, foto, penempatan kantor, kelompok, tarif gaji, dan jadwalnya akan dihapus permanen. Karyawan yang sudah punya riwayat absensi, izin, penugasan, lembur, atau gaji tidak bisa dihapus dan cukup dibiarkan nonaktif.`}
            confirmLabel="Ya, hapus"
            onConfirm={confirm}
        />
    );
}
