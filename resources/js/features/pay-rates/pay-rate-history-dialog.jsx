import { IconButton } from '@/components/shared/icon-button';
import { Badge } from '@/components/ui/badge';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Button } from '@/components/ui/button';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { formatDate, formatRupiah } from '@/lib/format';
import { TrashIcon } from '@/lib/icons';

export function PayRateHistoryDialog({ employee, open, onOpenChange, onDelete }) {
    if (!employee) return null;

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>Riwayat tarif gaji</DialogTitle>
                    <DialogDescription>
                        {employee.full_name} ({employee.employee_code}). Hanya tarif terakhir yang bisa dihapus, untuk memperbaiki
                        kesalahan.
                    </DialogDescription>
                </DialogHeader>

                <div className="rounded-lg border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Periode</TableHead>
                                <TableHead>Gaji dasar</TableHead>
                                <TableHead className="hidden sm:table-cell">Lembur / jam</TableHead>
                                <TableHead className="text-right">Aksi</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {employee.history.map((rate) => (
                                <TableRow key={rate.id}>
                                    <TableCell className="whitespace-nowrap text-sm">
                                        {formatDate(rate.effective_from)} – {rate.effective_until ? formatDate(rate.effective_until) : 'seterusnya'}
                                        <div className="mt-0.5 flex gap-1">
                                            {employee.current?.id === rate.id && <Badge>Berlaku</Badge>}
                                            {employee.upcoming?.id === rate.id && <Badge variant="secondary">Akan datang</Badge>}
                                        </div>
                                    </TableCell>
                                    <TableCell className="tabular-nums">
                                        {formatRupiah(rate.base_rate)}
                                        <div className="text-xs text-muted-foreground">
                                            {rate.pay_method_label} (per {rate.unit_label})
                                        </div>
                                    </TableCell>
                                    <TableCell className="hidden tabular-nums sm:table-cell">
                                        {formatRupiah(rate.overtime_rate_per_hour)}
                                    </TableCell>
                                    <TableCell>
                                        <div className="flex justify-end">
                                            {rate.can_delete && (
                                                <IconButton
                                                    label="Hapus tarif terakhir"
                                                    icon={TrashIcon}
                                                    iconClassName="text-destructive"
                                                    onClick={() => onDelete(rate, employee)}
                                                />
                                            )}
                                        </div>
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>

                <DialogFooter>
                    <Button type="button" onClick={() => onOpenChange(false)}>
                        Tutup
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
