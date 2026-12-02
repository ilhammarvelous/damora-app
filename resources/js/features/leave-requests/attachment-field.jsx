import { useEffect, useRef, useState } from 'react';

import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { ATTACHMENT_ACCEPT, ATTACHMENT_TYPES } from '@/features/leave-requests/constants';
import { PaperclipIcon } from '@/lib/icons';

const sizeLabel = (bytes) => (bytes >= 1024 * 1024 ? `${(bytes / 1024 / 1024).toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`);

export function AttachmentField({ id, file, onChange, error, required, maxMb }) {
    const inputRef = useRef(null);
    const [localError, setLocalError] = useState('');

    // Pilihan dikosongkan dari luar (dialog dibuka ulang atau berkas dilepas)
    useEffect(() => {
        if (!file && inputRef.current) inputRef.current.value = '';
    }, [file]);

    const handleChange = (event) => {
        const input = event.target;
        const selected = input.files?.[0];

        setLocalError('');

        if (!selected) {
            onChange(null);
            return;
        }

        if (!ATTACHMENT_TYPES.includes(selected.type)) {
            setLocalError('Lampiran harus berformat PDF, JPG, PNG, atau WebP.');
        } else if (selected.size > maxMb * 1024 * 1024) {
            setLocalError(`Ukuran lampiran maksimal ${maxMb} MB.`);
        } else {
            onChange(selected);
            return;
        }

        input.value = '';
        onChange(null);
    };

    const shownError = localError || error;

    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>Lampiran{required ? '' : ' (opsional)'}</Label>

            <Input
                id={id}
                ref={inputRef}
                type="file"
                accept={ATTACHMENT_ACCEPT}
                onChange={handleChange}
                aria-invalid={Boolean(shownError)}
            />

            {file ? (
                <div className="flex items-center justify-between gap-2 rounded-lg border px-3 py-2 text-sm">
                    <span className="flex min-w-0 items-center gap-2">
                        <PaperclipIcon className="size-4 shrink-0" aria-hidden="true" />
                        <span className="truncate">{file.name}</span>
                        <span className="shrink-0 text-muted-foreground">{sizeLabel(file.size)}</span>
                    </span>
                    <Button type="button" variant="ghost" size="sm" onClick={() => onChange(null)}>
                        Lepas
                    </Button>
                </div>
            ) : (
                <p className="text-sm text-muted-foreground">
                    {required ? 'Wajib untuk jenis izin ini. ' : ''}PDF, JPG, PNG, atau WebP, maksimal {maxMb} MB.
                </p>
            )}

            {shownError && (
                <p role="alert" className="text-sm text-destructive">
                    {shownError}
                </p>
            )}
        </div>
    );
}
