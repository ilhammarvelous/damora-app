import { useState } from 'react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { ChevronDownIcon, XIcon } from '@/lib/icons';
import { cn } from '@/lib/utils';

const SHOWN = 60;

export function EmployeeMultiSelect({ employees, value, onChange, max = 50, className }) {
    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState('');

    const byId = new Map(employees.map((employee) => [employee.id, employee]));
    const selected = value.map((id) => byId.get(id)).filter(Boolean);
    const q = query.trim().toLowerCase();
    const matches = (q === '' ? employees : employees.filter((e) => e.full_name.toLowerCase().includes(q) || e.employee_code.toLowerCase().includes(q))).slice(0, SHOWN);
    const full = value.length >= max;

    const toggle = (id, checked) => onChange(checked ? [...value, id] : value.filter((item) => item !== id));
    const remove = (event, id) => {
        event.stopPropagation();
        onChange(value.filter((item) => item !== id));
    };

    return (
        <Popover
            open={open}
            onOpenChange={(next) => {
                setOpen(next);
                if (!next) setQuery('');
            }}
        >
            <PopoverTrigger asChild>
                <div
                    role="combobox"
                    aria-expanded={open}
                    aria-label="Pilih karyawan"
                    tabIndex={0}
                    onKeyDown={(event) => {
                        if (event.key === 'Enter' || event.key === ' ') {
                            event.preventDefault();
                            setOpen(true);
                        }
                    }}
                    className={cn('flex min-h-8 w-full cursor-pointer flex-wrap items-center gap-1 rounded-md border bg-background px-2 py-1 text-xs', className)}
                >
                    {selected.length === 0 ? (
                        <span className="text-muted-foreground">Pilih Karyawan</span>
                    ) : (
                        selected.map((employee) => (
                            <Badge key={employee.id} variant="secondary" className="gap-1 px-1.5 py-0 text-[11px]">
                                {employee.full_name}
                                <button type="button" aria-label={`Hapus ${employee.full_name}`} onClick={(event) => remove(event, employee.id)} className="rounded hover:text-destructive">
                                    <XIcon className="size-3" />
                                </button>
                            </Badge>
                        ))
                    )}
                    <ChevronDownIcon className="ml-auto size-4 shrink-0 opacity-50" />
                </div>
            </PopoverTrigger>
            <PopoverContent align="start" className="w-(--radix-popover-trigger-width) min-w-64 p-2">
                <Input autoFocus value={query} onChange={(e) => setQuery(e.target.value)} placeholder="Cari nama atau ID karyawan..." aria-label="Cari karyawan" className="h-8 text-xs" />
                <div className="mt-2 max-h-56 overflow-y-auto" role="listbox" aria-multiselectable="true">
                    {matches.length === 0 ? (
                        <p className="p-3 text-center text-xs text-muted-foreground">Tidak ada karyawan yang cocok.</p>
                    ) : (
                        matches.map((employee) => {
                            const checked = value.includes(employee.id);

                            return (
                                <label key={employee.id} className={cn('flex cursor-pointer items-center gap-2 rounded-md px-2 py-1.5 text-xs hover:bg-accent', !checked && full && 'cursor-not-allowed opacity-50')}>
                                    <Checkbox checked={checked} disabled={!checked && full} onCheckedChange={(state) => toggle(employee.id, state === true)} />
                                    <span className="min-w-0">
                                        <span className="block truncate font-medium">{employee.full_name}</span>
                                        <span className="block truncate text-[11px] text-muted-foreground">{employee.employee_code}</span>
                                    </span>
                                </label>
                            );
                        })
                    )}
                </div>
                <div className="mt-2 flex items-center justify-between border-t pt-2">
                    <span className="text-[11px] text-muted-foreground">{full ? `Maksimal ${max} karyawan` : `${value.length} dipilih`}</span>
                    <Button type="button" size="sm" variant="ghost" className="h-7 text-xs" disabled={value.length === 0} onClick={() => onChange([])}>
                        Hapus semua
                    </Button>
                </div>
            </PopoverContent>
        </Popover>
    );
}
