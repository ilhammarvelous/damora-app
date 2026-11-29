import { useEffect, useRef, useState } from 'react';

import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { CameraIcon } from '@/lib/icons';

const readDimensions = (file) =>
    new Promise((resolve, reject) => {
        const url = URL.createObjectURL(file);
        const image = new Image();

        image.onload = () => {
            URL.revokeObjectURL(url);
            resolve({ width: image.naturalWidth, height: image.naturalHeight });
        };
        image.onerror = () => {
            URL.revokeObjectURL(url);
            reject(new Error('unreadable'));
        };
        image.src = url;
    });

export function PhotoUpload({ id, label, hint, file, onChange, error, disabled = false, types, maxMb, minSide, maxSide }) {
    const inputRef = useRef(null);
    const [preview, setPreview] = useState(null);
    const [localError, setLocalError] = useState('');

    // Pratinjau dibuat dari berkas terpilih, dan dibersihkan agar tidak bocor memori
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

    const validate = async (selected) => {
        if (!types.includes(selected.type)) return 'Foto harus berformat JPG, PNG, atau WebP.';
        if (selected.size > maxMb * 1024 * 1024) return `Ukuran foto maksimal ${maxMb} MB.`;

        try {
            const { width, height } = await readDimensions(selected);

            if (Math.min(width, height) < minSide) return `Foto terlalu kecil. Minimal ${minSide} × ${minSide} piksel.`;
            if (Math.max(width, height) > maxSide) return `Dimensi foto terlalu besar. Maksimal ${maxSide} × ${maxSide} piksel.`;
        } catch {
            return 'Berkas tidak dapat dibaca sebagai gambar.';
        }

        return '';
    };

    const handleChange = async (event) => {
        const input = event.target;
        const selected = input.files?.[0];

        setLocalError('');

        if (!selected) {
            onChange(null);
            return;
        }

        const problem = await validate(selected);

        if (problem) {
            setLocalError(problem);
            input.value = '';
            onChange(null);
            return;
        }

        onChange(selected);
    };

    const shownError = localError || error;

    return (
        <div className="grid gap-2">
            {label && <Label htmlFor={id}>{label}</Label>}

            <div className="flex items-start gap-4">
                <div className="flex size-28 shrink-0 items-center justify-center overflow-hidden rounded-lg border bg-muted">
                    {preview ? (
                        <img src={preview} alt="Pratinjau foto" className="size-full object-cover" />
                    ) : (
                        <CameraIcon className="size-8 text-muted-foreground" aria-hidden="true" />
                    )}
                </div>

                <div className="grid min-w-0 flex-1 gap-2">
                    <Input
                        id={id}
                        ref={inputRef}
                        type="file"
                        accept={types.join(',')}
                        onChange={handleChange}
                        disabled={disabled}
                        aria-invalid={Boolean(shownError)}
                    />
                    {hint && <p className="text-sm text-muted-foreground">{hint}</p>}
                </div>
            </div>

            {shownError && (
                <p role="alert" className="text-sm text-destructive">
                    {shownError}
                </p>
            )}
        </div>
    );
}
