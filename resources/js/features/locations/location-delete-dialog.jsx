import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

import { ConfirmDialog } from '@/components/shared/confirm-dialog';
import { locationRoutes } from '@/features/locations/routes';

function blockedReason(location) {
    if (location.employees_count > 0) {
        return `Kantor masih memiliki ${location.employees_count} karyawan yang ditempatkan. Keluarkan semua karyawan lewat tombol "Daftar karyawan" terlebih dahulu.`;
    }

    if (location.used_by_attendance) {
        return 'Kantor sudah pernah dipakai absensi sehingga riwayatnya harus tetap ada. Cukup nonaktifkan kantor ini.';
    }

    return '';
}

export function LocationDeleteDialog({ location, open, onOpenChange }) {
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState('');

    useEffect(() => {
        if (open) setError('');
    }, [open, location?.id]);

    if (!location) return null;

    const reason = blockedReason(location);

    if (reason) {
        return (
            <ConfirmDialog
                open={open}
                onOpenChange={onOpenChange}
                title="Kantor tidak bisa dihapus"
                description={reason}
                cancelLabel="Tutup"
                hideConfirm
            />
        );
    }

    const confirm = () =>
        router.delete(locationRoutes.destroy(location.id), {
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
            title="Hapus kantor?"
            description={`"${location.name}" akan dihapus. Kantor ini tidak punya karyawan dan belum pernah dipakai absensi.`}
            confirmLabel="Ya, hapus"
            onConfirm={confirm}
        />
    );
}
