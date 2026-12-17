import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

import { ConfirmDialog } from '@/components/shared/confirm-dialog';

export function DeleteRecordDialog({ record, url, noun, open, onOpenChange }) {
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState('');

    useEffect(() => {
        if (open) setError('');
    }, [open, record?.id]);

    if (!record) return null;

    if (record.delete_blocked_reason) {
        return (
            <ConfirmDialog
                open={open}
                onOpenChange={onOpenChange}
                title={`Data ${noun} tidak bisa dihapus`}
                description={record.delete_blocked_reason}
                cancelLabel="Tutup"
                hideConfirm
            />
        );
    }

    const confirm = () =>
        router.delete(url, {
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
            title={`Hapus ${noun}?`}
            description={`"${record.name}" akan dihapus. Tindakan ini tidak bisa diurungkan.`}
            confirmLabel="Ya, hapus"
            onConfirm={confirm}
        />
    );
}
