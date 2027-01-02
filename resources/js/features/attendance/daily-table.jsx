import { Badge } from '@/components/ui/badge';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { ACTION_TONES, ActionButton } from '@/features/attendance/action-button';
import { PlatformTag } from '@/features/attendance/platform-tag';
import { AttendanceStatusBadge } from '@/features/attendance/status-badge';
import { EmployeeAvatar } from '@/features/employees/employee-avatar';
import { LeaveStatus } from '@/features/attendance/leave-status';
import { IdCardIcon, MapPinIcon, PencilIcon, PlusIcon, TrashIcon } from '@/lib/icons';

const TIME_CELL = 'text-center align-top';

function TimeCell({ log }) {
    if (!log) return <span className="text-muted-foreground">-</span>;

    return (
        <div className="grid justify-items-center gap-0.5">
            <span className="font-semibold tabular-nums">{log.time}</span>
            <PlatformTag log={log} />
        </div>
    );
}

export function DailyTable({ rows, from = 1, emptyMessage, onCard, onAdd, onEdit, onDelete }) {
    return (
        <Table className="min-w-[1000px] table-fixed text-xs">
            <TableHeader>
                <TableRow className="[&>th]:h-9">
                    <TableHead className="w-10 text-center text-sm font-bold">No</TableHead>
                    <TableHead className="w-[150px] text-sm font-bold">Karyawan</TableHead>
                    <TableHead className="w-[120px] text-sm font-bold">Penempatan</TableHead>
                    <TableHead className="w-[150px] text-sm font-bold">Jadwal Kerja</TableHead>
                    <TableHead className="w-[110px] text-sm font-bold text-center">Presensi Masuk</TableHead>
                    <TableHead className="w-[110px] text-sm font-bold text-center">Presensi Pulang</TableHead>
                    <TableHead className="w-[120px] text-sm font-bold text-center">Status</TableHead>
                    <TableHead className="w-[95px] text-sm font-bold text-center">Aksi</TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                {rows.length === 0 ? (
                    <TableRow>
                        <TableCell colSpan={8} className="h-24 text-center text-muted-foreground">
                            {emptyMessage}
                        </TableCell>
                    </TableRow>
                ) : (
                    rows.map((row, index) => (
                        <TableRow key={row.employee.id}>
                            <TableCell className="text-center align-top tabular-nums">{from + index}</TableCell>
                            <TableCell className="align-top">
                                <div className="flex items-center gap-2">
                                    <EmployeeAvatar employee={row.employee} className="size-8" />
                                    <div className="min-w-0">
                                        <div className="truncate font-semibold">{row.employee.full_name}</div>
                                        <div className="truncate text-[11px] text-muted-foreground">
                                            {row.employee.employee_code}
                                            {row.employee.position_name && ` • ${row.employee.position_name}`}
                                        </div>
                                    </div>
                                </div>
                            </TableCell>
                            <TableCell className="align-top">
                                <span className="flex items-center gap-1">
                                    <MapPinIcon className="size-3 shrink-0 text-red-500" />
                                    <span className="truncate font-bold">{row.placement ?? '-'}</span>
                                </span>
                            </TableCell>
                            <TableCell className="align-top">
                                {row.schedule ? (
                                    <div className="min-w-0">
                                        <div className="flex items-center gap-1">
                                            <Badge
                                                variant={row.schedule.type === 'shift' ? 'orange' : 'default'}
                                                className="shrink-0 px-1 py-0 text-[10px]"
                                            >
                                                {row.schedule.type === 'shift' ? 'Shift' : 'Office'}
                                            </Badge>
                                            <span className="truncate font-semibold uppercase">{row.schedule.name}</span>
                                        </div>
                                        <div className="mt-0.5 text-[11px] tabular-nums text-muted-foreground">
                                            {row.schedule.is_working ? `${row.schedule.start_time} - ${row.schedule.end_time}` : 'Tidak ada jadwal hari ini'}
                                        </div>
                                    </div>
                                ) : (
                                    <span className="text-muted-foreground">-</span>
                                )}
                            </TableCell>
                            <TableCell className={TIME_CELL}>
                                <TimeCell log={row.check_in} />
                            </TableCell>
                            <TableCell className={TIME_CELL}>
                                <TimeCell log={row.check_out} />
                            </TableCell>
                            <TableCell className={TIME_CELL}>
                                {row.status === 'izin' && row.leave ? (
                                    <LeaveStatus leave={row.leave} />
                                ) : (
                                    <div className="grid justify-items-center gap-0.5">
                                        <AttendanceStatusBadge status={row.status} />
                                        {row.late_minutes > 0 && <span className="text-[10px] text-orange-600">Terlambat {row.late_minutes} mnt</span>}
                                        {row.early_leave_minutes > 0 && <span className="text-[10px] text-orange-600">Pulang cepat {row.early_leave_minutes} mnt</span>}
                                        {row.overtime.map((item) => (
                                            <span key={item.id} className="rounded bg-teal-600 px-1 text-[10px] text-white">
                                                Lembur {item.start_time}-{item.end_time} ({item.duration_minutes} mnt)
                                            </span>
                                        ))}
                                    </div>
                                )}
                            </TableCell>
                            <TableCell className="align-top">
                                <div className="flex justify-end gap-1">
                                    <ActionButton label="Kartu presensi" icon={IdCardIcon} className={ACTION_TONES.card} onClick={() => onCard(row)} />
                                    {row.can_add && <ActionButton label="Tambah kehadiran" icon={PlusIcon} className={ACTION_TONES.add} onClick={() => onAdd(row)} />}
                                    {row.can_edit && <ActionButton label="Ubah" icon={PencilIcon} className={ACTION_TONES.edit} onClick={() => onEdit(row)} />}
                                    {row.can_delete && <ActionButton label="Hapus" icon={TrashIcon} className={ACTION_TONES.delete} onClick={() => onDelete(row)} />}
                                </div>
                            </TableCell>
                        </TableRow>
                    ))
                )}
            </TableBody>
        </Table>
    );
}
