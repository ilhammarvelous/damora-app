import { Link, usePage } from '@inertiajs/react';

import { Button } from '@/components/ui/button';

const items = [
    { title: 'Tarif Gaji', href: '/tarif-gaji' },
    { title: 'Aturan Lembur', href: '/aturan-lembur' },
    { title: 'Aturan Potongan', href: '/aturan-potongan' },
];

export function PayrollTabs() {
    const path = usePage().url.split('?')[0];

    return (
        <nav aria-label="Pengaturan penggajian" className="flex flex-wrap gap-2">
            {items.map((item) => (
                <Button key={item.href} asChild size="sm" variant={path === item.href ? 'default' : 'outline'}>
                    <Link href={item.href}>{item.title}</Link>
                </Button>
            ))}
        </nav>
    );
}
