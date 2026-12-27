import { IconButton } from '@/components/shared/icon-button';
import { Badge } from '@/components/ui/badge';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { PencilIcon, TrashIcon } from '@/lib/icons';

export function DepartmentTable({ departments, from = 1, emptyMessage, onEdit, onDelete }) {
    return (
        <div className="rounded-lg border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead className="w-12 text-center font-bold">No</TableHead>
                        <TableHead className="font-bold">Nama</TableHead>
                        <TableHead className="hidden sm:table-cell font-bold">Karyawan</TableHead>
                        <TableHead className="text-right font-bold">Aksi</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {departments.length === 0 ? (
                        <TableRow>
                            <TableCell colSpan={4} className="h-24 text-center text-muted-foreground">
                                {emptyMessage}
                            </TableCell>
                        </TableRow>
                    ) : (
                        departments.map((department, index) => (
                            <TableRow key={department.id}>
                                <TableCell className="text-center tabular-nums">{from + index}</TableCell>
                                <TableCell className="font-medium">{department.name}</TableCell>
                                <TableCell className="hidden sm:table-cell">
                                    <Badge variant={department.employees_count > 0 ? 'secondary' : 'outline'}>
                                        {department.employees_count} karyawan
                                    </Badge>
                                </TableCell>
                                <TableCell>
                                    <div className="flex justify-end gap-1">
                                        <IconButton label="Ubah" icon={PencilIcon} onClick={() => onEdit(department)} />
                                        <IconButton
                                            label="Hapus"
                                            icon={TrashIcon}
                                            iconClassName={department.can_delete ? 'text-destructive' : 'text-muted-foreground'}
                                            onClick={() => onDelete(department)}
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
