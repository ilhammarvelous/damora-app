import { RECAP } from '@/features/attendance/constants';
import { cn } from '@/lib/utils';

export function RecapLegend() {
    return (
        <div className="flex flex-wrap items-center gap-x-4 gap-y-1.5 text-[11px] text-muted-foreground">
            <span className="font-semibold text-foreground">Keterangan:</span>
            {Object.entries(RECAP).map(([key, item]) => (
                <span key={key} className="flex items-center gap-1.5">
                    <span className={cn('size-2.5 rounded-full', item.dot)} />
                    {item.label}
                </span>
            ))}
        </div>
    );
}
