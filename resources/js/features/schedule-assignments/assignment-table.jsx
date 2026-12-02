import { IconButton } from '@/components/shared/icon-button';
import { Badge } from '@/components/ui/badge';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { formatPeriod, PHASES } from '@/features/schedule-assignments/constants';
import { EndIcon, MoonIcon, TrashIcon, UserIcon, UsersIcon } from '@/lib/icons';

export function AssignmentTable({ assignments, emptyMessage, onEnd, onDelete }) {
    return (
        <div className="rounded-lg border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>Sasaran</TableHead>
                        <TableHead>Shift</TableHead>
                        <TableHead className="hidden md:table-cell">Periode</TableHead>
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
                            const isEmployee = assignment.target_type === 'employee';
                            const TargetIcon = isEmployee ? UserIcon : UsersIcon;

                            return (
                                <TableRow key={assignment.id}>
                                    <TableCell>
                                        <div className="flex items-center gap-3">
                                            <TargetIcon className="size-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                            <div className="min-w-0">
                                                <div className="truncate font-medium">{assignment.target_name}</div>
                                                <div className="truncate text-xs text-muted-foreground">
                                                    {isEmployee ? assignment.target_code : 'Kelompok'}
                                                </div>
                                            </div>
                                        </div>
                                    </TableCell>
                                    <TableCell>
                                        <div className="font-medium">{assignment.schedule_name}</div>
                                        <div className="flex items-center gap-1.5 text-xs tabular-nums text-muted-foreground">
                                            {assignment.clock_in_time} – {assignment.clock_out_time}
                                            {assignment.crosses_midnight && (
                                                <MoonIcon className="size-3" aria-label="Melewati tengah malam" />
                                            )}
                                        </div>
                                        <div className="mt-1 text-xs text-muted-foreground md:hidden">
                                            {formatPeriod(assignment.effective_from, assignment.effective_until)}
                                        </div>
                                    </TableCell>
                                    <TableCell className="hidden whitespace-nowrap tabular-nums md:table-cell">
                                        {formatPeriod(assignment.effective_from, assignment.effective_until)}
                                    </TableCell>
                                    <TableCell>
                                        <Badge variant={phase.variant}>{phase.label}</Badge>
                                    </TableCell>
                                    <TableCell>
                                        <div className="flex justify-end gap-1">
                                            {assignment.can_end && (
                                                <IconButton label="Akhiri" icon={EndIcon} onClick={() => onEnd(assignment)} />
                                            )}
                                            <IconButton
                                                label="Hapus"
                                                icon={TrashIcon}
                                                iconClassName="text-destructive"
                                                onClick={() => onDelete(assignment)}
                                            />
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
