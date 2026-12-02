import { useState } from 'react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';

/**
 * Pilihan sales (centang). Sales yang sudah absen terkunci: tidak bisa dikeluarkan.
 * options: [{ id, employee_code, full_name, is_active }]
 */
export function SalesPicker({ options, selected, onChange, lockedIds, disabled = false, error, max }) {
    const [query, setQuery] = useState('');
    const selectedSet = new Set(selected);

    const q = query.trim().toLowerCase();
    const visible = options.filter(
        (option) => q === '' || option.full_name.toLowerCase().includes(q) || option.employee_code.toLowerCase().includes(q),
    );

    // Karyawan nonaktif tidak bisa ditambahkan, tetapi yang sudah ditugaskan boleh tetap atau dikeluarkan
    const canToggle = (option) => !disabled && !lockedIds.has(option.id) && (option.is_active || selectedSet.has(option.id));
    const selectable = visible.filter((option) => canToggle(option) && option.is_active);
    const allVisibleSelected = selectable.length > 0 && selectable.every((option) => selectedSet.has(option.id));

    const toggle = (id, checked) => {
        if (checked && selected.length >= max && !selectedSet.has(id)) return;

        onChange(checked ? [...new Set([...selected, id])] : selected.filter((value) => value !== id));
    };

    const toggleVisible = () => {
        const ids = selectable.map((option) => option.id);

        if (allVisibleSelected) {
            onChange(selected.filter((id) => !ids.includes(id)));
        } else {
            onChange([...new Set([...selected, ...ids])].slice(0, max));
        }
    };

    return (
        <div className="grid gap-2">
            <div className="flex items-center justify-between gap-2">
                <Label>Sales yang ditugaskan</Label>
                <span className="text-sm text-muted-foreground">{selected.length} dipilih</span>
            </div>

            <div className="flex flex-col gap-2 sm:flex-row sm:items-center">
                <Input
                    value={query}
                    onChange={(e) => setQuery(e.target.value)}
                    placeholder="Cari nama atau kode sales..."
                    aria-label="Cari sales"
                />
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    className="shrink-0"
                    onClick={toggleVisible}
                    disabled={selectable.length === 0}
                >
                    {allVisibleSelected ? 'Batalkan yang tampil' : 'Pilih semua yang tampil'}
                </Button>
            </div>

            <div className="max-h-48 divide-y overflow-y-auto rounded-lg border">
                {visible.length === 0 ? (
                    <p className="p-4 text-center text-sm text-muted-foreground">
                        {options.length === 0
                            ? 'Belum ada sales lapangan aktif.'
                            : 'Tidak ada sales yang cocok dengan pencarian.'}
                    </p>
                ) : (
                    visible.map((option) => {
                        const toggleable = canToggle(option);
                        const locked = lockedIds.has(option.id);

                        return (
                            <div key={option.id} className="flex items-center gap-3 px-3 py-2">
                                <Checkbox
                                    id={`sales-${option.id}`}
                                    checked={selectedSet.has(option.id)}
                                    disabled={!toggleable}
                                    onCheckedChange={(checked) => toggle(option.id, checked === true)}
                                />
                                <Label
                                    htmlFor={`sales-${option.id}`}
                                    className={cn(
                                        'flex min-w-0 flex-1 items-center justify-between gap-2 font-normal',
                                        toggleable ? 'cursor-pointer' : 'cursor-not-allowed opacity-70',
                                    )}
                                >
                                    <span className="min-w-0">
                                        <span className="block truncate font-medium">{option.full_name}</span>
                                        <span className="block truncate text-xs text-muted-foreground">{option.employee_code}</span>
                                    </span>
                                    <span className="flex shrink-0 gap-1">
                                        {locked && <Badge variant="secondary">Sudah absen</Badge>}
                                        {!option.is_active && <Badge variant="outline">Nonaktif</Badge>}
                                    </span>
                                </Label>
                            </div>
                        );
                    })
                )}
            </div>

            {selected.length >= max && <p className="text-sm text-muted-foreground">Batas maksimal {max} sales tercapai.</p>}

            {error && (
                <p role="alert" className="text-sm text-destructive">
                    {error}
                </p>
            )}
        </div>
    );
}
