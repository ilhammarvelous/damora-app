import { IconButton } from '@/components/shared/icon-button';
import { Badge } from '@/components/ui/badge';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { TYPE_BADGE } from '@/features/work-schedules/constants';
import { PencilIcon, TrashIcon, UsersIcon } from '@/lib/icons';
import { cn } from '@/lib/utils';

export function WorkScheduleTable({ schedules, from = 1, emptyMessage, onEmployees, onEdit, onDelete }) {
    return (
        <div className="rounded-lg border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead className="w-12 text-center font-bold">No</TableHead>
                        <TableHead className="font-bold">Nama</TableHead>
                        <TableHead className="font-bold">Total Jam</TableHead>
                        <TableHead className="font-bold">Status</TableHead>
                        <TableHead className="hidden sm:table-cell font-bold">Karyawan</TableHead>
                        <TableHead className="text-right font-bold">Aksi</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {schedules.length === 0 ? (
                        <TableRow>
                            <TableCell colSpan={6} className="h-24 text-center text-muted-foreground">
                                {emptyMessage}
                            </TableCell>
                        </TableRow>
                    ) : (
                        schedules.map((schedule, index) => {
                            const hours = schedule.type === 'shift' ? schedule.days[0] : null;

                            return (
                                <TableRow key={schedule.id}>
                                    <TableCell className="text-center tabular-nums">{from + index}</TableCell>
                                    <TableCell>
                                        <div className="font-medium uppercase">{schedule.name}</div>
                                        {hours && (
                                            <div className="text-xs tabular-nums text-muted-foreground">
                                                {hours.start_time} - {hours.end_time}
                                            </div>
                                        )}
                                    </TableCell>
                                    <TableCell>
                                        <span className="font-medium text-primary">{schedule.total_label}</span>{' '}
                                        <span className="text-xs text-muted-foreground">{schedule.total_unit}</span>
                                    </TableCell>
                                    <TableCell>
                                        <Badge className={cn(TYPE_BADGE[schedule.type])}>{schedule.type_label}</Badge>
                                    </TableCell>
                                    <TableCell className="hidden sm:table-cell">
                                        <Badge variant={schedule.employees_count > 0 ? 'secondary' : 'outline'}>
                                            {schedule.employees_count} karyawan
                                        </Badge>
                                    </TableCell>
                                    <TableCell>
                                        <div className="flex justify-end gap-1">
                                            <IconButton label="Daftar karyawan" icon={UsersIcon} onClick={() => onEmployees(schedule)} />
                                            <IconButton label="Ubah" icon={PencilIcon} onClick={() => onEdit(schedule)} />
                                            <IconButton
                                                label="Hapus"
                                                icon={TrashIcon}
                                                iconClassName={schedule.can_delete ? 'text-destructive' : 'text-muted-foreground'}
                                                onClick={() => onDelete(schedule)}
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
