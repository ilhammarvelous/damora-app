import { IconButton } from '@/components/shared/icon-button';
import { StatusBadge } from '@/components/shared/status-badge';
import { Badge } from '@/components/ui/badge';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { formatWorkDays } from '@/features/work-schedules/constants';
import { MoonIcon, PencilIcon, PowerIcon, PowerOffIcon } from '@/lib/icons';

export function WorkScheduleTable({ schedules, emptyMessage, onEdit, onToggleStatus }) {
    return (
        <div className="rounded-lg border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>Shift</TableHead>
                        <TableHead>Jam kerja</TableHead>
                        <TableHead className="hidden md:table-cell">Istirahat</TableHead>
                        <TableHead className="hidden md:table-cell">Hari kerja</TableHead>
                        <TableHead className="hidden text-right lg:table-cell">Toleransi</TableHead>
                        <TableHead>Status</TableHead>
                        <TableHead className="text-right">Aksi</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {schedules.length === 0 ? (
                        <TableRow>
                            <TableCell colSpan={7} className="h-24 text-center text-muted-foreground">
                                {emptyMessage}
                            </TableCell>
                        </TableRow>
                    ) : (
                        schedules.map((schedule) => (
                            <TableRow key={schedule.id}>
                                <TableCell>
                                    <div className="flex items-center gap-2">
                                        <span className="font-medium">{schedule.name}</span>
                                        {schedule.is_default && <Badge variant="outline">Default</Badge>}
                                    </div>
                                    {schedule.shift_code && (
                                        <div className="text-xs text-muted-foreground">{schedule.shift_code}</div>
                                    )}
                                </TableCell>
                                <TableCell className="tabular-nums">
                                    <div className="flex items-center gap-1.5">
                                        {schedule.clock_in_time} – {schedule.clock_out_time}
                                        {schedule.crosses_midnight && (
                                            <MoonIcon
                                                className="size-3.5 text-muted-foreground"
                                                aria-label="Melewati tengah malam"
                                            />
                                        )}
                                    </div>
                                </TableCell>
                                <TableCell className="hidden tabular-nums md:table-cell">
                                    {schedule.break_start_time
                                        ? `${schedule.break_start_time} – ${schedule.break_end_time}`
                                        : '-'}
                                </TableCell>
                                <TableCell className="hidden md:table-cell">
                                    {formatWorkDays(schedule.work_days)}
                                </TableCell>
                                <TableCell className="hidden text-right tabular-nums lg:table-cell">
                                    {schedule.late_tolerance_minutes} menit
                                </TableCell>
                                <TableCell>
                                    <StatusBadge active={schedule.is_active} />
                                </TableCell>
                                <TableCell>
                                    <div className="flex justify-end gap-1">
                                        <IconButton label="Ubah" icon={PencilIcon} onClick={() => onEdit(schedule)} />
                                        <IconButton
                                            label={schedule.is_active ? 'Nonaktifkan' : 'Aktifkan'}
                                            icon={schedule.is_active ? PowerOffIcon : PowerIcon}
                                            onClick={() => onToggleStatus(schedule)}
                                        />
                                    </div>
                                </TableCell>
                            </TableRow>
                        ))
                    )}
                </TableBody>
            </Table>
        </div>
    );
}
