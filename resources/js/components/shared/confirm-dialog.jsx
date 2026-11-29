import {
    AlertDialog,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import { SpinnerIcon } from '@/lib/icons';

export function ConfirmDialog({
    open,
    onOpenChange,
    title,
    description,
    error = '',
    confirmLabel = 'Ya, lanjutkan',
    cancelLabel = 'Batal',
    onConfirm,
    processing = false,
    destructive = false,
    hideConfirm = false,
}) {
    return (
        <AlertDialog open={open} onOpenChange={onOpenChange}>
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>{title}</AlertDialogTitle>
                    <AlertDialogDescription>{description}</AlertDialogDescription>
                </AlertDialogHeader>
                {error && (
                    <p role="alert" className="text-sm text-destructive">
                        {error}
                    </p>
                )}
                <AlertDialogFooter>
                    <Button variant="outline" disabled={processing} onClick={() => onOpenChange(false)}>
                        {cancelLabel}
                    </Button>
                    {!hideConfirm && (
                        <Button variant={destructive ? 'destructive' : 'default'} disabled={processing} onClick={onConfirm}>
                            {processing && <SpinnerIcon className="animate-spin" />}
                            {confirmLabel}
                        </Button>
                    )}
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    );
}
