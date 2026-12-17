import { IconButton } from '@/components/shared/icon-button';
import { Badge } from '@/components/ui/badge';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { describeOvertime, PHASES } from '@/features/payroll-settings/constants';
import { formatDate } from '@/lib/format';
import { TrashIcon } from '@/lib/icons';

export function OvertimeRuleTable({ rules, onDelete }) {
    return (
        <div className="rounded-lg border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>Berlaku mulai</TableHead>
                        <TableHead>Ketentuan</TableHead>
                        <TableHead>Status</TableHead>
                        <TableHead className="text-right">Aksi</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {rules.length === 0 ? (
                        <TableRow>
                            <TableCell colSpan={4} className="h-24 text-center text-muted-foreground">
                                Belum ada aturan lembur. Klik "Buat Versi Baru" untuk memulai.
                            </TableCell>
                        </TableRow>
                    ) : (
                        rules.map((rule) => {
                            const phase = PHASES[rule.phase];

                            return (
                                <TableRow key={rule.id}>
                                    <TableCell className="whitespace-nowrap font-medium">{formatDate(rule.effective_from)}</TableCell>
                                    <TableCell className="max-w-md text-sm">
                                        <div className="font-medium">{rule.rounding_mode_label}</div>
                                        <div className="text-muted-foreground">{describeOvertime(rule)}</div>
                                    </TableCell>
                                    <TableCell>
                                        <Badge variant={phase.variant}>{phase.label}</Badge>
                                    </TableCell>
                                    <TableCell>
                                        <div className="flex justify-end">
                                            {rule.can_delete && (
                                                <IconButton
                                                    label="Hapus versi"
                                                    icon={TrashIcon}
                                                    iconClassName="text-destructive"
                                                    onClick={() => onDelete(rule)}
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
