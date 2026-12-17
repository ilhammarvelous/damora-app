const base = '/jam-kerja';

export const workScheduleRoutes = {
    index: base,
    store: base,
    update: (id) => `${base}/${id}`,
    destroy: (id) => `${base}/${id}`,
    employees: (id) => `${base}/${id}/karyawan`,
    candidates: (id) => `${base}/${id}/karyawan/calon`,
    removeEmployee: (id, employeeId) => `${base}/${id}/karyawan/${employeeId}`,
};
