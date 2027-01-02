import { Badge } from '@/components/ui/badge';
import { formatDate } from '@/lib/format';
import { CalendarIcon } from '@/lib/icons';

// Status hari izin atau cuti: jenis absensi, periode pengajuan, dan catatannya
export function LeaveStatus({ leave }) {
    return (
        <div className="grid justify-items-center gap-0.5">
            <Badge className="max-w-full bg-amber-400 px-1.5 py-0 text-[10px] font-semibold text-amber-950 hover:bg-amber-400" title={`${leave.kind_label}: ${leave.absence_label}`}>
                <span className="truncate">{leave.absence_label}</span>
            </Badge>
            <span className="flex items-center gap-1 text-[10px] font-semibold tabular-nums">
                <CalendarIcon className="size-3 shrink-0 text-amber-500" />
                {formatDate(leave.start_date)} - {formatDate(leave.end_date)}
            </span>
            {leave.reason && <span className="line-clamp-2 max-w-full text-[10px] text-muted-foreground">{leave.reason}</span>}
        </div>
    );
}
