import { memo } from 'react';

import { cn } from '@/lib/utils';

// Hanya menerima nilai sederhana agar memo efektif: 620 sel tidak digambar ulang setiap ada pilihan baru
function RosterCellBase({ cellKey, label, className, title, selected, pending, editable, hasError, isRoster, onToggle }) {
    return (
        <button
            type="button"
            disabled={!editable}
            onClick={() => onToggle(cellKey)}
            title={title}
            aria-label={title}
            aria-pressed={selected}
            className={cn(
                'relative flex h-8 w-9 items-center justify-center rounded text-[11px] font-medium',
                'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:cursor-not-allowed disabled:opacity-60',
                className,
                pending && 'outline-2 -outline-offset-2 outline-dashed outline-amber-500',
                selected && 'ring-2 ring-primary',
                hasError && 'ring-2 ring-destructive',
            )}
        >
            {label}
            {isRoster && !pending && (
                <span aria-hidden="true" className="absolute right-0.5 top-0.5 size-1 rounded-full bg-foreground/60" />
            )}
        </button>
    );
}

export const RosterCell = memo(RosterCellBase);
