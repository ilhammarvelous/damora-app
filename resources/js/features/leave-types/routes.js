const base = '/jenis-izin';

export const leaveTypeRoutes = {
    index: base,
    store: base,
    update: (id) => `${base}/${id}`,
    status: (id) => `${base}/${id}/status`,
};
