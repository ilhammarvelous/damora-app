import { useEffect, useRef, useState } from 'react';

import { Button } from '@/components/ui/button';
import { checkImageFile, PHOTO_MAX_MB, PHOTO_TYPES } from '@/features/employees/constants';
import { CameraIcon } from '@/lib/icons';

export function ProfilePhotoField({ file, currentUrl, removed, onFileChange, onRemove, error }) {
    const inputRef = useRef(null);
    const [preview, setPreview] = useState(null);
    const [localError, setLocalError] = useState('');

    // Pratinjau dari berkas terpilih, dibersihkan agar tidak bocor memori
    useEffect(() => {
        if (!file) {
            setPreview(null);
            if (inputRef.current) inputRef.current.value = '';
            return;
        }

        const url = URL.createObjectURL(file);
        setPreview(url);

        return () => URL.revokeObjectURL(url);
    }, [file]);

    const shown = preview ?? (removed ? null : currentUrl);

    const handleChange = async (event) => {
        const input = event.target;
        const selected = input.files?.[0];

        setLocalError('');
        if (!selected) return;

        const problem = await checkImageFile(selected);

        if (problem) {
            setLocalError(problem);
            input.value = '';
            return;
        }

        onFileChange(selected);
    };

    const shownError = localError || error;

    return (
        <div className="grid content-start gap-2">
            <div className="flex aspect-square w-full max-w-56 items-center justify-center overflow-hidden rounded-lg border bg-muted">
                {shown ? (
                    <img src={shown} alt="Foto karyawan" className="size-full object-cover" />
                ) : (
                    <div className="grid justify-items-center gap-2 text-muted-foreground">
                        <CameraIcon className="size-10" aria-hidden="true" />
                        <span className="text-sm">Belum ada foto</span>
                    </div>
                )}
            </div>

            <input
                ref={inputRef}
                type="file"
                accept={PHOTO_TYPES.join(',')}
                onChange={handleChange}
                className="hidden"
                aria-label="Pilih foto karyawan"
            />

            <div className="flex max-w-56 gap-2">
                <Button type="button" variant="outline" className="flex-1" onClick={() => inputRef.current?.click()}>
                    Pilih Foto
                </Button>
                {shown && (
                    <Button type="button" variant="ghost" onClick={onRemove}>
                        Hapus
                    </Button>
                )}
            </div>

            <p className="text-xs text-muted-foreground">Opsional. Ukuran maks. {PHOTO_MAX_MB}MB (.png, .jpeg, .jpg, .webp).</p>

            {shownError && (
                <p role="alert" className="text-sm text-destructive">
                    {shownError}
                </p>
            )}
        </div>
    );
}
