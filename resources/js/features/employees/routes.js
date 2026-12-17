const base = '/karyawan';

export const employeeRoutes = {
    index: base,
    store: base,
    show: (id) => `${base}/${id}`,
    update: (id) => `${base}/${id}`,
    destroy: (id) => `${base}/${id}`,
    status: (id) => `${base}/${id}/status`,
    password: (id) => `${base}/${id}/reset-kata-sandi`,
    schedule: (id) => `${base}/${id}/jadwal`,
};
