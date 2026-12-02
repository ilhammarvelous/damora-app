import { cn } from '@/lib/utils';

export function RosterLegend({ schedules, styles }) {
    return (
        <div className="flex flex-wrap items-center gap-x-4 gap-y-2 text-xs text-muted-foreground">
            {schedules.map((schedule) => (
                <span key={schedule.id} className="flex items-center gap-1.5">
                    <span className={cn('flex h-5 min-w-7 items-center justify-center rounded px-1 font-medium', styles[schedule.id]?.className)}>
                        {styles[schedule.id]?.label}
                    </span>
                    {schedule.name} ({schedule.clock_in_time}–{schedule.clock_out_time})
                </span>
            ))}
            <span className="flex items-center gap-1.5">
                <span className="flex h-5 w-7 items-center justify-center rounded bg-muted font-medium">L</span> Libur
            </span>
            <span className="flex items-center gap-1.5">
                <span className="flex h-5 w-7 items-center justify-center">–</span> Tidak ada jadwal atau di luar masa kerja
            </span>
            <span className="flex items-center gap-1.5">
                <span className="flex h-5 w-7 items-center justify-center rounded border border-dashed border-muted-foreground/60">↺</span> Kembali ke jadwal otomatis
            </span>
            <span className="flex items-center gap-1.5">
                <span aria-hidden="true" className="size-1.5 rounded-full bg-foreground/60" /> Titik: diatur lewat roster
            </span>
            <span className="flex items-center gap-1.5">
                <span aria-hidden="true" className="h-5 w-7 rounded opacity-60 outline-2 -outline-offset-2 outline-dashed outline-amber-500" /> Belum disimpan
            </span>
        </div>
    );
}
