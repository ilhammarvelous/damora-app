import { Badge } from '@/components/ui/badge';
import { STATUS } from '@/features/attendance/constants';
import { cn } from '@/lib/utils';

export function AttendanceStatusBadge({ status }) {
    const style = STATUS[status];

    if (!style) return <span className="text-muted-foreground">-</span>;

    return <Badge className={cn('px-1.5 py-0 text-[10px] font-semibold', style.className)}>{style.label}</Badge>;
}
