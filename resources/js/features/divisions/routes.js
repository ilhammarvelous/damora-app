const base = '/divisi';

export const divisionRoutes = {
    index: base,
    store: base,
    update: (id) => `${base}/${id}`,
    destroy: (id) => `${base}/${id}`,
};
