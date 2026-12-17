import { useForm } from '@inertiajs/react';
import { useEffect } from 'react';

import { FormField } from '@/components/shared/form-field';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { overtimeRuleRoutes } from '@/features/overtime-rules/routes';
import { defaultEffectiveDate, describeOvertime, minEffectiveDate } from '@/features/payroll-settings/constants';
import { formatDate } from '@/lib/format';
import { AlertIcon, SpinnerIcon } from '@/lib/icons';

export function OvertimeRuleFormDialog({ open, onOpenChange, current, modes, defaults }) {
    const form = useForm({ rounding_mode: 'terdekat', rounding_interval_minutes: '15', minimum_minutes: '0', effective_from: '' });
    const minDate = minEffectiveDate(defaults);
    const noRounding = form.data.rounding_mode === 'tidak';

    // Formulir terisi dari versi yang sedang berlaku, supaya cukup mengubah yang perlu
    useEffect(() => {
        if (!open) return;

        form.clearErrors();
        form.setData({
            rounding_mode: current?.rounding_mode ?? 'terdekat',
            rounding_interval_minutes: String(current && current.rounding_mode !== 'tidak' ? current.rounding_interval_minutes : 15),
            minimum_minutes: String(current?.minimum_minutes ?? 0),
            effective_from: defaultEffectiveDate(defaults),
        });
    }, [open]);

    const submit = (event) => {
        event.preventDefault();

        form.transform((data) => ({
            ...data,
            rounding_interval_minutes: data.rounding_mode === 'tidak' || data.rounding_interval_minutes === '' ? null : Number(data.rounding_interval_minutes),
            minimum_minutes: data.minimum_minutes === '' ? '' : Number(data.minimum_minutes),
        }));

        form.post(overtimeRuleRoutes.store, {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Buat versi aturan lembur</DialogTitle>
                    <DialogDescription>
                        Versi baru tidak menimpa versi lama, karena catatan lembur yang sudah ada merujuk versi yang berlaku
                        saat itu.
                    </DialogDescription>
                </DialogHeader>

                {defaults.last_final_end && (
                    <Alert>
                        <AlertIcon />
                        <AlertDescription>
                            Periode gaji sampai {formatDate(defaults.last_final_end)} sudah final, jadi versi baru hanya bisa
                            berlaku mulai {formatDate(minDate)}.
                        </AlertDescription>
                    </Alert>
                )}

                <form onSubmit={submit} noValidate className="grid gap-4">
                    <FormField id="rounding_mode" label="Cara pembulatan" error={form.errors.rounding_mode}>
                        <Select value={form.data.rounding_mode} onValueChange={(value) => form.setData('rounding_mode', value)}>
                            <SelectTrigger id="rounding_mode" className="w-full">
                                <SelectValue placeholder="Pilih cara pembulatan" />
                            </SelectTrigger>
                            <SelectContent>
                                {modes.map((mode) => (
                                    <SelectItem key={mode.value} value={mode.value}>
                                        {mode.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </FormField>

                    {!noRounding && (
                        <FormField
                            id="rounding_interval_minutes"
                            label="Kelipatan pembulatan (menit)"
                            error={form.errors.rounding_interval_minutes}
                            hint={`Antara 1 dan ${defaults.max_interval_minutes} menit. Contoh: 15 berarti kelipatan 15 menit.`}
                        >
                            <Input
                                id="rounding_interval_minutes"
                                type="number"
                                min={1}
                                max={defaults.max_interval_minutes}
                                value={form.data.rounding_interval_minutes}
                                onChange={(e) => form.setData('rounding_interval_minutes', e.target.value)}
                                className="sm:max-w-40"
                            />
                        </FormField>
                    )}

                    <FormField
                        id="minimum_minutes"
                        label="Lembur minimum (menit)"
                        error={form.errors.minimum_minutes}
                        hint={`Lembur yang lebih singkat dari ini tidak dihitung. Antara 0 dan ${defaults.max_minimum_minutes} menit.`}
                    >
                        <Input
                            id="minimum_minutes"
                            type="number"
                            min={0}
                            max={defaults.max_minimum_minutes}
                            value={form.data.minimum_minutes}
                            onChange={(e) => form.setData('minimum_minutes', e.target.value)}
                            className="sm:max-w-40"
                        />
                    </FormField>

                    <FormField id="effective_from" label="Berlaku mulai" error={form.errors.effective_from}>
                        <Input
                            id="effective_from"
                            type="date"
                            min={minDate}
                            max="2099-12-31"
                            value={form.data.effective_from}
                            onChange={(e) => form.setData('effective_from', e.target.value)}
                            className="sm:max-w-48"
                        />
                    </FormField>

                    <div className="rounded-lg border bg-muted/40 p-3 text-sm">
                        <p className="font-medium">Ringkasan</p>
                        <p className="text-muted-foreground">{describeOvertime(form.data)}</p>
                    </div>

                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
                            Batal
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            {form.processing && <SpinnerIcon className="animate-spin" />}
                            Simpan versi
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
