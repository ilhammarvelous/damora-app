const base = '/penugasan';

export const assignmentRoutes = {
    index: base,
    store: base,
    update: (id) => `${base}/${id}`,
    cancel: (id) => `${base}/${id}/batalkan`,
};
