<?php

return [
    // Memeriksa bahwa domain email benar-benar punya catatan surat (MX) lewat DNS.
    // Aktifkan di produksi bila server punya akses DNS yang stabil.
    'validate_email_dns' => env('VALIDATE_EMAIL_DNS', false),
];
