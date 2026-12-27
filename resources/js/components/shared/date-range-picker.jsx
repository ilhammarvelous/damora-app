import { useEffect, useState } from 'react';
import { id as localeId } from 'react-day-picker/locale';

import { Button } from '@/components/ui/button';
import { Calendar } from '@/components/ui/calendar';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { useIsMobile } from '@/hooks/use-mobile';
import { daysAgoRange, formatDmy, monthRange, parseYmd, toYmd } from '@/lib/date';
import { CalendarIcon } from '@/lib/icons';
import { cn } from '@/lib/utils';

/**
 * from, to, today: "Y-m-d". onApply({ from, to }) dipanggil setelah Terapkan.
 * maxDays membatasi panjang rentang yang boleh dipilih.
 */
export function DateRangePicker({ id, from, to, today, maxDays = 366, presets, onApply, className }) {
    const isMobile = useIsMobile();
    const [open, setOpen] = useState(false);
    const [range, setRange] = useState(undefined);

    // Setiap dibuka: mulai dari rentang yang sedang dipakai
    useEffect(() => {
        if (open) setRange({ from: parseYmd(from), to: parseYmd(to) });
    }, [open]);

    const start = range?.from;
    const end = range?.to ?? range?.from;
    const days = start ? Math.round((end - start) / 86400000) + 1 : 0;
    const tooLong = days > maxDays;

    const preset = (value) => setRange({ from: parseYmd(value.from), to: parseYmd(value.to) });

    const apply = () => {
        onApply({ from: toYmd(start), to: toYmd(end) });
        setOpen(false);
    };

    const items = presets ?? [
        { label: '7 Hari Terakhir', value: () => daysAgoRange(today, 7) },
        { label: 'Bulan Ini', value: () => monthRange(today) },
        { label: 'Bulan Lalu', value: () => monthRange(today, -1) },
    ];

    return (
        <Popover open={open} onOpenChange={setOpen}>
            <PopoverTrigger asChild>
                <Button id={id} type="button" variant="outline" className={cn('justify-start gap-2 font-normal tabular-nums', className)}>
                    <CalendarIcon className="size-4 text-muted-foreground" />
                    {formatDmy(from)} - {formatDmy(to)}
                </Button>
            </PopoverTrigger>
            <PopoverContent align="start" className="w-auto max-w-[calc(100vw-2rem)] p-0">
                <div className="flex flex-wrap gap-2 border-b p-3">
                    {items.map((item) => (
                        <Button key={item.label} type="button" size="sm" variant="secondary" onClick={() => preset(item.value())}>
                            {item.label}
                        </Button>
                    ))}
                </div>

                <Calendar
                    mode="range"
                    selected={range}
                    onSelect={setRange}
                    numberOfMonths={isMobile ? 1 : 2}
                    defaultMonth={range?.from}
                    captionLayout="dropdown"
                    startMonth={new Date(2000, 0)}
                    endMonth={new Date(2099, 11)}
                    locale={localeId}
                />

                <div className="flex flex-wrap items-center justify-between gap-2 border-t p-3">
                    <span className={cn('text-sm tabular-nums', tooLong && 'text-destructive')}>
                        {tooLong ? `Rentang maksimal ${maxDays} hari` : start ? `${formatDmy(toYmd(start))} - ${formatDmy(toYmd(end))}` : 'Pilih tanggal'}
                    </span>
                    <div className="flex gap-2">
                        <Button type="button" size="sm" variant="outline" onClick={() => setOpen(false)}>
                            Batal
                        </Button>
                        <Button type="button" size="sm" disabled={!start || tooLong} onClick={apply}>
                            Terapkan
                        </Button>
                    </div>
                </div>
            </PopoverContent>
        </Popover>
    );
}
