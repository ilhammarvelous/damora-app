import { useState } from 'react';

import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { ChevronDownIcon } from '@/lib/icons';
import { cn } from '@/lib/utils';

const SHOWN = 50;

export function EmployeePicker({ id, employees, value, onChange, invalid = false }) {
    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState('');

    const selected = employees.find((employee) => employee.id === value);
    const q = query.trim().toLowerCase();
    const matches = q === '' ? employees : employees.filter((e) => e.full_name.toLowerCase().includes(q) || e.employee_code.toLowerCase().includes(q));
    const shown = matches.slice(0, SHOWN);

    return (
        <Popover
            open={open}
            onOpenChange={(next) => {
                setOpen(next);
                if (!next) setQuery('');
            }}
        >
            <PopoverTrigger asChild>
                <Button
                    id={id}
                    type="button"
                    variant="outline"
                    role="combobox"
                    aria-expanded={open}
                    aria-invalid={invalid}
                    className={cn('w-full justify-between font-normal', invalid && 'border-destructive', !selected && 'text-muted-foreground')}
                >
                    <span className="truncate">{selected ? `${selected.full_name} (${selected.employee_code})` : 'Pilih karyawan'}</span>
                    <ChevronDownIcon className="size-4 shrink-0 opacity-50" />
                </Button>
            </PopoverTrigger>
            <PopoverContent align="start" className="w-(--radix-popover-trigger-width) p-2">
                <Input autoFocus value={query} onChange={(e) => setQuery(e.target.value)} placeholder="Cari nama atau ID karyawan..." aria-label="Cari karyawan" />
                <div className="mt-2 max-h-56 overflow-y-auto" role="listbox">
                    {shown.length === 0 ? (
                        <p className="p-3 text-center text-sm text-muted-foreground">Tidak ada karyawan yang cocok.</p>
                    ) : (
                        shown.map((employee) => (
                            <button
                                key={employee.id}
                                type="button"
                                role="option"
                                aria-selected={employee.id === value}
                                onClick={() => {
                                    onChange(employee.id);
                                    setOpen(false);
                                }}
                                className={cn('flex w-full flex-col rounded-md px-2 py-1.5 text-left text-sm hover:bg-accent', employee.id === value && 'bg-accent')}
                            >
                                <span className="font-medium">{employee.full_name}</span>
                                <span className="text-xs text-muted-foreground">{employee.employee_code}</span>
                            </button>
                        ))
                    )}
                    {matches.length > shown.length && (
                        <p className="p-2 text-center text-xs text-muted-foreground">
                            Menampilkan {shown.length} dari {matches.length}. Ketik untuk mempersempit.
                        </p>
                    )}
                </div>
            </PopoverContent>
        </Popover>
    );
}
