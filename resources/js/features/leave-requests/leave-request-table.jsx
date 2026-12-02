import { IconButton } from '@/components/shared/icon-button';
import { Badge } from '@/components/ui/badge';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { CATEGORY_VARIANTS, formatDays, STATUS_VARIANTS } from '@/features/leave-requests/constants';
import { formatDateRange } from '@/lib/format';
import { CancelIcon, CheckIcon, EyeIcon, PaperclipIcon, RejectIcon } from '@/lib/icons';

export function LeaveRequestTable({ leaveRequests, emptyMessage, onDetail, onApprove, onReject, onCancel }) {
    return (
        <div className="rounded-lg border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>Karyawan</TableHead>
                        <TableHead className="hidden md:table-cell">Jenis</TableHead>
                        <TableHead>Tanggal</TableHead>
                        <TableHead className="hidden sm:table-cell">Hari kerja</TableHead>
                        <TableHead>Status</TableHead>
                        <TableHead className="text-right">Aksi</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {leaveRequests.length === 0 ? (
                        <TableRow>
                            <TableCell colSpan={6} className="h-24 text-center text-muted-foreground">
                                {emptyMessage}
                            </TableCell>
                        </TableRow>
                    ) : (
                        leaveRequests.map((leave) => (
                            <TableRow key={leave.id}>
                                <TableCell>
                                    <div className="flex items-center gap-1.5 font-medium">
                                        <span className="truncate">{leave.employee?.full_name ?? '-'}</span>
                                        {leave.attachment && (
                                            <PaperclipIcon className="size-3.5 shrink-0 text-muted-foreground" aria-label="Ada lampiran" />
                                        )}
                                    </div>
                                    <div className="text-xs text-muted-foreground">{leave.employee?.employee_code}</div>
                                    <div className="mt-0.5 md:hidden">
                                        <Badge variant={CATEGORY_VARIANTS[leave.leave_type?.category]}>{leave.leave_type?.name}</Badge>
                                    </div>
                                </TableCell>
                                <TableCell className="hidden md:table-cell">
                                    <Badge variant={CATEGORY_VARIANTS[leave.leave_type?.category]}>{leave.leave_type?.name}</Badge>
                                </TableCell>
                                <TableCell className="whitespace-nowrap text-sm">
                                    {formatDateRange(leave.start_date, leave.end_date)}
                                </TableCell>
                                <TableCell className="hidden whitespace-nowrap tabular-nums sm:table-cell">
                                    {formatDays(leave.total_days)}
                                </TableCell>
                                <TableCell>
                                    <Badge variant={STATUS_VARIANTS[leave.status]}>{leave.status_label}</Badge>
                                    {leave.requested_by_self && leave.status === 'menunggu' && (
                                        <div className="mt-0.5 text-xs text-muted-foreground">Diajukan karyawan</div>
                                    )}
                                </TableCell>
                                <TableCell>
                                    <div className="flex justify-end gap-1">
                                        <IconButton label="Lihat detail" icon={EyeIcon} onClick={() => onDetail(leave)} />
                                        {leave.can_decide && (
                                            <>
                                                <IconButton label="Setujui" icon={CheckIcon} onClick={() => onApprove(leave)} />
                                                <IconButton
                                                    label="Tolak"
                                                    icon={RejectIcon}
                                                    iconClassName="text-destructive"
                                                    onClick={() => onReject(leave)}
                                                />
                                            </>
                                        )}
                                        {leave.can_cancel && !leave.can_decide && (
                                            <IconButton
                                                label="Batalkan"
                                                icon={CancelIcon}
                                                iconClassName="text-destructive"
                                                onClick={() => onCancel(leave)}
                                            />
                                        )}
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
