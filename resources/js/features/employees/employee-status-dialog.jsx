import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

import { ConfirmDialog } from '@/components/shared/confirm-dialog';
import { employeeRoutes } from '@/features/employees/routes';

export function EmployeeStatusDialog({ employee, open, onOpenChange }) {
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState('');

    useEffect(() => {
        if (open) setError('');
    }, [open, employee?.id]);

    if (!employee) return null;

    const activating = !employee.is_active;

    const confirm = () =>
        router.patch(
            employeeRoutes.status(employee.id),
            { is_active: activating },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onError: (errors) => setError(Object.values(errors)[0] ?? 'Terjadi kesalahan. Coba lagi.'),
                onSuccess: () => onOpenChange(false),
            },
        );

    return (
        <ConfirmDialog
            open={open}
            onOpenChange={onOpenChange}
            processing={processing}
            error={error}
            destructive={!activating}
            title={activating ? 'Aktifkan karyawan?' : 'Nonaktifkan karyawan?'}
            description={
                activating
                    ? `${employee.full_name} dan akun loginnya akan aktif kembali, dan tanggal berhenti dikosongkan.`
                    : `${employee.full_name} tidak akan bisa absen dan akun loginnya dinonaktifkan. Tanggal berhenti diisi hari ini. Riwayat absensi dan gaji tetap aman, dan karyawan bisa diaktifkan kembali kapan saja.`
            }
            confirmLabel={activating ? 'Ya, aktifkan' : 'Ya, nonaktifkan'}
            onConfirm={confirm}
        />
    );
}
