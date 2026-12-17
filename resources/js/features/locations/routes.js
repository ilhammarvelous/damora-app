const base = '/lokasi-kantor';

export const locationRoutes = {
    index: base,
    store: base,
    update: (id) => `${base}/${id}`,
    status: (id) => `${base}/${id}/status`,
    destroy: (id) => `${base}/${id}`,
    employees: (id) => `${base}/${id}/karyawan`,
    candidates: (id) => `${base}/${id}/karyawan/calon`,
    removeEmployee: (id, employeeId) => `${base}/${id}/karyawan/${employeeId}`,
};
