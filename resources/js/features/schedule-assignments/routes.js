const base = '/penerapan-shift';

export const assignmentRoutes = {
    index: base,
    store: base,
    end: (id) => `${base}/${id}/akhiri`,
    destroy: (id) => `${base}/${id}`,
};
