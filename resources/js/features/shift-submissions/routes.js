const base = '/persetujuan-jadwal';

export const shiftSubmissionRoutes = {
    index: base,
    board: '/jadwal-kerja',
    create: '/jadwal-kerja/ajukan',
    store: '/jadwal-kerja/ajukan',
    show: (id) => `${base}/${id}`,
    approve: (id) => `${base}/${id}/setujui`,
    reject: (id) => `${base}/${id}/tolak`,
};
