import { router } from '@inertiajs/react';
import { useEffect } from 'react';

// Memperingatkan bila ada perubahan belum disimpan lalu pengguna menutup tab atau pindah halaman.
// Perpindahan di halaman yang sama (ganti bulan, filter, halaman daftar) tidak ditanya.
export function useUnsavedGuard(active, message) {
    useEffect(() => {
        if (!active) return;

        const onBeforeUnload = (event) => {
            event.preventDefault();
            event.returnValue = '';
        };

        window.addEventListener('beforeunload', onBeforeUnload);

        const remove = router.on('before', (event) => {
            const target = event.detail?.visit?.url;
            const path = target instanceof URL ? target.pathname : null;

            if (path !== null && path !== window.location.pathname) {
                return window.confirm(message); // false membatalkan perpindahan
            }
        });

        return () => {
            window.removeEventListener('beforeunload', onBeforeUnload);
            remove();
        };
    }, [active, message]);
}
