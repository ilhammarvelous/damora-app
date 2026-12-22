const pad = (value) => String(value).padStart(2, '0');

// Date -> "Y-m-d"
export const toYmd = (date) => `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;

// "Y-m-d" -> Date pada tengah malam lokal
export function parseYmd(value) {
    const [year, month, day] = value.split('-').map(Number);

    return new Date(year, month - 1, day);
}

// "2026-12-01" -> "01/12/2026"
export function formatDmy(value) {
    const [year, month, day] = value.split('-');

    return `${day}/${month}/${year}`;
}

// Awal dan akhir bulan dari tanggal acuan; offset -1 berarti bulan lalu
export function monthRange(reference, offset = 0) {
    const base = parseYmd(reference);

    return {
        from: toYmd(new Date(base.getFullYear(), base.getMonth() + offset, 1)),
        to: toYmd(new Date(base.getFullYear(), base.getMonth() + offset + 1, 0)),
    };
}

export function daysAgoRange(reference, days) {
    const end = parseYmd(reference);

    return { from: toYmd(new Date(end.getFullYear(), end.getMonth(), end.getDate() - (days - 1))), to: reference };
}
