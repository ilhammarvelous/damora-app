import { useEffect, useState } from 'react';
import { createPortal } from 'react-dom';

import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Skeleton } from '@/components/ui/skeleton';
import { duration, hm } from '@/features/attendance/constants';
import { attendanceRoutes } from '@/features/attendance/routes';
import { MONTHS } from '@/features/schedule-board/constants';
import { getJson } from '@/lib/http';
import { IdCardIcon, PrinterIcon } from '@/lib/icons';
import { cn } from '@/lib/utils';

const SIDES = [
    { value: 'a', label: '1 - 15' },
    { value: 'b', label: '16 - 31' },
    { value: 'full', label: '1 - 31' },
    { value: 'both', label: 'Dua Sisi' },
];

const STATUS_CELL = {
    hadir: ['HADIR', 'border-green-500 bg-green-50 text-green-700'],
    pulang_cepat: ['PULANG CEPAT', 'border-dashed border-orange-500 bg-orange-50 text-orange-700'],
    izin: ['IZIN', 'border-sky-500 bg-sky-50 text-sky-700'],
    alpa: ['ALPA', 'border-dashed border-red-500 bg-red-50 text-red-700'],
    belum_presensi: ['BELUM PRESENSI', 'border-slate-400 bg-slate-50 text-slate-600'],
    libur: ['LIBUR', 'border-slate-300 bg-slate-100 text-slate-500'],
};

// Saat mencetak, hanya lembar cetak (#presence-print-root) yang tampil. Margin kertas 0 menghilangkan header dan footer peramban.
const printCss = (landscape) => `
@media print {
    @page { size: A4 ${landscape ? 'landscape' : 'portrait'}; margin: 0; }
    html, html body, html body[data-scroll-locked] { height: auto !important; overflow: visible !important; margin: 0 !important; padding: 0 !important; background: #fff !important; }
    body > *:not(#presence-print-root) { display: none !important; }
    #presence-print-root { display: block !important; padding: 8mm; }
    #presence-print-root .print-sheet { break-inside: avoid; page-break-inside: avoid; }
    * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
}`;

