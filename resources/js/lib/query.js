// Buang parameter kosong dari query string
export const clean = (params) =>
    Object.fromEntries(Object.entries(params).filter(([, value]) => value !== '' && value != null && !(Array.isArray(value) && value.length === 0)));
