import { useEffect, useRef, useState } from 'react';

import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { checkImageFile, PHOTO_TYPES } from '@/features/employees/constants';
import { CameraIcon, DownloadIcon, ImageIcon, TrashIcon, UploadIcon } from '@/lib/icons';
import { cn } from '@/lib/utils';

export function PhotoSlot({ title, caption, currentUrl, file, removed, error, disabled = false, onFile, onRemove }) {
    const inputRef = useRef(null);
    const [preview, setPreview] = useState(null);
    const [localError, setLocalError] = useState('');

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
    const shownError = localError || error;

    const pick = async (event) => {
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

        onFile(selected);
    };

    const small = 'h-7 gap-1 px-2 text-xs';

    return (
        <Card className="gap-0 py-0">
            <CardHeader className="gap-0 border-b px-3 py-2">
                <CardTitle className="flex items-center gap-1.5 text-xs">
                    <CameraIcon className="size-3.5 text-primary" />
                    {title}
                </CardTitle>
                {caption && <CardDescription className="text-[11px]">{caption}</CardDescription>}
            </CardHeader>
            <CardContent className="grid gap-2 p-3">
                <div className="flex h-32 items-center justify-center overflow-hidden rounded-md border border-dashed bg-muted/40">
                    {shown ? (
                        <img src={shown} alt={title} className="size-full object-contain" />
                    ) : (
                        <div className="grid justify-items-center gap-1 text-[11px] text-muted-foreground">
                            <ImageIcon className="size-6" />
                            Belum ada foto
                        </div>
                    )}
                </div>

                <input ref={inputRef} type="file" accept={PHOTO_TYPES.join(',')} onChange={pick} className="hidden" aria-label={title} disabled={disabled} />

                <div className="flex flex-wrap gap-1.5">
                    <Button type="button" size="sm" variant="outline" className={small} disabled={disabled} onClick={() => inputRef.current?.click()}>
                        <UploadIcon className="size-3.5" />
                        Pilih Foto
                    </Button>
                    {currentUrl && !file && !removed && (
                        <Button asChild size="sm" variant="outline" className={small}>
                            <a href={`${currentUrl}${currentUrl.includes('?') ? '&' : '?'}unduh=1`}>
                                <DownloadIcon className="size-3.5" />
                                Unduh
                            </a>
                        </Button>
                    )}
                    {shown && (
                        <Button type="button" size="sm" variant="outline" className={cn(small, 'text-destructive')} onClick={onRemove}>
                            <TrashIcon className="size-3.5" />
                            Hapus
                        </Button>
                    )}
                </div>

                {shownError && (
                    <p role="alert" className="text-[11px] text-destructive">
                        {shownError}
                    </p>
                )}
            </CardContent>
        </Card>
    );
}
