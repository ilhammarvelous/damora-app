import { IconButton } from '@/components/shared/icon-button';
import { Badge } from '@/components/ui/badge';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { STATUS_STYLES } from '@/features/shift-submissions/constants';
import { formatDate } from '@/lib/format';
import { EyeIcon } from '@/lib/icons';
import { cn } from '@/lib/utils';

export function SubmissionTable({ submissions, from = 1, emptyMessage, onReview }) {
    return (
        <div className="rounded-lg border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead className="w-12 text-center font-bold">No</TableHead>
                        <TableHead className="font-bold">Kantor</TableHead>
                        <TableHead className="font-bold">Periode Mulai</TableHead>
                        <TableHead className="font-bold">Periode Selesai</TableHead>
                        <TableHead className="text-center font-bold">Manpower</TableHead>
                        <TableHead className="font-bold">Status</TableHead>
                        <TableHead className="text-right font-bold">Aksi</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {submissions.length === 0 ? (
                        <TableRow>
                            <TableCell colSpan={7} className="h-24 text-center text-muted-foreground">
                                {emptyMessage}
                            </TableCell>
                        </TableRow>
                    ) : (
                        submissions.map((submission, index) => (
                            <TableRow key={submission.id}>
                                <TableCell className="text-center tabular-nums">{from + index}</TableCell>
                                <TableCell>
                                    <div className="font-semibold">{submission.location_name ?? '-'}</div>
                                    <div className="text-xs text-muted-foreground">Diajukan oleh {submission.submitted_by ?? '-'}</div>
                                </TableCell>
                                <TableCell className="whitespace-nowrap">{formatDate(submission.start_date)}</TableCell>
                                <TableCell className="whitespace-nowrap">{formatDate(submission.end_date)}</TableCell>
                                <TableCell className="text-center">
                                    <Badge variant="outline" className="tabular-nums">
                                        {submission.manpower}
                                    </Badge>
                                </TableCell>
                                <TableCell>
                                    <Badge className={cn(STATUS_STYLES[submission.status])}>{submission.status_label}</Badge>
                                    {!submission.is_pending && (
                                        <div className="mt-1 max-w-56 text-xs text-muted-foreground">
                                            {submission.decided_by && <div className="truncate">oleh {submission.decided_by}</div>}
                                            {submission.decision_note && <div className="line-clamp-2">"{submission.decision_note}"</div>}
                                        </div>
                                    )}
                                </TableCell>
                                <TableCell>
                                    <div className="flex justify-end">
                                        <IconButton label="Tinjau pengajuan" icon={EyeIcon} onClick={() => onReview(submission)} />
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
