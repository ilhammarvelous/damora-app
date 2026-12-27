import { IconButton } from '@/components/shared/icon-button';
import { Badge } from '@/components/ui/badge';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { PencilIcon, TrashIcon } from '@/lib/icons';

export function EmploymentStatusTable({ statuses, from = 1, emptyMessage, onEdit, onDelete }) {
    return (
        <div className="rounded-lg border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead className="w-12 text-center font-bold">No</TableHead>
                        <TableHead className="font-bold">Nama</TableHead>
                        <TableHead className="font-bold">Memiliki Tanggal Berakhir</TableHead>
                        <TableHead className="hidden sm:table-cell font-bold">Karyawan</TableHead>
                        <TableHead className="text-right font-bold">Aksi</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {statuses.length === 0 ? (
                        <TableRow>
                            <TableCell colSpan={5} className="h-24 text-center text-muted-foreground">
                                {emptyMessage}
                            </TableCell>
                        </TableRow>
                    ) : (
                        statuses.map((status, index) => (
                            <TableRow key={status.id}>
                                <TableCell className="text-center tabular-nums">{from + index}</TableCell>
                                <TableCell className="font-medium">{status.name}</TableCell>
                                <TableCell>{status.has_end_date ? 'Ya' : 'Tidak'}</TableCell>
                                <TableCell className="hidden sm:table-cell">
                                    <Badge variant={status.employees_count > 0 ? 'secondary' : 'outline'}>
                                        {status.employees_count} karyawan
                                    </Badge>
                                </TableCell>
                                <TableCell>
                                    <div className="flex justify-end gap-1">
                                        <IconButton label="Ubah" icon={PencilIcon} onClick={() => onEdit(status)} />
                                        <IconButton
                                            label="Hapus"
                                            icon={TrashIcon}
                                            iconClassName={status.can_delete ? 'text-destructive' : 'text-muted-foreground'}
                                            onClick={() => onDelete(status)}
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
