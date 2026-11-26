const base = '/shift-kerja';

export const workScheduleRoutes = {
    index: base,
    store: base,
    update: (id) => `${base}/${id}`,
    status: (id) => `${base}/${id}/status`,
};
