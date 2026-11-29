import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

import { ConfirmDialog } from '@/components/shared/confirm-dialog';
import { holidayRoutes } from '@/features/holidays/routes';
import { formatLongDate } from '@/lib/format';

export function HolidayDeleteDialog({ holiday, open, onOpenChange }) {
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState('');

    useEffect(() => {
        if (open) setError('');
    }, [open, holiday?.id]);

    if (!holiday) return null;

    const confirm = () =>
        router.delete(holidayRoutes.destroy(holiday.id), {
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
            title="Hapus hari libur?"
            description={`"${holiday.name}" (${formatLongDate(holiday.holiday_date)}) akan dihapus. Karyawan dijadwalkan seperti hari biasa pada tanggal ini, sesuai shift masing-masing.`}
            confirmLabel="Ya, hapus"
            onConfirm={confirm}
        />
    );
}
