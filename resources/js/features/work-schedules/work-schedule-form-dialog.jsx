import { useForm } from '@inertiajs/react';
import { useEffect } from 'react';

import { FormField } from '@/components/shared/form-field';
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
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import {
    DAYS,
    DEFAULT_WORK_DAYS,
    MAX_OPEN_MINUTES,
    MAX_TOLERANCE_MINUTES,
} from '@/features/work-schedules/constants';
import { workScheduleRoutes } from '@/features/work-schedules/routes';
import { SpinnerIcon } from '@/lib/icons';

const blankForm = (hasDefault) => ({
    name: '',
    shift_code: '',
    clock_in_time: '07:00',
    clock_out_time: '15:00',
    break_start_time: '',
    break_end_time: '',
    late_tolerance_minutes: 0,
    clock_in_opens_minutes_before: 60,
    work_days: DEFAULT_WORK_DAYS,
    is_default: !hasDefault,
});

const formFrom = (schedule) => ({
    name: schedule.name,
    shift_code: schedule.shift_code ?? '',
    clock_in_time: schedule.clock_in_time,
    clock_out_time: schedule.clock_out_time,
    break_start_time: schedule.break_start_time ?? '',
    break_end_time: schedule.break_end_time ?? '',
    late_tolerance_minutes: schedule.late_tolerance_minutes,
    clock_in_opens_minutes_before: schedule.clock_in_opens_minutes_before,
    work_days: schedule.work_days,
    is_default: schedule.is_default,
});

