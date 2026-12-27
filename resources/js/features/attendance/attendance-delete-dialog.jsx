import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

import { ConfirmDialog } from '@/components/shared/confirm-dialog';
import { attendanceRoutes } from '@/features/attendance/routes';
import { formatDate } from '@/lib/format';

// target: { id, name, date }
export function AttendanceDeleteDialog({ target, open, onOpenChange }) {
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState('');

    useEffect(() => {
        if (open) setError('');
    }, [open, target?.id]);

    if (!target) return null;

    const confirm = () =>
        router.delete(attendanceRoutes.destroy(target.id), {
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
            title="Hapus kehadiran?"
            description={`Kehadiran ${target.name} pada ${formatDate(target.date)} akan dihapus beserta foto masuk dan pulang serta lembur yang dicatat bersamanya. Setelah itu kehadirannya bisa ditambahkan lagi.`}
            confirmLabel="Ya, hapus"
            onConfirm={confirm}
        />
    );
}
