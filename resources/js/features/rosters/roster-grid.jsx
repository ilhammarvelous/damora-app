import { cellKey } from '@/features/rosters/constants';
import { describeCell } from '@/features/rosters/describe-cell';
import { RosterCell } from '@/features/rosters/roster-cell';
import { formatLongDate, formatDate, weekdayShort } from '@/lib/format';
import { cn } from '@/lib/utils';

const tint = (day) => {
    if (day.holiday) return 'bg-red-50 dark:bg-red-950/30';
    if (day.weekday >= 6) return 'bg-muted/50';

    return '';
};

export function RosterGrid({
    days,
    rows,
    styles,
    schedulesById,
    selected,
    pending,
    errorKeys,
    stale,
    emptyMessage,
    onToggleCell,
    onSelectRow,
    onSelectColumn,
}) {
    return (
        <div className={cn('max-w-full overflow-x-auto rounded-lg border transition-opacity', stale && 'opacity-60')}>
            <table className="min-w-max border-collapse text-sm">
                <thead>
                    <tr>
                        <th className="sticky left-0 z-20 border-b border-r bg-background p-2 text-left text-xs font-medium text-muted-foreground">
                            Karyawan
                        </th>
                        {days.map((day) => (
                            <th key={day.date} className={cn('border-b p-0.5 font-normal', tint(day))}>
                                <button
                                    type="button"
                                    onClick={() => onSelectColumn(day.date)}
                                    title={day.holiday ? `${formatLongDate(day.date)} · ${day.holiday}` : formatLongDate(day.date)}
                                    className="flex w-9 flex-col items-center rounded py-1 hover:bg-accent focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                >
                                    <span className="text-[11px] text-muted-foreground">{weekdayShort(day.weekday)}</span>
                                    <span className={cn('font-medium tabular-nums', day.holiday && 'text-red-700 dark:text-red-400')}>
                                        {day.day}
                                    </span>
                                </button>
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {rows.length === 0 ? (
                        <tr>
                            <td colSpan={days.length + 1} className="h-24 px-4 text-center text-muted-foreground">
                                {emptyMessage}
                            </td>
                        </tr>
                    ) : (
                        rows.map((row) => (
                            <tr key={row.id} className="border-t">
                                <th scope="row" className="sticky left-0 z-10 border-r bg-background p-1 text-left font-normal">
                                    <button
                                        type="button"
                                        onClick={() => onSelectRow(row.id)}
                                        title={`Pilih satu bulan untuk ${row.full_name}`}
                                        className="block w-44 rounded px-2 py-1 text-left hover:bg-accent focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                    >
                                        <span className="block truncate text-sm font-medium">{row.full_name}</span>
                                        <span className="block truncate text-xs text-muted-foreground">
                                            {row.employee_code} · {row.category_label}
                                        </span>
                                    </button>
                                </th>
                                {days.map((day) => {
                                    const key = cellKey(row.id, day.date);
                                    const cell = row.cells[day.date];
                                    const entry = pending[key];
                                    const view = describeCell({ cell, entry, styles, schedulesById });
                                    const title = `${row.employee_code} ${row.full_name} · ${weekdayShort(day.weekday)}, ${formatDate(day.date)}: ${view.text}${cell.locked ? ' · sudah ada absensi, tidak bisa diubah' : ''}`;

                                    return (
                                        <td key={day.date} className={cn('p-0.5', tint(day))}>
                                            <RosterCell
                                                cellKey={key}
                                                label={view.label}
                                                className={view.className}
                                                title={title}
                                                selected={selected.has(key)}
                                                pending={view.pending}
                                                editable={cell.editable}
                                                hasError={Boolean(errorKeys[key])}
                                                isRoster={view.source === 'roster'}
                                                onToggle={onToggleCell}
                                            />
                                        </td>
                                    );
                                })}
                            </tr>
                        ))
                    )}
                </tbody>
            </table>
        </div>
    );
}
