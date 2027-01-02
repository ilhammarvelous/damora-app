import { useForm } from '@inertiajs/react';

import { FormField } from '@/components/shared/form-field';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { leaveRoutes } from '@/features/leave/routes';
import { SettingsIcon, SpinnerIcon } from '@/lib/icons';

const unit = (text) => <span className="flex items-center rounded-r-md border border-l-0 bg-muted px-3 text-xs text-muted-foreground">{text}</span>;

export function LeaveSettingsCard({ settings }) {
    const form = useForm({
        annual_leave_days: String(settings.annual_leave_days),
        monthly_izin_quota_days: settings.monthly_izin_quota_days === null ? '' : String(settings.monthly_izin_quota_days),
    });
    const { data, errors } = form;

    const submit = (event) => {
        event.preventDefault();
        form.put(leaveRoutes.typeSettings, { preserveScroll: true });
    };

    return (
        <Card className="gap-0 py-0">
            <form onSubmit={submit} noValidate>
                <CardHeader className="gap-1 border-b py-3">
                    <CardTitle className="flex items-center gap-2 text-sm">
                        <SettingsIcon className="size-4 text-primary" />
                        Hak Cuti dan Kuota Izin
                    </CardTitle>
                    <CardDescription className="text-xs">Berlaku untuk seluruh karyawan. Hak cuti setiap karyawan bisa diatur khusus lewat halaman Lihat Sisa Cuti.</CardDescription>
                </CardHeader>
                <CardContent className="grid gap-4 py-4 sm:grid-cols-2">
                    <FormField id="annual_leave_days" label="Hak cuti bawaan per tahun" error={errors.annual_leave_days} hint="Cuti melebihi hak hanya menampilkan peringatan, dan sisa cuti karyawan menjadi negatif.">
                        <div className="flex">
                            <Input id="annual_leave_days" type="number" min={0} max={365} inputMode="numeric" value={data.annual_leave_days} onChange={(e) => form.setData('annual_leave_days', e.target.value)} className="h-8 rounded-r-none text-xs" />
                            {unit('Hari / tahun')}
                        </div>
                    </FormField>
                    <FormField id="monthly_izin_quota_days" label="Kuota izin per bulan" error={errors.monthly_izin_quota_days} hint="Kosongkan bila izin tanpa batas. Kelebihannya dipotong saat penggajian.">
                        <div className="flex">
                            <Input id="monthly_izin_quota_days" type="number" min={0} max={31} step="0.5" inputMode="decimal" value={data.monthly_izin_quota_days} onChange={(e) => form.setData('monthly_izin_quota_days', e.target.value)} className="h-8 rounded-r-none text-xs" placeholder="Tanpa batas" />
                            {unit('Hari / bulan')}
                        </div>
                    </FormField>
                </CardContent>
                <CardFooter className="justify-end border-t py-3">
                    <Button type="submit" size="sm" disabled={form.processing}>
                        {form.processing && <SpinnerIcon className="animate-spin" />}
                        Simpan Pengaturan
                    </Button>
                </CardFooter>
            </form>
        </Card>
    );
}
