import { useForm } from '@inertiajs/react';
import { useEffect } from 'react';

import { FormField } from '@/components/shared/form-field';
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
import { leaveRoutes } from '@/features/leave/routes';
import { SpinnerIcon } from '@/lib/icons';

export function EntitlementDialog({ employee, defaultEntitlement, open, onOpenChange }) {
    const form = useForm({ annual_leave_days: '' });
    const { data, errors } = form;

    useEffect(() => {
        if (!open || !employee) return;

        form.clearErrors();
        form.setData('annual_leave_days', String(employee.entitlement));
    }, [open, employee?.id]);

    if (!employee) return null;

    const save = (reset) => {
        form.transform(() => ({ annual_leave_days: reset ? '' : data.annual_leave_days }));
        form.put(leaveRoutes.entitlement(employee.id), { preserveScroll: true, onSuccess: () => onOpenChange(false) });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-sm">
                <DialogHeader>
                    <DialogTitle>Atur Hak Cuti</DialogTitle>
                    <DialogDescription className="text-xs">
                        {employee.full_name} ({employee.employee_code}). Berlaku untuk setiap tahun sampai diubah lagi.
                    </DialogDescription>
                </DialogHeader>

                <form
                    onSubmit={(event) => {
                        event.preventDefault();
                        save(false);
                    }}
                    noValidate
                    className="grid gap-3"
                >
                    <FormField id="annual_leave_days" label="Hak cuti per tahun" error={errors.annual_leave_days} hint={`Bawaan perusahaan: ${defaultEntitlement} hari.`}>
                        <div className="flex">
                            <Input id="annual_leave_days" type="number" min={0} max={365} inputMode="numeric" value={data.annual_leave_days} onChange={(e) => form.setData('annual_leave_days', e.target.value)} className="h-8 rounded-r-none text-xs" autoFocus />
                            <span className="flex items-center rounded-r-md border border-l-0 bg-muted px-3 text-xs text-muted-foreground">Hari</span>
                        </div>
                    </FormField>

                    <DialogFooter className="sm:justify-between">
                        <Button type="button" variant="secondary" size="sm" disabled={!employee.is_custom || form.processing} onClick={() => save(true)}>
                            Ikuti bawaan
                        </Button>
                        <div className="flex gap-2">
                            <Button type="button" variant="outline" size="sm" onClick={() => onOpenChange(false)}>
                                Batal
                            </Button>
                            <Button type="submit" size="sm" disabled={form.processing}>
                                {form.processing && <SpinnerIcon className="animate-spin" />}
                                Simpan
                            </Button>
                        </div>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
