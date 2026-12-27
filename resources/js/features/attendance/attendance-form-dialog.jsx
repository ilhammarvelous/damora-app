import { useForm } from '@inertiajs/react';
import { lazy, Suspense, useEffect, useMemo, useState } from 'react';

import { FormField } from '@/components/shared/form-field';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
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
import { Skeleton } from '@/components/ui/skeleton';
import { Textarea } from '@/components/ui/textarea';
import { PhotoSlot } from '@/features/attendance/photo-slot';
import { attendanceRoutes } from '@/features/attendance/routes';
import { EmployeePicker } from '@/features/overtime/employee-picker';
import { getJson } from '@/lib/http';
import { AlertIcon, BriefcaseIcon, MapPinIcon, SpinnerIcon } from '@/lib/icons';

const AttendanceMap = lazy(() => import('@/features/attendance/attendance-map'));

const blank = (defaults) => ({
    employee_id: defaults.employee_id ?? '',
    location_id: '',
    clock_in_at: `${defaults.date}T08:00`,
    clock_out_at: '',
    adjustment: 'normal',
    photo_in: null,
    photo_out: null,
    remove_photo_in: false,
    remove_photo_out: false,
    overtime_starts_at: '',
    overtime_ends_at: '',
    overtime_reason: '',
});

const fromDetail = (detail) => ({
    ...blank({ date: detail.date }),
    employee_id: detail.employee.id,
    clock_in_at: detail.clock_in_at ?? '',
    clock_out_at: detail.clock_out_at ?? '',
    adjustment: detail.adjustment,
    overtime_starts_at: detail.overtime?.starts_at ?? '',
    overtime_ends_at: detail.overtime?.ends_at ?? '',
    overtime_reason: detail.overtime?.reason ?? '',
});

const compact = 'h-8 text-xs';

