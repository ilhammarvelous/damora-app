import { lazy, Suspense, useState } from 'react';

import { FormField } from '@/components/shared/form-field';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import { LocateIcon, SpinnerIcon } from '@/lib/icons';
import { cn } from '@/lib/utils';

// Peta dimuat saat dibutuhkan, bukan saat halaman dimuat
const MapPicker = lazy(() => import('@/components/shared/map-picker'));

/**
 * Tombol "Gunakan lokasi saya", peta, serta isian lintang dan bujur.
 * @param {{ latitude, longitude, radius, onChange: ({latitude, longitude}) => void, errors?: {latitude?: string, longitude?: string}, disabled?: boolean, mapClassName?: string, idPrefix?: string }} props
 */
export function CoordinateFields({
    latitude,
    longitude,
    radius,
    onChange,
    errors = {},
    disabled = false,
    mapClassName = 'h-56 md:h-72',
    idPrefix = 'coord',
}) {
    const [locating, setLocating] = useState(false);
    const [locateError, setLocateError] = useState('');

    const useDevicePosition = () => {
        if (!navigator.geolocation) {
            setLocateError('Peramban ini tidak mendukung penentuan lokasi.');
            return;
        }

        setLocating(true);
        setLocateError('');

        navigator.geolocation.getCurrentPosition(
            ({ coords }) => {
                onChange({ latitude: coords.latitude.toFixed(6), longitude: coords.longitude.toFixed(6) });
                setLocating(false);
            },
            () => {
                setLocateError('Lokasi tidak dapat dibaca. Pastikan izin lokasi diaktifkan.');
                setLocating(false);
            },
            { enableHighAccuracy: true, timeout: 10000 },
        );
    };

    return (
        <div className="grid gap-3">
            {/* Tombol lokasi di atas peta */}
            {!disabled && (
                <div className="grid gap-1">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        className="w-fit"
                        onClick={useDevicePosition}
                        disabled={locating}
                    >
                        {locating ? <SpinnerIcon className="animate-spin" /> : <LocateIcon />}
                        Gunakan lokasi saya
                    </Button>
                    {locateError && <p className="text-sm text-destructive">{locateError}</p>}
                </div>
            )}

            <Suspense fallback={<Skeleton className={cn('w-full rounded-lg', mapClassName)} />}>
                <MapPicker
                    latitude={latitude}
                    longitude={longitude}
                    radius={radius}
                    onChange={onChange}
                    disabled={disabled}
                    mapClassName={mapClassName}
                    scrollWheelZoom={true}
                />
            </Suspense>

            {!disabled && (
                <p className="text-sm text-muted-foreground">
                    Klik peta atau geser pin untuk memilih titik. Zoom dengan scroll mouse atau tombol + dan − pada
                    peta. Koordinat terisi otomatis dan juga bisa diketik.
                </p>
            )}

            {/* Field latitude dan longitude */}
            <div className="grid gap-4 sm:grid-cols-2">
                <FormField id={`${idPrefix}-latitude`} label="Lintang (latitude)" error={errors.latitude}>
                    <Input
                        id={`${idPrefix}-latitude`}
                        type="number"
                        step="any"
                        inputMode="decimal"
                        value={latitude}
                        disabled={disabled}
                        onChange={(e) => onChange({ latitude: e.target.value, longitude })}
                        placeholder="-7.257472"
                    />
                </FormField>
                <FormField id={`${idPrefix}-longitude`} label="Bujur (longitude)" error={errors.longitude}>
                    <Input
                        id={`${idPrefix}-longitude`}
                        type="number"
                        step="any"
                        inputMode="decimal"
                        value={longitude}
                        disabled={disabled}
                        onChange={(e) => onChange({ latitude, longitude: e.target.value })}
                        placeholder="112.752088"
                    />
                </FormField>
            </div>
        </div>
    );
}
