import { useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';

import { FormField } from '@/components/shared/form-field';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Skeleton } from '@/components/ui/skeleton';
import { Textarea } from '@/components/ui/textarea';
import { calcAge, isValidEmail } from '@/features/employees/constants';
import { blankForm, formFromDetail, rootOf, SIMPLE_FIELDS, stepOf, STEPS } from '@/features/employees/employee-form-state';
import { OfficePicker } from '@/features/employees/office-picker';
import { ProfilePhotoField } from '@/features/employees/profile-photo-field';
import { employeeRoutes } from '@/features/employees/routes';
import { getJson } from '@/lib/http';
import { AlertIcon, BoltIcon, ListIcon, SpinnerIcon } from '@/lib/icons';
import { cn } from '@/lib/utils';

const NONE = '__none';
const required = (label) => (
    <>
        {label} <span className="text-destructive">*</span>
    </>
);

function Section({ title, children, className }) {
    return (
        <section className={cn('rounded-lg border bg-card', className)}>
            <h3 className="border-b px-4 py-3 text-sm font-semibold">{title}</h3>
            <div className="p-4">{children}</div>
        </section>
    );
}

function OptionSelect({ id, value, onChange, options, placeholder, disabled = false }) {
    return (
        <Select value={value} onValueChange={(next) => onChange(next === NONE ? '' : next)} disabled={disabled}>
            <SelectTrigger id={id} className="w-full">
                <SelectValue placeholder={placeholder} />
            </SelectTrigger>
            <SelectContent className="max-h-72">
                {value !== '' && <SelectItem value={NONE}>Tidak dipilih</SelectItem>}
                {options.map((option) => (
                    <SelectItem key={option.value} value={String(option.value)}>
                        {option.label}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}

function Stepper({ step, onStep, errorSteps }) {
    return (
        <ol className="mb-5 flex items-center gap-2 overflow-x-auto pb-1">
            {STEPS.map((item, index) => {
                const active = item.id === step;
                const errored = errorSteps.has(item.id);

                return (
                    <li key={item.id} className="flex min-w-fit flex-1 items-center gap-2">
                        <button type="button" onClick={() => onStep(item.id)} className="flex items-center gap-2">
                            <span
                                className={cn(
                                    'flex size-7 items-center justify-center rounded-full text-sm font-semibold',
                                    errored
                                        ? 'bg-destructive text-white'
                                        : active
                                          ? 'bg-primary text-primary-foreground'
                                          : 'bg-muted text-muted-foreground',
                                )}
                            >
                                {item.id}
                            </span>
                            <span className={cn('whitespace-nowrap text-sm font-medium', active ? 'text-foreground' : 'text-muted-foreground')}>
                                {item.label}
                            </span>
                        </button>
                        {index < STEPS.length - 1 && <span className="h-px flex-1 bg-border" />}
                    </li>
                );
            })}
        </ol>
    );
}

export function EmployeeFormDialog({ open, onOpenChange, employee = null, options, defaults }) {
    const isEdit = employee !== null;
    const form = useForm(blankForm(defaults));
    const [mode, setMode] = useState('simple');
    const [step, setStep] = useState(1);
    const [loading, setLoading] = useState(false);
    const [loadError, setLoadError] = useState('');
    const [currentPhoto, setCurrentPhoto] = useState(null);

    const detail = isEdit || mode === 'detail';
    const data = form.data;
    const errors = form.errors;
    const errorSteps = new Set(Object.keys(errors).map(stepOf));

    // Setiap dialog dibuka: mulai dari keadaan bersih (tambah) atau muat data lengkap (ubah)
    useEffect(() => {
        if (!open) return;

        form.clearErrors();
        setStep(1);
        setLoadError('');
        setCurrentPhoto(null);

        if (!isEdit) {
            form.setData(blankForm(defaults));
            setMode('simple');
            setLoading(false);
            return;
        }

        const controller = new AbortController();
        setLoading(true);

        getJson(employeeRoutes.show(employee.id), controller.signal)
            .then((result) => {
                form.setData(formFromDetail(result));
                setCurrentPhoto(result.photo_url);
                setLoading(false);
            })
            .catch((e) => {
                if (e.name === 'AbortError') return;

                setLoadError('Data karyawan gagal dimuat. Tutup dialog lalu coba lagi.');
                setLoading(false);
            });

        return () => controller.abort();
    }, [open, employee?.id]);

    const set = (key) => (event) => form.setData(key, event.target.value);
    const setValue = (key) => (value) => form.setData(key, value);
    const setContact = (key, value) => form.setData('emergency_contacts', { ...data.emergency_contacts, [key]: value });

    const statusOption = options.employment_statuses.find((status) => String(status.id) === data.employment_status_id);
    const contractEnabled = Boolean(statusOption?.has_end_date);

    const locationError = errors.location_ids ?? Object.entries(errors).find(([key]) => key.startsWith('location_ids.'))?.[1];

    // Kantor dan jam kerja nonaktif hanya tampil bila sedang dipakai karyawan ini
    // const scheduleOptions = options.work_schedules
    //     .filter((schedule) => schedule.is_active || String(schedule.id) === data.work_schedule_id)
    //     .map((schedule) => ({
    //         value: schedule.id,
    //         label: `${schedule.name} (${String(schedule.clock_in_time).slice(0, 5)}–${String(schedule.clock_out_time).slice(0, 5)})${schedule.is_active ? '' : ' - nonaktif'}`,
    //     }));

    const scheduleOptions = options.work_schedules
        .filter((schedule) => schedule.is_active || String(schedule.id) === data.work_schedule_id)
        .map((schedule) => ({
            value: schedule.id,
            label: `${schedule.name} (${schedule.type === 'shift' ? 'Shift' : 'Office'})${schedule.is_active ? '' : ' - nonaktif'}`,
        }));

    const idOptions = (list) => list.map((item) => ({ value: item.id, label: item.name }));

    const handleErrors = (bag) => {
        const keys = Object.keys(bag);

        if (!isEdit && mode === 'simple' && keys.some((key) => !SIMPLE_FIELDS.has(rootOf(key)))) setMode('detail');

        const first = keys.map(stepOf).sort()[0];
        if (first) setStep(first);
    };

    const submit = (event) => {
        event.preventDefault();

        if (!isValidEmail(data.email)) {
            form.setError('email', 'Format email tidak valid. Contoh: nama@perusahaan.com.');
            setStep(1);
            return;
        }

        form.transform((payload) => {
            const out = { ...payload };

            if (!out.photo) delete out.photo;
            if (isEdit) {
                out._method = 'put'; // berkas hanya bisa dikirim lewat POST
                out.remove_photo = out.remove_photo ? 1 : 0;
            } else {
                delete out.remove_photo;
            }

            return out;
        });

        form.post(isEdit ? employeeRoutes.update(employee.id) : employeeRoutes.store, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
            onError: handleErrors,
        });
    };

    const text = (key, label, extra = {}) => (
        <FormField id={key} label={extra.required ? required(label) : label} error={errors[key]} hint={extra.hint}>
            <Input id={key} value={data[key]} onChange={set(key)} {...extra.input} />
        </FormField>
    );

    const select = (key, label, list, placeholder, disabled = false) => (
        <FormField id={key} label={label} error={errors[key]}>
            <OptionSelect id={key} value={data[key]} onChange={setValue(key)} options={list} placeholder={placeholder} disabled={disabled} />
        </FormField>
    );

    const date = (key, label, extra = {}) =>
        text(key, label, { ...extra, input: { type: 'date', min: '1900-01-01', max: '2099-12-31', ...extra.input } });

    const simpleForm = (
        <div className="grid gap-4 md:grid-cols-2">
            {text('full_name', 'Nama Lengkap', { required: true, input: { maxLength: 150, autoFocus: true } })}
            {text('email', 'Email', { required: true, input: { type: 'email', autoComplete: 'off' } })}
            {text('phone', 'Nomor Telepon', { required: true, input: { type: 'tel', inputMode: 'tel', maxLength: 25 } })}
            {text('employee_code', 'ID Karyawan', {
                required: true,
                hint: 'Dibuat otomatis, boleh diubah. Harus unik di perusahaan Anda.',
                input: { maxLength: 30, onChange: (e) => form.setData('employee_code', e.target.value.toUpperCase()) },
            })}
            <OfficePicker locations={options.locations} selected={data.location_ids} onChange={setValue('location_ids')} error={locationError} />
            {text('password', 'Kata Sandi', {
                hint: isEdit ? 'Kosongkan bila tidak diubah.' : 'Kosongkan agar dibuatkan kata sandi acak yang tampil satu kali.',
                input: { type: 'password', autoComplete: 'new-password', maxLength: 72 },
            })}
        </div>
    );

    const stepOne = (
        <div className="grid gap-5">
            <Section title="Data Pribadi">
                <div className="grid gap-6 md:grid-cols-[14rem_1fr]">
                    <ProfilePhotoField
                        file={data.photo}
                        currentUrl={currentPhoto}
                        removed={data.remove_photo}
                        onFileChange={(file) => form.setData((d) => ({ ...d, photo: file, remove_photo: false }))}
                        onRemove={() => form.setData((d) => ({ ...d, photo: null, remove_photo: true }))}
                        error={errors.photo}
                    />
                    <div className="grid content-start gap-4 sm:grid-cols-2">
                        {text('full_name', 'Nama Lengkap', { required: true, input: { maxLength: 150 } })}
                        {text('phone', 'Nomor Telepon', { required: true, input: { type: 'tel', inputMode: 'tel', maxLength: 25 } })}
                        {text('email', 'Email', { required: true, input: { type: 'email', autoComplete: 'off' } })}
                        {text('password', 'Kata Sandi', {
                            hint: isEdit ? 'Kosongkan bila tidak diubah.' : 'Kosongkan agar dibuatkan otomatis.',
                            input: { type: 'password', autoComplete: 'new-password', maxLength: 72 },
                        })}
                        {text('birth_place', 'Tempat Lahir', { input: { maxLength: 100 } })}
                        {date('birth_date', 'Tanggal Lahir', { input: { max: defaults.today } })}
                        <FormField id="age" label="Usia">
                            <Input id="age" value={calcAge(data.birth_date, defaults.today)} readOnly disabled />
                        </FormField>
                        <div className="grid content-start gap-2">
                            <Label>Jenis Kelamin</Label>
                            <RadioGroup value={data.gender} onValueChange={setValue('gender')} className="flex gap-6 pt-1">
                                {options.genders.map((gender) => (
                                    <div key={gender.value} className="flex items-center gap-2">
                                        <RadioGroupItem id={`gender-${gender.value}`} value={gender.value} />
                                        <Label htmlFor={`gender-${gender.value}`} className="font-normal">
                                            {gender.label}
                                        </Label>
                                    </div>
                                ))}
                            </RadioGroup>
                            {errors.gender && <p className="text-sm text-destructive">{errors.gender}</p>}
                        </div>
                        {select('religion', 'Agama', options.religions, 'Pilih Agama')}
                        {select('blood_type', 'Golongan Darah', options.blood_types, 'Pilih Golongan Darah')}
                    </div>
                </div>
            </Section>

            <Section title="Identitas & Kewarganegaraan">
                <div className="grid gap-4 md:grid-cols-2">
                    {text('family_card_number', 'Nomor KK', { hint: '16 digit angka.', input: { inputMode: 'numeric', maxLength: 16 } })}
                    {text('national_id_number', 'Nomor KTP', { hint: '16 digit angka.', input: { inputMode: 'numeric', maxLength: 16 } })}
                    <FormField id="address" label="Alamat Saat Ini/Domisili" error={errors.address}>
                        <Textarea id="address" value={data.address} onChange={set('address')} rows={4} maxLength={500} />
                    </FormField>
                    <div className="grid content-start gap-4">
                        {text('domicile_city', 'Kabupaten/Kota Domisili', { input: { maxLength: 100 } })}
                        {text('id_card_city', 'Kabupaten/Kota Sesuai KTP', { input: { maxLength: 100 } })}
                    </div>
                </div>
            </Section>

            <div className="grid gap-5 md:grid-cols-2">
                <Section title="Data Pendidikan">
                    <div className="grid gap-4">
                        {select('last_education', 'Tingkat Pendidikan Terakhir', options.educations, 'Pilih Tingkat Pendidikan Terakhir')}
                        {text('school_name', 'Nama Universitas/Sekolah', { input: { maxLength: 150 } })}
                        {text('major', 'Jurusan', { input: { maxLength: 100 } })}
                        {text('gpa', 'Nilai Terakhir/IPK', { input: { type: 'number', step: '0.01', min: 0, max: 100, inputMode: 'decimal' } })}
                        {text('entry_year', 'Tahun Masuk', { input: { type: 'number', min: 1950, inputMode: 'numeric' } })}
                        {text('graduation_year', 'Tahun Lulus', { input: { type: 'number', min: 1950, inputMode: 'numeric' } })}
                    </div>
                </Section>

                <div className="grid content-start gap-5">
                    <Section title="Data Keluarga">
                        {select('marital_status', 'Status Pernikahan', options.marital_statuses, 'Pilih Status Pernikahan')}
                    </Section>

                    <Section title="Kontak Darurat">
                        <div className="grid gap-3">
                            <div className="grid grid-cols-2 gap-3 text-sm font-medium">
                                <span>Hubungan</span>
                                <span>Nomor Telepon</span>
                            </div>
                            {options.emergency_relationships.map((relation) => {
                                const error = errors[`emergency_contacts.${relation.value}`];

                                return (
                                    <div key={relation.value} className="grid grid-cols-2 items-start gap-3">
                                        <Input value={relation.label} readOnly disabled aria-label={`Hubungan ${relation.label}`} />
                                        <div className="grid gap-1">
                                            <Input
                                                type="tel"
                                                inputMode="tel"
                                                maxLength={25}
                                                value={data.emergency_contacts[relation.value]}
                                                onChange={(e) => setContact(relation.value, e.target.value)}
                                                aria-label={`Nomor telepon ${relation.label}`}
                                                aria-invalid={Boolean(error)}
                                            />
                                            {error && <p className="text-xs text-destructive">{error}</p>}
                                        </div>
                                    </div>
                                );
                            })}
                            {errors.emergency_contacts && <p className="text-sm text-destructive">{errors.emergency_contacts}</p>}
                        </div>
                    </Section>
                </div>
            </div>
        </div>
    );

    const stepTwo = (
        <Section title="Data Karyawan">
            <div className="grid gap-4 md:grid-cols-2">
                {text('employee_code', 'ID Karyawan', {
                    required: true,
                    hint: 'Dibuat otomatis, boleh diubah. Harus unik di perusahaan Anda.',
                    input: { maxLength: 30, onChange: (e) => form.setData('employee_code', e.target.value.toUpperCase()) },
                })}
                <FormField id="employment_status_id" label="Status Karyawan" error={errors.employment_status_id}>
                    <OptionSelect
                        id="employment_status_id"
                        value={data.employment_status_id}
                        onChange={(value) =>
                            form.setData((d) => ({
                                ...d,
                                employment_status_id: value,
                                // tanggal berakhir hanya untuk status yang memilikinya
                                contract_end_date: options.employment_statuses.find((s) => String(s.id) === value)?.has_end_date ? d.contract_end_date : '',
                            }))
                        }
                        options={idOptions(options.employment_statuses)}
                        placeholder="Pilih Status Karyawan"
                    />
                </FormField>

                {date('start_date', 'Tanggal Bergabung', { hint: 'Kosongkan untuk memakai hari ini.' })}
                {date('position_start_date', 'Tanggal Menjabat')}
                {date('contract_start_date', 'Tanggal Kontrak')}
                {date('contract_end_date', 'Tanggal Berakhir Kontrak', {
                    hint: contractEnabled ? undefined : 'Hanya untuk status karyawan yang memiliki tanggal berakhir.',
                    input: { disabled: !contractEnabled },
                })}

                {select('division_id', 'Divisi', idOptions(options.divisions), 'Pilih Divisi')}
                {select('department_id', 'Departemen', idOptions(options.departments), 'Pilih Departemen')}
                {select('position_id', 'Jabatan', idOptions(options.positions), 'Pilih Jabatan')}
                {select('category', 'Kategori', options.categories, 'Pilih Kategori')}
                {text('level', 'Level', { input: { maxLength: 50 } })}
                {select('work_schedule_id', 'Jam Kerja', scheduleOptions, 'Pilih Jadwal Kerja')}

                <div className="md:col-span-2">
                    <OfficePicker locations={options.locations} selected={data.location_ids} onChange={setValue('location_ids')} error={locationError} />
                </div>
            </div>
        </Section>
    );

    const stepThree = (
        <div className="grid gap-5">
            <Section title="Data Pajak">
                <div className="grid gap-4 md:grid-cols-2">
                    {text('tax_number', 'NPWP 16 Digit', { input: { inputMode: 'numeric', maxLength: 16 } })}
                </div>
            </Section>
            <Section title="Rekening Bank">
                <div className="grid gap-4 md:grid-cols-2">
                    {select('bank_name', 'Nama Bank', options.banks.map((bank) => ({ value: bank, label: bank })), 'Pilih Nama Bank')}
                    {text('bank_account_number', 'Nomor Rekening', { input: { inputMode: 'numeric', maxLength: 30 } })}
                    <div className="md:col-span-2">{text('bank_account_holder', 'Nama Pemilik Rekening', { input: { maxLength: 150 } })}</div>
                </div>
            </Section>
        </div>
    );

    const stepFour = (
        <Section title="Dokumen">
            <div className="grid gap-3">
                <Label htmlFor="documents">Unggah Berkas</Label>
                <Input id="documents" type="file" disabled />
                <p className="text-sm text-muted-foreground">
                    Unggah dokumen karyawan (misalnya KTP, kontrak, atau ijazah) belum tersedia dan akan ditambahkan pada
                    pembaruan berikutnya.
                </p>
            </div>
        </Section>
    );

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            {/* Header dan footer tetap terlihat; hanya bagian isi yang bisa digulir */}
            <DialogContent className={cn('flex max-h-[92vh] flex-col gap-0 p-0', detail ? 'sm:max-w-5xl' : 'sm:max-w-3xl')}>
                <DialogHeader className="flex-row items-center justify-between gap-3 border-b px-6 py-4 pr-14">
                    <div className="grid gap-1 text-left">
                        <DialogTitle>{isEdit ? 'Ubah Data' : 'Tambah Data'}</DialogTitle>
                        <DialogDescription>
                            {detail
                                ? 'Hanya nama, email, nomor telepon, ID karyawan, dan kantor yang wajib. Selebihnya boleh dikosongkan dan dilengkapi nanti.'
                                : 'Data wajib saja. Pilih Detail untuk melengkapi data pribadi, kepegawaian, dan payroll.'}
                        </DialogDescription>
                    </div>

                    {!isEdit && (
                        <div className="flex shrink-0 overflow-hidden rounded-md border" role="group" aria-label="Mode formulir">
                            <Button type="button" size="sm" variant={mode === 'simple' ? 'default' : 'ghost'} className="rounded-none" onClick={() => setMode('simple')}>
                                <BoltIcon />
                                Simpel
                            </Button>
                            <Button type="button" size="sm" variant={mode === 'detail' ? 'default' : 'ghost'} className="rounded-none" onClick={() => setMode('detail')}>
                                <ListIcon />
                                Detail
                            </Button>
                        </div>
                    )}
                </DialogHeader>

                <form onSubmit={submit} noValidate className="flex min-h-0 flex-1 flex-col">
                    <div className="flex-1 overflow-y-auto px-6 py-5">
                        {loadError ? (
                            <p role="alert" className="py-10 text-center text-destructive">
                                {loadError}
                            </p>
                        ) : loading ? (
                            <div className="grid gap-4">
                                <Skeleton className="h-40 w-full" />
                                <Skeleton className="h-64 w-full" />
                            </div>
                        ) : (
                            <>
                                {Object.keys(errors).length > 0 && (
                                    <Alert variant="destructive" className="mb-4">
                                        <AlertIcon />
                                        <AlertDescription>
                                            Ada isian yang perlu diperbaiki
                                            {detail && errorSteps.size > 0 && ` (langkah ${[...errorSteps].sort().join(', ')})`}.
                                        </AlertDescription>
                                    </Alert>
                                )}

                                {detail && <Stepper step={step} onStep={setStep} errorSteps={errorSteps} />}

                                {!detail && simpleForm}
                                {detail && step === 1 && stepOne}
                                {detail && step === 2 && stepTwo}
                                {detail && step === 3 && stepThree}
                                {detail && step === 4 && stepFour}
                            </>
                        )}
                    </div>

                    <DialogFooter className="border-t px-6 py-4 sm:justify-between">
                        <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
                            Batal
                        </Button>
                        <div className="flex flex-col-reverse gap-2 sm:flex-row">
                            {detail && step > 1 && (
                                <Button type="button" variant="outline" onClick={() => setStep((s) => s - 1)}>
                                    Sebelumnya
                                </Button>
                            )}
                            {detail && step < STEPS.length && (
                                <Button type="button" variant="secondary" onClick={() => setStep((s) => s + 1)}>
                                    Selanjutnya
                                </Button>
                            )}
                            <Button type="submit" disabled={form.processing || loading || Boolean(loadError)}>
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
