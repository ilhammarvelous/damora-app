const valid = (time) => /^\d{2}:\d{2}$/.test(time ?? '');
const toMinutes = (time) => {
    const [h, m] = time.split(':').map(Number);

    return h * 60 + m;
};

// Menit kerja bersih; null bila jam belum lengkap atau selesai sama dengan mulai
export function workMinutes(start, end, breakStart, breakEnd) {
    if (!valid(start) || !valid(end) || start === end) return null;

    const s = toMinutes(start);
    const e = toMinutes(end);
    const span = e > s ? e - s : e + 1440 - s; // selesai lebih awal dari mulai = keesokan harinya

    if (!valid(breakStart) || !valid(breakEnd)) return span;

    const offset = (time) => {
        const diff = toMinutes(time) - s;

        return diff < 0 ? diff + 1440 : diff;
    };
    const from = offset(breakStart);
    const to = offset(breakEnd);

    return to > from && to <= span ? span - (to - from) : span; // istirahat tidak wajar: ditolak server
}

export const formatDuration = (minutes) => (minutes === null ? '-' : `${Math.floor(minutes / 60)}j ${minutes % 60}m`);
