import { SortableHead } from '@/components/shared/sortable-head';
import { Badge } from '@/components/ui/badge';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { ActionButton } from '@/features/attendance/action-button';
import { days, KIND, STATUS, TONES } from '@/features/leave/constants';
import { formatDate } from '@/lib/format';
import { BanIcon, CheckIcon, ClockIcon, FileTextIcon, PencilIcon, TrashIcon, XIcon } from '@/lib/icons';
import { cn } from '@/lib/utils';

function StatusCell({ leave }) {
    return (
        <div className="grid gap-0.5">
            <Badge className={cn('w-fit px-1.5 py-0 text-[10px] font-semibold', STATUS[leave.status])}>{leave.status_label}</Badge>
            {leave.is_pending ? (
                <span className="flex items-center gap-1 text-[11px] text-muted-foreground">
                    <ClockIcon className="size-3" />
                    Menunggu ACC
                </span>
            ) : (
                <span className="text-[11px] tabular-nums text-muted-foreground">{days(leave.total_days)} hari kerja</span>
            )}
            {!leave.is_pending && leave.decision_note && <span className="line-clamp-2 text-[11px] text-muted-foreground">"{leave.decision_note}"</span>}
        </div>
    );
}

export function LeaveTable({ rows, from = 1, sort, dir, onSort, emptyMessage, onDetail, onDecide, onEdit, onDelete }) {
    const head = { sort, dir, onSort };

    return (
        <Table className="min-w-[1060px] table-fixed text-xs">
            <TableHeader>
                <TableRow className="[&>th]:h-9">
                    <TableHead className="w-10 text-center font-bold text-sm">No</TableHead>
                    <SortableHead {...head} sortKey="created_at" label="Tanggal Dibuat" className="w-[120px] font-bold text-sm" />
                    <SortableHead {...head} sortKey="employee" label="Karyawan" className="w-[105px] font-bold text-sm" />
                    <SortableHead {...head} sortKey="kind" label="Keterangan Absensi" className="w-[160px] font-bold text-sm" />
                    <SortableHead {...head} sortKey="label" label="Jenis Absen" className="w-[125px] font-bold text-sm" />
                    <SortableHead {...head} sortKey="start_date" label="Tanggal Mulai" className="w-[120px] font-bold text-sm" />
                    <SortableHead {...head} sortKey="end_date" label="Tanggal Akhir" className="w-[120px] font-bold text-sm" />
                    <SortableHead {...head} sortKey="status" label="Status" className="w-[120px] font-bold text-sm" />
                    <TableHead className="w-[160px] text-center font-bold text-sm">Aksi</TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                {rows.length === 0 ? (
                    <TableRow>
                        <TableCell colSpan={9} className="h-28 text-center text-muted-foreground">
                            {emptyMessage}
                        </TableCell>
                    </TableRow>
                ) : (
                    rows.map((leave, index) => (
                        <TableRow key={leave.id}>
                            <TableCell className="text-center align-top tabular-nums">{from + index}</TableCell>
                            <TableCell className="whitespace-nowrap align-top tabular-nums">{formatDate(leave.created_date)}</TableCell>
                            <TableCell className="align-top">
                                <div className="truncate font-semibold">{leave.employee?.full_name ?? '-'}</div>
                                <div className="truncate text-[11px] text-muted-foreground">{leave.employee?.employee_code}</div>
                            </TableCell>
                            <TableCell className="align-top">
                                <Badge className={cn('px-1.5 py-0 text-[10px]', KIND[leave.kind])}>{leave.kind_label}</Badge>
                            </TableCell>
                            <TableCell className="align-top">
                                <span className="line-clamp-2">{leave.absence_label}</span>
                            </TableCell>
                            <TableCell className="whitespace-nowrap align-top tabular-nums">{formatDate(leave.start_date)}</TableCell>
                            <TableCell className="whitespace-nowrap align-top tabular-nums">{formatDate(leave.end_date)}</TableCell>
                            <TableCell className="align-top">
                                <StatusCell leave={leave} />
                            </TableCell>
                            <TableCell className="align-top">
                                <div className="flex flex-wrap justify-end gap-1">
                                    <ActionButton label="Detail" icon={FileTextIcon} className={TONES.detail} onClick={() => onDetail(leave)} />
                                    {leave.can_decide && <ActionButton label="Setujui" icon={CheckIcon} className={TONES.approve} onClick={() => onDecide('approve', leave)} />}
                                    {leave.can_decide && <ActionButton label="Tolak" icon={XIcon} className={TONES.reject} onClick={() => onDecide('reject', leave)} />}
                                    {leave.can_edit && <ActionButton label="Ubah" icon={PencilIcon} className={TONES.edit} onClick={() => onEdit(leave)} />}
                                    {leave.can_delete && <ActionButton label="Hapus" icon={TrashIcon} className={TONES.delete} onClick={() => onDelete(leave)} />}
                                    {leave.can_cancel && <ActionButton label="Batalkan persetujuan" icon={BanIcon} className={TONES.cancel} onClick={() => onDecide('cancel', leave)} />}
                                </div>
                            </TableCell>
                        </TableRow>
                    ))
                )}
            </TableBody>
        </Table>
    );
}
