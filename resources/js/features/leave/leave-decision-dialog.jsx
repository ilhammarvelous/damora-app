import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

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
import { Textarea } from '@/components/ui/textarea';
import { days } from '@/features/leave/constants';
import { leaveRoutes } from '@/features/leave/routes';
import { formatDate } from '@/lib/format';
import { AlertIcon, BanIcon, CheckIcon, SpinnerIcon, XIcon } from '@/lib/icons';

const MODES = {
    approve: {
        title: 'Setujui pengajuan',
        description: 'Hari kerja dihitung ulang, lalu hari izin atau cuti tercatat di kehadiran karyawan.',
        route: leaveRoutes.approve,
        label: 'Setujui',
        icon: CheckIcon,
        required: false,
        hint: 'Opsional. Bila kosong, riwayat mencatat "Persetujuan langsung".',
    },
    reject: {
        title: 'Tolak pengajuan',
        description: 'Kehadiran karyawan tidak berubah. Alasan penolakan wajib diisi.',
        route: leaveRoutes.reject,
        label: 'Tolak',
        icon: XIcon,
        required: true,
        hint: 'Wajib diisi.',
        destructive: true,
    },
    cancel: {
        title: 'Batalkan pengajuan yang disetujui',
        description: 'Hari izin yang belum tiba dihapus dari kehadiran, hari yang sudah lewat menjadi alpa. Alasan wajib diisi.',
        route: leaveRoutes.cancel,
        label: 'Batalkan Pengajuan',
        icon: BanIcon,
        required: true,
        hint: 'Wajib diisi.',
        destructive: true,
    },
};

export function LeaveDecisionDialog({ target, open, onOpenChange }) {
    const [note, setNote] = useState('');
    const [errors, setErrors] = useState([]);
    const [processing, setProcessing] = useState(false);

    useEffect(() => {
        if (open) {
            setNote('');
            setErrors([]);
        }
    }, [open, target?.leave.id, target?.mode]);

    if (!target) return null;

    const { mode, leave } = target;
    const config = MODES[mode];
    const Icon = config.icon;

    const submit = () => {
        if (config.required && note.trim() === '') {
            setErrors([mode === 'cancel' ? 'Alasan pembatalan wajib diisi.' : 'Alasan penolakan wajib diisi.']);
            return;
        }

        router.post(
            config.route(leave.id),
            { decision_note: note },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => {
                    setProcessing(true);
                    setErrors([]);
                },
                onFinish: () => setProcessing(false),
                onError: (bag) => setErrors([...new Set(Object.values(bag))]),
                onSuccess: () => onOpenChange(false),
            },
        );
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{config.title}</DialogTitle>
                    <DialogDescription className="text-xs">{config.description}</DialogDescription>
                </DialogHeader>

                <div className="rounded-lg border bg-muted/30 p-3 text-xs">
                    <p className="font-semibold">{leave.employee?.full_name}</p>
                    <p className="text-muted-foreground">
                        {leave.kind_label}: {leave.absence_label}
                    </p>
                    <p className="tabular-nums text-muted-foreground">
                        {formatDate(leave.start_date)} - {formatDate(leave.end_date)} ({days(leave.total_days)} hari kerja)
                    </p>
                </div>

                <FormField id="decision_note" label="Catatan" hint={config.hint}>
                    <Textarea id="decision_note" value={note} onChange={(e) => setNote(e.target.value)} rows={3} maxLength={500} className="text-xs" />
                </FormField>

                {errors.length > 0 && (
                    <Alert variant="destructive">
                        <AlertIcon />
                        <AlertDescription>{errors.join(' ')}</AlertDescription>
                    </Alert>
                )}

                <DialogFooter>
                    <Button type="button" variant="outline" size="sm" onClick={() => onOpenChange(false)}>
                        Batal
                    </Button>
                    <Button type="button" size="sm" variant={config.destructive ? 'destructive' : 'default'} disabled={processing} onClick={submit}>
                        {processing ? <SpinnerIcon className="animate-spin" /> : <Icon />}
                        {config.label}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
