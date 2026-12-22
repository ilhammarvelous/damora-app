const base = '/lembur';

export const overtimeRoutes = {
    index: base,
    store: base,
    approve: (id) => `${base}/${id}/setujui`,
    reject: (id) => `${base}/${id}/tolak`,
    destroy: (id) => `${base}/${id}`,
};
