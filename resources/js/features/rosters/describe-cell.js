import { REASON_LABELS, SOURCE_LABELS } from '@/features/rosters/constants';

/**
 * Menentukan tampilan satu sel: perubahan yang belum disimpan (entry) mengalahkan data dari server (cell).
 * Mengembalikan { label, className, text, source, pending }.
 */
export function describeCell({ cell, entry, styles, schedulesById }) {
    if (entry) {
        if (entry.mode === 'shift') {
            const style = styles[entry.schedule_id];

            return {
                label: style?.label ?? '?',
                className: style?.className ?? '',
                text: `${schedulesById[entry.schedule_id]?.name ?? 'Shift'} (belum disimpan)`,
                source: 'roster',
                pending: true,
            };
        }

        if (entry.mode === 'off') {
            return { label: 'L', className: 'bg-muted text-muted-foreground', text: 'Libur (belum disimpan)', source: 'roster', pending: true };
        }

        return {
            label: '↺',
            className: 'border border-dashed border-muted-foreground/60 text-muted-foreground',
            text: 'Akan dikembalikan ke jadwal otomatis (belum disimpan)',
            source: null,
            pending: true,
        };
    }

    const sourceText = cell.source ? ` · ${SOURCE_LABELS[cell.source]}` : '';

    if (cell.status === 'shift') {
        const style = styles[cell.schedule_id];

        return {
            label: style?.label ?? '?',
            className: style?.className ?? '',
            text: `${schedulesById[cell.schedule_id]?.name ?? 'Shift'}${sourceText}`,
            source: cell.source,
            pending: false,
        };
    }

    if (cell.status === 'day_off') {
        return {
            label: 'L',
            className: 'bg-muted text-muted-foreground',
            text: `${REASON_LABELS[cell.reason] ?? 'Libur'}${cell.reason === 'roster' ? '' : sourceText}`,
            source: cell.source,
            pending: false,
        };
    }

    return {
        label: '–',
        className: 'text-muted-foreground/60',
        text: REASON_LABELS[cell.reason] ?? 'Tidak ada jadwal',
        source: null,
        pending: false,
    };
}
