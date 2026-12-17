import { IconButton } from '@/components/shared/icon-button';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { describeDeduction, PHASES, TYPE_DESCRIPTIONS } from '@/features/payroll-settings/constants';
import { formatDate } from '@/lib/format';
import { PlusIcon, TrashIcon } from '@/lib/icons';

export function DeductionRuleSection({ type, rules, onCreate, onDelete }) {
    const current = rules.find((rule) => rule.phase === 'berlaku');

    return (
        <section className="grid gap-3">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="grid gap-1">
                    <div className="flex items-center gap-2">
                        <h2 className="text-lg font-semibold">{type.label}</h2>
                        {current ? (
                            <Badge variant={current.is_active ? 'default' : 'outline'}>
                                {current.is_active ? 'Aktif' : 'Tidak ada potongan'}
                            </Badge>
                        ) : (
                            <Badge variant="outline">Belum diatur</Badge>
                        )}
                    </div>
                    <p className="text-sm text-muted-foreground">{TYPE_DESCRIPTIONS[type.value]}</p>
                </div>
                <Button variant="outline" size="sm" onClick={() => onCreate(type.value)}>
                    <PlusIcon />
                    Buat versi baru
                </Button>
            </div>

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
                                <TableCell colSpan={4} className="h-20 text-center text-muted-foreground">
                                    Belum ada aturan. Potongan ini tidak dihitung.
                                </TableCell>
                            </TableRow>
                        ) : (
                            rules.map((rule) => {
                                const phase = PHASES[rule.phase];

                                return (
                                    <TableRow key={rule.id}>
                                        <TableCell className="whitespace-nowrap font-medium">{formatDate(rule.effective_from)}</TableCell>
                                        <TableCell className="max-w-md text-sm text-muted-foreground">{describeDeduction(rule)}</TableCell>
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
        </section>
    );
}
