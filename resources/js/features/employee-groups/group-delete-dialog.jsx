import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

import { ConfirmDialog } from '@/components/shared/confirm-dialog';
import { groupRoutes } from '@/features/employee-groups/routes';

// Alasan kelompok tidak bisa dihapus; kosong berarti boleh
function blockedReason(group) {
    if (group.members_count > 0) {
        return `Kelompok masih memiliki ${group.members_count} anggota. Keluarkan semua anggota terlebih dahulu lewat menu "Kelola anggota".`;
    }

    if (group.assignments_count > 0) {
        return 'Kelompok sudah pernah dipakai penerapan shift, sehingga riwayatnya harus tetap ada. Cukup keluarkan semua anggotanya.';
    }

    return '';
}

export function GroupDeleteDialog({ group, open, onOpenChange }) {
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState('');

    useEffect(() => {
        if (open) setError('');
    }, [open, group?.id]);

    if (!group) return null;

    const reason = blockedReason(group);

    const confirm = () =>
        router.delete(groupRoutes.destroy(group.id), {
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onError: (errors) => setError(Object.values(errors)[0] ?? 'Terjadi kesalahan. Coba lagi.'),
            onSuccess: () => onOpenChange(false),
        });

    if (reason) {
        return (
            <ConfirmDialog
                open={open}
                onOpenChange={onOpenChange}
                title="Kelompok tidak bisa dihapus"
                description={reason}
                cancelLabel="Tutup"
                hideConfirm
            />
        );
    }

    return (
        <ConfirmDialog
            open={open}
            onOpenChange={onOpenChange}
            processing={processing}
            error={error}
            destructive
            title="Hapus kelompok?"
            description={`Kelompok "${group.name}" akan dihapus. Kelompok ini tidak punya anggota dan belum pernah dipakai penerapan shift.`}
            confirmLabel="Ya, hapus"
            onConfirm={confirm}
        />
    );
}
