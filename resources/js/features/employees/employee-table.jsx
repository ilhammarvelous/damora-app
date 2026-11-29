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
import { formatDate } from '@/features/employees/constants';
import { EmployeeAvatar } from '@/features/employees/employee-avatar';
import { CameraIcon, KeyIcon, MoreIcon, PencilIcon, PowerIcon, PowerOffIcon } from '@/lib/icons';

export function EmployeeTable({ employees, emptyMessage, onEdit, onChangeFace, onResetPassword, onToggleStatus }) {
    return (
        <div className="rounded-lg border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>Karyawan</TableHead>
                        <TableHead className="hidden sm:table-cell">Kategori</TableHead>
                        <TableHead className="hidden lg:table-cell">Jabatan</TableHead>
                        <TableHead className="hidden xl:table-cell">Mulai bekerja</TableHead>
                        <TableHead className="hidden md:table-cell">Foto wajah</TableHead>
                        <TableHead>Status</TableHead>
                        <TableHead className="text-right">Aksi</TableHead>
                    </TableRow>
                </TableHeader>

                <TableBody>
                    {employees.length === 0 ? (
                        <TableRow>
                            <TableCell colSpan={7} className="h-24 text-center text-muted-foreground">
                                {emptyMessage}
                            </TableCell>
                        </TableRow>
                    ) : (
                        employees.map((employee) => (
                            <TableRow key={employee.id}>
                                <TableCell>
                                    <div className="flex items-center gap-3">
                                        <EmployeeAvatar employee={employee} className="size-13" />
                                        <div className="min-w-0">
                                            <div className="truncate font-medium">{employee.full_name}</div>
                                            <div className="truncate text-xs text-muted-foreground">
                                                {employee.employee_code} · {employee.email}
                                            </div>
                                        </div>
                                    </div>
                                </TableCell>
                                <TableCell className="hidden sm:table-cell bg">
                                    <Badge variant="outline">{employee.category_label}</Badge>
                                </TableCell>
                                <TableCell className="hidden lg:table-cell">{employee.job_title ?? '-'}</TableCell>
                                <TableCell className="hidden tabular-nums xl:table-cell">
                                    {formatDate(employee.start_date)}
                                </TableCell>
                                <TableCell className="hidden md:table-cell">
                                    {employee.has_face ? (
                                        <Badge variant="secondary">Terdaftar</Badge>
                                    ) : (
                                        <Badge variant="destructive">Belum ada</Badge>
                                    )}
                                </TableCell>
                                <TableCell>
                                    <StatusBadge active={employee.is_active} />
                                </TableCell>

                                <TableCell className="text-right">
                                    {/* modal={false} dan onCloseAutoFocus mencegah fokus dan klik tersangkut saat dialog dibuka dari menu */}
                                    <DropdownMenu modal={false}>
                                        <DropdownMenuTrigger asChild>
                                            <Button variant="ghost" size="icon" aria-label={`Aksi untuk ${employee.full_name}`}>
                                                <MoreIcon className="size-[18px]" />
                                            </Button>
                                        </DropdownMenuTrigger>
                                        <DropdownMenuContent align="end" onCloseAutoFocus={(event) => event.preventDefault()}>
                                            <DropdownMenuItem onSelect={() => onEdit(employee)}>
                                                <PencilIcon /> Ubah data
                                            </DropdownMenuItem>
                                            <DropdownMenuItem onSelect={() => onChangeFace(employee)}>
                                                <CameraIcon /> {employee.has_face ? 'Ganti foto wajah' : 'Unggah foto wajah'}
                                            </DropdownMenuItem>
                                            <DropdownMenuItem onSelect={() => onResetPassword(employee)}>
                                                <KeyIcon /> Kata sandi sementara baru
                                            </DropdownMenuItem>
                                            <DropdownMenuSeparator />
                                            <DropdownMenuItem
                                                onSelect={() => onToggleStatus(employee)}
                                                className={employee.is_active ? 'text-destructive focus:text-destructive' : ''}
                                            >
                                                {employee.is_active ? <PowerOffIcon /> : <PowerIcon />}
                                                {employee.is_active ? 'Nonaktifkan' : 'Aktifkan'}
                                            </DropdownMenuItem>
                                        </DropdownMenuContent>
                                    </DropdownMenu>
                                </TableCell>

                            </TableRow>
                        ))
                    )}
                </TableBody>
            </Table>
        </div>
    );
}
