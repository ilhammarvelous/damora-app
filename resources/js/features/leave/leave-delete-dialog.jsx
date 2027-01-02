import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

import { ConfirmDialog } from '@/components/shared/confirm-dialog';
import { leaveRoutes } from '@/features/leave/routes';
import { formatDate } from '@/lib/format';

export function LeaveDeleteDialog({ leave, open, onOpenChange }) {
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState('');

    useEffect(() => {
        if (open) setError('');
    }, [open, leave?.id]);

    if (!leave) return null;

    const confirm = () =>
        router.delete(leaveRoutes.destroy(leave.id), {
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
            title="Hapus pengajuan?"
            description={`Pengajuan ${leave.kind_label.toLowerCase()} ${leave.employee?.full_name ?? 'karyawan'} (${formatDate(leave.start_date)} - ${formatDate(leave.end_date)}) akan dihapus beserta riwayat dan lampirannya. Hanya pengajuan yang masih diajukan yang bisa dihapus.`}
            confirmLabel="Ya, hapus"
            onConfirm={confirm}
        />
    );
}
