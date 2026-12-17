// const WEEKDAYS_SHORT = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];

// // Senin = 1 sampai Minggu = 7
// export const weekdayShort = (weekday) => WEEKDAYS_SHORT[weekday - 1] ?? '';

// // Jam ditambahkan agar tanggal tidak bergeser oleh zona waktu peramban
// const at = (iso) => new Date(`${iso}T00:00:00`);

// // Contoh: "Senin, 17 Agustus 2026"
// export function formatLongDate(iso) {
//     if (!iso) return '-';

//     return at(iso).toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
// }

// // Contoh: "17 Agu 2026"
// export function formatShortDate(iso) {
//     if (!iso) return '-';

//     return at(iso).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' });
// }

const parse = (iso) => new Date(`${iso}T00:00:00`); // jam ditambahkan agar tanggal tidak bergeser oleh zona waktu peramban

const WEEKDAYS_SHORT = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];

// // Senin = 1 sampai Minggu = 7
export const weekdayShort = (weekday) => WEEKDAYS_SHORT[weekday - 1] ?? '';


// // "2026-03" menjadi "Maret 2026"
export function monthLabel(ym) {
    return parse(`${ym}-01`).toLocaleDateString('id-ID', { month: 'long', year: 'numeric' });
}

export function shiftMonth(ym, delta) {
    const [year, month] = ym.split('-').map(Number);
    const date = new Date(year, month - 1 + delta, 1);

    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}`;
}

// // Backend hanya menerima tahun 2000 sampai 2099
export function isMonthInRange(ym) {
    const year = Number(ym.slice(0, 4));

    return year >= 2000 && year <= 2099;
}

// // Menurut jam peramban; bisa berbeda tipis dari zona waktu perusahaan di sekitar tengah malam
export function currentMonth() {
    return new Date().toLocaleDateString('en-CA').slice(0, 7);
}




// Contoh: "Senin, 17 Agustus 2026"
export function formatLongDate(iso) {
    if (!iso) return '-';

    return parse(iso).toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
}

// Contoh: "17 Agu 2026"
export function formatDate(iso) {
    if (!iso) return '-';

    return parse(iso).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' });
}

const localDate = (local) => new Date(`${local}:00`); // "2026-12-02T08:00" dibaca apa adanya, tanpa konversi zona
const timeOf = (date) => date.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });

// Contoh: "Rab, 2 Des 2026, 08.00"
export function formatDateTime(local) {
    if (!local) return '-';

    const date = localDate(local);
    const day = date.toLocaleDateString('id-ID', { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' });

    return `${day}, ${timeOf(date)}`;
}

// Satu hari: "Rab, 2 Des 2026 · 08.00–17.00". Beda hari: "Rab, 2 Des 2026, 08.00 – Kam, 3 Des 2026, 17.00"
export function formatTimeRange(startLocal, endLocal) {
    if (!startLocal || !endLocal) return '-';

    if (startLocal.slice(0, 10) !== endLocal.slice(0, 10)) {
        return `${formatDateTime(startLocal)} – ${formatDateTime(endLocal)}`;
    }

    const start = localDate(startLocal);
    const day = start.toLocaleDateString('id-ID', { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' });

    return `${day} · ${timeOf(start)}–${timeOf(localDate(endLocal))}`;
}

// Satu hari: "17 Agu 2026". Beberapa hari: "17 Agu 2026 – 19 Agu 2026"
export function formatDateRange(from, to) {
    if (!from) return '-';
    if (!to || from === to) return formatDate(from);

    return `${formatDate(from)} – ${formatDate(to)}`;
}

// Contoh: 5000000 menjadi "Rp 5.000.000"
export function formatRupiah(value) {
    if (value === null || value === undefined || value === '') return '-';

    return `Rp ${new Intl.NumberFormat('id-ID').format(Number(value))}`;
}

// Contoh: 12.5 menjadi "12,5"
export function formatNumber(value) {
    return new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 }).format(Number(value));
}

// Tambah hari pada tanggal Y-m-d tanpa bergantung zona waktu peramban
export function addDaysToDate(date, days) {
    const result = new Date(`${date}T00:00:00Z`);
    result.setUTCDate(result.getUTCDate() + days);

    return result.toISOString().slice(0, 10);
}
