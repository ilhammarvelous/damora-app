import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

import { ConfirmDialog } from '@/components/shared/confirm-dialog';
import { overtimeRoutes } from '@/features/overtime/routes';
import { formatDate } from '@/lib/format';

export function OvertimeDeleteDialog({ record, open, onOpenChange }) {
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState('');

    useEffect(() => {
        if (open) setError('');
    }, [open, record?.id]);

    if (!record) return null;

    const confirm = () =>
        router.delete(overtimeRoutes.destroy(record.id), {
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
            title="Hapus pengajuan lembur?"
            description={`Pengajuan ${record.number} milik ${record.employee?.full_name ?? 'karyawan'} (${formatDate(record.date)}, ${record.start_time}-${record.end_time}) akan dihapus beserta lampirannya. Hanya pengajuan yang masih menunggu yang bisa dihapus.`}
            confirmLabel="Ya, hapus"
            onConfirm={confirm}
        />
    );
}