function Sheet({ data, days, label, print = false, className }) {
    const { employee: e, summary: s, month } = data;
    const line = 'border-b border-[#0b4a6e] px-1';
    const rowHeight = print ? 'h-[17px]' : 'h-[22px]';

    return (
        <div
            className={cn(
                'print-sheet w-full rounded-2xl border-2 border-[#0b4a6e] bg-[#fbf8ef] p-3 text-[#0b3a53]',
                print ? 'max-w-none text-[10px]' : 'mx-auto max-w-[540px] text-[11px]',
                className,
            )}
        >
            <div className="grid grid-cols-[auto_1fr_auto_1fr] items-end gap-x-2 gap-y-2">
                <span className="font-semibold">No.</span><span className={line}>{e.employee_code}</span>
                <span className="font-semibold">Name</span><span className={line}>{e.full_name}</span>
                <span className="font-semibold">Dept.</span><span className={line}>{e.department_name ?? '-'}</span>
                <span className="font-semibold">Position</span><span className={line}>{e.position_name ?? '-'}</span>
            </div>
            <p className="mt-1 text-right text-[10px]">{e.gender === 'laki_laki' ? '☑ Male  ☐ Female' : e.gender === 'perempuan' ? '☐ Male  ☑ Female' : '☐ Male  ☐ Female'}</p>

            <table className="mt-1 w-full border border-[#0b4a6e] text-center">
                <thead className="bg-sky-100/70">
                    <tr>{['Work day', 'Total Work Hours', 'Late', 'Early Leave', 'Overtime'].map((h) => <th key={h} className="border border-[#0b4a6e] px-1 py-0.5 font-semibold">{h}</th>)}</tr>
                </thead>
                <tbody>
                    <tr className="font-bold tabular-nums">
                        <td className="border border-[#0b4a6e] py-0.5">{s.work_days}</td>
                        <td className="border border-[#0b4a6e]">{duration(s.work_minutes)}</td>
                        <td className="border border-[#0b4a6e]">{duration(s.late_minutes)}</td>
                        <td className="border border-[#0b4a6e]">{duration(s.early_leave_minutes)}</td>
                        <td className="border border-[#0b4a6e]">{duration(s.overtime_minutes)}</td>
                    </tr>
                </tbody>
            </table>

            <h3 className={cn('my-1 text-center font-extrabold tracking-wider', print ? 'text-lg' : 'text-xl')}>ATTENDANCE RECORD</h3>
            <p className="mb-1 flex items-center justify-between text-[10px]">
                <span>Month: <b className="border-b border-[#0b4a6e] px-1">{MONTHS[month.month - 1]}</b>  Year: <b className="border-b border-[#0b4a6e] px-1">{month.year}</b></span>
                <span className="rounded border border-sky-500 px-1 text-sky-700">{label}</span>
            </p>

            <table className="w-full border-collapse border border-[#0b4a6e] text-center tabular-nums">
                <thead className="bg-sky-100/70">
                    <tr>
                        <th rowSpan={2} className="border border-[#0b4a6e] px-0.5">DATE</th>
                        <th colSpan={2} className="border border-[#0b4a6e]">A. M.</th>
                        <th colSpan={2} className="border border-[#0b4a6e]">P. M.</th>
                        <th colSpan={2} className="border border-[#0b4a6e]">OVERTIME</th>
                        <th rowSpan={2} className="border border-[#0b4a6e]">TOTAL</th>
                        <th rowSpan={2} className="border border-[#0b4a6e]">LATE</th>
                        <th rowSpan={2} className="border border-[#0b4a6e]">STATUS</th>
                    </tr>
                    <tr>{['IN', 'OUT', 'IN', 'OUT', 'IN', 'OUT'].map((h, i) => <th key={i} className="border border-[#0b4a6e] text-[9px]">{h}</th>)}</tr>
                </thead>
                <tbody>
                    {days.map((day) => {
                        const attended = day.check_in !== null;
                        const [baseText, tone] = STATUS_CELL[day.status] ?? [null, ''];
                        const text = day.status === 'izin' && day.status_label ? day.status_label.toUpperCase() : baseText;

                        return (
                            <tr key={day.date} className={cn(rowHeight, day.is_weekend && 'bg-red-50/70')}>
                                <td className={cn('border border-[#0b4a6e] font-bold', day.is_weekend && 'text-red-600')}>{day.day}</td>
                                <td className="border border-[#0b4a6e]">{day.check_in ?? ''}</td>
                                <td className="border border-[#0b4a6e]">{day.check_out ?? ''}</td>
                                <td className="border border-[#0b4a6e]" />
                                <td className="border border-[#0b4a6e]" />
                                <td className="border border-[#0b4a6e]">{day.overtime?.start_time ?? ''}</td>
                                <td className="border border-[#0b4a6e]">{day.overtime?.end_time ?? ''}</td>
                                <td className="border border-[#0b4a6e]">{day.total_minutes ? hm(day.total_minutes) : '-'}</td>
                                <td className="border border-[#0b4a6e]">
                                    {attended ? day.late_minutes > 0 ? <span className="whitespace-nowrap rounded border border-red-400 bg-red-50 px-0.5 text-[9px] text-red-600">{day.late_minutes} MNT</span> : '✓' : ''}
                                </td>
                                <td className="border border-[#0b4a6e] px-0.5">
                                    {text && <span className={cn('inline-block max-w-[76px] truncate whitespace-nowrap rounded border px-1 text-[8.5px] font-bold leading-[13px]', tone)} title={day.status_label ?? day.holiday ?? undefined}>{text}</span>}
                                </td>
                            </tr>
                        );
                    })}
                </tbody>
            </table>
            <p className="mt-3 flex items-end gap-2">Signature <span className="flex-1 border-b border-[#0b4a6e]" /></p>
        </div>
    );
}

