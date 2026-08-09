<?php

return [
    'binary_path' => env('PROTECTED_ENGINE_BINARY', storage_path('app/bin/protected-engine')),
    'local_fallback_path' => env('PROTECTED_ENGINE_LOCAL_FALLBACK', base_path('protected-engine/dev-engine.php')),
    'timeout' => env('PROTECTED_ENGINE_TIMEOUT', 10),
];
