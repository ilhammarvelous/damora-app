import { Button } from '@/components/ui/button';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { monthStart, MONTHS } from '@/features/schedule-board/constants';
import { CalendarIcon, NextIcon, PreviousIcon } from '@/lib/icons';

const dayLabel = new Intl.DateTimeFormat('id-ID', { weekday: 'long', day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' });
const label = (ymd) => dayLabel.format(new Date(`${ymd}T00:00:00Z`));

// week: { start, end, previous, next, current, is_current }. onWeek menerima tanggal mana pun di minggu tujuan.
export function WeekNavigator({ week, onWeek }) {
    const year = Number(week.start.slice(0, 4));
    const month = Number(week.start.slice(5, 7));
    const years = Array.from({ length: 7 }, (_, i) => year - 3 + i).filter((y) => y >= 2000 && y <= 2099);

    return (
        <div className="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
            <div className="flex flex-wrap items-center gap-2">
                <div className="flex overflow-hidden rounded-md border bg-background">
                    <Button type="button" variant="ghost" size="sm" className="h-8 rounded-none px-2.5 text-xs" onClick={() => onWeek(week.previous)}>
                        <PreviousIcon />
                        Sebelumnya
                    </Button>
                    <Button type="button" variant="ghost" size="sm" className="h-8 rounded-none border-x px-2.5 text-xs" disabled={week.is_current} onClick={() => onWeek(week.current)}>
                        Minggu Ini
                    </Button>
                    <Button type="button" variant="ghost" size="sm" className="h-8 rounded-none px-2.5 text-xs" onClick={() => onWeek(week.next)}>
                        Berikutnya
                        <NextIcon />
                    </Button>
                </div>
                <span className="flex items-center gap-1.5 text-xs font-semibold text-primary">
                    <CalendarIcon className="size-3.5" />
                    {label(week.start)} — {label(week.end)}
                </span>
            </div>

            <div className="flex gap-2">
                <Select value={String(month)} onValueChange={(value) => onWeek(monthStart(year, Number(value)))}>
                    <SelectTrigger className="h-8 w-36 text-xs" aria-label="Pilih bulan">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        {MONTHS.map((name, i) => (
                            <SelectItem key={name} value={String(i + 1)}>
                                {name}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
                <Select value={String(year)} onValueChange={(value) => onWeek(monthStart(Number(value), month))}>
                    <SelectTrigger className="h-8 w-24 text-xs" aria-label="Pilih tahun">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        {years.map((y) => (
                            <SelectItem key={y} value={String(y)}>
                                {y}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            </div>
        </div>
    );
}
