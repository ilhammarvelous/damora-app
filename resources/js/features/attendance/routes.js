export const attendanceRoutes = {
    index: '/kehadiran',
    history: '/kehadiran/riwayat',
    recap: '/kehadiran/rekap',
    store: '/kehadiran',
    show: (id) => `/kehadiran/${id}`,
    update: (id) => `/kehadiran/${id}`,
    destroy: (id) => `/kehadiran/${id}`,
    card: (employeeId) => `/kehadiran/kartu/${employeeId}`,
};
