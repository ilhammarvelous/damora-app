import { Head } from '@inertiajs/react';
import { useState } from 'react';

import { PageHeader } from '@/components/shared/page-header';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { OvertimeRuleFormDialog } from '@/features/overtime-rules/overtime-rule-form-dialog';
import { OvertimeRuleTable } from '@/features/overtime-rules/overtime-rule-table';
import { overtimeRuleRoutes } from '@/features/overtime-rules/routes';
import { describeOvertime } from '@/features/payroll-settings/constants';
import { DeleteVersionDialog } from '@/features/payroll-settings/delete-version-dialog';
import { PayrollTabs } from '@/features/payroll-settings/payroll-tabs';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/format';
import { AlertIcon, PlusIcon } from '@/lib/icons';

export default function OvertimeRulesIndex({ rules, modes, defaults }) {
    const [formOpen, setFormOpen] = useState(false);
    const [deleteTarget, setDeleteTarget] = useState(null);

    const current = rules.find((rule) => rule.phase === 'berlaku') ?? null;

    return (
        <>
            <Head title="Aturan Lembur" />

            <PageHeader
                title="Aturan Lembur"
                description="Cara pembulatan dan batas minimum lembur. Tarif per jam diatur di Tarif Gaji, dan lembur tidak dibatasi jumlah jamnya."
                actions={
                    <Button onClick={() => setFormOpen(true)}>
                        <PlusIcon />
                        Buat Versi Baru
                    </Button>
                }
            />

            <PayrollTabs />

            {current ? (
                <Alert>
                    <AlertIcon />
                    <AlertDescription>
                        <span className="font-medium">Berlaku sekarang (sejak {formatDate(current.effective_from)}):</span>{' '}
                        {describeOvertime(current)}
                    </AlertDescription>
                </Alert>
            ) : (
                <Alert variant="destructive">
                    <AlertIcon />
                    <AlertDescription>
                        Belum ada aturan lembur yang berlaku. Buat versi baru dengan tanggal berlaku hari ini atau sebelumnya,
                        karena setiap catatan lembur memerlukan aturan.
                    </AlertDescription>
                </Alert>
            )}

            <OvertimeRuleTable rules={rules} onDelete={setDeleteTarget} />

            <OvertimeRuleFormDialog open={formOpen} onOpenChange={setFormOpen} current={current} modes={modes} defaults={defaults} />

            <DeleteVersionDialog
                target={deleteTarget}
                url={deleteTarget ? overtimeRuleRoutes.destroy(deleteTarget.id) : ''}
                open={deleteTarget !== null}
                onOpenChange={(open) => !open && setDeleteTarget(null)}
                title="Hapus versi aturan lembur?"
                description={
                    deleteTarget
                        ? `Versi yang berlaku mulai ${formatDate(deleteTarget.effective_from)} akan dihapus. Hanya versi yang belum berlaku yang bisa dihapus, dan perusahaan harus tetap punya aturan yang berlaku.`
                        : ''
                }
            />
        </>
    );
}

OvertimeRulesIndex.layout = (page) => <AppLayout title="Aturan Lembur">{page}</AppLayout>;
