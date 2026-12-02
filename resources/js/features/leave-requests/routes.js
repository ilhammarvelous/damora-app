const base = '/izin';

export const leaveRoutes = {
    index: base,
    store: base,
    decide: (id) => `${base}/${id}/keputusan`,
    cancel: (id) => `${base}/${id}/batalkan`,
};