export function AttendanceFormDialog({ open, onOpenChange, attendanceId = null, employees, locations, defaults }) {
    const isEdit = attendanceId !== null;
    const form = useForm(blank(defaults));
    const { data, errors } = form;
    const [detail, setDetail] = useState(null);
    const [loading, setLoading] = useState(false);
    const [loadError, setLoadError] = useState('');

    useEffect(() => {
        if (!open) return;

        form.clearErrors();
        setDetail(null);
        setLoadError('');

        if (!isEdit) {
            form.setData(blank(defaults));
            setLoading(false);
            return;
        }

        const controller = new AbortController();
        setLoading(true);

        getJson(attendanceRoutes.show(attendanceId), controller.signal)
            .then((result) => {
                setDetail(result);
                form.setData(fromDetail(result));
                setLoading(false);
            })
            .catch((e) => {
                if (e.name === 'AbortError') return;

                setLoadError('Data kehadiran gagal dimuat. Tutup dialog lalu coba lagi.');
                setLoading(false);
            });

        return () => controller.abort();
    }, [open, attendanceId]);

    // Tambah: kantor yang bisa dipilih hanyalah kantor aktif tempat karyawan ditempatkan
    const employee = employees.find((item) => item.id === Number(data.employee_id));
    const offices = useMemo(() => locations.filter((l) => l.is_active && (employee?.location_ids ?? []).includes(l.id)), [locations, employee]);

    useEffect(() => {
        if (isEdit || !open) return;

        if (offices.length === 1) form.setData('location_id', String(offices[0].id));
        else if (!offices.some((l) => String(l.id) === String(data.location_id))) form.setData('location_id', '');
    }, [data.employee_id, open]);

    const set = (key) => (event) => form.setData(key, event.target.value);

    const submit = (event) => {
        event.preventDefault();

        form.transform((payload) => {
            const out = { ...payload };

            if (!out.photo_in) delete out.photo_in;
            if (!out.photo_out) delete out.photo_out;

            if (isEdit) {
                out._method = 'put'; // berkas hanya bisa dikirim lewat POST
                out.remove_photo_in = out.remove_photo_in ? 1 : 0;
                out.remove_photo_out = out.remove_photo_out ? 1 : 0;
                delete out.employee_id;
                delete out.location_id;
            } else {
                delete out.remove_photo_in;
                delete out.remove_photo_out;
            }

            return out;
        });

        form.post(isEdit ? attendanceRoutes.update(attendanceId) : attendanceRoutes.store, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        });
    };

    const hasPoint = Boolean(detail?.check_in?.point || detail?.check_out?.point);
    const photo = (side) => ({
        file: data[`photo_${side}`],
        removed: data[`remove_photo_${side}`],
        error: errors[`photo_${side}`],
        currentUrl: detail?.[side === 'in' ? 'check_in' : 'check_out']?.photo_url ?? null,
        onFile: (file) => form.setData((d) => ({ ...d, [`photo_${side}`]: file, [`remove_photo_${side}`]: false })),
        onRemove: () => form.setData((d) => ({ ...d, [`photo_${side}`]: null, [`remove_photo_${side}`]: true })),
    });
    const caption = (log) => (log?.platform ? `${log.platform_label}${log.device ? ` • ${log.device}` : ''}` : undefined);

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="flex max-h-[92vh] flex-col gap-0 p-0 sm:max-w-4xl">
                <DialogHeader className="border-b px-5 py-3">
                    <DialogTitle className="text-base">{isEdit ? 'Ubah Data' : 'Tambah Data'}</DialogTitle>
                    <DialogDescription className="text-xs">
                        {isEdit ? 'Tanggal dan kantor tidak bisa diubah. Hapus data ini lalu tambahkan ulang bila salah.' : 'Kehadiran dicatat manual oleh owner. Waktu pulang, foto, dan lembur boleh dikosongkan.'}
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} noValidate className="flex min-h-0 flex-1 flex-col">
                    <div className="flex-1 overflow-y-auto px-5 py-4">
                        {loadError ? (
                            <p role="alert" className="py-10 text-center text-sm text-destructive">
                                {loadError}
                            </p>
                        ) : loading ? (
                            <div className="grid gap-3">
                                <Skeleton className="h-10 w-full" />
                                <Skeleton className="h-64 w-full" />
                            </div>
                        ) : (
                            <div className="grid gap-4 md:grid-cols-2">
                                <div className="grid content-start gap-3">
                                    {errors.attendance && (
                                        <Alert variant="destructive">
                                            <AlertIcon />
                                            <AlertDescription>{errors.attendance}</AlertDescription>
                                        </Alert>
                                    )}

                                    {isEdit ? (
                                        <>
                                            <FormField id="employee_code" label="ID Karyawan">
                                                <Input id="employee_code" value={detail?.employee.employee_code ?? ''} readOnly disabled className={compact} />
                                            </FormField>
                                            <FormField id="employee_name" label="Nama Karyawan">
                                                <Input id="employee_name" value={detail?.employee.full_name ?? ''} readOnly disabled className={compact} />
                                            </FormField>
                                            <FormField id="office_name" label="Kantor">
                                                <Input id="office_name" value={detail?.location.name ?? ''} readOnly disabled className={compact} />
                                            </FormField>
                                        </>
                                    ) : (
                                        <>
                                            <FormField id="employee_id" label="Karyawan *" error={errors.employee_id}>
                                                <EmployeePicker id="employee_id" employees={employees} value={data.employee_id === '' ? '' : Number(data.employee_id)} onChange={(id) => form.setData('employee_id', id)} invalid={Boolean(errors.employee_id)} />
                                            </FormField>
                                            <FormField id="location_id" label="Kantor *" error={errors.location_id} hint={employee && offices.length === 0 ? 'Karyawan ini belum ditempatkan di kantor aktif mana pun.' : undefined}>
                                                <Select value={String(data.location_id)} onValueChange={(value) => form.setData('location_id', value)} disabled={offices.length === 0}>
                                                    <SelectTrigger id="location_id" className={`w-full ${compact}`}>
                                                        <SelectValue placeholder="Pilih Kantor" />
                                                    </SelectTrigger>
                                                    <SelectContent>
                                                        {offices.map((office) => (
                                                            <SelectItem key={office.id} value={String(office.id)}>
                                                                {office.name}
                                                            </SelectItem>
                                                        ))}
                                                    </SelectContent>
                                                </Select>
                                            </FormField>
                                        </>
                                    )}

                                    <FormField id="clock_in_at" label={isEdit ? 'Waktu Hadir' : 'Waktu Hadir (Masuk) *'} error={errors.clock_in_at}>
                                        <Input
                                            id="clock_in_at"
                                            type="datetime-local"
                                            value={data.clock_in_at}
                                            min={isEdit ? `${detail?.date}T00:00` : undefined}
                                            max={isEdit ? `${detail?.date}T23:59` : undefined}
                                            onChange={set('clock_in_at')}
                                            className={compact}
                                        />
                                    </FormField>
                                    <FormField id="clock_out_at" label="Waktu Pulang (Pulang / Keluar)" error={errors.clock_out_at} hint="Kosongkan bila belum pulang.">
                                        <Input id="clock_out_at" type="datetime-local" value={data.clock_out_at} onChange={set('clock_out_at')} className={compact} />
                                    </FormField>
                                    <FormField id="adjustment" label="Status Presensi" error={errors.adjustment} hint="Dispensasi: terlambat dan pulang cepat tidak dihitung.">
                                        <Select value={data.adjustment} onValueChange={(value) => form.setData('adjustment', value)}>
                                            <SelectTrigger id="adjustment" className={`w-full ${compact}`}>
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="normal">Normal</SelectItem>
                                                <SelectItem value="dispensasi">Dispensasi</SelectItem>
                                            </SelectContent>
                                        </Select>
                                    </FormField>

                                    <div className="grid gap-3 border-t pt-3">
                                        <p className="flex items-center gap-1.5 text-xs font-semibold">
                                            <BriefcaseIcon className="size-3.5 text-primary" />
                                            Lembur (opsional, langsung disetujui)
                                        </p>
                                        <div className="grid gap-3 sm:grid-cols-2">
                                            <FormField id="overtime_starts_at" label="Waktu Mulai Lembur" error={errors.overtime_starts_at}>
                                                <Input id="overtime_starts_at" type="datetime-local" value={data.overtime_starts_at} onChange={set('overtime_starts_at')} className={compact} />
                                            </FormField>
                                            <FormField id="overtime_ends_at" label="Waktu Selesai Lembur" error={errors.overtime_ends_at}>
                                                <Input id="overtime_ends_at" type="datetime-local" value={data.overtime_ends_at} onChange={set('overtime_ends_at')} className={compact} />
                                            </FormField>
                                        </div>
                                        <FormField id="overtime_reason" label="Uraian / Tugas Lembur" error={errors.overtime_reason}>
                                            <Textarea id="overtime_reason" value={data.overtime_reason} onChange={set('overtime_reason')} rows={2} maxLength={1000} placeholder="Masukkan uraian/alasan lembur (opsional)..." className="text-xs" />
                                        </FormField>
                                        {detail?.other_overtime?.length > 0 && (
                                            <p className="text-[11px] text-muted-foreground">
                                                Lembur lain pada tanggal ini (dikelola di menu Lembur): {detail.other_overtime.map((item) => `${item.start_time}-${item.end_time}`).join(', ')}.
                                            </p>
                                        )}
                                    </div>
                                </div>

                                <div className="grid content-start gap-3">
                                    {isEdit && (
                                        <Card className="gap-0 py-0">
                                            <CardHeader className="gap-0 border-b px-3 py-2">
                                                <CardTitle className="flex items-center gap-1.5 text-xs">
                                                    <MapPinIcon className="size-3.5 text-primary" />
                                                    Lokasi
                                                </CardTitle>
                                            </CardHeader>
                                            <CardContent className="grid gap-2 p-3">
                                                {hasPoint ? (
                                                    <Suspense fallback={<Skeleton className="h-52 w-full" />}>
                                                        <AttendanceMap office={detail.location} checkIn={detail.check_in?.point} checkOut={detail.check_out?.point} />
                                                    </Suspense>
                                                ) : (
                                                    <p className="rounded-md border border-dashed p-4 text-center text-[11px] text-muted-foreground">Posisi tidak tercatat (kehadiran dicatat manual oleh owner).</p>
                                                )}
                                                <p className="flex gap-3 text-[11px] text-muted-foreground">
                                                    <span className="flex items-center gap-1"><span className="size-2 rounded-full bg-blue-600" /> Masuk</span>
                                                    <span className="flex items-center gap-1"><span className="size-2 rounded-full bg-red-600" /> Pulang</span>
                                                </p>
                                            </CardContent>
                                        </Card>
                                    )}

                                    <PhotoSlot title="Foto Masuk (Opsional)" caption={caption(detail?.check_in)} {...photo('in')} />
                                    <PhotoSlot title="Foto Pulang / Keluar (Opsional)" caption={caption(detail?.check_out)} disabled={data.clock_out_at === ''} {...photo('out')} />
                                </div>
                            </div>
                        )}
                    </div>

                    <DialogFooter className="border-t px-5 py-3">
                        <Button type="button" variant="outline" size="sm" onClick={() => onOpenChange(false)}>
                            Batal
                        </Button>
                        <Button type="submit" size="sm" disabled={form.processing || loading || Boolean(loadError)}>
                            {form.processing && <SpinnerIcon className="animate-spin" />}
                            Simpan
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
