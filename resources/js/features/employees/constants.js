// Harus sama dengan batas di backend (EmployeeRequest dan FaceImageProcessor)
export const PHOTO_MAX_MB = 2;
export const PHOTO_MIN_SIDE = 200;
export const PHOTO_MAX_SIDE = 4000;
export const PHOTO_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

// Harus sama dengan EMAIL_PATTERN di EmployeeRequest (backend)
export const EMAIL_PATTERN = /^[^@\s]+@([A-Za-z0-9]([A-Za-z0-9-]{0,61}[A-Za-z0-9])?\.)+[A-Za-z]{2,}$/;

export const isValidEmail = (value) => EMAIL_PATTERN.test(String(value).trim());

export function initials(name = '') {
    const parts = name.trim().split(/\s+/).filter(Boolean);
    if (parts.length === 0) return '?';

    const first = parts[0][0];
    const last = parts.length > 1 ? parts[parts.length - 1][0] : '';

    return (first + last).toUpperCase();
}

// Usia dari tanggal lahir (Y-m-d) terhadap hari ini (Y-m-d); kosong bila tanggal belum diisi
export function calcAge(birthDate, today) {
    if (!birthDate) return '';

    const [by, bm, bd] = birthDate.split('-').map(Number);
    const [ty, tm, td] = today.split('-').map(Number);
    if (!by || !bm || !bd) return '';

    let age = ty - by;
    if (tm < bm || (tm === bm && td < bd)) age -= 1;

    return age >= 0 ? String(age) : '';
}

const readDimensions = (file) =>
    new Promise((resolve, reject) => {
        const url = URL.createObjectURL(file);
        const image = new Image();

        image.onload = () => {
            URL.revokeObjectURL(url);
            resolve({ width: image.naturalWidth, height: image.naturalHeight });
        };
        image.onerror = () => {
            URL.revokeObjectURL(url);
            reject(new Error('unreadable'));
        };
        image.src = url;
    });

// Pemeriksaan di peramban hanya kenyamanan; server tetap memeriksa isi berkas. Mengembalikan pesan galat atau ''.
export async function checkImageFile(file) {
    if (!PHOTO_TYPES.includes(file.type)) return 'Foto harus berformat JPG, PNG, atau WebP.';
    if (file.size > PHOTO_MAX_MB * 1024 * 1024) return `Ukuran foto maksimal ${PHOTO_MAX_MB} MB.`;

    try {
        const { width, height } = await readDimensions(file);

        if (Math.min(width, height) < PHOTO_MIN_SIDE) return `Foto terlalu kecil. Minimal ${PHOTO_MIN_SIDE} × ${PHOTO_MIN_SIDE} piksel.`;
        if (Math.max(width, height) > PHOTO_MAX_SIDE) return `Dimensi foto terlalu besar. Maksimal ${PHOTO_MAX_SIDE} × ${PHOTO_MAX_SIDE} piksel.`;
    } catch {
        return 'Berkas tidak dapat dibaca sebagai gambar.';
    }

    return '';
}
