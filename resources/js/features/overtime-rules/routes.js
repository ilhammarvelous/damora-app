const base = '/aturan-lembur';

export const overtimeRuleRoutes = {
    index: base,
    store: base,
    destroy: (id) => `${base}/${id}`,
};
