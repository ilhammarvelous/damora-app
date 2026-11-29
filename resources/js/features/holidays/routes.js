const base = '/hari-libur';

export const holidayRoutes = {
    index: base,
    store: base,
    update: (id) => `${base}/${id}`,
    destroy: (id) => `${base}/${id}`,
};
