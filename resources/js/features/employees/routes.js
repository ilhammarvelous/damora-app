const base = '/karyawan';

export const employeeRoutes = {
    index: base,
    store: base,
    update: (id) => `${base}/${id}`,
    status: (id) => `${base}/${id}/status`,
    face: (id) => `${base}/${id}/foto-wajah`,
    password: (id) => `${base}/${id}/reset-kata-sandi`,
};
