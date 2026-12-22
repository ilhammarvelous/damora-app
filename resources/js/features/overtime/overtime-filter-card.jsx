import { DateRangePicker } from '@/components/shared/date-range-picker';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { ALL } from '@/features/overtime/constants';

// draft: { from, to, division_id, location_id }. Perubahan baru berlaku setelah Cari.
export function OvertimeFilterCard({ draft, onChange, today, divisions, locations, onSearch, onReset }) {
    const field = (label, children) => (
        <div className="grid gap-1.5">
            <Label className="text-xs text-muted-foreground">{label}</Label>
            {children}
        </div>
    );

    return (
        <Card className="gap-4 py-4">
            <CardHeader className="px-4">
                <CardTitle className="text-sm font-semibold">Filter Data</CardTitle>
            </CardHeader>
            <CardContent className="px-4">
                <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-[minmax(0,1.1fr)_1fr_1fr_auto] xl:items-end">
                    {field(
                        'Rentang tanggal',
                        <DateRangePicker from={draft.from} to={draft.to} today={today} onApply={(range) => onChange({ ...draft, ...range })} className="w-full" />,
                    )}

                    {field(
                        'Divisi',
                        <Select value={draft.division_id || ALL} onValueChange={(value) => onChange({ ...draft, division_id: value === ALL ? '' : value })}>
                            <SelectTrigger className="w-full" aria-label="Pilih divisi">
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
                        <Select value={draft.location_id || ALL} onValueChange={(value) => onChange({ ...draft, location_id: value === ALL ? '' : value })}>
                            <SelectTrigger className="w-full" aria-label="Pilih kantor">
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

                    <div className="flex gap-2">
                        <Button type="button" onClick={onSearch}>
                            Cari
                        </Button>
                        <Button type="button" variant="outline" onClick={onReset}>
                            Reset
                        </Button>
                    </div>
                </div>
            </CardContent>
        </Card>
    );
}
