import { IconButton } from '@/components/shared/icon-button';
import { Badge } from '@/components/ui/badge';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { EmployeeAvatar } from '@/features/employees/employee-avatar';
import { STATUS_STYLES } from '@/features/overtime/constants';
import { formatDate } from '@/lib/format';
import { EyeIcon, PaperclipIcon, TrashIcon } from '@/lib/icons';
import { cn } from '@/lib/utils';

export function OvertimeTable({ records, from = 1, emptyMessage, onReview, onDelete }) {
    return (
        <Table>
            <TableHeader>
                <TableRow>
                    <TableHead className="w-12 text-center font-bold">No</TableHead>
                    <TableHead className="font-bold">Tgl / No. Lembur</TableHead>
                    <TableHead className="font-bold">Nama Karyawan</TableHead>
                    <TableHead className="font-bold">Jam Mulai</TableHead>
                    <TableHead className="font-bold">Jam Selesai</TableHead>
                    <TableHead className="hidden lg:table-cell font-bold">Alasan / Tugas</TableHead>
                    <TableHead className="font-bold">Status</TableHead>
                    <TableHead className="text-right font-bold">Aksi</TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                {records.length === 0 ? (
                    <TableRow>
                        <TableCell colSpan={8} className="h-28 text-center text-muted-foreground">
                            {emptyMessage}
                        </TableCell>
                    </TableRow>
                ) : (
                    records.map((record, index) => (
                        <TableRow key={record.id}>
                            <TableCell className="text-center tabular-nums">{from + index}</TableCell>
                            <TableCell className="whitespace-nowrap">
                                <div className="font-medium">{formatDate(record.date)}</div>
                                <div className="font-mono text-xs text-muted-foreground">{record.number}</div>
                            </TableCell>
                            <TableCell>
                                <div className="flex items-center gap-2">
                                    <EmployeeAvatar employee={record.employee} className="size-9" />
                                    <div className="min-w-0">
                                        <div className="truncate font-semibold">{record.employee?.full_name ?? '-'}</div>
                                        <div className="truncate text-xs text-muted-foreground">{record.employee?.employee_code}</div>
                                    </div>
                                </div>
                            </TableCell>
                            <TableCell className="whitespace-nowrap font-medium tabular-nums">{record.start_time}</TableCell>
                            <TableCell className="whitespace-nowrap">
                                <div className="font-medium tabular-nums">{record.end_time}</div>
                                {record.end_date && <div className="text-xs text-muted-foreground">+1 hari ({formatDate(record.end_date)})</div>}
                                <Badge variant="outline" className="mt-1 tabular-nums">
                                    {record.duration_label}
                                </Badge>
                            </TableCell>
                            <TableCell className="hidden max-w-xs lg:table-cell">
                                <span className="line-clamp-2 text-sm text-muted-foreground">{record.reason}</span>
                            </TableCell>
                            <TableCell>
                                <Badge className={cn(STATUS_STYLES[record.status])}>{record.status_label}</Badge>
                                {record.decision_note && <div className="mt-1 line-clamp-2 max-w-40 text-xs text-muted-foreground">"{record.decision_note}"</div>}
                            </TableCell>
                            <TableCell>
                                <div className="flex justify-end gap-1">
                                    <IconButton label="Tinjau" icon={EyeIcon} onClick={() => onReview(record)} />
                                    {record.attachment_url && (
                                        <IconButton label="Buka lampiran" icon={PaperclipIcon} onClick={() => window.open(record.attachment_url, '_blank', 'noopener')} />
                                    )}
                                    {record.can_delete && <IconButton label="Hapus" icon={TrashIcon} iconClassName="text-destructive" onClick={() => onDelete(record)} />}
                                </div>
                            </TableCell>
                        </TableRow>
                    ))
                )}
            </TableBody>
        </Table>
    );
}
