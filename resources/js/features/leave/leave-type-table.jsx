import { SortableHead } from '@/components/shared/sortable-head';
import { Badge } from '@/components/ui/badge';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { ActionButton } from '@/features/attendance/action-button';
import { TONES } from '@/features/leave/constants';
import { PencilIcon, TrashIcon } from '@/lib/icons';

export function LeaveTypeTable({ rows, from = 1, sort, dir, onSort, emptyMessage, onEdit, onDelete }) {
    const head = { sort, dir, onSort };

    return (
        <Table className="min-w-[520px] table-fixed text-xs">
            <TableHeader>
                <TableRow className="[&>th]:h-9">
                    <TableHead className="w-12 text-centerfont-bold text-sm">No</TableHead>
                    <SortableHead {...head} sortKey="name" className="font-bold text-sm" label="Nama" />
                    <SortableHead {...head} sortKey="days" label="Jumlah (Hari)" align="center" className="w-[150px] font-bold text-sm" />
                    <TableHead className="w-[100px] text-center font-bold text-sm">Aksi</TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                {rows.length === 0 ? (
                    <TableRow>
                        <TableCell colSpan={4} className="h-24 text-center text-muted-foreground">
                            {emptyMessage}
                        </TableCell>
                    </TableRow>
                ) : (
                    rows.map((type, index) => (
                        <TableRow key={type.id}>
                            <TableCell className="text-center tabular-nums">{from + index}</TableCell>
                            <TableCell>
                                <div className="truncate font-medium">{type.name}</div>
                                {type.requests_count > 0 && <div className="text-[11px] text-muted-foreground">Dipakai {type.requests_count} pengajuan</div>}
                            </TableCell>
                            <TableCell className="text-center">
                                <Badge className="bg-teal-600 px-1.5 py-0 text-[11px] tabular-nums text-white hover:bg-teal-600">{type.days} hari</Badge>
                            </TableCell>
                            <TableCell>
                                <div className="flex justify-center gap-1">
                                    <ActionButton label="Ubah" icon={PencilIcon} className={TONES.edit} onClick={() => onEdit(type)} />
                                    <ActionButton label="Hapus" icon={TrashIcon} className={TONES.delete} onClick={() => onDelete(type)} />
                                </div>
                            </TableCell>
                        </TableRow>
                    ))
                )}
            </TableBody>
        </Table>
    );
}
