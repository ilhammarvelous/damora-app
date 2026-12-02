import { Head, router } from '@inertiajs/react';
import { useCallback, useEffect, useMemo, useState } from 'react';

import { PageHeader } from '@/components/shared/page-header';
import { SimplePagination } from '@/components/shared/simple-pagination';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { buildShiftStyles, cellKey, MAX_ENTRIES, matchesStoredRoster, parseMode } from '@/features/rosters/constants';
import { RosterActionBar } from '@/features/rosters/roster-action-bar';
import { RosterGrid } from '@/features/rosters/roster-grid';
import { RosterLegend } from '@/features/rosters/roster-legend';
import { RosterQuickSelect } from '@/features/rosters/roster-quick-select';
import { rosterRoutes } from '@/features/rosters/routes';
import { useTableFilters } from '@/hooks/use-table-filters';
import { useUnsavedGuard } from '@/hooks/use-unsaved-guard';
import AppLayout from '@/layouts/app-layout';
import { currentMonth, formatDate, isMonthInRange, monthLabel, shiftMonth } from '@/lib/format';
import { ChevronLeftIcon, ChevronRightIcon, InfoIcon } from '@/lib/icons';

const NO_ERRORS = { cells: {}, list: [], general: '' };

// Mengubah galat server (entries.N.field) menjadi pesan per sel
function parseErrors(errors, entryList) {
    const result = { cells: {}, list: [], general: '' };

    for (const [field, message] of Object.entries(errors)) {
        const match = field.match(/^entries\.(\d+)\./);
        const entry = match ? entryList[Number(match[1])] : null;

        if (entry) {
            const key = cellKey(entry.employee_id, entry.work_date);

            if (!result.cells[key]) {
                result.cells[key] = message;
                result.list.push({ key, label: `${entry.label}, ${formatDate(entry.work_date)}`, message });
            }
        } else if (!result.general) {
            result.general = message;
        }
    }

    return result;
}

