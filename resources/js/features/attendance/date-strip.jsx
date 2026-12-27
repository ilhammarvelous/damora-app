// import { useEffect, useState } from 'react';

// import { Button } from '@/components/ui/button';
// import { MONTH_SHORT, weekdayOf, WEEKDAY_SHORT } from '@/features/attendance/constants';
// import { addDaysToDate } from '@/lib/format';
// import { NextIcon, PreviousIcon } from '@/lib/icons';
// import { cn } from '@/lib/utils';

// const WINDOW = 14;
// const min = (a, b) => (a < b ? a : b);

// export function DateStrip({ date, today, onSelect }) {
//     const limit = date > today ? date : today;
//     const [end, setEnd] = useState(limit);
//     const days = Array.from({ length: WINDOW }, (_, i) => addDaysToDate(end, i - (WINDOW - 1)));

//     // Tanggal terpilih di luar jendela: geser jendela agar memuatnya
//     useEffect(() => {
//         if (date > end) setEnd(date);
//         else if (date < days[0]) setEnd(min(addDaysToDate(date, 6), limit));
//     }, [date]);

//     return (
//         <div className="flex items-center gap-2">
//             <Button type="button" variant="outline" size="icon" className="size-8 shrink-0 rounded-full" aria-label="Minggu sebelumnya" onClick={() => setEnd(addDaysToDate(end, -7))}>
//                 <PreviousIcon className="size-4" />
//             </Button>

//             <div className="flex flex-1 gap-1.5 overflow-x-auto pb-1">
//                 {days.map((day) => {
//                     const selected = day === date;
//                     const weekday = weekdayOf(day);
//                     const weekend = weekday === 0 || weekday === 6;

//                     return (
//                         <button
//                             key={day}
//                             type="button"
//                             onClick={() => onSelect(day)}
//                             aria-pressed={selected}
//                             className={cn(
//                                 'flex w-16 shrink-0 flex-col items-center rounded-lg border px-1 py-1.5 transition',
//                                 selected ? 'border-primary bg-blue-500 text-primary-foreground shadow' : 'bg-card hover:bg-accent',
//                             )}
//                         >
//                             <span className={cn('text-[10px] font-semibold', weekend && !selected && 'text-red-500')}>{WEEKDAY_SHORT[weekday]}</span>
//                             <span className="text-xs font-bold tabular-nums">
//                                 {Number(day.slice(8, 10))} {MONTH_SHORT[Number(day.slice(5, 7)) - 1]}
//                             </span>
//                             <span className={cn('mt-0.5 rounded px-1 text-[9px] font-semibold', day === today ? (selected ? 'bg-amber-200 text-amber-800' : 'bg-amber-200 text-amber-900') : 'invisible')}>Hari Ini</span>
//                         </button>
//                     );
//                 })}
//             </div>

//             <Button type="button" variant="outline" size="icon" className="size-8 shrink-0 rounded-full" aria-label="Minggu berikutnya" disabled={end >= limit} onClick={() => setEnd(min(addDaysToDate(end, 7), limit))}>
//                 <NextIcon className="size-4" />
//             </Button>
//         </div>
//     );
// }

import { useEffect, useRef, useState } from 'react';

import { Button } from '@/components/ui/button';
import { MONTH_SHORT, weekdayOf, WEEKDAY_SHORT } from '@/features/attendance/constants';
import { addDaysToDate } from '@/lib/format';
import { NextIcon, PreviousIcon } from '@/lib/icons';
import { cn } from '@/lib/utils';

const WINDOW = 14;
const FIRST_DATE = '2000-01-01';
const earlier = (a, b) => (a < b ? a : b);

const ARROW = 'size-8 shrink-0 rounded-full bg-background hover:border-blue-500 hover:bg-blue-500 hover:text-white';

export function DateStrip({ date, today, onSelect }) {
    const limit = date > today ? date : today;
    const [end, setEnd] = useState(limit);
    const boxRef = useRef(null);
    const selectedRef = useRef(null);

    const start = addDaysToDate(end, -(WINDOW - 1));
    const days = Array.from({ length: WINDOW }, (_, i) => addDaysToDate(start, i));

    // Jendela mengikuti tanggal aktif: bergeser satu hari setiap kali tanggal aktif keluar dari jendela
    useEffect(() => {
        if (date > end) setEnd(date);
        else if (date < start) setEnd(earlier(addDaysToDate(date, WINDOW - 1), limit));
    }, [date]);

    // Pada layar sempit, kartu aktif selalu terlihat tanpa menggeser halaman
    useEffect(() => {
        const box = boxRef.current;
        const card = selectedRef.current;

        if (!box || !card) return;

        const b = box.getBoundingClientRect();
        const c = card.getBoundingClientRect();

        if (c.left < b.left) box.scrollLeft -= b.left - c.left;
        else if (c.right > b.right) box.scrollLeft += c.right - b.right;
    }, [date, end]);

    return (
        <div className="flex items-center gap-2">
            <Button
                type="button"
                variant="outline"
                size="icon"
                className={ARROW}
                title="Hari Sebelumnya"
                aria-label="Hari Sebelumnya"
                disabled={date <= FIRST_DATE}
                onClick={() => onSelect(addDaysToDate(date, -1))}
            >
                <PreviousIcon className="size-4" />
            </Button>

            <div ref={boxRef} className="min-w-0 flex-1 overflow-x-auto pb-1">
                <div className="grid gap-1.5" style={{ gridTemplateColumns: `repeat(${WINDOW}, minmax(3.75rem, 1fr))` }}>
                    {days.map((day) => {
                        const selected = day === date;
                        const weekday = weekdayOf(day);
                        const weekend = weekday === 0 || weekday === 6;

                        return (
                            <button
                                key={day}
                                ref={selected ? selectedRef : undefined}
                                type="button"
                                onClick={() => onSelect(day)}
                                aria-pressed={selected}
                                className={cn(
                                    'flex w-full flex-col items-center rounded-lg border px-1 py-1.5 transition',
                                    selected ? 'border-primary bg-blue-500 text-primary-foreground shadow' : 'bg-card hover:bg-accent',
                                )}
                            >
                                <span className={cn('text-[10px] font-semibold', weekend && !selected && 'text-red-500')}>{WEEKDAY_SHORT[weekday]}</span>
                                <span className="text-xs font-bold tabular-nums">
                                    {Number(day.slice(8, 10))} {MONTH_SHORT[Number(day.slice(5, 7)) - 1]}
                                </span>
                                <span className={cn('mt-0.5 rounded px-1 text-[9px] font-semibold', day === today ? (selected ? 'bg-amber-200 text-amber-800' : 'bg-amber-200 text-amber-900') : 'invisible')}>Hari Ini</span>
                            </button>
                        );
                    })}
                </div>
            </div>

            <Button
                type="button"
                variant="outline"
                size="icon"
                className={ARROW}
                title="Hari Berikutnya"
                aria-label="Hari Berikutnya"
                disabled={date >= today}
                onClick={() => onSelect(addDaysToDate(date, 1))}
            >
                <NextIcon className="size-4" />
            </Button>
        </div>
    );
}
