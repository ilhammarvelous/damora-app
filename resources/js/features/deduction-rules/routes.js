const base = '/aturan-potongan';

export const deductionRuleRoutes = {
    index: base,
    store: base,
    destroy: (id) => `${base}/${id}`,
};
