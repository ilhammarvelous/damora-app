import { useEffect, useState } from 'react';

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
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { AlertIcon, CheckIcon, CopyIcon } from '@/lib/icons';

function CopyField({ id, label, value, mono = false }) {
    const [copied, setCopied] = useState(false);

    useEffect(() => {
        if (!copied) return;

        const timer = setTimeout(() => setCopied(false), 2000);
        return () => clearTimeout(timer);
    }, [copied]);

    const copy = async () => {
        try {
            await navigator.clipboard.writeText(value);
            setCopied(true);
        } catch {
            // Izin papan klip ditolak: isian bisa dipilih dan disalin manual
        }
    };

    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>{label}</Label>
            <div className="flex gap-2">
                <Input
                    id={id}
                    readOnly
                    value={value}
                    onFocus={(event) => event.target.select()}
                    className={mono ? 'font-mono text-base tracking-wide' : ''}
                />
                <Button type="button" variant="outline" onClick={copy} aria-label={`Salin ${label}`}>
                    {copied ? <CheckIcon /> : <CopyIcon />}
                    {copied ? 'Tersalin' : 'Salin'}
                </Button>
            </div>
        </div>
    );
}

export function CredentialsDialog({ credentials, onClose }) {
    const [copiedAll, setCopiedAll] = useState(false);
    const data = credentials ?? {};

    useEffect(() => setCopiedAll(false), [credentials]);

    const copyAll = async () => {
        const text = [
            'Akun DAMORA HR',
            `Nama: ${data.name}`,
            `Email: ${data.email}`,
            `Kata sandi sementara: ${data.password}`,
            'Silakan ganti kata sandi setelah masuk.',
        ].join('\n');

        try {
            await navigator.clipboard.writeText(text);
            setCopiedAll(true);
        } catch {
            // dilewati
        }
    };

    return (
        <Dialog open={credentials !== null} onOpenChange={(open) => !open && onClose()}>
            {/* Tidak tertutup oleh klik di luar atau tombol Esc agar kata sandi tidak hilang tak sengaja */}
            <DialogContent
                className="sm:max-w-md"
                onInteractOutside={(event) => event.preventDefault()}
                onEscapeKeyDown={(event) => event.preventDefault()}
            >
                <DialogHeader>
                    <DialogTitle>Akun login karyawan</DialogTitle>
                    <DialogDescription>
                        Berikan data ini kepada {data.name}. Karyawan wajib mengganti kata sandi sementara saat masuk.
                    </DialogDescription>
                </DialogHeader>

                <Alert>
                    <AlertIcon />
                    <AlertDescription>
                        Kata sandi ini hanya tampil sekali dan tidak bisa dilihat lagi. Jika hilang, buat kata sandi
                        sementara yang baru.
                    </AlertDescription>
                </Alert>

                <div className="grid gap-4">
                    <CopyField id="credential-email" label="Email" value={data.email ?? ''} />
                    <CopyField id="credential-password" label="Kata sandi sementara" value={data.password ?? ''} mono />
                </div>

                <DialogFooter className="gap-2 sm:justify-between">
                    <Button type="button" variant="outline" onClick={copyAll}>
                        {copiedAll ? <CheckIcon /> : <CopyIcon />}
                        {copiedAll ? 'Tersalin' : 'Salin semua'}
                    </Button>
                    <Button type="button" onClick={onClose}>
                        Sudah saya catat
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
