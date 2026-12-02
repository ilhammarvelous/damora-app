import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

import { ConfirmDialog } from '@/components/shared/confirm-dialog';
import { leaveTypeRoutes } from '@/features/leave-types/routes';

export function LeaveTypeStatusDialog({ leaveType, open, onOpenChange }) {
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState('');

    useEffect(() => {
        if (open) setError('');
    }, [open, leaveType?.id]);

    if (!leaveType) return null;

    const activating = !leaveType.is_active;

    const confirm = () =>
        router.patch(
            leaveTypeRoutes.status(leaveType.id),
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
            title={activating ? 'Aktifkan jenis izin?' : 'Nonaktifkan jenis izin?'}
            description={
                activating
                    ? `"${leaveType.name}" bisa dipilih lagi pada pengajuan baru.`
                    : `"${leaveType.name}" tidak bisa dipilih untuk pengajuan baru. Pengajuan yang sudah ada tetap utuh, dan jenis ini bisa diaktifkan kembali kapan saja.`
            }
            confirmLabel={activating ? 'Ya, aktifkan' : 'Ya, nonaktifkan'}
            onConfirm={confirm}
        />
    );
}
