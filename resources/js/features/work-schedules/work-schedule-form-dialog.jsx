import { useForm } from '@inertiajs/react';
import { Fragment, useEffect } from 'react';

import { FormField } from '@/components/shared/form-field';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { DAYS, TYPE_BADGE } from '@/features/work-schedules/constants';
import { workScheduleRoutes } from '@/features/work-schedules/routes';
import { formatDuration, workMinutes } from '@/features/work-schedules/time';
import { AlertIcon, BuildingIcon, ScheduleIcon, SpinnerIcon } from '@/lib/icons';
import { cn } from '@/lib/utils';

const HOUR_KEYS = ['check_in_open_minutes', 'start_time', 'late_tolerance_minutes', 'end_time', 'break_start_time', 'break_end_time'];

const hours = (source) => ({
    check_in_open_minutes: String(source.check_in_open_minutes),
    start_time: source.start_time,
    late_tolerance_minutes: String(source.late_tolerance_minutes),
    end_time: source.end_time,
    break_start_time: source.break_start_time ?? '',
    break_end_time: source.break_end_time ?? '',
});

// Isian awal sama dengan referensi; hari kerja dicentang sendiri oleh pengguna
const blankForm = (defaults) => ({
    name: '',
    type: 'office',
    days: DAYS.map((day) => ({ day_of_week: day.value, is_active: false, ...hours(defaults) })),
    ...hours(defaults),
});

const formFrom = (schedule, defaults) => {
    const byDay = new Map(schedule.days.map((day) => [day.day_of_week, day]));

    return {
        name: schedule.name,
        type: schedule.type,
        days: DAYS.map((day) => {
            const row = byDay.get(day.value);

            return { day_of_week: day.value, is_active: row?.is_active ?? false, ...hours(row ?? defaults) };
        }),
        ...hours(schedule.type === 'shift' ? schedule.days[0] : defaults),
    };
};

const MinutesInput = ({ value, onChange, disabled, label }) => (
    <Input type="number" min={0} max={240} inputMode="numeric" value={value} onChange={(e) => onChange(e.target.value)} disabled={disabled} aria-label={label} className="w-20" />
);

const TimeInput = ({ value, onChange, disabled, label }) => (
    <Input type="time" value={value} onChange={(e) => onChange(e.target.value)} disabled={disabled} aria-label={label} className="w-32" />
);

