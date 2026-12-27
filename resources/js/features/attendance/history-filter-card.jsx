import { DateRangePicker } from '@/components/shared/date-range-picker';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { EmployeeMultiSelect } from '@/features/attendance/employee-multi-select';
import { monthRange } from '@/lib/date';

const ALL = 'semua';

// draft: { from, to, division_id, location_id, employee_ids }. Perubahan baru berlaku setelah Cari.
export function HistoryFilterCard({ draft, onChange, today, divisions, locations, employees, onSearch, onReset }) {
    const presets = [
        { label: 'Hari Ini', value: () => ({ from: today, to: today }) },
        { label: 'Bulan Ini', value: () => monthRange(today) },
        { label: 'Bulan Lalu', value: () => monthRange(today, -1) },
    ];

    const field = (label, children) => (
        <div className="grid gap-1.5">
            <Label className="text-[11px] text-muted-foreground">{label}</Label>
            {children}
        </div>
    );

    const pick = (key) => (value) => onChange({ ...draft, [key]: value === ALL ? '' : value });

    return (
        <Card className="gap-3 py-3">
            <CardHeader className="px-4">
                <CardTitle className="text-xs font-semibold">Filter Data</CardTitle>
            </CardHeader>
            <CardContent className="px-4">
                <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-[minmax(0,1.1fr)_1fr_1fr_1.3fr_auto] xl:items-end">
                    {field('Rentang tanggal', <DateRangePicker from={draft.from} to={draft.to} today={today} presets={presets} onApply={(range) => onChange({ ...draft, ...range })} className="h-8 w-full text-xs" />)}

                    {field(
                        'Divisi',
                        <Select value={draft.division_id || ALL} onValueChange={pick('division_id')}>
                            <SelectTrigger className="h-8 w-full text-xs" aria-label="Pilih divisi">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value={ALL}>Semua divisi</SelectItem>
                                {divisions.map((division) => (
                                    <SelectItem key={division.id} value={String(division.id)}>
                                        {division.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>,
                    )}

                    {field(
                        'Kantor',
                        <Select value={draft.location_id || ALL} onValueChange={pick('location_id')}>
                            <SelectTrigger className="h-8 w-full text-xs" aria-label="Pilih kantor">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value={ALL}>Semua kantor</SelectItem>
                                {locations.map((location) => (
                                    <SelectItem key={location.id} value={String(location.id)}>
                                        {location.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>,
                    )}

                    {field('Karyawan', <EmployeeMultiSelect employees={employees} value={draft.employee_ids} onChange={(ids) => onChange({ ...draft, employee_ids: ids })} />)}

                    <div className="flex gap-2">
                        <Button type="button" size="sm" className="h-8" onClick={onSearch}>
                            Cari
                        </Button>
                        <Button type="button" size="sm" variant="outline" className="h-8" onClick={onReset}>
                            Reset
                        </Button>
                    </div>
                </div>
            </CardContent>
        </Card>
    );
}
