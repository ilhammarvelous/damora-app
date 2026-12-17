import { Badge } from '@/components/ui/badge';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { HomeIcon } from '@/lib/icons';
import { cn } from '@/lib/utils';

/**
 * Pilihan kantor (boleh lebih dari satu). Kantor nonaktif hanya tampil bila sudah menjadi penempatan karyawan.
 * locations: [{ id, name, gps_mode, is_active }]
 */
export function OfficePicker({ locations, selected, onChange, error }) {
    const selectedSet = new Set(selected);
    const visible = locations.filter((location) => location.is_active || selectedSet.has(location.id));

    const toggle = (id, checked) => onChange(checked ? [...new Set([...selected, id])] : selected.filter((value) => value !== id));

    return (
        <div className="grid gap-2">
            <div className="flex items-center justify-between gap-2">
                <Label>
                    Kantor <span className="text-destructive">*</span>
                </Label>
                <span className="text-sm text-muted-foreground">{selected.length} dipilih</span>
            </div>

            <div className={cn('max-h-40 divide-y overflow-y-auto rounded-lg border', error && 'border-destructive')}>
                {visible.length === 0 ? (
                    <p className="p-4 text-center text-sm text-muted-foreground">
                        Belum ada kantor aktif. Buat dulu di Master Data, Kantor.
                    </p>
                ) : (
                    visible.map((location) => (
                        <div key={location.id} className="flex items-center gap-3 px-3 py-2">
                            <Checkbox
                                id={`office-${location.id}`}
                                checked={selectedSet.has(location.id)}
                                onCheckedChange={(checked) => toggle(location.id, checked === true)}
                            />
                            <Label
                                htmlFor={`office-${location.id}`}
                                className="flex min-w-0 flex-1 cursor-pointer items-center justify-between gap-2 font-normal"
                            >
                                <span className="truncate">{location.name}</span>
                                <span className="flex shrink-0 gap-1">
                                    {location.gps_mode === 'fleksibel' && (
                                        <Badge variant="outline" className="gap-1">
                                            <HomeIcon className="size-3" />
                                            Fleksibel
                                        </Badge>
                                    )}
                                    {!location.is_active && <Badge variant="secondary">Nonaktif</Badge>}
                                </span>
                            </Label>
                        </div>
                    ))
                )}
            </div>

            {error && (
                <p role="alert" className="text-sm text-destructive">
                    {error}
                </p>
            )}
        </div>
    );
}