export function WorkScheduleFormDialog({ open, onOpenChange, schedule = null, defaults }) {
    const isEdit = schedule !== null;
    const form = useForm(blankForm(defaults));
    const { data, errors } = form;
    const office = data.type === 'office';

    // Setiap dialog dibuka: isi ulang data dan bersihkan galat sebelumnya
    useEffect(() => {
        if (!open) return;

        form.clearErrors();
        form.setData(isEdit ? formFrom(schedule, defaults) : blankForm(defaults));
    }, [open, schedule?.id]);

    const setDay = (index, key, value) =>
        form.setData('days', data.days.map((day, i) => (i === index ? { ...day, [key]: value } : day)));

    const rowErrors = (index) =>
        Object.entries(errors)
            .filter(([key]) => key.startsWith(`days.${index}.`))
            .map(([, message]) => message);

    const generalErrors = [
        ...new Set(
            Object.entries(errors)
                .filter(([key]) => key !== 'name' && !/^days\.\d+\./.test(key))
                .map(([, message]) => message),
        ),
    ];

    const weekMinutes = data.days.reduce(
        (sum, day) => sum + (day.is_active ? (workMinutes(day.start_time, day.end_time, day.break_start_time, day.break_end_time) ?? 0) : 0),
        0,
    );
    const shiftMinutes = workMinutes(data.start_time, data.end_time, data.break_start_time, data.break_end_time);
    const crossesMidnight = !office && data.start_time && data.end_time && data.end_time < data.start_time;

    const submit = (event) => {
        event.preventDefault();

        form.transform((payload) =>
            payload.type === 'office'
                ? { name: payload.name, type: payload.type, days: payload.days }
                : { name: payload.name, type: payload.type, ...Object.fromEntries(HOUR_KEYS.map((key) => [key, payload[key]])) },
        );

        const options = { preserveScroll: true, onSuccess: () => onOpenChange(false) };

        if (isEdit) {
            form.put(workScheduleRoutes.update(schedule.id), options);
        } else {
            form.post(workScheduleRoutes.store, options);
        }
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            {/* Header dan footer tetap terlihat; hanya bagian isi yang bisa digulir */}
            <DialogContent className={cn('flex max-h-[92vh] flex-col gap-0 p-0', office ? 'sm:max-w-6xl' : 'sm:max-w-3xl')}>
                <DialogHeader className="border-b px-6 py-4">
                    <DialogTitle>{isEdit ? 'Ubah Data' : 'Tambah Data'}</DialogTitle>
                    <DialogDescription>
                        {office
                            ? 'Jam kerja Office berlaku berulang tiap minggu. Centang hari kerja lalu atur jamnya.'
                            : 'Jam kerja Shift berlaku sama untuk semua hari. Tanggal pemakaiannya diatur lewat Buat Jadwal Kerja.'}
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} noValidate className="flex min-h-0 flex-1 flex-col">
                    <div className="grid flex-1 content-start gap-5 overflow-y-auto px-6 py-5">
                        {isEdit ? (
                            <div>
                                <Badge className={cn(TYPE_BADGE[data.type])}>{office ? 'Office' : 'Shift'}</Badge>
                                <span className="ml-2 text-sm text-muted-foreground">Tipe tidak bisa diubah.</span>
                            </div>
                        ) : (
                            <div className="flex justify-center">
                                <div className="flex overflow-hidden rounded-md border" role="group" aria-label="Tipe jam kerja">
                                    <Button type="button" variant={office ? 'default' : 'ghost'} className="rounded-none" onClick={() => form.setData('type', 'office')}>
                                        <BuildingIcon />
                                        Office
                                    </Button>
                                    <Button type="button" variant={!office ? 'default' : 'ghost'} className="rounded-none" onClick={() => form.setData('type', 'shift')}>
                                        <ScheduleIcon />
                                        Shift
                                    </Button>
                                </div>
                            </div>
                        )}

                        <FormField id="name" label={office ? 'Nama' : 'Nama Jadwal Shift'} error={errors.name}>
                            <Input
                                id="name"
                                value={data.name}
                                onChange={(e) => form.setData('name', e.target.value)}
                                placeholder={office ? 'Contoh: Office Hour' : 'Contoh: Shift Pagi'}
                                maxLength={100}
                                autoFocus
                            />
                        </FormField>

                        {office ? (
                            <div className="overflow-x-auto rounded-lg border">
                                <Table className="min-w-[960px]">
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead className="w-14 text-center">Aktif</TableHead>
                                            <TableHead>Hari</TableHead>
                                            <TableHead>Batas Awal Presensi (menit)</TableHead>
                                            <TableHead>Jam Kerja (Mulai)</TableHead>
                                            <TableHead>Batas Akhir Presensi (menit)</TableHead>
                                            <TableHead>Jam Kerja (Selesai)</TableHead>
                                            <TableHead>Istirahat Mulai</TableHead>
                                            <TableHead>Istirahat Selesai</TableHead>
                                            <TableHead className="text-right">Total Jam</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {DAYS.map((day, index) => {
                                            const row = data.days[index];
                                            const messages = rowErrors(index);
                                            const total = workMinutes(row.start_time, row.end_time, row.break_start_time, row.break_end_time);
                                            const off = !row.is_active;

                                            return (
                                                <Fragment key={day.value}>
                                                    <TableRow>
                                                        <TableCell className="text-center">
                                                            <Checkbox
                                                                checked={row.is_active}
                                                                onCheckedChange={(checked) => setDay(index, 'is_active', checked === true)}
                                                                aria-label={`Aktifkan ${day.label}`}
                                                            />
                                                        </TableCell>
                                                        <TableCell className="font-medium">{day.label}</TableCell>
                                                        <TableCell>
                                                            <MinutesInput value={row.check_in_open_minutes} disabled={off} label={`Batas awal presensi ${day.label}`} onChange={(v) => setDay(index, 'check_in_open_minutes', v)} />
                                                        </TableCell>
                                                        <TableCell>
                                                            <TimeInput value={row.start_time} disabled={off} label={`Jam mulai ${day.label}`} onChange={(v) => setDay(index, 'start_time', v)} />
                                                        </TableCell>
                                                        <TableCell>
                                                            <MinutesInput value={row.late_tolerance_minutes} disabled={off} label={`Batas akhir presensi ${day.label}`} onChange={(v) => setDay(index, 'late_tolerance_minutes', v)} />
                                                        </TableCell>
                                                        <TableCell>
                                                            <TimeInput value={row.end_time} disabled={off} label={`Jam selesai ${day.label}`} onChange={(v) => setDay(index, 'end_time', v)} />
                                                        </TableCell>
                                                        <TableCell>
                                                            <TimeInput value={row.break_start_time} disabled={off} label={`Istirahat mulai ${day.label}`} onChange={(v) => setDay(index, 'break_start_time', v)} />
                                                        </TableCell>
                                                        <TableCell>
                                                            <TimeInput value={row.break_end_time} disabled={off} label={`Istirahat selesai ${day.label}`} onChange={(v) => setDay(index, 'break_end_time', v)} />
                                                        </TableCell>
                                                        <TableCell className={cn('whitespace-nowrap text-right font-semibold tabular-nums', off && 'text-muted-foreground')}>
                                                            {formatDuration(total)}
                                                        </TableCell>
                                                    </TableRow>
                                                    {messages.length > 0 && (
                                                        <TableRow>
                                                            <TableCell colSpan={9} className="py-1.5 text-sm text-destructive">
                                                                {day.label}: {messages.join(' ')}
                                                            </TableCell>
                                                        </TableRow>
                                                    )}
                                                </Fragment>
                                            );
                                        })}
                                        <TableRow className="bg-muted/40">
                                            <TableCell colSpan={8} className="text-right font-semibold">
                                                Total per minggu
                                            </TableCell>
                                            <TableCell className="whitespace-nowrap text-right font-semibold tabular-nums">{formatDuration(weekMinutes)}</TableCell>
                                        </TableRow>
                                    </TableBody>
                                </Table>
                            </div>
                        ) : (
                            <div className="grid gap-4 sm:grid-cols-2">
                                <FormField id="check_in_open_minutes" label="Batas Awal Presensi (menit)" error={errors.check_in_open_minutes} hint="Berapa menit sebelum jam mulai karyawan sudah boleh absen.">
                                    <Input id="check_in_open_minutes" type="number" min={0} max={240} value={data.check_in_open_minutes} onChange={(e) => form.setData('check_in_open_minutes', e.target.value)} />
                                </FormField>
                                <FormField id="start_time" label="Jam Kerja Mulai" error={errors.start_time}>
                                    <Input id="start_time" type="time" value={data.start_time} onChange={(e) => form.setData('start_time', e.target.value)} />
                                </FormField>
                                <FormField id="late_tolerance_minutes" label="Batas Akhir Presensi (menit)" error={errors.late_tolerance_minutes} hint="Toleransi setelah jam mulai sebelum dihitung terlambat.">
                                    <Input id="late_tolerance_minutes" type="number" min={0} max={120} value={data.late_tolerance_minutes} onChange={(e) => form.setData('late_tolerance_minutes', e.target.value)} />
                                </FormField>
                                <FormField id="end_time" label="Jam Kerja Selesai" error={errors.end_time} hint={crossesMidnight ? 'Melewati tengah malam: selesai pada hari berikutnya.' : undefined}>
                                    <Input id="end_time" type="time" value={data.end_time} onChange={(e) => form.setData('end_time', e.target.value)} />
                                </FormField>
                                <FormField id="break_start_time" label="Istirahat Mulai" error={errors.break_start_time}>
                                    <Input id="break_start_time" type="time" value={data.break_start_time} onChange={(e) => form.setData('break_start_time', e.target.value)} />
                                </FormField>
                                <FormField id="break_end_time" label="Istirahat Selesai" error={errors.break_end_time} hint="Kosongkan kedua isian istirahat bila tidak ada istirahat.">
                                    <Input id="break_end_time" type="time" value={data.break_end_time} onChange={(e) => form.setData('break_end_time', e.target.value)} />
                                </FormField>
                                <FormField id="total" label="Total Jam">
                                    <Input id="total" value={formatDuration(shiftMinutes)} readOnly disabled />
                                </FormField>
                            </div>
                        )}

                        {generalErrors.length > 0 && (
                            <Alert variant="destructive">
                                <AlertIcon />
                                <AlertDescription>{generalErrors.join(' ')}</AlertDescription>
                            </Alert>
                        )}
                    </div>

                    <DialogFooter className="border-t px-6 py-4 sm:justify-between">
                        <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
                            Batal
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            {form.processing && <SpinnerIcon className="animate-spin" />}
                            Simpan
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
