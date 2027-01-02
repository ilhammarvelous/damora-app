import { SortableHead } from '@/components/shared/sortable-head';
import { Badge } from '@/components/ui/badge';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { ActionButton } from '@/features/attendance/action-button';
import { TONES } from '@/features/leave/constants';
import { PencilIcon } from '@/lib/icons';

export function BalanceTable({ rows, from = 1, sort, dir, onSort, emptyMessage, onEdit }) {
    const head = { sort, dir, onSort };

    return (
        <Table className="min-w-[760px] table-fixed text-xs">
            <TableHeader>
                <TableRow className="[&>th]:h-9">
                    <TableHead className="w-12 text-center font-bold text-sm">No</TableHead>
                    <SortableHead {...head} sortKey="name" className="font-bold text-sm" label="Nama Karyawan" />
                    <SortableHead {...head} sortKey="entitlement" label="Hak Cuti" align="center" className="w-[150px] font-bold text-sm" />
                    <SortableHead {...head} sortKey="taken" label="Cuti Diambil" align="center" className="w-[130px] font-bold text-sm" />
                    <SortableHead {...head} sortKey="remaining" label="Sisa Cuti" align="center" className="w-[170px] font-bold text-sm" />
                    <TableHead className="w-[70px] text-right font-bold text-sm">Aksi</TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                {rows.length === 0 ? (
                    <TableRow>
                        <TableCell colSpan={6} className="h-28 text-center text-muted-foreground">
                            {emptyMessage}
                        </TableCell>
                    </TableRow>
                ) : (
                    rows.map((row, index) => (
                        <TableRow key={row.id}>
                            <TableCell className="text-center tabular-nums">{from + index}</TableCell>
                            <TableCell>
                                <div className="truncate font-semibold">
                                    {row.full_name}
                                    {!row.is_active && <span className="ml-1.5 font-normal text-muted-foreground">(nonaktif)</span>}
                                </div>
                                <div className="truncate text-[11px] text-muted-foreground">{row.employee_code}</div>
                            </TableCell>
                            <TableCell className="text-center">
                                <div className="grid justify-items-center gap-0.5">
                                    <Badge variant="outline" className="px-1.5 py-0 text-[11px] tabular-nums">
                                        {row.entitlement} Hari
                                    </Badge>
                                    {row.is_custom && <span className="text-[10px] text-blue-600">Diatur khusus</span>}
                                </div>
                            </TableCell>
                            <TableCell className="text-center">
                                <Badge className="bg-amber-400 px-1.5 py-0 text-[11px] tabular-nums text-amber-950 hover:bg-amber-400">{row.taken} Hari</Badge>
                            </TableCell>
                            <TableCell className="text-center">
                                <Badge
                                    className={`px-1.5 py-0 text-[11px] tabular-nums ${
                                        row.remaining < 0
                                            ? 'bg-red-600 text-white hover:bg-red-600'
                                            : row.remaining === 0
                                                ? 'bg-slate-400 text-white hover:bg-slate-400'
                                                : 'bg-green-600 text-white hover:bg-green-600'
                                    }`}
                                >
                                    {row.remaining} Hari
                                </Badge>
                            </TableCell>
                            <TableCell>
                                <div className="flex justify-end">
                                    <ActionButton label="Atur hak cuti" icon={PencilIcon} className={TONES.edit} onClick={() => onEdit(row)} />
                                </div>
                            </TableCell>
                        </TableRow>
                    ))
                )}
            </TableBody>
        </Table>
    );
}
