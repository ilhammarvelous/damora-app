import { useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';

import { FormField } from '@/components/shared/form-field';
import { Alert, AlertDescription } from '@/components/ui/alert';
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
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { assignmentRoutes } from '@/features/schedule-assignments/routes';
import { scheduleLabel, TARGET_TYPES } from '@/features/schedule-assignments/constants';
import { InfoIcon, SpinnerIcon } from '@/lib/icons';

const blankForm = (defaultDate) => ({
    target_type: 'employee',
    target_id: '',
    schedule_id: '',
    effective_from: defaultDate,
    effective_until: '',
});

export function AssignmentFormDialog({ open, onOpenChange, employeeOptions, groupOptions, scheduleOptions, defaultDate }) {
    const form = useForm(blankForm(defaultDate));
    const [openEnded, setOpenEnded] = useState(true);

    // Setiap dialog dibuka: isi ulang data dan bersihkan galat sebelumnya
    useEffect(() => {
        if (!open) return;

        form.clearErrors();
        form.setData(blankForm(defaultDate));
        setOpenEnded(true);
    }, [open]);

    const isEmployee = form.data.target_type === 'employee';
    const targets = isEmployee
        ? employeeOptions.map((employee) => ({ value: String(employee.id), label: `${employee.employee_code} · ${employee.full_name}` }))
        : groupOptions.map((group) => ({ value: String(group.id), label: group.name }));

    const submit = (event) => {
        event.preventDefault();

        if (!openEnded && form.data.effective_until === '') {
            form.setError('effective_until', 'Tanggal berakhir wajib diisi, atau pilih "Tanpa tanggal berakhir".');
            return;
        }

        form.transform((data) => ({ ...data, effective_until: openEnded ? null : data.effective_until }));
        form.post(assignmentRoutes.store, { preserveScroll: true, onSuccess: () => onOpenChange(false) });
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Tambah penerapan shift</DialogTitle>
                    <DialogDescription>
                        Menetapkan shift yang berlaku untuk seorang karyawan atau satu kelompok pada rentang tanggal tertentu.
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} noValidate className="grid gap-4">
                    <div className="grid gap-2">
                        <Label>Diterapkan ke</Label>
                        <Tabs
                            value={form.data.target_type}
                            onValueChange={(value) => form.setData((data) => ({ ...data, target_type: value, target_id: '' }))}
                        >
                            <TabsList>
                                {TARGET_TYPES.map((type) => (
                                    <TabsTrigger key={type.value} value={type.value}>
                                        {type.label}
                                    </TabsTrigger>
                                ))}
                            </TabsList>
                        </Tabs>
                    </div>

                    <FormField
                        id="target_id"
                        label={isEmployee ? 'Karyawan' : 'Kelompok'}
                        error={form.errors.target_id}
                        hint={
                            targets.length === 0
                                ? isEmployee
                                    ? 'Belum ada karyawan aktif.'
                                    : 'Belum ada kelompok. Buat kelompok terlebih dahulu.'
                                : isEmployee
                                    ? undefined
                                    : 'Berlaku untuk anggota kelompok saat ini dan karyawan yang bergabung kemudian.'
                        }
                    >
                        <Select value={form.data.target_id} onValueChange={(value) => form.setData('target_id', value)}>
                            <SelectTrigger id="target_id" className="w-full">
                                <SelectValue placeholder={isEmployee ? 'Pilih karyawan' : 'Pilih kelompok'} />
                            </SelectTrigger>
                            <SelectContent>
                                {targets.map((target) => (
                                    <SelectItem key={target.value} value={target.value}>
                                        {target.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </FormField>

                    <FormField
                        id="schedule_id"
                        label="Shift"
                        error={form.errors.schedule_id}
                        hint={scheduleOptions.length === 0 ? 'Belum ada shift aktif. Buat shift terlebih dahulu.' : undefined}
                    >
                        <Select value={form.data.schedule_id} onValueChange={(value) => form.setData('schedule_id', value)}>
                            <SelectTrigger id="schedule_id" className="w-full">
                                <SelectValue placeholder="Pilih shift" />
                            </SelectTrigger>
                            <SelectContent>
                                {scheduleOptions.map((schedule) => (
                                    <SelectItem key={schedule.id} value={String(schedule.id)}>
                                        {scheduleLabel(schedule)}
                                        {schedule.is_default ? ' (default)' : ''}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </FormField>

                    <FormField id="effective_from" label="Berlaku mulai" error={form.errors.effective_from}>
                        <Input
                            id="effective_from"
                            type="date"
                            min="2000-01-01"
                            max="2099-12-31"
                            value={form.data.effective_from}
                            onChange={(e) => form.setData('effective_from', e.target.value)}
                        />
                    </FormField>

                    <div className="grid gap-3">
                        <div className="flex items-center gap-2">
                            <Checkbox
                                id="open_ended"
                                checked={openEnded}
                                onCheckedChange={(checked) => setOpenEnded(checked === true)}
                            />
                            <Label htmlFor="open_ended" className="font-normal">
                                Tanpa tanggal berakhir (berlaku seterusnya)
                            </Label>
                        </div>

                        {!openEnded && (
                            <FormField id="effective_until" label="Berlaku sampai" error={form.errors.effective_until}>
                                <Input
                                    id="effective_until"
                                    type="date"
                                    min={form.data.effective_from || '2000-01-01'}
                                    max="2099-12-31"
                                    value={form.data.effective_until}
                                    onChange={(e) => form.setData('effective_until', e.target.value)}
                                />
                            </FormField>
                        )}
                    </div>

                    {openEnded && (
                        <Alert>
                            <InfoIcon />
                            <AlertDescription>
                                Penerapan sebelumnya yang tanpa tanggal berakhir akan diakhiri otomatis sehari sebelum
                                tanggal mulai ini. Untuk perubahan sementara, gunakan roster.
                            </AlertDescription>
                        </Alert>
                    )}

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
