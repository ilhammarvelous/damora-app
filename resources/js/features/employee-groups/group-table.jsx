import { IconButton } from '@/components/shared/icon-button';
import { Badge } from '@/components/ui/badge';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { PencilIcon, TrashIcon, UsersIcon } from '@/lib/icons';

export function GroupTable({ groups, emptyMessage, onEdit, onManageMembers, onDelete }) {
    return (
        <div className="rounded-lg border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>Nama kelompok</TableHead>
                        <TableHead>Anggota</TableHead>
                        <TableHead className="hidden sm:table-cell">Penerapan shift</TableHead>
                        <TableHead className="text-right">Aksi</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {groups.length === 0 ? (
                        <TableRow>
                            <TableCell colSpan={4} className="h-24 text-center text-muted-foreground">
                                {emptyMessage}
                            </TableCell>
                        </TableRow>
                    ) : (
                        groups.map((group) => (
                            <TableRow key={group.id}>
                                <TableCell className="font-medium">{group.name}</TableCell>
                                <TableCell>
                                    <Badge variant={group.members_count > 0 ? 'secondary' : 'outline'}>
                                        {group.members_count} karyawan
                                    </Badge>
                                </TableCell>
                                <TableCell className="hidden tabular-nums sm:table-cell">
                                    {group.assignments_count > 0 ? `${group.assignments_count} penerapan` : '-'}
                                </TableCell>
                                <TableCell>
                                    <div className="flex justify-end gap-1">
                                        <IconButton label="Kelola anggota" icon={UsersIcon} onClick={() => onManageMembers(group)} />
                                        <IconButton label="Ubah nama" icon={PencilIcon} onClick={() => onEdit(group)} />
                                        <IconButton
                                            label="Hapus"
                                            icon={TrashIcon}
                                            iconClassName={group.can_delete ? 'text-destructive' : 'text-muted-foreground'}
                                            onClick={() => onDelete(group)}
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
