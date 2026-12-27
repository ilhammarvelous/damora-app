import { IconButton } from '@/components/shared/icon-button';
import { Badge } from '@/components/ui/badge';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { PencilIcon, TrashIcon, UsersIcon } from '@/lib/icons';

export function PositionTable({ positions, from = 1, emptyMessage, onEmployees, onEdit, onDelete }) {
    return (
        <div className="rounded-lg border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead className="w-12 text-center font-bold">No</TableHead>
                        <TableHead className="font-bold">Nama</TableHead>
                        <TableHead className="hidden md:table-cell font-bold">Deskripsi</TableHead>
                        <TableHead className="hidden sm:table-cell font-bold">Karyawan</TableHead>
                        <TableHead className="text-right font-bold">Aksi</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {positions.length === 0 ? (
                        <TableRow>
                            <TableCell colSpan={5} className="h-24 text-center text-muted-foreground">
                                {emptyMessage}
                            </TableCell>
                        </TableRow>
                    ) : (
                        positions.map((position, index) => (
                            <TableRow key={position.id}>
                                <TableCell className="text-center tabular-nums">{from + index}</TableCell>
                                <TableCell className="font-medium">{position.name}</TableCell>
                                <TableCell className="hidden max-w-md md:table-cell">
                                    <span className="line-clamp-2 text-sm text-muted-foreground">{position.description ?? '-'}</span>
                                </TableCell>
                                <TableCell className="hidden sm:table-cell">
                                    <Badge variant={position.employees_count > 0 ? 'secondary' : 'outline'}>
                                        {position.employees_count} karyawan
                                    </Badge>
                                </TableCell>
                                <TableCell>
                                    <div className="flex justify-end gap-1">
                                        <IconButton label="Daftar karyawan" icon={UsersIcon} onClick={() => onEmployees(position)} />
                                        <IconButton label="Ubah" icon={PencilIcon} onClick={() => onEdit(position)} />
                                        <IconButton
                                            label="Hapus"
                                            icon={TrashIcon}
                                            iconClassName={position.can_delete ? 'text-destructive' : 'text-muted-foreground'}
                                            onClick={() => onDelete(position)}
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
