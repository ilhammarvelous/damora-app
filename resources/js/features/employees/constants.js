// Harus sama dengan batas di backend (ValidatesFacePhoto dan FaceImageProcessor)
export const PHOTO_MAX_MB = 2;
export const PHOTO_MIN_SIDE = 200;
export const PHOTO_MAX_SIDE = 4000;
export const PHOTO_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

export const PHOTO_HINT = `JPG, PNG, atau WebP, maksimal ${PHOTO_MAX_MB} MB. Wajah harus menghadap kamera dan terlihat jelas.`;

// Harus sama dengan EMAIL_PATTERN di EmployeeRequest (backend)
export const EMAIL_PATTERN = /^[^@\s]+@([A-Za-z0-9]([A-Za-z0-9-]{0,61}[A-Za-z0-9])?\.)+[A-Za-z]{2,}$/;

export const isValidEmail = (value) => EMAIL_PATTERN.test(value.trim());

export function initials(name = '') {
    const parts = name.trim().split(/\s+/).filter(Boolean);
    if (parts.length === 0) return '?';

    const first = parts[0][0];
    const last = parts.length > 1 ? parts[parts.length - 1][0] : '';

    return (first + last).toUpperCase();
}

export function formatDate(iso) {
    if (!iso) return '-';

    // Ditambah jam agar tanggal tidak bergeser oleh zona waktu peramban
    return new Date(`${iso}T00:00:00`).toLocaleDateString('id-ID', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });
}
