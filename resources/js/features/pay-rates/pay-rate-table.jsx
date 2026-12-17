import { IconButton } from '@/components/shared/icon-button';
import { StatusBadge } from '@/components/shared/status-badge';
import { Badge } from '@/components/ui/badge';
import { Checkbox } from '@/components/ui/checkbox';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { formatDate, formatRupiah } from '@/lib/format';
import { HistoryIcon, PencilIcon } from '@/lib/icons';

export function PayRateTable({ employees, emptyMessage, selected, onToggle, onTogglePage, onSetRate, onHistory }) {
    const selectable = employees.filter((employee) => employee.is_active);
    const allChecked = selectable.length > 0 && selectable.every((employee) => selected.has(employee.id));
    const someChecked = selectable.some((employee) => selected.has(employee.id));

    return (
        <div className="rounded-lg border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead className="w-10">
                            <Checkbox
                                aria-label="Pilih semua karyawan aktif di halaman ini"
                                checked={allChecked ? true : someChecked ? 'indeterminate' : false}
                                disabled={selectable.length === 0}
                                onCheckedChange={onTogglePage}
                            />
                        </TableHead>
                        <TableHead>Karyawan</TableHead>
                        <TableHead>Gaji dasar</TableHead>
                        <TableHead className="hidden md:table-cell">Tarif lembur</TableHead>
                        <TableHead className="hidden lg:table-cell">Berlaku sejak</TableHead>
                        <TableHead className="text-right">Aksi</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {employees.length === 0 ? (
                        <TableRow>
                            <TableCell colSpan={6} className="h-24 text-center text-muted-foreground">
                                {emptyMessage}
                            </TableCell>
                        </TableRow>
                    ) : (
                        employees.map((employee) => {
                            const current = employee.current;

                            return (
                                <TableRow key={employee.id}>
                                    <TableCell>
                                        <Checkbox
                                            aria-label={`Pilih ${employee.full_name}`}
                                            checked={selected.has(employee.id)}
                                            disabled={!employee.is_active}
                                            onCheckedChange={() => onToggle(employee)}
                                        />
                                    </TableCell>
                                    <TableCell>
                                        <div className="flex items-center gap-2">
                                            <span className="font-medium">{employee.full_name}</span>
                                            {!employee.is_active && <StatusBadge active={false} />}
                                        </div>
                                        <div className="text-xs text-muted-foreground">
                                            {employee.employee_code} · {employee.category_label}
                                        </div>
                                    </TableCell>
                                    <TableCell>
                                        {current ? (
                                            <>
                                                <div className="font-medium tabular-nums">{formatRupiah(current.base_rate)}</div>
                                                <div className="text-xs text-muted-foreground">
                                                    {current.pay_method_label} (per {current.unit_label})
                                                </div>
                                            </>
                                        ) : employee.is_active ? (
                                            <Badge variant="destructive">Belum ada tarif</Badge>
                                        ) : (
                                            '-'
                                        )}
                                        {employee.upcoming && (
                                            <div className="mt-0.5 text-xs text-muted-foreground">
                                                Mulai {formatDate(employee.upcoming.effective_from)}: {formatRupiah(employee.upcoming.base_rate)}
                                            </div>
                                        )}
                                    </TableCell>
                                    <TableCell className="hidden tabular-nums md:table-cell">
                                        {current ? `${formatRupiah(current.overtime_rate_per_hour)} / jam` : '-'}
                                    </TableCell>
                                    <TableCell className="hidden whitespace-nowrap lg:table-cell">
                                        {current ? formatDate(current.effective_from) : '-'}
                                    </TableCell>
                                    <TableCell>
                                        <div className="flex justify-end gap-1">
                                            {employee.history.length > 0 && (
                                                <IconButton label="Riwayat tarif" icon={HistoryIcon} onClick={() => onHistory(employee)} />
                                            )}
                                            {employee.is_active && (
                                                <IconButton label="Atur tarif" icon={PencilIcon} onClick={() => onSetRate(employee)} />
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
