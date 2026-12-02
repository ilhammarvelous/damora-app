import { IconButton } from '@/components/shared/icon-button';
import { Badge } from '@/components/ui/badge';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { PHASES } from '@/features/assignments/constants';
import { formatTimeRange } from '@/lib/format';
import { CancelIcon, EyeIcon, PencilIcon } from '@/lib/icons';

function SalesSummary({ assignment }) {
    const { counts, employees } = assignment;
    const names = employees.slice(0, 2).map((employee) => employee.full_name).join(', ');
    const rest = employees.length - 2;

    return (
        <div className="grid gap-1">
            <div className="flex flex-wrap items-center gap-1.5">
                <Badge variant="outline">{counts.total} sales</Badge>
                {counts.arrived > 0 && <Badge>{counts.arrived} tiba</Badge>}
                {counts.completed > 0 && <Badge variant="secondary">{counts.completed} selesai</Badge>}
                {counts.missed > 0 && <Badge variant="destructive">{counts.missed} terlewat</Badge>}
            </div>
            <p className="max-w-xs truncate text-xs text-muted-foreground">
                {names}
                {rest > 0 && ` dan ${rest} lainnya`}
            </p>
        </div>
    );
}

export function AssignmentTable({ assignments, emptyMessage, onDetail, onEdit, onCancel }) {
    return (
        <div className="rounded-lg border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>Penugasan</TableHead>
                        <TableHead className="hidden md:table-cell">Waktu</TableHead>
                        <TableHead className="hidden lg:table-cell">Sales</TableHead>
                        <TableHead>Status</TableHead>
                        <TableHead className="text-right">Aksi</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {assignments.length === 0 ? (
                        <TableRow>
                            <TableCell colSpan={5} className="h-24 text-center text-muted-foreground">
                                {emptyMessage}
                            </TableCell>
                        </TableRow>
                    ) : (
                        assignments.map((assignment) => {
                            const phase = PHASES[assignment.phase];

                            return (
                                <TableRow key={assignment.id}>
                                    <TableCell className="max-w-xs">
                                        <div className="truncate font-medium">{assignment.title}</div>
                                        {assignment.address && (
                                            <div className="truncate text-xs text-muted-foreground">{assignment.address}</div>
                                        )}
                                        <div className="mt-0.5 text-xs text-muted-foreground md:hidden">
                                            {formatTimeRange(assignment.start_at, assignment.end_at)}
                                        </div>
                                    </TableCell>
                                    <TableCell className="hidden whitespace-nowrap text-sm md:table-cell">
                                        {formatTimeRange(assignment.start_at, assignment.end_at)}
                                    </TableCell>
                                    <TableCell className="hidden lg:table-cell">
                                        <SalesSummary assignment={assignment} />
                                    </TableCell>
                                    <TableCell>
                                        <Badge variant={phase.variant}>{phase.label}</Badge>
                                    </TableCell>
                                    <TableCell>
                                        <div className="flex justify-end gap-1">
                                            <IconButton label="Lihat detail" icon={EyeIcon} onClick={() => onDetail(assignment)} />
                                            {assignment.can_edit && (
                                                <IconButton label="Ubah" icon={PencilIcon} onClick={() => onEdit(assignment)} />
                                            )}
                                            {assignment.can_cancel && (
                                                <IconButton
                                                    label="Batalkan"
                                                    icon={CancelIcon}
                                                    iconClassName="text-destructive"
                                                    onClick={() => onCancel(assignment)}
                                                />
                                            )}
                                        </div>
                                    </TableCell>
                                </TableRow>
                            );
                        })
                    )}
                </TableBody>
            </Table>
        </div>
    );
}
