import { addDaysToDate, formatNumber, formatRupiah } from '@/lib/format';

export const PHASES = {
    berlaku: { label: 'Berlaku', variant: 'default' },
    akan_datang: { label: 'Akan datang', variant: 'secondary' },
    lama: { label: 'Lama', variant: 'outline' },
};

export const TYPE_DESCRIPTIONS = {
    terlambat: 'Dipotong bila karyawan masuk melewati batas toleransi.',
    izin_berlebih: 'Dipotong untuk hari izin yang melebihi kuota bulanan pada jenis izin.',
    alpa: 'Dipotong untuk hari kerja tanpa absensi dan tanpa izin.',
};

// Tanggal berlaku paling awal: sehari setelah periode gaji final terakhir
export const minEffectiveDate = (defaults) => (defaults.last_final_end ? addDaysToDate(defaults.last_final_end, 1) : '2000-01-01');

// Usulan tanggal berlaku: hari ini, kecuali sudah tertutup periode final
export function defaultEffectiveDate(defaults) {
    const min = minEffectiveDate(defaults);

    return defaults.today > min ? defaults.today : min;
}

// export function describeOvertime(rule) {
//     const minimum = Number(rule.minimum_minutes) || 0;
//     const interval = Number(rule.rounding_interval_minutes) || 0;

//     const first = minimum > 0 ? `Lembur kurang dari ${minimum} menit tidak dihitung.` : 'Semua lembur dihitung, tanpa batas minimum.';

//     if (rule.rounding_mode === 'tidak' || interval <= 0) {
//         return `${first} Durasi dihitung per menit, tanpa pembulatan.`;
//     }

//     const direction = { bawah: 'ke bawah', atas: 'ke atas', terdekat: 'ke terdekat' }[rule.rounding_mode] ?? '';

//     return `${first} Durasi dibulatkan ${direction} per kelipatan ${interval} menit.`;
// }

const amountText = (rule) =>
    rule.amount_type === 'tetap' ? formatRupiah(rule.amount) : `${formatNumber(rule.amount)}% dari upah harian`;

export function describeDeduction(rule) {
    if (!rule.is_active) return 'Tidak ada potongan.';

    if (rule.rule_type === 'terlambat') {
        return `Toleransi ${rule.tolerance_minutes} menit. Dipotong ${amountText(rule)} untuk setiap kelipatan ${rule.interval_minutes} menit di atas toleransi.`;
    }

    if (rule.rule_type === 'izin_berlebih') return `${amountText(rule)} untuk setiap hari izin di atas kuota bulanan.`;

    return `${amountText(rule)} untuk setiap hari alpa.`;
}
