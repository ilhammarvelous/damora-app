import { Head } from '@inertiajs/react';
import { useState } from 'react';

import { PageHeader } from '@/components/shared/page-header';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { DeductionRuleFormDialog } from '@/features/deduction-rules/deduction-rule-form-dialog';
import { DeductionRuleSection } from '@/features/deduction-rules/deduction-rule-section';
import { deductionRuleRoutes } from '@/features/deduction-rules/routes';
import { DeleteVersionDialog } from '@/features/payroll-settings/delete-version-dialog';
import { PayrollTabs } from '@/features/payroll-settings/payroll-tabs';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/format';
import { AlertIcon } from '@/lib/icons';

export default function DeductionRulesIndex({ rules, types, amountTypes, defaults }) {
    const [form, setForm] = useState({ open: false, type: 'terlambat' });
    const [deleteTarget, setDeleteTarget] = useState(null);

    const current = rules.find((rule) => rule.rule_type === form.type && rule.phase === 'berlaku') ?? null;

    return (
        <>
            <Head title="Aturan Potongan" />

            <PageHeader
                title="Aturan Potongan"
                description="Potongan gaji karena terlambat, izin melebihi kuota, dan alpa. Sistem menerapkannya otomatis saat menghitung gaji."
            />

            <PayrollTabs />

            <Alert>
                <AlertIcon />
                <AlertDescription>
                    Hanya potongan operasional yang dihitung di sini. Pajak penghasilan dan iuran (misalnya BPJS) tidak
                    dihitung oleh sistem.
                </AlertDescription>
            </Alert>

            <div className="grid gap-8">
                {types.map((type) => (
                    <DeductionRuleSection
                        key={type.value}
                        type={type}
                        rules={rules.filter((rule) => rule.rule_type === type.value)}
                        onCreate={(value) => setForm({ open: true, type: value })}
                        onDelete={setDeleteTarget}
                    />
                ))}
            </div>

            <DeductionRuleFormDialog
                open={form.open}
                onOpenChange={(open) => setForm((currentForm) => ({ ...currentForm, open }))}
                type={form.type}
                current={current}
                types={types}
                amountTypes={amountTypes}
                defaults={defaults}
            />

            <DeleteVersionDialog
                target={deleteTarget}
                url={deleteTarget ? deductionRuleRoutes.destroy(deleteTarget.id) : ''}
                open={deleteTarget !== null}
                onOpenChange={(open) => !open && setDeleteTarget(null)}
                title="Hapus versi aturan potongan?"
                description={
                    deleteTarget
                        ? `Versi ${deleteTarget.rule_type_label.toLowerCase()} yang berlaku mulai ${formatDate(deleteTarget.effective_from)} akan dihapus. Hanya versi yang belum berlaku yang bisa dihapus.`
                        : ''
                }
            />
        </>
    );
}

DeductionRulesIndex.layout = (page) => <AppLayout title="Aturan Potongan">{page}</AppLayout>;