export default function RostersIndex({ month, days, rows, schedules, filters, categories }) {
    const [values, setFilter] = useTableFilters(rosterRoutes.index, {
        month: filters.month ?? month,
        search: filters.search ?? '',
        category: filters.category ?? 'semua',
    });

    const [selected, setSelected] = useState(() => new Set());
    const [pending, setPending] = useState({});
    const [applyMode, setApplyMode] = useState('');
    const [processing, setProcessing] = useState(false);
    const [notice, setNotice] = useState('');
    const [errors, setErrors] = useState(NO_ERRORS);

    const styles = useMemo(() => buildShiftStyles(schedules), [schedules]);
    const schedulesById = useMemo(() => Object.fromEntries(schedules.map((schedule) => [schedule.id, schedule])), [schedules]);

    // Peta cepat dari kunci sel ke baris dan datanya
    const cellIndex = useMemo(() => {
        const index = new Map();

        for (const row of rows.data) {
            for (const day of days) {
                index.set(cellKey(row.id, day.date), { row, cell: row.cells[day.date], date: day.date });
            }
        }

        return index;
    }, [rows.data, days]);

    const pendingCount = Object.keys(pending).length;
    const stale = values.month !== month; // permintaan bulan lain sedang berjalan

    useUnsavedGuard(pendingCount > 0, 'Perubahan roster belum disimpan. Tinggalkan halaman ini?');

    // Data halaman berganti (bulan, filter, atau halaman daftar): pilihan sel dikosongkan, perubahan tetap
    useEffect(() => {
        setSelected(new Set());
    }, [rows.data, month]);

    const toggleCell = useCallback((key) => {
        setSelected((current) => {
            const next = new Set(current);
            next.has(key) ? next.delete(key) : next.add(key);

            return next;
        });
    }, []);

    const toggleMany = (keys) => {
        if (keys.length === 0) return;

        setSelected((current) => {
            const allSelected = keys.every((key) => current.has(key));
            const next = new Set(current);
            keys.forEach((key) => (allSelected ? next.delete(key) : next.add(key)));

            return next;
        });
    };

    const selectRow = (employeeId) =>
        toggleMany(days.filter((day) => cellIndex.get(cellKey(employeeId, day.date))?.cell.editable).map((day) => cellKey(employeeId, day.date)));

    const selectColumn = (date) =>
        toggleMany(rows.data.filter((row) => row.cells[date].editable).map((row) => cellKey(row.id, date)));

    const quickSelect = (kind) => {
        if (kind === 'none') {
            setSelected(new Set());
            return;
        }

        const include = (day) => (kind === 'weekdays' ? day.weekday <= 5 : kind === 'weekend' ? day.weekday >= 6 : true);
        const keys = [];

        for (const row of rows.data) {
            for (const day of days) {
                if (include(day) && row.cells[day.date].editable) keys.push(cellKey(row.id, day.date));
            }
        }

        setSelected(new Set(keys));
    };

    const applySelection = () => {
        const parsed = parseMode(applyMode);
        if (!parsed) return;

        const next = { ...pending };
        let applied = 0;

        for (const key of selected) {
            const found = cellIndex.get(key);
            if (!found || !found.cell.editable) continue;

            if (matchesStoredRoster(found.cell, parsed)) {
                delete next[key]; // sama dengan yang tersimpan: tidak perlu disimpan
            } else {
                next[key] = {
                    employee_id: found.row.id,
                    work_date: found.date,
                    mode: parsed.mode,
                    schedule_id: parsed.schedule_id,
                    label: `${found.row.employee_code} · ${found.row.full_name}`,
                };
            }

            applied++;
        }

        if (Object.keys(next).length > MAX_ENTRIES) {
            setNotice(`Maksimal ${MAX_ENTRIES} perubahan sekali simpan. Simpan dulu, lalu lanjutkan.`);
            return;
        }

        setPending(next);
        setSelected(new Set());
        setErrors(NO_ERRORS);
        setNotice(`${applied} sel diubah, belum disimpan.`);
    };

    const discard = () => {
        setPending({});
        setErrors(NO_ERRORS);
        setNotice('');
    };

    const save = () => {
        const entryList = Object.values(pending);

        router.put(
            rosterRoutes.update,
            {
                entries: entryList.map((entry) => ({
                    employee_id: entry.employee_id,
                    work_date: entry.work_date,
                    mode: entry.mode,
                    schedule_id: entry.mode === 'shift' ? entry.schedule_id : null,
                })),
            },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onSuccess: () => {
                    setPending({});
                    setSelected(new Set());
                    setErrors(NO_ERRORS);
                    setNotice('');
                },
                onError: (serverErrors) => setErrors(parseErrors(serverErrors, entryList)),
            },
        );
    };

    const goToMonth = (delta) => {
        const target = shiftMonth(values.month, delta);
        if (isMonthInRange(target)) setFilter('month', target);
    };

    const hasFilter = values.search !== '' || values.category !== 'semua';
    const emptyMessage = hasFilter ? 'Tidak ada karyawan yang cocok dengan pencarian.' : 'Belum ada karyawan aktif.';

    return (
        <>
            <Head title="Roster" />

            <PageHeader
                title="Roster"
                description="Jadwal shift per karyawan per tanggal. Roster mengalahkan penerapan shift, shift default, hari libur, dan hari bukan kerja."
            />

            <div className="flex flex-col gap-3 xl:flex-row xl:items-center xl:justify-between">
                <div className="flex items-center gap-2">
                    <Button variant="outline" size="icon" onClick={() => goToMonth(-1)} aria-label="Bulan sebelumnya">
                        <ChevronLeftIcon />
                    </Button>
                    <span className="min-w-36 text-center font-medium capitalize" aria-live="polite">
                        {monthLabel(values.month)}
                    </span>
                    <Button variant="outline" size="icon" onClick={() => goToMonth(1)} aria-label="Bulan berikutnya">
                        <ChevronRightIcon />
                    </Button>
                    <Button variant="ghost" onClick={() => setFilter('month', currentMonth())}>
                        Bulan ini
                    </Button>
                </div>

                <div className="flex flex-col gap-3 sm:flex-row sm:items-center">
                    <Input
                        value={values.search}
                        onChange={(e) => setFilter('search', e.target.value)}
                        placeholder="Cari nama atau kode karyawan..."
                        className="sm:w-72"
                        aria-label="Cari karyawan"
                    />
                    <Select value={values.category} onValueChange={(value) => setFilter('category', value)}>
                        <SelectTrigger className="sm:w-44" aria-label="Filter kategori">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="semua">Semua kategori</SelectItem>
                            {categories.map((category) => (
                                <SelectItem key={category.value} value={category.value}>
                                    {category.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <RosterQuickSelect onPick={quickSelect} />
                </div>
            </div>

            <p className="flex items-start gap-2 text-sm text-muted-foreground">
                <InfoIcon className="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                Klik sel untuk memilih, klik nama karyawan untuk memilih satu bulan, atau klik tanggal untuk memilih satu hari.
                Lalu pilih jenis perubahan dan klik Terapkan. Perubahan baru tersimpan setelah klik Simpan roster. Sel yang
                sudah punya absensi tidak bisa diubah.
            </p>

            <RosterLegend schedules={schedules} styles={styles} />

            <RosterGrid
                days={days}
                rows={rows.data}
                styles={styles}
                schedulesById={schedulesById}
                selected={selected}
                pending={pending}
                errorKeys={errors.cells}
                stale={stale}
                emptyMessage={emptyMessage}
                onToggleCell={toggleCell}
                onSelectRow={selectRow}
                onSelectColumn={selectColumn}
            />

            <SimplePagination meta={rows.meta} links={rows.links} />

            {(selected.size > 0 || pendingCount > 0) && (
                <RosterActionBar
                    selectedCount={selected.size}
                    pendingCount={pendingCount}
                    schedules={schedules}
                    applyMode={applyMode}
                    onApplyModeChange={setApplyMode}
                    onApply={applySelection}
                    onClearSelection={() => setSelected(new Set())}
                    onDiscard={discard}
                    onSave={save}
                    processing={processing}
                    notice={notice}
                    errors={errors}
                />
            )}
        </>
    );
}

RostersIndex.layout = (page) => <AppLayout title="Roster">{page}</AppLayout>;
