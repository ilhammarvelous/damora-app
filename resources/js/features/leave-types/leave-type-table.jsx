import { IconButton } from '@/components/shared/icon-button';
import { StatusBadge } from '@/components/shared/status-badge';
import { Badge } from '@/components/ui/badge';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { CATEGORY_VARIANTS, formatDays } from '@/features/leave-requests/constants';
import { PaperclipIcon, PencilIcon, PowerIcon, PowerOffIcon } from '@/lib/icons';

export function LeaveTypeTable({ leaveTypes, emptyMessage, onEdit, onToggleStatus }) {
    return (
        <div className="rounded-lg border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>Nama</TableHead>
                        <TableHead className="hidden sm:table-cell">Kategori</TableHead>
                        <TableHead>Kuota</TableHead>
                        <TableHead className="hidden md:table-cell">Aturan</TableHead>
                        <TableHead className="hidden lg:table-cell">Dipakai</TableHead>
                        <TableHead>Status</TableHead>
                        <TableHead className="text-right">Aksi</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {leaveTypes.length === 0 ? (
                        <TableRow>
                            <TableCell colSpan={7} className="h-24 text-center text-muted-foreground">
                                {emptyMessage}
                            </TableCell>
                        </TableRow>
                    ) : (
                        leaveTypes.map((type) => (
                            <TableRow key={type.id}>
                                <TableCell className="font-medium">
                                    {type.name}
                                    <div className="mt-0.5 sm:hidden">
                                        <Badge variant={CATEGORY_VARIANTS[type.category]}>{type.category_label}</Badge>
                                    </div>
                                </TableCell>
                                <TableCell className="hidden sm:table-cell">
                                    <Badge variant={CATEGORY_VARIANTS[type.category]}>{type.category_label}</Badge>
                                </TableCell>
                                <TableCell className="whitespace-nowrap text-sm">
                                    {type.counts_toward_quota ? (
                                        `${formatDays(type.monthly_quota_days)} per bulan`
                                    ) : (
                                        <span className="text-muted-foreground">Tidak dihitung</span>
                                    )}
                                </TableCell>
                                <TableCell className="hidden md:table-cell">
                                    <div className="flex flex-wrap items-center gap-1.5">
                                        <Badge variant={type.is_paid ? 'secondary' : 'outline'}>
                                            {type.is_paid ? 'Berbayar' : 'Tidak berbayar'}
                                        </Badge>
                                        {type.requires_attachment && (
                                            <Badge variant="outline" className="gap-1">
                                                <PaperclipIcon className="size-3" />
                                                Wajib lampiran
                                            </Badge>
                                        )}
                                    </div>
                                </TableCell>
                                <TableCell className="hidden tabular-nums lg:table-cell">
                                    {type.requests_count > 0 ? `${type.requests_count} pengajuan` : '-'}
                                </TableCell>
                                <TableCell>
                                    <StatusBadge active={type.is_active} />
                                </TableCell>
                                <TableCell>
                                    <div className="flex justify-end gap-1">
                                        <IconButton label="Ubah" icon={PencilIcon} onClick={() => onEdit(type)} />
                                        <IconButton
                                            label={type.is_active ? 'Nonaktifkan' : 'Aktifkan'}
                                            icon={type.is_active ? PowerOffIcon : PowerIcon}
                                            iconClassName={type.is_active ? 'text-destructive' : ''}
                                            onClick={() => onToggleStatus(type)}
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
