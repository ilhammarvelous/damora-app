const base = '/kelompok-karyawan';

export const groupRoutes = {
    index: base,
    store: base,
    update: (id) => `${base}/${id}`,
    destroy: (id) => `${base}/${id}`,
    members: (id) => `${base}/${id}/anggota`,
};
