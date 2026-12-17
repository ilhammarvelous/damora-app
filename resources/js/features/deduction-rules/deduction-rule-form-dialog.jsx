import { useForm } from '@inertiajs/react';
import { useEffect } from 'react';

import { FormField } from '@/components/shared/form-field';
import { MoneyInput } from '@/components/shared/money-input';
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
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import { deductionRuleRoutes } from '@/features/deduction-rules/routes';
import {
    defaultEffectiveDate,
    describeDeduction,
    minEffectiveDate,
    TYPE_DESCRIPTIONS,
} from '@/features/payroll-settings/constants';
import { formatDate } from '@/lib/format';
import { AlertIcon, SpinnerIcon } from '@/lib/icons';

export function DeductionRuleFormDialog({ open, onOpenChange, type, current, types, amountTypes, defaults }) {
    const form = useForm({
        is_active: true,
        interval_minutes: '15',
        tolerance_minutes: '0',
        amount_type: 'tetap',
        amount: '',
        effective_from: '',
    });

    const label = types.find((item) => item.value === type)?.label ?? '';
    const isLate = type === 'terlambat';
    const fixed = form.data.amount_type === 'tetap';
    const minDate = minEffectiveDate(defaults);

    // Formulir terisi dari versi yang sedang berlaku, supaya cukup mengubah yang perlu
    useEffect(() => {
        if (!open) return;

        form.clearErrors();
        form.setData({
            is_active: current?.is_active ?? true,
            interval_minutes: String(current?.interval_minutes ?? 15),
            tolerance_minutes: String(current?.tolerance_minutes ?? 0),
            amount_type: current?.amount_type ?? 'tetap',
            amount: current ? String(current.amount) : '',
            effective_from: defaultEffectiveDate(defaults),
        });
    }, [open, type]);

    const submit = (event) => {
        event.preventDefault();

        form.transform((data) => ({
            rule_type: type,
            is_active: data.is_active,
            interval_minutes: isLate && data.interval_minutes !== '' ? Number(data.interval_minutes) : null,
            tolerance_minutes: isLate ? Number(data.tolerance_minutes || 0) : 0,
            amount_type: data.amount_type,
            amount: Number(data.amount === '' ? 0 : data.amount),
            effective_from: data.effective_from,
        }));

        form.post(deductionRuleRoutes.store, {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        });
    };

    const preview = {
        rule_type: type,
        is_active: form.data.is_active,
        interval_minutes: form.data.interval_minutes,
        tolerance_minutes: form.data.tolerance_minutes || 0,
        amount_type: form.data.amount_type,
        amount: form.data.amount === '' ? 0 : form.data.amount,
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Versi baru: potongan {label.toLowerCase()}</DialogTitle>
                    <DialogDescription>
                        {TYPE_DESCRIPTIONS[type]} Versi baru tidak menimpa versi lama. Untuk mematikan potongan, buat versi
                        baru dengan saklar "Aktifkan potongan" dimatikan.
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
                    <div className="flex items-center justify-between gap-4 rounded-lg border p-3">
                        <div className="grid gap-1">
                            <Label htmlFor="is_active">Aktifkan potongan</Label>
                            <p className="text-sm text-muted-foreground">Bila mati, jenis potongan ini tidak dihitung.</p>
                        </div>
                        <Switch id="is_active" checked={form.data.is_active} onCheckedChange={(checked) => form.setData('is_active', checked)} />
                    </div>

                    {isLate && (
                        <div className="grid gap-4 sm:grid-cols-2">
                            <FormField
                                id="tolerance_minutes"
                                label="Toleransi (menit)"
                                error={form.errors.tolerance_minutes}
                                hint={`0 sampai ${defaults.max_tolerance_minutes}. Terlambat sampai batas ini tidak dipotong.`}
                            >
                                <Input
                                    id="tolerance_minutes"
                                    type="number"
                                    min={0}
                                    max={defaults.max_tolerance_minutes}
                                    value={form.data.tolerance_minutes}
                                    onChange={(e) => form.setData('tolerance_minutes', e.target.value)}
                                />
                            </FormField>
                            <FormField
                                id="interval_minutes"
                                label="Kelipatan (menit)"
                                error={form.errors.interval_minutes}
                                hint={`1 sampai ${defaults.max_interval_minutes}. Satu potongan per kelipatan ini.`}
                            >
                                <Input
                                    id="interval_minutes"
                                    type="number"
                                    min={1}
                                    max={defaults.max_interval_minutes}
                                    value={form.data.interval_minutes}
                                    onChange={(e) => form.setData('interval_minutes', e.target.value)}
                                />
                            </FormField>
                        </div>
                    )}

                    <FormField id="amount_type" label="Jenis nominal" error={form.errors.amount_type}>
                        <Select
                            value={form.data.amount_type}
                            onValueChange={(value) => form.setData((data) => ({ ...data, amount_type: value, amount: '' }))}
                        >
                            <SelectTrigger id="amount_type" className="w-full">
                                <SelectValue placeholder="Pilih jenis nominal" />
                            </SelectTrigger>
                            <SelectContent>
                                {amountTypes.map((item) => (
                                    <SelectItem key={item.value} value={item.value}>
                                        {item.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </FormField>

                    <FormField
                        id="amount"
                        label={fixed ? 'Nominal potongan' : 'Persentase dari upah harian'}
                        error={form.errors.amount}
                        hint={
                            fixed
                                ? `Bilangan bulat rupiah, maksimal ${new Intl.NumberFormat('id-ID').format(defaults.max_fixed_amount)}.`
                                : 'Antara 0 dan 100, maksimal dua angka di belakang koma.'
                        }
                    >
                        {fixed ? (
                            <MoneyInput
                                id="amount"
                                value={form.data.amount}
                                onChange={(value) => form.setData('amount', value)}
                                maxDigits={String(defaults.max_fixed_amount).length}
                            />
                        ) : (
                            <Input
                                id="amount"
                                type="number"
                                min={0}
                                max={100}
                                step={0.01}
                                inputMode="decimal"
                                value={form.data.amount}
                                onChange={(e) => form.setData('amount', e.target.value)}
                                className="sm:max-w-40"
                            />
                        )}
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
                        <p className="text-muted-foreground">{describeDeduction(preview)}</p>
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
