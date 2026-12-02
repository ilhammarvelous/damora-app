import { usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';

import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';

const durationFor = (text) => (text.length > 120 ? 15000 : 5000);

export function FlashMessage() {
    const { flash } = usePage().props;
    const [message, setMessage] = useState(null);

    useEffect(() => {
        const next = flash?.error
            ? { type: 'error', text: flash.error }
            : flash?.success
                ? { type: 'success', text: flash.success }
                : null;

        setMessage(next);
        if (!next) return;

        const timer = setTimeout(() => setMessage(null), durationFor(next.text));
        return () => clearTimeout(timer);
    }, [flash]);

    if (!message) return null;

    return (
        <Alert variant={message.type === 'error' ? 'destructive' : 'default'} role="status">
            <AlertDescription className="flex items-start justify-between gap-3">
                <span>{message.text}</span>
                <Button type="button" variant="ghost" size="sm" className="-my-1 shrink-0" onClick={() => setMessage(null)}>
                    Tutup
                </Button>
            </AlertDescription>
        </Alert>
    );
}
