import { useForm } from '@inertiajs/react';
import { useEffect } from 'react';

import { CoordinateFields } from '@/components/shared/coordinate-fields';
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
import { Label } from '@/components/ui/label';
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group';
import { Textarea } from '@/components/ui/textarea';
import { locationRoutes } from '@/features/locations/routes';
import { SpinnerIcon } from '@/lib/icons';
import { cn } from '@/lib/utils';

const blankForm = (defaults) => ({
    name: '',
    gps_mode: 'atur_lokasi',
    landmark: '',
    address: '',
    latitude: '',
    longitude: '',
    radius_m: defaults.radius_m,
});

const formFrom = (location, defaults) => ({
    name: location.name,
    gps_mode: location.gps_mode,
    landmark: location.landmark ?? '',
    address: location.address ?? '',
    latitude: location.latitude ?? '',
    longitude: location.longitude ?? '',
    radius_m: location.radius_m ?? defaults.radius_m,
});

export function LocationFormDialog({ open, onOpenChange, location = null, defaults }) {
    const isEdit = location !== null;
    const form = useForm(blankForm(defaults));
    const flexible = form.data.gps_mode === 'fleksibel';

    // Setiap dialog dibuka: isi ulang data dan bersihkan galat sebelumnya
    useEffect(() => {
        if (!open) return;

        form.clearErrors();
        form.setData(isEdit ? formFrom(location, defaults) : blankForm(defaults));
    }, [open, location?.id]);

    const submit = (event) => {
        event.preventDefault();

        // Mode Fleksibel hanya mengirim nama dan mode
        form.transform((data) => (data.gps_mode === 'fleksibel' ? { name: data.name, gps_mode: data.gps_mode } : data));

        const options = { preserveScroll: true, onSuccess: () => onOpenChange(false) };

        if (isEdit) {
            form.put(locationRoutes.update(location.id), options);
        } else {
            form.post(locationRoutes.store, options);
        }
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            {/* Header dan footer tetap terlihat; hanya bagian isi yang bisa digulir */}
            <DialogContent className={cn('flex max-h-[90vh] flex-col gap-0 p-0', flexible ? 'sm:max-w-lg' : 'sm:max-w-4xl')}>
                <DialogHeader className="border-b px-6 py-4">
                    <DialogTitle>{isEdit ? 'Ubah kantor' : 'Tambah kantor'}</DialogTitle>
                    <DialogDescription>
                        Pilih "Atur Lokasi" bila absen harus dilakukan di titik tertentu, atau "Fleksibel" bila karyawan boleh
                        absen dari mana saja.
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} noValidate className="flex min-h-0 flex-1 flex-col">
                    <div className={cn('grid flex-1 gap-6 overflow-y-auto px-6 py-5 md:gap-8', !flexible && 'md:grid-cols-2')}>
                        <div className="grid content-start gap-4">
                            <FormField id="name" label="Nama" error={form.errors.name}>
                                <Input
                                    id="name"
                                    value={form.data.name}
                                    onChange={(e) => form.setData('name', e.target.value)}
                                    placeholder="Contoh: Kantor Pusat Surabaya"
                                    maxLength={100}
                                    autoFocus
                                />
                            </FormField>

                            <div className="grid gap-2">
                                <Label>Pengaturan GPS untuk presensi</Label>
                                <RadioGroup
                                    value={form.data.gps_mode}
                                    onValueChange={(value) => form.setData('gps_mode', value)}
                                    className="flex gap-6"
                                >
                                    <div className="flex items-center gap-2">
                                        <RadioGroupItem id="mode-atur" value="atur_lokasi" />
                                        <Label htmlFor="mode-atur" className="font-normal">
                                            Atur Lokasi
                                        </Label>
                                    </div>
                                    <div className="flex items-center gap-2">
                                        <RadioGroupItem id="mode-fleksibel" value="fleksibel" />
                                        <Label htmlFor="mode-fleksibel" className="font-normal">
                                            Fleksibel
                                        </Label>
                                    </div>
                                </RadioGroup>
                                <p className="text-sm text-muted-foreground">
                                    {flexible
                                        ? 'Tanpa titik, radius, dan alamat. Karyawan yang ditempatkan di kantor ini boleh absen dari mana saja. Posisi tetap dicatat dan wajah tetap diverifikasi.'
                                        : 'Karyawan hanya bisa absen bila berada di dalam radius dari titik kantor.'}
                                </p>
                                {form.errors.gps_mode && <p className="text-sm text-destructive">{form.errors.gps_mode}</p>}
                            </div>

                            {!flexible && (
                                <>
                                    <FormField
                                        id="radius_m"
                                        label="Radius (meter)"
                                        error={form.errors.radius_m}
                                        hint={`Antara ${defaults.min_radius_m} dan ${defaults.max_radius_m} meter dari titik kantor.`}
                                    >
                                        <Input
                                            id="radius_m"
                                            type="number"
                                            min={defaults.min_radius_m}
                                            max={defaults.max_radius_m}
                                            value={form.data.radius_m}
                                            onChange={(e) => form.setData('radius_m', e.target.value)}
                                            className="sm:max-w-40"
                                        />
                                    </FormField>

                                    <FormField id="landmark" label="Patokan (opsional)" error={form.errors.landmark}>
                                        <Textarea
                                            id="landmark"
                                            value={form.data.landmark}
                                            onChange={(e) => form.setData('landmark', e.target.value)}
                                            placeholder="Contoh: Sebelah utara masjid, depan Indomaret"
                                            rows={2}
                                            maxLength={500}
                                        />
                                    </FormField>

                                    <FormField id="address" label="Alamat" error={form.errors.address}>
                                        <Textarea
                                            id="address"
                                            value={form.data.address}
                                            onChange={(e) => form.setData('address', e.target.value)}
                                            rows={3}
                                            maxLength={500}
                                        />
                                    </FormField>
                                </>
                            )}
                        </div>

                        {/* {!flexible && (
                            <div className="grid content-start gap-2">
                                <p className="text-sm font-medium">Titik lokasi kantor</p>
                                <CoordinateFields
                                    idPrefix="location"
                                    latitude={form.data.latitude}
                                    longitude={form.data.longitude}
                                    radius={form.data.radius_m}
                                    onChange={({ latitude, longitude }) => form.setData((data) => ({ ...data, latitude, longitude }))}
                                    errors={{ latitude: form.errors.latitude, longitude: form.errors.longitude }}
                                    mapClassName="h-64 md:h-80"
                                />
                            </div>
                        )} */}

                        {!flexible && (
                            <div className="grid content-start gap-3 md:sticky md:top-0">
                                <p className="text-sm font-medium">Titik lokasi kantor</p>
                                <CoordinateFields
                                    idPrefix="location"
                                    latitude={form.data.latitude}
                                    longitude={form.data.longitude}
                                    radius={form.data.radius_m}
                                    onChange={({ latitude, longitude }) => form.setData((data) => ({ ...data, latitude, longitude }))}
                                    errors={{ latitude: form.errors.latitude, longitude: form.errors.longitude }}
                                    mapClassName="h-64 overscroll-contain md:h-80"
                                />
                            </div>
                        )}
                    </div>

                    <DialogFooter className="border-t px-6 py-4">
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
