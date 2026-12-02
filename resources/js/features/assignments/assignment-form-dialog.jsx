import { useForm } from '@inertiajs/react';
import { useEffect, useMemo } from 'react';

import { CoordinateFields } from '@/components/shared/coordinate-fields';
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
import { Textarea } from '@/components/ui/textarea';
import { defaultWindow, MAX_EMPLOYEES } from '@/features/assignments/constants';
import { assignmentRoutes } from '@/features/assignments/routes';
import { SalesPicker } from '@/features/assignments/sales-picker';
import { AlertIcon, SpinnerIcon } from '@/lib/icons';

const blankForm = (defaults) => {
    const window = defaultWindow(defaults.now_local);

    return {
        title: '',
        description: '',
        address: '',
        latitude: '',
        longitude: '',
        radius_m: defaults.radius_m,
        start_at: window.start,
        end_at: window.end,
        employee_ids: [],
    };
};

const formFrom = (assignment) => ({
    title: assignment.title,
    description: assignment.description ?? '',
    address: assignment.address ?? '',
    latitude: assignment.latitude,
    longitude: assignment.longitude,
    radius_m: assignment.radius_m,
    start_at: assignment.start_at,
    end_at: assignment.end_at,
    employee_ids: assignment.employees.map((employee) => employee.id),
});

export function AssignmentFormDialog({ open, onOpenChange, assignment = null, salesOptions, defaults }) {
    const isEdit = assignment !== null;
    const form = useForm(blankForm(defaults));
    const locked = isEdit && assignment.is_locked;

    useEffect(() => {
        if (!open) return;

        form.clearErrors();
        form.setData(isEdit ? formFrom(assignment) : blankForm(defaults));
    }, [open, assignment?.id]);

    // Sales yang sudah ditugaskan tetap tampil walau kini nonaktif, supaya bisa dikeluarkan bila perlu
    const options = useMemo(() => {
        const byId = new Map(salesOptions.map((option) => [option.id, option]));

        (assignment?.employees ?? []).forEach((employee) => {
            if (!byId.has(employee.id)) {
                byId.set(employee.id, {
                    id: employee.id,
                    employee_code: employee.employee_code,
                    full_name: employee.full_name,
                    is_active: false,
                });
            }
        });

        return [...byId.values()].sort((a, b) => a.full_name.localeCompare(b.full_name, 'id'));
    }, [salesOptions, assignment]);

    // Sales yang sudah absen tidak bisa dikeluarkan
    const lockedIds = useMemo(
        () =>
            new Set(
                (assignment?.employees ?? [])
                    .filter((employee) => employee.status === 'tiba' || employee.status === 'selesai')
                    .map((employee) => employee.id),
            ),
        [assignment],
    );

    const employeesError =
        form.errors.employee_ids ?? Object.entries(form.errors).find(([key]) => key.startsWith('employee_ids.'))?.[1];

    const submit = (event) => {
        event.preventDefault();

        const options = { preserveScroll: true, onSuccess: () => onOpenChange(false) };

        if (isEdit) {
            form.put(assignmentRoutes.update(assignment.id), options);
        } else {
            form.post(assignmentRoutes.store, options);
        }
    };

    const set = (key) => (event) => form.setData(key, event.target.value);

    const today = defaults.now_local.slice(0, 10);
    const startMin = isEdit ? undefined : `${today}T00:00`;
    const endMin = isEdit
        ? form.data.start_at
        : form.data.start_at > defaults.now_local
          ? form.data.start_at
          : defaults.now_local;

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-4xl">
                <DialogHeader>
                    <DialogTitle>{isEdit ? 'Ubah penugasan' : 'Tambah penugasan lapangan'}</DialogTitle>
                    <DialogDescription>
                        Sales hanya bisa absen di titik ini selama waktu penugasan berlangsung. Waktu mengikuti zona waktu
                        perusahaan.
                    </DialogDescription>
                </DialogHeader>

                {form.errors.assignment && (
                    <Alert variant="destructive">
                        <AlertIcon />
                        <AlertDescription>{form.errors.assignment}</AlertDescription>
                    </Alert>
                )}

                {locked && (
                    <Alert>
                        <AlertIcon />
                        <AlertDescription>
                            Sudah ada sales yang absen di penugasan ini, sehingga titik lokasi, radius, dan waktu dikunci.
                            Judul, deskripsi, alamat, dan daftar sales masih bisa diubah.
                        </AlertDescription>
                    </Alert>
                )}

                <form onSubmit={submit} noValidate className="grid gap-6 md:grid-cols-2">
                    {/* Kolom kiri: data penugasan dan sales */}
                    <div className="grid content-start gap-4">
                        <FormField id="title" label="Judul penugasan" error={form.errors.title}>
                            <Input
                                id="title"
                                value={form.data.title}
                                onChange={set('title')}
                                placeholder="Contoh: Kunjungan Toko Makmur"
                                maxLength={150}
                                autoFocus
                            />
                        </FormField>

                        <FormField id="description" label="Deskripsi (opsional)" error={form.errors.description}>
                            <Textarea id="description" value={form.data.description} onChange={set('description')} rows={3} maxLength={2000} />
                        </FormField>

                        <FormField id="address" label="Alamat (opsional)" error={form.errors.address}>
                            <Textarea id="address" value={form.data.address} onChange={set('address')} rows={2} maxLength={500} />
                        </FormField>

                        <div className="grid gap-4 sm:grid-cols-2">
                            <FormField id="start_at" label="Mulai" error={form.errors.start_at}>
                                <Input
                                    id="start_at"
                                    type="datetime-local"
                                    min={startMin}
                                    value={form.data.start_at}
                                    disabled={locked}
                                    onChange={set('start_at')}
                                />
                            </FormField>
                            <FormField
                                id="end_at"
                                label="Selesai"
                                error={form.errors.end_at}
                                hint={`Maksimal ${defaults.max_span_days} hari.`}
                            >
                                <Input
                                    id="end_at"
                                    type="datetime-local"
                                    min={endMin}
                                    value={form.data.end_at}
                                    disabled={locked}
                                    onChange={set('end_at')}
                                />
                            </FormField>
                        </div>

                        <SalesPicker
                            options={options}
                            selected={form.data.employee_ids}
                            onChange={(ids) => form.setData('employee_ids', ids)}
                            lockedIds={lockedIds}
                            error={employeesError}
                            max={MAX_EMPLOYEES}
                        />
                    </div>

                    {/* Kolom kanan: titik lokasi */}
                    <div className="grid content-start gap-4">
                        <div className="grid gap-2">
                            <p className="text-sm font-medium">Titik lokasi tugas</p>
                            <CoordinateFields
                                idPrefix="assignment"
                                latitude={form.data.latitude}
                                longitude={form.data.longitude}
                                radius={form.data.radius_m}
                                onChange={({ latitude, longitude }) => form.setData((data) => ({ ...data, latitude, longitude }))}
                                errors={{ latitude: form.errors.latitude, longitude: form.errors.longitude }}
                                disabled={locked}
                            />
                        </div>

                        <FormField
                            id="radius_m"
                            label="Radius absen (meter)"
                            error={form.errors.radius_m}
                            hint={`Antara ${defaults.min_radius_m} dan ${defaults.max_radius_m} meter dari titik tugas.`}
                        >
                            <Input
                                id="radius_m"
                                type="number"
                                min={defaults.min_radius_m}
                                max={defaults.max_radius_m}
                                value={form.data.radius_m}
                                disabled={locked}
                                onChange={set('radius_m')}
                            />
                        </FormField>
                    </div>

                    <DialogFooter className="md:col-span-2">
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
