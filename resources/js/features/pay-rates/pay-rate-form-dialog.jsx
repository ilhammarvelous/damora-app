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
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { defaultEffectiveDate, minEffectiveDate } from '@/features/payroll-settings/constants';
import { payRateRoutes } from '@/features/pay-rates/routes';
import { formatDate } from '@/lib/format';
import { AlertIcon, SpinnerIcon } from '@/lib/icons';

/**
 * targets: [{ id, full_name, employee_code, current? }]. Satu karyawan: form terisi dari tarif saat ini.
 * Banyak karyawan: satu tarif diterapkan ke semuanya (isi massal).
 */
export function PayRateFormDialog({ open, onOpenChange, targets, methods, defaults, onSaved }) {
    const form = useForm({ pay_method: '', base_rate: '', overtime_rate_per_hour: '', effective_from: '' });
    const bulk = targets.length > 1;
    const minDate = minEffectiveDate(defaults);

    useEffect(() => {
        if (!open) return;

        const current = targets.length === 1 ? targets[0].current : null;

        form.clearErrors();
        form.setData({
            pay_method: current?.pay_method ?? methods[0]?.value ?? 'bulanan',
            base_rate: current ? String(current.base_rate) : '',
            overtime_rate_per_hour: current ? String(current.overtime_rate_per_hour) : '',
            effective_from: defaultEffectiveDate(defaults),
        });
    }, [open]);

    const unit = methods.find((method) => method.value === form.data.pay_method)?.unit ?? 'bulan';

    const employeesError =
        form.errors.employee_ids ?? Object.entries(form.errors).find(([key]) => key.startsWith('employee_ids.'))?.[1];

    const names = targets.slice(0, 5).map((target) => `${target.full_name} (${target.employee_code})`);
    const rest = targets.length - names.length;

    const submit = (event) => {
        event.preventDefault();

        form.transform((data) => ({
            ...data,
            employee_ids: targets.map((target) => target.id),
            base_rate: data.base_rate === '' ? '' : Number(data.base_rate),
            overtime_rate_per_hour: data.overtime_rate_per_hour === '' ? '' : Number(data.overtime_rate_per_hour),
        }));

        form.post(payRateRoutes.store, {
            preserveScroll: true,
            onSuccess: () => {
                onSaved?.();
                onOpenChange(false);
            },
        });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>{bulk ? `Atur tarif ${targets.length} karyawan` : 'Atur tarif gaji'}</DialogTitle>
                    <DialogDescription>
                        Tarif baru berlaku mulai tanggal yang dipilih. Tarif sebelumnya otomatis berakhir sehari sebelumnya dan
                        tetap tersimpan sebagai riwayat.
                    </DialogDescription>
                </DialogHeader>

                <div className="rounded-lg border bg-muted/40 p-3 text-sm">
                    {names.join(', ')}
                    {rest > 0 && ` dan ${rest} karyawan lainnya`}
                </div>

                {employeesError && (
                    <Alert variant="destructive">
                        <AlertIcon />
                        <AlertDescription>{employeesError}</AlertDescription>
                    </Alert>
                )}

                {defaults.last_final_end && (
                    <Alert>
                        <AlertIcon />
                        <AlertDescription>
                            Periode gaji sampai {formatDate(defaults.last_final_end)} sudah final, jadi tarif baru hanya bisa
                            berlaku mulai {formatDate(minDate)}.
                        </AlertDescription>
                    </Alert>
                )}

                <form onSubmit={submit} noValidate className="grid gap-4">
                    <FormField id="pay_method" label="Metode gaji" error={form.errors.pay_method}>
                        <Select value={form.data.pay_method} onValueChange={(value) => form.setData('pay_method', value)}>
                            <SelectTrigger id="pay_method" className="w-full">
                                <SelectValue placeholder="Pilih metode" />
                            </SelectTrigger>
                            <SelectContent>
                                {methods.map((method) => (
                                    <SelectItem key={method.value} value={method.value}>
                                        {method.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </FormField>

                    <FormField
                        id="base_rate"
                        label={`Gaji dasar per ${unit}`}
                        error={form.errors.base_rate}
                        hint={`Bilangan bulat rupiah, maksimal ${new Intl.NumberFormat('id-ID').format(defaults.max_base_rate)}.`}
                    >
                        <MoneyInput
                            id="base_rate"
                            value={form.data.base_rate}
                            onChange={(value) => form.setData('base_rate', value)}
                            maxDigits={String(defaults.max_base_rate).length}
                        />
                    </FormField>

                    <FormField
                        id="overtime_rate_per_hour"
                        label="Tarif lembur per jam"
                        error={form.errors.overtime_rate_per_hour}
                        hint="Isi 0 bila karyawan tidak mendapat upah lembur."
                    >
                        <MoneyInput
                            id="overtime_rate_per_hour"
                            value={form.data.overtime_rate_per_hour}
                            onChange={(value) => form.setData('overtime_rate_per_hour', value)}
                            maxDigits={String(defaults.max_overtime_rate).length}
                        />
                    </FormField>

                    <FormField id="effective_from" label="Berlaku mulai" error={form.errors.effective_from}>
                        <Input
                            id="effective_from"
                            type="date"
                            min={minDate}
                            max="2099-12-31"
                            value={form.data.effective_from}
                            onChange={(event) => form.setData('effective_from', event.target.value)}
                            className="sm:max-w-48"
                        />
                    </FormField>

                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
                            Batal
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            {form.processing && <SpinnerIcon className="animate-spin" />}
                            Simpan tarif
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
