const base = '/tarif-gaji';

export const payRateRoutes = {
    index: base,
    store: base,
    destroy: (id) => `${base}/${id}`,
};
