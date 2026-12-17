import { TONES } from '@/features/schedule-board/constants';
import { cellText, OFF } from '@/features/shift-submissions/constants';
import { cn } from '@/lib/utils';

const toneOf = (value) => TONES[value === '' ? 'none' : value === OFF ? 'off' : 'shift'];

const CAPTIONS = {
    past: 'Sudah lewat',
    locked: 'Sudah absen',
    pending: 'Menunggu persetujuan',
};

/**
 * state: edit | past | locked | pending. Sel yang tidak bisa diubah tampil sebagai kotak berlabel.
 * Memilih opsi kosong berarti membatalkan perubahan sel itu.
 */
export function ShiftCell({ state, value, changed, shifts, ariaLabel, onChange }) {
    const tone = toneOf(value);

    if (state !== 'edit') {
        return (
            <div className={cn('rounded-md border px-2 py-1.5 text-center text-xs leading-tight opacity-80', tone)}>
                <div className="font-semibold">{cellText(value, shifts)}</div>
                <div className="text-[10px] text-muted-foreground">{CAPTIONS[state]}</div>
            </div>
        );
    }

    const known = value === '' || value === OFF || shifts.some((shift) => String(shift.id) === value);

    return (
        <select
            value={value}
            onChange={(event) => onChange(event.target.value)}
            aria-label={ariaLabel}
            className={cn('h-10 w-full cursor-pointer rounded-md border bg-background px-1.5 text-xs font-semibold', tone, changed && 'ring-2 ring-primary')}
        >
            <option value="">{changed ? 'Batalkan perubahan' : '— Pilih —'}</option>
            <option value={OFF}>Libur / Off</option>
            {shifts.map((shift) => (
                <option key={shift.id} value={String(shift.id)}>
                    {shift.name} ({shift.start_time}-{shift.end_time})
                </option>
            ))}
            {!known && (
                <option value={value} disabled>
                    Shift nonaktif
                </option>
            )}
        </select>
    );
}
