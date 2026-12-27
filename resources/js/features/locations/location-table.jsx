import { IconButton } from '@/components/shared/icon-button';
import { StatusBadge } from '@/components/shared/status-badge';
import { Badge } from '@/components/ui/badge';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { HomeIcon, PencilIcon, PowerIcon, PowerOffIcon, TrashIcon, UsersIcon } from '@/lib/icons';

export function LocationTable({ locations, from = 1, emptyMessage, onEmployees, onEdit, onToggleStatus, onDelete }) {
    return (
        <div className="rounded-lg border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead className="w-12 text-center font-bold">No</TableHead>
                        <TableHead className="font-bold">Nama</TableHead>
                        <TableHead className="hidden md:table-cell font-bold">Alamat</TableHead>
                        <TableHead className="hidden sm:table-cell font-bold">Radius</TableHead>
                        <TableHead className="hidden sm:table-cell font-bold">Karyawan</TableHead>
                        <TableHead className="font-bold">Status</TableHead>
                        <TableHead className="text-right font-bold">Aksi</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {locations.length === 0 ? (
                        <TableRow>
                            <TableCell colSpan={7} className="h-24 text-center text-muted-foreground">
                                {emptyMessage}
                            </TableCell>
                        </TableRow>
                    ) : (
                        locations.map((location, index) => (
                            <TableRow key={location.id}>
                                <TableCell className="text-center tabular-nums">{from + index}</TableCell>
                                <TableCell>
                                    <div className="font-medium">{location.name}</div>
                                    {location.gps_mode === 'fleksibel' ? (
                                        <Badge variant="outline" className="mt-0.5 gap-1">
                                            <HomeIcon className="size-3" />
                                            Fleksibel
                                        </Badge>
                                    ) : (
                                        <Badge variant="secondary" className="mt-0.5">
                                            Atur Lokasi
                                        </Badge>
                                    )}
                                </TableCell>
                                <TableCell className="hidden max-w-sm whitespace-normal break-words md:table-cell">
                                        {location.gps_mode === 'fleksibel' ? (
                                            <span className="text-muted-foreground">-</span>
                                        ) : (
                                            <>
                                                {location.landmark && (
                                                    <div className="text-xs leading-relaxed text-muted-foreground">{location.landmark}</div>
                                                )}
                                                <div className="text-sm leading-relaxed">{location.address ?? '-'}</div>
                                            </>
                                        )}
                                </TableCell>
                                <TableCell className="hidden tabular-nums sm:table-cell">
                                    {location.radius_m ? `${location.radius_m} meter` : '-'}
                                </TableCell>
                                <TableCell className="hidden sm:table-cell">
                                    <Badge variant={location.employees_count > 0 ? 'secondary' : 'outline'}>
                                        {location.employees_count} karyawan
                                    </Badge>
                                </TableCell>
                                <TableCell>
                                    <StatusBadge active={location.is_active} />
                                </TableCell>
                                <TableCell>
                                    <div className="flex justify-end gap-1">
                                        <IconButton label="Daftar karyawan" icon={UsersIcon} onClick={() => onEmployees(location)} />
                                        <IconButton label="Ubah" icon={PencilIcon} onClick={() => onEdit(location)} />
                                        <IconButton
                                            label={location.is_active ? 'Nonaktifkan' : 'Aktifkan'}
                                            icon={location.is_active ? PowerOffIcon : PowerIcon}
                                            onClick={() => onToggleStatus(location)}
                                        />
                                        <IconButton
                                            label="Hapus"
                                            icon={TrashIcon}
                                            iconClassName={location.can_delete ? 'text-destructive' : 'text-muted-foreground'}
                                            onClick={() => onDelete(location)}
                                        />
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
