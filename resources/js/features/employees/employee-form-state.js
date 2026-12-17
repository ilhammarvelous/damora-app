const text = (value) => (value === null || value === undefined ? '' : String(value));

const BLANK_CONTACTS = { ayah: '', ibu: '', saudara_1: '', saudara_2: '', teman: '' };

export const STEPS = [
    { id: 1, label: 'Data Pribadi' },
    { id: 2, label: 'Data Karyawan' },
    { id: 3, label: 'Data Payroll' },
    { id: 4, label: 'Dokumen' },
];

// Isian yang ada di mode Simpel
export const SIMPLE_FIELDS = new Set(['full_name', 'email', 'phone', 'employee_code', 'location_ids', 'password']);

const STEP_FIELDS = {
    1: [
        'photo', 'remove_photo', 'full_name', 'email', 'phone', 'password', 'birth_place', 'birth_date', 'gender',
        'religion', 'blood_type', 'family_card_number', 'national_id_number', 'address', 'domicile_city',
        'id_card_city', 'marital_status', 'last_education', 'school_name', 'major', 'gpa', 'entry_year',
        'graduation_year', 'emergency_contacts',
    ],
    2: [
        'employee_code', 'location_ids', 'employment_status_id', 'department_id', 'division_id', 'position_id',
        'work_schedule_id', 'category', 'level', 'start_date', 'position_start_date', 'contract_start_date',
        'contract_end_date',
    ],
    3: ['tax_number', 'bank_name', 'bank_account_number', 'bank_account_holder'],
};

export const rootOf = (key) => key.split('.')[0];

// Langkah yang memuat isian ini (kunci galat server bisa bertitik, mis. location_ids.0)
export function stepOf(key) {
    const root = rootOf(key);

    return Number(Object.keys(STEP_FIELDS).find((step) => STEP_FIELDS[step].includes(root))) || 1;
}

export const blankForm = (defaults) => ({
    full_name: '',
    email: '',
    phone: '',
    employee_code: defaults.next_code ?? '',
    password: '',
    location_ids: [],
    photo: null,
    remove_photo: false,

    birth_place: '',
    birth_date: '',
    gender: '',
    religion: '',
    blood_type: '',
    family_card_number: '',
    national_id_number: '',
    address: '',
    domicile_city: '',
    id_card_city: '',

    marital_status: '',
    last_education: '',
    school_name: '',
    major: '',
    gpa: '',
    entry_year: '',
    graduation_year: '',
    emergency_contacts: { ...BLANK_CONTACTS },

    employment_status_id: '',
    department_id: '',
    division_id: '',
    position_id: '',
    work_schedule_id: '',
    category: 'staf_kantor',
    level: '',
    start_date: '',
    position_start_date: '',
    contract_start_date: '',
    contract_end_date: '',

    tax_number: '',
    bank_name: '',
    bank_account_number: '',
    bank_account_holder: '',
});

// Data lengkap dari server (EmployeeDetailResource) menjadi isian formulir
export const formFromDetail = (d) => ({
    full_name: text(d.full_name),
    email: text(d.email),
    phone: text(d.phone),
    employee_code: text(d.employee_code),
    password: '',
    location_ids: d.location_ids ?? [],
    photo: null,
    remove_photo: false,

    birth_place: text(d.birth_place),
    birth_date: text(d.birth_date),
    gender: text(d.gender),
    religion: text(d.religion),
    blood_type: text(d.blood_type),
    family_card_number: text(d.family_card_number),
    national_id_number: text(d.national_id_number),
    address: text(d.address),
    domicile_city: text(d.domicile_city),
    id_card_city: text(d.id_card_city),

    marital_status: text(d.marital_status),
    last_education: text(d.last_education),
    school_name: text(d.school_name),
    major: text(d.major),
    gpa: text(d.gpa),
    entry_year: text(d.entry_year),
    graduation_year: text(d.graduation_year),
    emergency_contacts: Object.fromEntries(
        Object.keys(BLANK_CONTACTS).map((key) => [key, text(d.emergency_contacts?.[key])]),
    ),

    employment_status_id: text(d.employment_status_id),
    department_id: text(d.department_id),
    division_id: text(d.division_id),
    position_id: text(d.position_id),
    work_schedule_id: text(d.work_schedule_id),
    category: text(d.category) || 'staf_kantor',
    level: text(d.level),
    start_date: text(d.start_date),
    position_start_date: text(d.position_start_date),
    contract_start_date: text(d.contract_start_date),
    contract_end_date: text(d.contract_end_date),

    tax_number: text(d.tax_number),
    bank_name: text(d.bank_name),
    bank_account_number: text(d.bank_account_number),
    bank_account_holder: text(d.bank_account_holder),
});