export function AttendanceCardDialog({ employee, open, onOpenChange, defaultDate }) {
    const [month, setMonth] = useState(Number(defaultDate.slice(5, 7)));
    const [year, setYear] = useState(Number(defaultDate.slice(0, 4)));
    const [side, setSide] = useState('a');
    const [data, setData] = useState(null);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState('');

    // Setiap dibuka: mulai dari bulan tanggal yang sedang dilihat
    useEffect(() => {
        if (open) {
            setMonth(Number(defaultDate.slice(5, 7)));
            setYear(Number(defaultDate.slice(0, 4)));
            setSide('a');
        }
    }, [open, employee?.id]);

    useEffect(() => {
        if (!open || !employee) return;

        const controller = new AbortController();
        setLoading(true);
        setError('');

        getJson(`${attendanceRoutes.card(employee.id)}?month=${month}&year=${year}`, controller.signal)
            .then((result) => {
                setData(result);
                setLoading(false);
            })
            .catch((e) => {
                if (e.name === 'AbortError') return;

                setError('Kartu presensi gagal dimuat. Tutup dialog lalu coba lagi.');
                setLoading(false);
            });

        return () => controller.abort();
    }, [open, employee?.id, month, year]);

    if (!employee) return null;

    const last = data?.month.days_in_month ?? 31;
    const first = data?.days.slice(0, 15) ?? [];
    const second = data?.days.slice(15) ?? [];
    const sheets = {
        a: [[first, 'Side A (1 - 15)']],
        b: [[second, `Side B (16 - ${last})`]],
        full: [[data?.days ?? [], `1 - ${last}`]],
        both: [[first, 'Side A (1 - 15)'], [second, `Side B (16 - ${last})`]],
    }[side];
    const years = Array.from({ length: 7 }, (_, i) => Number(defaultDate.slice(0, 4)) - 3 + i);

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="flex max-h-[94vh] flex-col gap-0 p-0 sm:max-w-5xl">
                <DialogHeader className="border-b px-5 py-3">
                    <DialogTitle className="flex items-center gap-2 text-base">
                        <IdCardIcon className="size-5 text-primary" />
                        Kartu Presensi Karyawan
                    </DialogTitle>
                    <DialogDescription className="text-xs">
                        {employee.full_name} • {employee.employee_code}
                        {employee.position_name && ` • ${employee.position_name}`}
                    </DialogDescription>
                </DialogHeader>

                <div className="flex flex-wrap items-center justify-between gap-2 border-b px-5 py-2">
                    <div className="flex gap-2">
                        <Select value={String(month)} onValueChange={(value) => setMonth(Number(value))}>
                            <SelectTrigger className="h-8 w-36 text-xs" aria-label="Bulan"><SelectValue /></SelectTrigger>
                            <SelectContent>{MONTHS.map((name, i) => <SelectItem key={name} value={String(i + 1)}>{name}</SelectItem>)}</SelectContent>
                        </Select>
                        <Select value={String(year)} onValueChange={(value) => setYear(Number(value))}>
                            <SelectTrigger className="h-8 w-24 text-xs" aria-label="Tahun"><SelectValue /></SelectTrigger>
                            <SelectContent>{years.map((y) => <SelectItem key={y} value={String(y)}>{y}</SelectItem>)}</SelectContent>
                        </Select>
                    </div>
                    <div className="flex items-center gap-2">
                        <div className="flex overflow-hidden rounded-md border" role="group" aria-label="Sisi kartu">
                            {SIDES.map((item) => (
                                <Button key={item.value} type="button" size="sm" variant={side === item.value ? 'default' : 'ghost'} className="h-8 rounded-none px-2.5 text-xs" onClick={() => setSide(item.value)}>
                                    {item.label}
                                </Button>
                            ))}
                        </div>
                        <Button type="button" size="sm" className="h-8 gap-1 text-xs" disabled={!data || loading} onClick={() => window.print()}>
                            <PrinterIcon className="size-3.5" />
                            Cetak
                        </Button>
                    </div>
                </div>

                <div className="flex-1 overflow-y-auto bg-muted/30 p-4">
                    {error ? (
                        <p role="alert" className="py-10 text-center text-sm text-destructive">{error}</p>
                    ) : !data ? (
                        <Skeleton className="mx-auto h-96 w-full max-w-[540px]" />
                    ) : (
                        <div className={cn('grid gap-4', side === 'both' && 'lg:grid-cols-2', loading && 'opacity-60')}>
                            {sheets.map(([days, label]) => <Sheet key={label} data={data} days={days} label={label} />)}
                        </div>
                    )}
                </div>

                <DialogFooter className="border-t px-5 py-2.5 sm:justify-between">
                    <p className="text-[11px] text-muted-foreground">Format standar kartu presensi fisik (Attendance Record). Cetak memakai kertas A4{side === 'both' ? ' mendatar' : ' tegak'}.</p>
                    <Button type="button" size="sm" variant="secondary" onClick={() => onOpenChange(false)}>
                        Tutup
                    </Button>
                </DialogFooter>
            </DialogContent>

            {/* Lembar cetak: di luar dialog, tersembunyi di layar, satu-satunya yang tampil saat dicetak */}
            {open && data && typeof document !== 'undefined' &&
                createPortal(
                    <div id="presence-print-root" className="hidden">
                        <style>{printCss(side === 'both')}</style>
                        <div className="flex items-start justify-center gap-[6mm]">
                            {sheets.map(([days, label]) => (
                                <Sheet key={label} data={data} days={days} label={label} print className={side === 'both' ? 'w-[134mm]' : 'w-[170mm]'} />
                            ))}
                        </div>
                    </div>,
                    document.body,
                )}
        </Dialog>
    );
}
