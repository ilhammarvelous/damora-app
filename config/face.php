<?php

return [
    // 'fake' hanya untuk pengembangan dan pengujian. Driver layanan wajah sungguhan ditambahkan nanti.
    'driver' => env('FACE_DRIVER', 'fake'),
    'model_version' => env('FACE_MODEL_VERSION', 'fake-1'),
];
