import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { groupRoutes } from '@/features/employee-groups/routes';
import { SpinnerIcon } from '@/lib/icons';
import { cn } from '@/lib/utils';

export function GroupMembersDialog({ group, open, onOpenChange, employeeOptions }) {
    const [selected, setSelected] = useState([]);
    const [query, setQuery] = useState('');
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState('');

    // Setiap dialog dibuka: mulai dari anggota saat ini
    useEffect(() => {
        if (!open || !group) return;

        setSelected(group.member_ids);
        setQuery('');
        setError('');
    }, [open, group?.id]);

    if (!group) return null;

    const memberSet = new Set(group.member_ids);
    const selectedSet = new Set(selected);

    // Karyawan nonaktif tidak bisa ditambahkan, tetapi yang sudah menjadi anggota boleh tetap atau dikeluarkan
    const canToggle = (employee) => employee.is_active || memberSet.has(employee.id);

    const q = query.trim().toLowerCase();
    const visible = employeeOptions.filter(
        (employee) =>
            q === '' || employee.full_name.toLowerCase().includes(q) || employee.employee_code.toLowerCase().includes(q),
    );
    const selectable = visible.filter(canToggle);
    const allVisibleSelected = selectable.length > 0 && selectable.every((employee) => selectedSet.has(employee.id));

    const changed = selected.length !== group.member_ids.length || selected.some((id) => !memberSet.has(id));

    const toggle = (id, checked) =>
        setSelected((current) => (checked ? [...new Set([...current, id])] : current.filter((value) => value !== id)));

    const toggleVisible = () => {
        const ids = selectable.map((employee) => employee.id);

        setSelected((current) =>
            allVisibleSelected ? current.filter((id) => !ids.includes(id)) : [...new Set([...current, ...ids])],
        );
    };

    const submit = (event) => {
        event.preventDefault();

        router.put(
            groupRoutes.members(group.id),
            { employee_ids: selected },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onError: (errors) => setError(Object.values(errors)[0] ?? 'Terjadi kesalahan. Coba lagi.'),
                onSuccess: () => onOpenChange(false),
            },
        );
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Kelola anggota: {group.name}</DialogTitle>
                    <DialogDescription>
                        Centang karyawan yang menjadi anggota kelompok ini. Karyawan nonaktif tidak bisa ditambahkan,
                        tetapi yang sudah menjadi anggota boleh tetap atau dikeluarkan.
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} className="grid gap-3">
                    <div className="flex flex-col gap-2 sm:flex-row sm:items-center">
                        <Input
                            value={query}
                            onChange={(e) => setQuery(e.target.value)}
                            placeholder="Cari nama atau kode karyawan..."
                            aria-label="Cari karyawan"
                        />
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            className="shrink-0"
                            onClick={toggleVisible}
                            disabled={selectable.length === 0 || processing}
                        >
                            {allVisibleSelected ? 'Batalkan yang tampil' : 'Pilih semua yang tampil'}
                        </Button>
                    </div>

                    <div className="max-h-72 divide-y overflow-y-auto rounded-lg border">
                        {visible.length === 0 ? (
                            <p className="p-6 text-center text-sm text-muted-foreground">
                                {employeeOptions.length === 0
                                    ? 'Belum ada karyawan. Tambahkan karyawan terlebih dahulu.'
                                    : 'Tidak ada karyawan yang cocok dengan pencarian.'}
                            </p>
                        ) : (
                            visible.map((employee) => {
                                const toggleable = canToggle(employee);

                                return (
                                    <div key={employee.id} className="flex items-center gap-3 px-3 py-2">
                                        <Checkbox
                                            id={`member-${employee.id}`}
                                            checked={selectedSet.has(employee.id)}
                                            disabled={!toggleable || processing}
                                            onCheckedChange={(checked) => toggle(employee.id, checked === true)}
                                        />
                                        <Label
                                            htmlFor={`member-${employee.id}`}
                                            className={cn(
                                                'flex min-w-0 flex-1 items-center justify-between gap-2 font-normal',
                                                toggleable ? 'cursor-pointer' : 'cursor-not-allowed opacity-60',
                                            )}
                                        >
                                            <span className="min-w-0">
                                                <span className="block truncate font-medium">{employee.full_name}</span>
                                                <span className="block truncate text-xs text-muted-foreground">
                                                    {employee.employee_code} · {employee.category_label}
                                                </span>
                                            </span>
                                            {!employee.is_active && <Badge variant="secondary">Nonaktif</Badge>}
                                        </Label>
                                    </div>
                                );
                            })
                        )}
                    </div>

                    {error && (
                        <p role="alert" className="text-sm text-destructive">
                            {error}
                        </p>
                    )}

                    <DialogFooter className="gap-2 sm:items-center sm:justify-between">
                        <p className="text-sm text-muted-foreground">{selected.length} karyawan dipilih</p>
                        <div className="flex flex-col-reverse gap-2 sm:flex-row">
                            <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
                                Batal
                            </Button>
                            <Button type="submit" disabled={processing || !changed}>
                                {processing && <SpinnerIcon className="animate-spin" />}
                                Simpan anggota
                            </Button>
                        </div>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
