import { Head, Link, router } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';

import { ConfirmDialog } from '@/components/shared/confirm-dialog';
import { PageHeader } from '@/components/shared/page-header';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { formatShortDate, monthStart, MONTHS, PER_PAGE_OPTIONS } from '@/features/schedule-board/constants';
import { daysBetween, key, OFF, toValueMap } from '@/features/shift-submissions/constants';
import { shiftSubmissionRoutes } from '@/features/shift-submissions/routes';
import { ShiftEntryGrid } from '@/features/shift-submissions/shift-entry-grid';
import AppLayout from '@/layouts/app-layout';
import { addDaysToDate } from '@/lib/format';
import { AlertIcon, ApprovalIcon, BuildingIcon, CopyIcon, NextIcon, PreviousIcon, ResetIcon, SpinnerIcon } from '@/lib/icons';

const CONFIRMS = {
    reset: { title: 'Ulang massal?', description: 'Semua perubahan yang belum diajukan akan dibuang.', label: 'Ya, ulang' },
    location: {
        title: 'Ganti kantor?',
        description: 'Perubahan yang belum diajukan akan dibuang, karena karyawan tiap kantor berbeda.',
        label: 'Ya, ganti kantor',
    },
};

export default function ShiftSubmissionCreate({ locations, location, week, limits, today, employees, shifts, current, previous, locked, pending }) {
    // Draf: kunci sel => "off" atau id shift. Hanya sel yang berbeda dari jadwal berlaku.
    const [draft, setDraft] = useState({});
    const [search, setSearch] = useState('');
    const [page, setPage] = useState(1);
    const [perPage, setPerPage] = useState('25');
    const [bulk, setBulk] = useState(OFF);
    const [notice, setNotice] = useState('');
    const [errors, setErrors] = useState([]);
    const [processing, setProcessing] = useState(false);
    const [confirm, setConfirm] = useState(null);

    const known = useMemo(() => ({ ...toValueMap(previous), ...toValueMap(current) }), [previous, current]);
    const lockedSet = useMemo(() => new Set(locked), [locked]);
    const pendingSet = useMemo(() => new Set(pending), [pending]);
    const shiftIds = useMemo(() => new Set(shifts.map((shift) => String(shift.id))), [shifts]);

    const valueAtKey = (k) => draft[k] ?? known[k] ?? '';
    const valueOf = (employeeId, date) => valueAtKey(key(employeeId, date));
    const isChanged = (employeeId, date) => key(employeeId, date) in draft;

    const stateOf = (employeeId, date) => {
        if (date < today) return 'past';

        const k = key(employeeId, date);

        if (lockedSet.has(k)) return 'locked';
        if (pendingSet.has(k)) return 'pending';

        return 'edit';
    };

    const setMany = (updates) =>
        setDraft((currentDraft) => {
            const next = { ...currentDraft };

            updates.forEach(([k, value]) => {
                if (value === '' || value === (known[k] ?? '')) delete next[k];
                else next[k] = value;
            });

            return next;
        });

    const keys = Object.keys(draft);
    const dirty = keys.length > 0;
    const dates = keys.map((k) => k.split('|')[1]).sort();
    const periodStart = dates[0];
    const periodEnd = dates[dates.length - 1];
    const span = dirty ? daysBetween(periodStart, periodEnd) + 1 : 0;
    const employeeCount = new Set(keys.map((k) => k.split('|')[0])).size;
    const tooLong = span > limits.max_days;
    const tooMany = keys.length > limits.max_entries;

    // Peringatan bila halaman ditutup atau dimuat ulang dengan draf yang belum diajukan
    useEffect(() => {
        if (!dirty) return;

        const handler = (event) => {
            event.preventDefault();
            event.returnValue = '';
        };

        window.addEventListener('beforeunload', handler);

        return () => window.removeEventListener('beforeunload', handler);
    }, [dirty]);

    const totals = useMemo(() => {
        const result = {};

        week.days.forEach((day) => {
            let working = 0;
            let off = 0;

            employees.forEach((employee) => {
                const value = draft[key(employee.id, day.date)] ?? known[key(employee.id, day.date)] ?? '';

                if (value === OFF) off += 1;
                else if (value !== '') working += 1;
            });

            result[day.date] = { working, off };
        });

        return result;
    }, [employees, week.days, draft, known]);

    const filtered = useMemo(() => {
        const q = search.trim().toLowerCase();

        return q === '' ? employees : employees.filter((e) => e.full_name.toLowerCase().includes(q) || e.employee_code.toLowerCase().includes(q));
    }, [employees, search]);

    const size = Number(perPage);
    const pages = Math.max(1, Math.ceil(filtered.length / size));
    const safePage = Math.min(page, pages);
    const rows = filtered.slice((safePage - 1) * size, safePage * size);

    const visit = (params) =>
        router.get(
            shiftSubmissionRoutes.create,
            { location_id: location?.id, week: week.start, ...params },
            { preserveState: true, preserveScroll: true, replace: true },
        );

    const changeLocation = (id) => {
        if (String(location?.id) === id) return;

        if (dirty) {
            setConfirm({ type: 'location', id });
            return;
        }

        visit({ location_id: id });
    };

    const applyBulk = () => {
        const updates = [];

        employees.forEach((employee) =>
            week.days.forEach((day) => {
                if (stateOf(employee.id, day.date) === 'edit' && valueOf(employee.id, day.date) === '') {
                    updates.push([key(employee.id, day.date), bulk]);
                }
            }),
        );

        setMany(updates);
        setNotice(updates.length === 0 ? 'Tidak ada sel kosong yang bisa diisi di minggu ini.' : `${updates.length} sel kosong diisi.`);
    };

    const copyPrevious = () => {
        const updates = [];

        employees.forEach((employee) =>
            week.days.forEach((day) => {
                if (stateOf(employee.id, day.date) !== 'edit') return;

                const source = valueAtKey(key(employee.id, addDaysToDate(day.date, -7)));

                // Shift yang sudah nonaktif tidak bisa diajukan lagi
                if (source !== '' && (source === OFF || shiftIds.has(source))) updates.push([key(employee.id, day.date), source]);
            }),
        );

        setMany(updates);
        setNotice(updates.length === 0 ? 'Minggu sebelumnya tidak punya jadwal yang bisa disalin.' : `${updates.length} sel disalin dari minggu sebelumnya.`);
    };

    const submit = () => {
        const entries = keys
            .map((k) => {
                const [employeeId, date] = k.split('|');

                return { employee_id: Number(employeeId), work_date: date, work_schedule_id: draft[k] === OFF ? null : Number(draft[k]) };
            })
            .sort((a, b) => a.work_date.localeCompare(b.work_date) || a.employee_id - b.employee_id);

        router.post(
            shiftSubmissionRoutes.store,
            { location_id: location.id, start_date: periodStart, end_date: periodEnd, entries },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => {
                    setProcessing(true);
                    setErrors([]);
                },
                onFinish: () => setProcessing(false),
                onError: (bag) => setErrors([...new Set(Object.values(bag))]),
            },
        );
    };

    const runConfirm = () => {
        const action = confirm;

        setConfirm(null);
        setDraft({});
        setNotice('');
        setErrors([]);

        if (action?.type === 'location') {
            setPage(1);
            visit({ location_id: action.id });
        }
    };

    const year = Number(week.start.slice(0, 4));
    const month = Number(week.start.slice(5, 7));
    const years = Array.from({ length: 7 }, (_, i) => year - 3 + i).filter((y) => y >= 2000 && y <= 2099);

    const emptyMessage = search.trim() !== '' ? 'Tidak ada karyawan yang cocok dengan pencarian.' : 'Tidak ada karyawan Shift di kantor ini.';

    return (
        <>
            <Head title="Buat Jadwal Kerja" />

            <PageHeader
                title="Pengajuan Jadwal Shift"
                description="Isi jadwal shift karyawan per tanggal. Pengajuan baru berlaku setelah disetujui."
                actions={
                    <div className="flex flex-wrap gap-2">
                        <Button asChild variant="outline">
                            <Link href={shiftSubmissionRoutes.board}>
                                <PreviousIcon />
                                Jadwal Kerja
                            </Link>
                        </Button>
                        <Button asChild variant="outline">
                            <Link href={shiftSubmissionRoutes.index}>
                                <ApprovalIcon />
                                Persetujuan Jadwal Kerja
                            </Link>
                        </Button>
                        <Button variant="secondary" disabled={!dirty} onClick={() => setConfirm({ type: 'reset' })}>
                            <ResetIcon />
                            Ulang Massal
                        </Button>
                    </div>
                }
            />

            {location === null ? (
                <Alert>
                    <AlertIcon />
                    <AlertDescription>Belum ada kantor. Buat kantor lebih dulu di Master Data, Kantor.</AlertDescription>
                </Alert>
            ) : (
                <>
                    <div className="grid gap-3 rounded-lg border p-4 sm:grid-cols-[minmax(0,22rem)_1fr] sm:items-end">
                        <div className="grid gap-1.5">
                            <Label className="flex items-center gap-1.5 text-xs uppercase text-muted-foreground">
                                <BuildingIcon className="size-3.5" />
                                Kantor
                            </Label>
                            <Select value={String(location.id)} onValueChange={changeLocation}>
                                <SelectTrigger className="w-full font-semibold" aria-label="Pilih kantor">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {locations.map((item) => (
                                        <SelectItem key={item.id} value={String(item.id)} disabled={!item.is_active}>
                                            {item.name}
                                            {!item.is_active && ' (nonaktif)'}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                        <p className="text-sm text-muted-foreground sm:text-right">
                            <span className="font-bold text-foreground">{employees.length}</span> karyawan Shift
                        </p>
                    </div>

                    {employees.length === 0 ? (
                        <Alert>
                            <AlertIcon />
                            <AlertDescription>
                                Belum ada karyawan Shift yang ditempatkan di kantor ini. Terapkan jam kerja bertipe Shift ke karyawan lewat{' '}
                                <Link href="/jam-kerja" className="font-medium underline">
                                    Master Jam Kerja
                                </Link>
                                , dan pastikan karyawannya ditempatkan di kantor ini.
                            </AlertDescription>
                        </Alert>
                    ) : shifts.length === 0 ? (
                        <Alert variant="destructive">
                            <AlertIcon />
                            <AlertDescription>
                                Belum ada jam kerja Shift yang aktif, sehingga hanya Libur / Off yang bisa dipilih. Buat jam kerja Shift di{' '}
                                <Link href="/jam-kerja" className="font-medium underline">
                                    Master Jam Kerja
                                </Link>
                                .
                            </AlertDescription>
                        </Alert>
                    ) : null}

                    <div className="flex flex-col gap-3 rounded-lg border bg-muted/30 p-3 lg:flex-row lg:items-center lg:justify-between">
                        <div className="flex flex-wrap items-center gap-2">
                            <div className="flex overflow-hidden rounded-md border bg-background">
                                <Button type="button" variant="ghost" size="sm" className="rounded-none" onClick={() => visit({ week: week.previous })}>
                                    <PreviousIcon />
                                    Minggu sebelumnya
                                </Button>
                                <Button type="button" variant="ghost" size="sm" className="rounded-none border-x" disabled={week.is_current} onClick={() => visit({ week: week.current })}>
                                    Minggu Ini
                                </Button>
                                <Button type="button" variant="ghost" size="sm" className="rounded-none" onClick={() => visit({ week: week.next })}>
                                    Minggu berikutnya
                                    <NextIcon />
                                </Button>
                            </div>
                            <span className="text-sm font-semibold text-primary">
                                {formatShortDate(week.start)} — {formatShortDate(week.end)}
                            </span>
                        </div>

                        <div className="flex gap-2">
                            <Select value={String(month)} onValueChange={(value) => visit({ week: monthStart(year, Number(value)) })}>
                                <SelectTrigger className="w-40 bg-background" aria-label="Pilih bulan">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {MONTHS.map((name, i) => (
                                        <SelectItem key={name} value={String(i + 1)}>
                                            {name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <Select value={String(year)} onValueChange={(value) => visit({ week: monthStart(Number(value), month) })}>
                                <SelectTrigger className="w-28 bg-background" aria-label="Pilih tahun">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {years.map((y) => (
                                        <SelectItem key={y} value={String(y)}>
                                            {y}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                    </div>

                    {employees.length > 0 && (
                        <div className="grid gap-3 rounded-lg border p-3 lg:grid-cols-[1fr_auto] lg:items-end">
                            <div className="grid gap-1.5">
                                <Label htmlFor="bulk" className="text-xs font-semibold">
                                    Setel Massal Shift (Semua Sel Kosong)
                                </Label>
                                <div className="flex flex-wrap gap-2">
                                    <select
                                        id="bulk"
                                        value={bulk}
                                        onChange={(event) => setBulk(event.target.value)}
                                        className="h-9 min-w-56 flex-1 rounded-md border bg-background px-2 text-sm"
                                    >
                                        <option value={OFF}>-- Libur / Off --</option>
                                        {shifts.map((shift) => (
                                            <option key={shift.id} value={String(shift.id)}>
                                                {shift.name} ({shift.start_time}-{shift.end_time})
                                            </option>
                                        ))}
                                    </select>
                                    <Button type="button" onClick={applyBulk}>
                                        Terapkan
                                    </Button>
                                </div>
                            </div>
                            <Button type="button" variant="outline" onClick={copyPrevious}>
                                <CopyIcon />
                                Sama Seperti Minggu Sebelumnya
                            </Button>
                            {notice && <p className="text-sm text-muted-foreground lg:col-span-2">{notice}</p>}
                        </div>
                    )}

                    {employees.length > 0 && (
                        <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <div className="flex items-center gap-2 text-sm">
                                Tampilkan
                                <Select
                                    value={perPage}
                                    onValueChange={(value) => {
                                        setPerPage(value);
                                        setPage(1);
                                    }}
                                >
                                    <SelectTrigger className="w-20" aria-label="Jumlah data per halaman">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {PER_PAGE_OPTIONS.map((n) => (
                                            <SelectItem key={n} value={String(n)}>
                                                {n}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                data
                            </div>
                            <Input
                                value={search}
                                onChange={(event) => {
                                    setSearch(event.target.value);
                                    setPage(1);
                                }}
                                placeholder="Cari nama atau ID karyawan..."
                                className="sm:max-w-xs"
                                aria-label="Cari karyawan"
                            />
                        </div>
                    )}

                    <ShiftEntryGrid
                        days={week.days}
                        rows={rows}
                        from={(safePage - 1) * size + 1}
                        totals={totals}
                        shifts={shifts}
                        valueOf={valueOf}
                        stateOf={stateOf}
                        isChanged={isChanged}
                        onChange={(employeeId, date, value) => setMany([[key(employeeId, date), value]])}
                        emptyMessage={emptyMessage}
                    />

                    {filtered.length > 0 && (
                        <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                            <p className="text-sm text-muted-foreground">
                                Menampilkan {(safePage - 1) * size + 1} sampai {Math.min(safePage * size, filtered.length)} dari {filtered.length} karyawan
                            </p>
                            <div className="flex items-center gap-2">
                                <Button size="sm" variant="outline" disabled={safePage <= 1} onClick={() => setPage(safePage - 1)}>
                                    Sebelumnya
                                </Button>
                                <span className="text-sm tabular-nums">
                                    {safePage} / {pages}
                                </span>
                                <Button size="sm" variant="outline" disabled={safePage >= pages} onClick={() => setPage(safePage + 1)}>
                                    Berikutnya
                                </Button>
                            </div>
                        </div>
                    )}

                    <p className="text-xs text-muted-foreground">
                        Sel yang dibiarkan kosong atau tidak diubah tidak ikut diajukan. Sel bertanda "Sudah absen" atau "Menunggu persetujuan" tidak bisa diubah.
                    </p>

                    {errors.length > 0 && (
                        <Alert variant="destructive">
                            <AlertIcon />
                            <AlertDescription>{errors.join(' ')}</AlertDescription>
                        </Alert>
                    )}

                    {(tooLong || tooMany) && (
                        <Alert variant="destructive">
                            <AlertIcon />
                            <AlertDescription>
                                {tooLong && `Periode pengajuan ${span} hari, maksimal ${limits.max_days} hari. Kurangi tanggal yang diisi atau ajukan terpisah. `}
                                {tooMany && `Jumlah sel ${keys.length}, maksimal ${limits.max_entries} sel sekali ajukan.`}
                            </AlertDescription>
                        </Alert>
                    )}

                    <div className="flex flex-col gap-3 rounded-lg border bg-muted/30 p-4 sm:flex-row sm:items-center sm:justify-between">
                        <p className="text-sm">
                            {dirty ? (
                                <>
                                    <span className="font-bold">{keys.length}</span> sel diubah untuk <span className="font-bold">{employeeCount}</span> karyawan • Periode{' '}
                                    <span className="font-semibold text-primary">
                                        {formatShortDate(periodStart)} — {formatShortDate(periodEnd)}
                                    </span>{' '}
                                    ({span} hari)
                                </>
                            ) : (
                                <span className="text-muted-foreground">Belum ada perubahan yang diajukan.</span>
                            )}
                        </p>
                        <Button onClick={submit} disabled={!dirty || tooLong || tooMany || processing}>
                            {processing && <SpinnerIcon className="animate-spin" />}
                            Ajukan Pengajuan
                        </Button>
                    </div>
                </>
            )}

            <ConfirmDialog
                open={confirm !== null}
                onOpenChange={(open) => !open && setConfirm(null)}
                destructive
                title={confirm ? CONFIRMS[confirm.type].title : ''}
                description={confirm ? CONFIRMS[confirm.type].description : ''}
                confirmLabel={confirm ? CONFIRMS[confirm.type].label : ''}
                onConfirm={runConfirm}
            />
        </>
    );
}

ShiftSubmissionCreate.layout = (page) => <AppLayout title="Buat Jadwal Kerja">{page}</AppLayout>;
