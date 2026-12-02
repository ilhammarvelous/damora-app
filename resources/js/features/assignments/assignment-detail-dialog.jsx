import { lazy, Suspense } from 'react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Skeleton } from '@/components/ui/skeleton';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { EMPLOYEE_STATUS_VARIANTS, PHASES } from '@/features/assignments/constants';
import { formatDateTime, formatTimeRange } from '@/lib/format';

const MapPicker = lazy(() => import('@/components/shared/map-picker'));

const noop = () => {};

export function AssignmentDetailDialog({ assignment, open, onOpenChange, onEdit, onCancel }) {
    if (!assignment) return null;

    const phase = PHASES[assignment.phase];

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-3xl">
                <DialogHeader>
                    <div className="flex items-center gap-2">
                        <DialogTitle>{assignment.title}</DialogTitle>
                        <Badge variant={phase.variant}>{phase.label}</Badge>
                    </div>
                    <DialogDescription>{formatTimeRange(assignment.start_at, assignment.end_at)}</DialogDescription>
                </DialogHeader>

                <div className="grid gap-4 md:grid-cols-2">
                    <div className="grid content-start gap-3 text-sm">
                        {assignment.description && (
                            <div>
                                <p className="font-medium">Deskripsi</p>
                                <p className="whitespace-pre-line text-muted-foreground">{assignment.description}</p>
                            </div>
                        )}
                        <div>
                            <p className="font-medium">Alamat</p>
                            <p className="text-muted-foreground">{assignment.address ?? '-'}</p>
                        </div>
                        <div>
                            <p className="font-medium">Titik dan radius absen</p>
                            <p className="font-mono text-xs text-muted-foreground">
                                {assignment.latitude.toFixed(6)}, {assignment.longitude.toFixed(6)} · radius {assignment.radius_m} m
                            </p>
                        </div>
                    </div>

                    <Suspense fallback={<Skeleton className="h-56 w-full rounded-lg" />}>
                        <MapPicker
                            latitude={assignment.latitude}
                            longitude={assignment.longitude}
                            radius={assignment.radius_m}
                            onChange={noop}
                            disabled
                            mapClassName="h-56"
                            scrollWheelZoom={false}
                        />
                    </Suspense>
                </div>

                <div className="grid gap-2">
                    <p className="text-sm font-medium">Sales ({assignment.counts.total})</p>
                    <div className="rounded-lg border">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Sales</TableHead>
                                    <TableHead>Status</TableHead>
                                    <TableHead className="hidden sm:table-cell">Tiba</TableHead>
                                    <TableHead className="hidden sm:table-cell">Selesai</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {assignment.employees.map((employee) => (
                                    <TableRow key={employee.id}>
                                        <TableCell>
                                            <div className="font-medium">{employee.full_name}</div>
                                            <div className="text-xs text-muted-foreground">{employee.employee_code}</div>
                                        </TableCell>
                                        <TableCell>
                                            <Badge variant={EMPLOYEE_STATUS_VARIANTS[employee.status]}>{employee.status_label}</Badge>
                                        </TableCell>
                                        <TableCell className="hidden whitespace-nowrap text-sm sm:table-cell">
                                            {formatDateTime(employee.arrived_at)}
                                        </TableCell>
                                        <TableCell className="hidden whitespace-nowrap text-sm sm:table-cell">
                                            {formatDateTime(employee.completed_at)}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                </div>

                <DialogFooter className="gap-2">
                    {assignment.can_cancel && (
                        <Button type="button" variant="outline" className="text-destructive" onClick={() => onCancel(assignment)}>
                            Batalkan penugasan
                        </Button>
                    )}
                    {assignment.can_edit && (
                        <Button type="button" variant="outline" onClick={() => onEdit(assignment)}>
                            Ubah
                        </Button>
                    )}
                    <Button type="button" onClick={() => onOpenChange(false)}>
                        Tutup
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
