import { Badge } from '@/components/ui/badge';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { DAY_SHORT } from '@/features/schedule-board/constants';
import { ShiftCell } from '@/features/shift-submissions/shift-cell';
import { cn } from '@/lib/utils';

const weekend = (day) => day.weekday >= 6;
const WEEKEND_BG = 'bg-amber-50 dark:bg-amber-950/30';

export function ShiftEntryGrid({ days, rows, from = 1, totals, shifts, valueOf, stateOf, isChanged, onChange, emptyMessage }) {
    return (
        <div className="overflow-x-auto rounded-lg border">
            <Table className="min-w-[1150px]">
                <TableHeader>
                    <TableRow>
                        <TableHead className="w-12 text-center">No</TableHead>
                        <TableHead className="min-w-52">Nama Karyawan</TableHead>
                        {days.map((day) => (
                            <TableHead key={day.date} className={cn('min-w-36 text-center', weekend(day) && WEEKEND_BG)}>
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
                            <TableCell colSpan={days.length + 2} className="h-28 text-center text-muted-foreground">
                                {emptyMessage}
                            </TableCell>
                        </TableRow>
                    ) : (
                        rows.map((employee, index) => (
                            <TableRow key={employee.id}>
                                <TableCell className="text-center tabular-nums">{from + index}</TableCell>
                                <TableCell>
                                    <div className="font-semibold">{employee.full_name}</div>
                                    <div className="text-xs text-muted-foreground">
                                        {employee.employee_code}
                                        {employee.position_name && ` • ${employee.position_name}`}
                                    </div>
                                </TableCell>
                                {days.map((day) => (
                                    <TableCell key={day.date} className={cn('p-1.5', weekend(day) && WEEKEND_BG)}>
                                        <ShiftCell
                                            state={stateOf(employee.id, day.date)}
                                            value={valueOf(employee.id, day.date)}
                                            changed={isChanged(employee.id, day.date)}
                                            shifts={shifts}
                                            ariaLabel={`${employee.full_name}, ${day.date}`}
                                            onChange={(value) => onChange(employee.id, day.date, value)}
                                        />
                                    </TableCell>
                                ))}
                            </TableRow>
                        ))
                    )}

                    {employeesHaveRows(rows) && (
                        <>
                            <TableRow className="bg-muted/40">
                                <TableCell colSpan={2} className="text-right text-sm font-semibold text-green-700 dark:text-green-400">
                                    Total Kerja
                                </TableCell>
                                {days.map((day) => (
                                    <TableCell key={day.date} className={cn('text-center', weekend(day) && WEEKEND_BG)}>
                                        <Badge className="bg-green-600 text-white hover:bg-green-600">{totals[day.date]?.working ?? 0}</Badge>
                                    </TableCell>
                                ))}
                            </TableRow>
                            <TableRow className="bg-muted/40">
                                <TableCell colSpan={2} className="text-right text-sm font-semibold text-rose-700 dark:text-rose-400">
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

const employeesHaveRows = (rows) => rows.length > 0;
