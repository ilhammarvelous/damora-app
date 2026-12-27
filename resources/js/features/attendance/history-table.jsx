import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { ACTION_TONES, ActionButton } from '@/features/attendance/action-button';
import { dmyDash, WEEKDAY_ABBR, weekdayOf } from '@/features/attendance/constants';
import { PlatformTag } from '@/features/attendance/platform-tag';
import { BriefcaseIcon, IdCardIcon, PencilIcon, TrashIcon } from '@/lib/icons';

function LogTime({ log }) {
    if (!log) return <span className="text-muted-foreground">-</span>;

    return (
        <span className="whitespace-nowrap tabular-nums">
            {dmyDash(log.at.slice(0, 10))} <b>{log.time}</b>
        </span>
    );
}

export function HistoryTable({ rows, from = 1, emptyMessage, onCard, onEdit, onDelete }) {
    return (
        <Table className="min-w-[1080px] table-fixed text-xs">
            <TableHeader>
                <TableRow className="[&>th]:h-9">
                    <TableHead className="w-10 text-center font-bold text-sm">No</TableHead>
                    <TableHead className="w-[130px] font-bold text-sm">Tanggal</TableHead>
                    <TableHead className="w-[180px] font-bold text-sm">Karyawan</TableHead>
                    <TableHead className="w-[132px] font-bold text-sm">Waktu Hadir</TableHead>
                    <TableHead className="w-[132px] font-bold text-sm">Waktu Pulang</TableHead>
                    <TableHead className="w-[110px] font-bold text-sm">Lokasi Kantor</TableHead>
                    <TableHead className="w-[250px] font-bold text-sm">Keterangan</TableHead>
                    <TableHead className="w-[116px] text-right font-bold text-sm">Aksi</TableHead>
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
                        <TableRow key={row.id}>
                            <TableCell className="text-center align-top tabular-nums">{from + index}</TableCell>
                            <TableCell className="whitespace-nowrap align-top tabular-nums">
                                {WEEKDAY_ABBR[weekdayOf(row.date)]}, {dmyDash(row.date)}
                            </TableCell>
                            <TableCell className="align-top">
                                <div className="truncate font-semibold">{row.employee.full_name}</div>
                                <div className="truncate text-[11px] text-muted-foreground">{row.employee.employee_code}</div>
                            </TableCell>
                            <TableCell className="align-top">
                                <LogTime log={row.check_in} />
                            </TableCell>
                            <TableCell className="align-top">
                                <LogTime log={row.check_out} />
                            </TableCell>
                            <TableCell className="align-top">
                                <span className="block truncate">{row.location_name ?? '-'}</span>
                            </TableCell>
                            <TableCell className="align-top">
                                <div className="grid gap-1">
                                    <div className="flex flex-wrap items-center gap-x-2">
                                        <PlatformTag log={row.check_in} />
                                        {row.check_out && row.check_out.platform !== row.check_in?.platform && <PlatformTag log={row.check_out} />}
                                    </div>
                                    {row.schedule && (
                                        <span className="w-fit max-w-full truncate rounded bg-slate-500 px-1.5 py-0.5 text-[10px] font-semibold uppercase text-white">
                                            [{row.schedule.type === 'shift' ? 'Shift' : 'Office'}]: {row.schedule.name}
                                        </span>
                                    )}
                                    {row.overtime.map((item) => (
                                        <span key={item.id} className="flex w-fit items-center gap-1 rounded bg-teal-600 px-1.5 py-0.5 text-[10px] font-semibold text-white">
                                            <BriefcaseIcon className="size-3" />
                                            Lembur: {item.start_time} - {item.end_time} ({item.duration_minutes} mnt)
                                        </span>
                                    ))}
                                    {row.late_minutes > 0 && <span className="text-[10px] text-orange-600">Terlambat {row.late_minutes} mnt</span>}
                                    {row.early_leave_minutes > 0 && <span className="text-[10px] text-orange-600">Pulang cepat {row.early_leave_minutes} mnt</span>}
                                </div>
                            </TableCell>
                            <TableCell className="align-top">
                                <div className="flex justify-end gap-1">
                                    <ActionButton label="Kartu presensi" icon={IdCardIcon} className={ACTION_TONES.card} onClick={() => onCard(row)} />
                                    <ActionButton label="Ubah" icon={PencilIcon} className={ACTION_TONES.edit} onClick={() => onEdit(row)} />
                                    <ActionButton label="Hapus" icon={TrashIcon} className={ACTION_TONES.delete} onClick={() => onDelete(row)} />
                                </div>
                            </TableCell>
                        </TableRow>
                    ))
                )}
            </TableBody>
        </Table>
    );
}
