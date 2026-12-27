import { IconButton } from '@/components/shared/icon-button';
import { Badge } from '@/components/ui/badge';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { formatLongDate } from '@/lib/format';
import { PencilIcon, TrashIcon } from '@/lib/icons';

export function HolidayTable({ holidays, emptyMessage, onEdit, onDelete }) {
    return (
        <div className="rounded-lg border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead className="font-bold">Tanggal</TableHead>
                        <TableHead className="font-bold">Nama hari libur</TableHead>
                        <TableHead className="text-right font-bold">Aksi</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {holidays.length === 0 ? (
                        <TableRow>
                            <TableCell colSpan={3} className="h-24 text-center text-muted-foreground">
                                {emptyMessage}
                            </TableCell>
                        </TableRow>
                    ) : (
                        holidays.map((holiday) => (
                            <TableRow key={holiday.id}>
                                <TableCell className="whitespace-nowrap">
                                    <div className="flex items-center gap-2">
                                        <span className="font-medium">{formatLongDate(holiday.holiday_date)}</span>
                                        {holiday.weekday >= 6 && <Badge variant="outline">Akhir pekan</Badge>}
                                    </div>
                                </TableCell>
                                <TableCell>{holiday.name}</TableCell>
                                <TableCell>
                                    <div className="flex justify-end gap-1">
                                        <IconButton label="Ubah" icon={PencilIcon} onClick={() => onEdit(holiday)} />
                                        <IconButton
                                            label="Hapus"
                                            icon={TrashIcon}
                                            iconClassName="text-destructive"
                                            onClick={() => onDelete(holiday)}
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
