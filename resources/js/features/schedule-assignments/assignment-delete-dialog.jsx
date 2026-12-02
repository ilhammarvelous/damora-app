import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

import { ConfirmDialog } from '@/components/shared/confirm-dialog';
import { assignmentRoutes } from '@/features/schedule-assignments/routes';
import { formatPeriod } from '@/features/schedule-assignments/constants';

export function AssignmentDeleteDialog({ assignment, open, onOpenChange }) {
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState('');

    useEffect(() => {
        if (open) setError('');
    }, [open, assignment?.id]);

    if (!assignment) return null;

    const confirm = () =>
        router.delete(assignmentRoutes.destroy(assignment.id), {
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
            title="Hapus penerapan shift?"
            description={`Penerapan ${assignment.schedule_name} untuk ${assignment.target_name} (${formatPeriod(assignment.effective_from, assignment.effective_until)}) akan dihapus seluruhnya. Bila penerapan ini sudah berjalan dan sudah ada absensi, gunakan "Akhiri" saja.`}
            confirmLabel="Ya, hapus"
            onConfirm={confirm}
        />
    );
}
