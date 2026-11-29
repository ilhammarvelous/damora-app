<?php

namespace App\Policies;

// Hari libur boleh dihapus (tidak ada tabel lain yang merujuknya)
class HolidayPolicy extends CompanyOwnerPolicy {}