export function WorkScheduleFormDialog({ open, onOpenChange, schedule = null, hasDefault }) {
    const isEdit = schedule !== null;
    const form = useForm(blankForm(hasDefault));

    // saklar default dikunci: shift default tidak bisa dimatikan, dan shift pertama selalu default
    const lockDefault = isEdit ? schedule.is_default : !hasDefault;

    // Setiap dialog dibuka: isi ulang data dan bersihkan galat sebelumnya
    useEffect(() => {
        if (!open) return;

        form.clearErrors();
        form.setData(isEdit ? formFrom(schedule) : blankForm(hasDefault));
    }, [open, schedule?.id]);

    const submit = (event) => {
        event.preventDefault();

        const options = { preserveScroll: true, onSuccess: () => onOpenChange(false) };

        if (isEdit) {
            form.put(workScheduleRoutes.update(schedule.id), options);
        } else {
            form.post(workScheduleRoutes.store, options);
        }
    };

    const toggleDay = (day, checked) => {
        const days = checked
            ? [...new Set([...form.data.work_days, day])]
            : form.data.work_days.filter((value) => value !== day);

        form.setData('work_days', days.sort((a, b) => a - b));
    };

    const { clock_in_time: clockIn, clock_out_time: clockOut } = form.data;
    const crossesMidnight = Boolean(clockIn && clockOut && clockOut < clockIn);

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>{isEdit ? 'Ubah shift kerja' : 'Tambah shift kerja'}</DialogTitle>
                    <DialogDescription>
                        Jam kerja ini menjadi acuan penilaian terlambat dan penghitungan lembur.
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} className="grid gap-4">
                    <div className="grid gap-4 sm:grid-cols-3">
                        <div className="sm:col-span-2">
                            <FormField id="name" label="Nama shift" error={form.errors.name}>
                                <Input
                                    id="name"
                                    value={form.data.name}
                                    onChange={(e) => form.setData('name', e.target.value)}
                                    placeholder="Contoh: Shift 1"
                                    autoFocus
                                />
                            </FormField>
                        </div>
                        <FormField id="shift_code" label="Kode (opsional)" error={form.errors.shift_code}>
                            <Input
                                id="shift_code"
                                value={form.data.shift_code}
                                onChange={(e) => form.setData('shift_code', e.target.value)}
                                placeholder="S1"
                            />
                        </FormField>
                    </div>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <FormField id="clock_in_time" label="Jam masuk" error={form.errors.clock_in_time}>
                            <Input
                                id="clock_in_time"
                                type="time"
                                value={form.data.clock_in_time}
                                onChange={(e) => form.setData('clock_in_time', e.target.value)}
                            />
                        </FormField>
                        <FormField
                            id="clock_out_time"
                            label="Jam pulang"
                            error={form.errors.clock_out_time}
                            hint={crossesMidnight ? 'Shift ini melewati tengah malam.' : undefined}
                        >
                            <Input
                                id="clock_out_time"
                                type="time"
                                value={form.data.clock_out_time}
                                onChange={(e) => form.setData('clock_out_time', e.target.value)}
                            />
                        </FormField>
                    </div>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <FormField
                            id="break_start_time"
                            label="Mulai istirahat (opsional)"
                            error={form.errors.break_start_time}
                        >
                            <Input
                                id="break_start_time"
                                type="time"
                                value={form.data.break_start_time}
                                onChange={(e) => form.setData('break_start_time', e.target.value)}
                            />
                        </FormField>
                        <FormField
                            id="break_end_time"
                            label="Selesai istirahat (opsional)"
                            error={form.errors.break_end_time}
                        >
                            <Input
                                id="break_end_time"
                                type="time"
                                value={form.data.break_end_time}
                                onChange={(e) => form.setData('break_end_time', e.target.value)}
                            />
                        </FormField>
                    </div>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <FormField
                            id="late_tolerance_minutes"
                            label="Toleransi terlambat (menit)"
                            error={form.errors.late_tolerance_minutes}
                            hint={`0 sampai ${MAX_TOLERANCE_MINUTES} menit setelah jam masuk.`}
                        >
                            <Input
                                id="late_tolerance_minutes"
                                type="number"
                                min={0}
                                max={MAX_TOLERANCE_MINUTES}
                                value={form.data.late_tolerance_minutes}
                                onChange={(e) => form.setData('late_tolerance_minutes', e.target.value)}
                            />
                        </FormField>
                        <FormField
                            id="clock_in_opens_minutes_before"
                            label="Absen dibuka sebelum jam masuk (menit)"
                            error={form.errors.clock_in_opens_minutes_before}
                            hint={`0 sampai ${MAX_OPEN_MINUTES} menit.`}
                        >
                            <Input
                                id="clock_in_opens_minutes_before"
                                type="number"
                                min={0}
                                max={MAX_OPEN_MINUTES}
                                value={form.data.clock_in_opens_minutes_before}
                                onChange={(e) => form.setData('clock_in_opens_minutes_before', e.target.value)}
                            />
                        </FormField>
                    </div>

                    <fieldset className="grid gap-2">
                        <legend className="text-sm font-medium">Hari kerja</legend>
                        <div className="flex flex-wrap gap-x-5 gap-y-2">
                            {DAYS.map((day) => (
                                <div key={day.value} className="flex items-center gap-2">
                                    <Checkbox
                                        id={`day-${day.value}`}
                                        checked={form.data.work_days.includes(day.value)}
                                        onCheckedChange={(checked) => toggleDay(day.value, checked === true)}
                                    />
                                    <Label htmlFor={`day-${day.value}`} className="font-normal">
                                        {day.label}
                                    </Label>
                                </div>
                            ))}
                        </div>
                        {(form.errors.work_days || form.errors['work_days.0']) && (
                            <p role="alert" className="text-sm text-destructive">
                                {form.errors.work_days ?? form.errors['work_days.0']}
                            </p>
                        )}
                    </fieldset>

                    <div className="grid gap-2">
                        <div className="flex items-center justify-between gap-4 rounded-lg border p-3">
                            <div className="grid gap-1">
                                <Label htmlFor="is_default">Jadikan shift default</Label>
                                <p className="text-sm text-muted-foreground">
                                    {lockDefault
                                        ? isEdit
                                            ? 'Ini shift default. Untuk menggantinya, jadikan shift lain sebagai default.'
                                            : 'Shift pertama otomatis menjadi default.'
                                        : 'Dipakai karyawan yang belum punya shift khusus. Hanya satu shift yang bisa menjadi default.'}
                                </p>
                            </div>
                            <Switch
                                id="is_default"
                                checked={form.data.is_default}
                                disabled={lockDefault}
                                onCheckedChange={(checked) => form.setData('is_default', checked)}
                            />
                        </div>
                        {form.errors.is_default && (
                            <p role="alert" className="text-sm text-destructive">
                                {form.errors.is_default}
                            </p>
                        )}
                    </div>

                    <DialogFooter>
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
