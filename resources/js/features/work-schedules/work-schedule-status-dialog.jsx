import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

import { ConfirmDialog } from '@/components/shared/confirm-dialog';
import { workScheduleRoutes } from '@/features/work-schedules/routes';

export function WorkScheduleStatusDialog({ schedule, open, onOpenChange }) {
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState('');

    useEffect(() => {
        if (open) setError('');
    }, [open, schedule?.id]);

    if (!schedule) return null;

    const activating = !schedule.is_active;

    const confirm = () =>
        router.patch(
            workScheduleRoutes.status(schedule.id),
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
            title={activating ? 'Aktifkan shift kerja?' : 'Nonaktifkan shift kerja?'}
            description={
                activating
                    ? `"${schedule.name}" akan bisa dipilih lagi untuk karyawan.`
                    : `"${schedule.name}" tidak bisa dipilih untuk karyawan baru. Riwayat absensi yang sudah memakai shift ini tetap aman dan shift bisa diaktifkan kembali kapan saja.`
            }
            confirmLabel={activating ? 'Ya, aktifkan' : 'Ya, nonaktifkan'}
            onConfirm={confirm}
        />
    );
}
