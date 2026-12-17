import { Badge } from '@/components/ui/badge';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { EmployeeAvatar } from '@/features/employees/employee-avatar';
import { TYPE_BADGE } from '@/features/work-schedules/constants';
import { cellView, DAY_SHORT, TONES } from '@/features/schedule-board/constants';
import { cn } from '@/lib/utils';

const weekend = (day) => day.weekday >= 6;
const WEEKEND_BG = 'bg-amber-50 dark:bg-amber-950/30';

export function ScheduleBoardTable({ days, rows, totals, from = 1, emptyMessage, onCell }) {
    return (
        <div className="overflow-x-auto rounded-lg border">
            <Table className="min-w-[1150px]">
                <TableHeader>
                    <TableRow>
                        <TableHead className="w-12 text-center">No</TableHead>
                        <TableHead className="min-w-52">Karyawan</TableHead>
                        <TableHead className="min-w-32">Pola Default</TableHead>
                        {days.map((day) => (
                            <TableHead key={day.date} className={cn('min-w-32 text-center', weekend(day) && WEEKEND_BG)}>
                                <div>{DAY_SHORT[day.weekday - 1]}</div>
                                <Badge variant={day.holiday ? 'destructive' : 'outline'} title={day.holiday ?? undefined} className="mt-1 tabular-nums">
                                    {String(day.day).padStart(2, '0')}
                                </Badge>
                            </TableHead>
                        ))}
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {rows.length === 0 ? (
                        <TableRow>
                            <TableCell colSpan={days.length + 3} className="h-28 text-center text-muted-foreground">
                                {emptyMessage}
                            </TableCell>
                        </TableRow>
                    ) : (
                        rows.map((row, index) => (
                            <TableRow key={row.id}>
                                <TableCell className="text-center tabular-nums">{from + index}</TableCell>
                                <TableCell>
                                    <div className="flex items-center gap-2">
                                        <EmployeeAvatar employee={row} className="size-9" />
                                        <div className="min-w-0">
                                            <div className="flex items-center gap-1.5">
                                                <Badge className={cn('px-1.5 text-[10px]', TYPE_BADGE[row.schedule_type])}>
                                                    {row.schedule_type === 'shift' ? 'Shift' : 'Office'}
                                                </Badge>
                                                <span className="truncate font-semibold">{row.full_name}</span>
                                            </div>
                                            <div className="truncate text-xs text-muted-foreground">
                                                {row.employee_code}
                                                {row.position_name && ` • ${row.position_name}`}
                                            </div>
                                        </div>
                                    </div>
                                </TableCell>
                                <TableCell>
                                    <Badge variant="outline" className="uppercase">
                                        {row.schedule_name ?? '-'}
                                    </Badge>
                                </TableCell>
                                {row.cells.map((cell, i) => {
                                    const view = cellView(cell);

                                    return (
                                        <TableCell key={cell.date} className={cn('p-1.5', weekend(days[i]) && WEEKEND_BG)}>
                                            <button
                                                type="button"
                                                onClick={() => onCell(row, cell)}
                                                className={cn('w-full rounded-md border px-2 py-1.5 text-center text-xs leading-tight transition hover:shadow-sm', TONES[view.tone])}
                                            >
                                                <div className="font-semibold uppercase">{view.title}</div>
                                                <div className="mt-0.5 text-[11px] tabular-nums opacity-80">{view.subtitle}</div>
                                            </button>
                                        </TableCell>
                                    );
                                })}
                            </TableRow>
                        ))
                    )}

                    {rows.length > 0 && (
                        <>
                            <TableRow className="bg-muted/40">
                                <TableCell colSpan={3} className="text-right text-sm font-semibold text-green-700 dark:text-green-400">
                                    Total Kerja
                                </TableCell>
                                {days.map((day) => (
                                    <TableCell key={day.date} className={cn('text-center', weekend(day) && WEEKEND_BG)}>
                                        <Badge className="bg-green-600 text-white hover:bg-green-600">{totals[day.date]?.working ?? 0}</Badge>
                                    </TableCell>
                                ))}
                            </TableRow>
                            <TableRow className="bg-muted/40">
                                <TableCell colSpan={3} className="text-right text-sm font-semibold text-rose-700 dark:text-rose-400">
                                    Total Libur
                                </TableCell>
                                {days.map((day) => (
                                    <TableCell key={day.date} className={cn('text-center', weekend(day) && WEEKEND_BG)}>
                                        <Badge variant="outline" className="border-rose-300 text-rose-700 dark:text-rose-300">
                                            {totals[day.date]?.off ?? 0}
                                        </Badge>
                                    </TableCell>
                                ))}
                            </TableRow>
                        </>
                    )}
                </TableBody>
            </Table>
        </div>
    );
}
