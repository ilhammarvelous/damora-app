const base = '/izin';

export const leaveRoutes = {
    index: base,
    store: base,
    show: (id) => `${base}/${id}`,
    update: (id) => `${base}/${id}`,
    destroy: (id) => `${base}/${id}`,
    approve: (id) => `${base}/${id}/setujui`,
    reject: (id) => `${base}/${id}/tolak`,
    cancel: (id) => `${base}/${id}/batalkan`,
    balance: `${base}/sisa-cuti`,
    entitlement: (employeeId) => `${base}/sisa-cuti/${employeeId}`,
    settings: `${base}/pengaturan`,
    types: `${base}/pengaturan/jenis`,
    type: (id) => `${base}/pengaturan/jenis/${id}`,
    typeSettings: `${base}/pengaturan/hak`,
};
