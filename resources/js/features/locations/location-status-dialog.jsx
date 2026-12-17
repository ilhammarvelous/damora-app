import { router } from '@inertiajs/react';
import { useState } from 'react';

import { ConfirmDialog } from '@/components/shared/confirm-dialog';
import { locationRoutes } from '@/features/locations/routes';

export function LocationStatusDialog({ location, open, onOpenChange }) {
    const [processing, setProcessing] = useState(false);

    if (!location) return null;

    const activating = !location.is_active;

    const confirm = () =>
        router.patch(
            locationRoutes.status(location.id),
            { is_active: activating },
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
            destructive={!activating}
            title={activating ? 'Aktifkan lokasi kantor?' : 'Nonaktifkan lokasi kantor?'}
            description={
                activating
                    ? `"${location.name}" bisa dipakai lagi untuk absensi karyawan yang ditempatkan di sini.`
                    : `"${location.name}" tidak dipakai untuk absensi selama nonaktif. Penempatan karyawan dan riwayat absensi tetap tersimpan, dan kantor bisa diaktifkan kembali kapan saja.`
            }
            confirmLabel={activating ? 'Ya, aktifkan' : 'Ya, nonaktifkan'}
            onConfirm={confirm}
        />
    );
}
