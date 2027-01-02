import { TableHead } from '@/components/ui/table';
import { SortAscIcon, SortDescIcon, SortIcon } from '@/lib/icons';
import { cn } from '@/lib/utils';

const JUSTIFY = { left: 'justify-start', center: 'justify-center', right: 'justify-end' };

export function SortableHead({ label, sortKey, sort, dir, onSort, align = 'left', className }) {
    const active = sort === sortKey;
    const Icon = !active ? SortIcon : dir === 'asc' ? SortAscIcon : SortDescIcon;
    const next = !active || dir === 'desc' ? 'naik' : 'turun';

    return (
        <TableHead aria-sort={active ? (dir === 'asc' ? 'ascending' : 'descending') : 'none'} className={className}>
            <div className={cn('flex', JUSTIFY[align])}>
                <button type="button" onClick={() => onSort(sortKey)} title={`Urutkan ${label} ${next}`} className="inline-flex items-center gap-1 rounded text-left hover:text-primary">
                    {label}
                    <Icon className={cn('size-3.5 shrink-0', active ? 'text-primary' : 'text-muted-foreground/60')} />
                </button>
            </div>
        </TableHead>
    );
}
