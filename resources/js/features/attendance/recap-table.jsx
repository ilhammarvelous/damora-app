import { Badge } from '@/components/ui/badge';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { RECAP, WEEKDAY_ABBR } from '@/features/attendance/constants';
import { EmployeeAvatar } from '@/features/employees/employee-avatar';
import { formatDate } from '@/lib/format';
import { cn } from '@/lib/utils';

const weekend = (day) => day.weekday >= 6; // weekday ISO: Sabtu 6, Minggu 7
const WEEKEND_BG = 'bg-amber-50/80 dark:bg-amber-950/20';

function RecapCell({ cell }) {
    const style = RECAP[cell.key];

    // Di luar masa kerja karyawan
    if (!style) {
        return <div className="grid min-h-10 place-items-center text-muted-foreground">-</div>;
    }

    const label = cell.key === 'izin' && cell.status_label ? `${style.label}: ${cell.status_label}` : style.label;
    const tip = `${formatDate(cell.date)}: ${label}${cell.in ? ` • masuk ${cell.in}${cell.out ? `, pulang ${cell.out}` : ', belum pulang'}` : ''}`;

    // const times = cell.in ? `${cell.in}${cell.out ? `-${cell.out}` : ''}` : '';
    // const tip = `${formatDate(cell.date)}: ${style.label}${cell.in ? ` • masuk ${cell.in}${cell.out ? `, pulang ${cell.out}` : ', belum pulang'}` : ''}`;

    return (
        <div className="grid min-h-10 place-content-center justify-items-center gap-0.5" title={tip} role="img" aria-label={tip}>
            <span className={cn('size-3.5 rounded-full', style.dot)} />
            <span className="h-3 text-[10px] leading-3 tabular-nums text-muted-foreground">{times}</span>
        </div>
    );
}

// Jumlah hari hadir, alpa, dan izin pada minggu itu
function Summary({ cells }) {
    const count = (...keys) => cells.filter((cell) => keys.includes(cell.key)).length;

    return (
        <div className="flex flex-wrap gap-x-2 gap-y-0.5 text-[11px] tabular-nums">
            <span className="text-green-600 font-bold">H {count('lengkap', 'tanpa_pulang')}</span>
            <span className="text-red-600 font-bold">A {count('tidak_hadir')}</span>
            <span className="text-orange-600 font-bold">I {count('izin')}</span>
        </div>
    );
}

export function RecapTable({ days, rows, from = 1, emptyMessage }) {
    return (
        <Table className="min-w-[1080px] table-fixed text-xs">
            <TableHeader>
                <TableRow className="[&>th]:h-10">
                    <TableHead className="w-10 text-center font-bold">No</TableHead>
                    <TableHead className="w-[190px] font-bold">Karyawan</TableHead>
                    <TableHead className="w-[120px] font-bold">Pola Default</TableHead>
                    {days.map((day) => (
                        <TableHead key={day.date} className={cn('w-[88px] text-center', weekend(day) && WEEKEND_BG)}>
                            <div>{WEEKDAY_ABBR[day.weekday % 7]}</div>
                            <Badge variant={day.holiday ? 'destructive' : 'outline'} title={day.holiday ?? undefined} className="mt-0.5 px-1.5 py-0 text-[10px] tabular-nums">
                                {String(day.day).padStart(2, '0')}
                            </Badge>
                        </TableHead>
                    ))}
                    <TableHead className="w-[90px] font-bold">Ringkasan</TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                {rows.length === 0 ? (
                    <TableRow>
                        <TableCell colSpan={days.length + 4} className="h-32 text-center text-muted-foreground">
                            {emptyMessage}
                        </TableCell>
                    </TableRow>
                ) : (
                    rows.map((row, index) => (
                        <TableRow key={row.id}>
                            <TableCell className="text-center tabular-nums">{from + index}</TableCell>
                            <TableCell>
                                <div className="flex items-center gap-2">
                                    <EmployeeAvatar employee={row} className="size-8" />
                                    <div className="min-w-0">
                                        <div className="truncate font-semibold">{row.full_name}</div>
                                        <div className="truncate text-[11px] text-muted-foreground">
                                            {row.employee_code}
                                            {row.position_name && ` • ${row.position_name}`}
                                        </div>
                                    </div>
                                </div>
                            </TableCell>
                            <TableCell>
                                <Badge variant="outline" className="max-w-full gap-1 px-1.5 py-0 text-[10px] uppercase">
                                    <span className="shrink-0 font-bold">{row.schedule_type === 'shift' ? 'S' : 'O'}</span>
                                    <span className="truncate">{row.schedule_name ?? '-'}</span>
                                </Badge>
                            </TableCell>
                            {row.cells.map((cell, i) => (
                                <TableCell key={cell.date} className={cn('p-1', weekend(days[i]) && WEEKEND_BG)}>
                                    <RecapCell cell={cell} />
                                </TableCell>
                            ))}
                            <TableCell>
                                <Summary cells={row.cells} />
                            </TableCell>
                        </TableRow>
                    ))
                )}
            </TableBody>
        </Table>
    );
}
