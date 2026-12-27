import { StatusBadge } from '@/components/shared/status-badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { IconButton } from '@/components/shared/icon-button';
import { EmployeeAvatar } from '@/features/employees/employee-avatar';
import { formatDate } from '@/lib/format';
import { KeyIcon, MoreIcon, PencilIcon, PowerIcon, PowerOffIcon, ScheduleIcon, TrashIcon } from '@/lib/icons';

function ContractCell({ employee }) {
    if (!employee.contract_end_date) return <span className="text-muted-foreground">-</span>;

    return (
        <div className="grid gap-1">
            <span className="whitespace-nowrap text-sm">{formatDate(employee.contract_end_date)}</span>
            {employee.contract_state === 'berakhir' && <Badge variant="destructive">Sudah berakhir</Badge>}
            {employee.contract_state === 'akan_berakhir' && <Badge variant="secondary">Segera berakhir</Badge>}
        </div>
    );
}

export function EmployeeTable({ employees, from = 1, emptyMessage, onSchedule, onEdit, onToggleStatus, onResetPassword, onDelete }) {
    return (
        <div className="rounded-lg border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead className="w-12 text-center font-bold">No</TableHead>
                        <TableHead className="font-bold">Karyawan</TableHead>
                        <TableHead className="hidden md:table-cell font-bold">Kontak</TableHead>
                        <TableHead className="hidden lg:table-cell font-bold">Tanggal Berakhir Kontrak</TableHead>
                        <TableHead className="text-right font-bold">Aksi</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {employees.length === 0 ? (
                        <TableRow>
                            <TableCell colSpan={5} className="h-24 text-center text-muted-foreground">
                                {emptyMessage}
                            </TableCell>
                        </TableRow>
                    ) : (
                        employees.map((employee, index) => (
                            <TableRow key={employee.id}>
                                <TableCell className="text-center tabular-nums">{from + index}</TableCell>
                                <TableCell>
                                    <div className="flex items-center gap-3">
                                        <EmployeeAvatar employee={employee} className="size-12" />
                                        <div className="min-w-0">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <span className="truncate font-medium">{employee.full_name}</span>
                                                {!employee.is_active && <StatusBadge active={false} />}
                                            </div>
                                            <div className="truncate text-xs text-muted-foreground">
                                                {employee.employee_code}
                                                {employee.position_name && ` · ${employee.position_name}`}
                                                {employee.employment_status_name && ` · ${employee.employment_status_name}`}
                                            </div>
                                            <div className="mt-0.5 truncate text-xs text-muted-foreground md:hidden">{employee.phone}</div>
                                        </div>
                                    </div>
                                </TableCell>
                                <TableCell className="hidden md:table-cell">
                                    <div className="text-sm">{employee.phone ?? '-'}</div>
                                    {employee.email && (
                                        <a href={`mailto:${employee.email}`} className="text-sm text-primary hover:underline">
                                            {employee.email}
                                        </a>
                                    )}
                                </TableCell>
                                <TableCell className="hidden lg:table-cell">
                                    <ContractCell employee={employee} />
                                </TableCell>
                                <TableCell>
                                    <div className="flex justify-end gap-1">
                                        <IconButton label="Jadwal kerja & kantor" icon={ScheduleIcon} onClick={() => onSchedule(employee)} />
                                        <IconButton
                                            label={employee.is_active ? 'Nonaktifkan' : 'Aktifkan'}
                                            icon={employee.is_active ? PowerOffIcon : PowerIcon}
                                            iconClassName={employee.is_active ? 'text-destructive' : ''}
                                            onClick={() => onToggleStatus(employee)}
                                        />
                                        <IconButton label="Ubah" icon={PencilIcon} onClick={() => onEdit(employee)} />

                                        {/* modal={false} dan onCloseAutoFocus mencegah fokus dan klik tersangkut saat dialog dibuka dari menu */}
                                        <DropdownMenu modal={false}>
                                            <DropdownMenuTrigger asChild>
                                                <Button variant="ghost" size="icon" aria-label={`Aksi lain untuk ${employee.full_name}`}>
                                                    <MoreIcon className="size-[18px]" />
                                                </Button>
                                            </DropdownMenuTrigger>
                                            <DropdownMenuContent align="end" onCloseAutoFocus={(event) => event.preventDefault()}>
                                                <DropdownMenuItem onSelect={() => onResetPassword(employee)}>
                                                    <KeyIcon /> Kata sandi sementara baru
                                                </DropdownMenuItem>
                                                {!employee.is_active && (
                                                    <>
                                                        <DropdownMenuSeparator />
                                                        <DropdownMenuItem
                                                            onSelect={() => onDelete(employee)}
                                                            className="text-destructive focus:text-destructive"
                                                        >
                                                            <TrashIcon /> Hapus
                                                        </DropdownMenuItem>
                                                    </>
                                                )}
                                            </DropdownMenuContent>
                                        </DropdownMenu>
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
