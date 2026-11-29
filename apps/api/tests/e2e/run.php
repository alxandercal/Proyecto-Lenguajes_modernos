<?php
declare(strict_types=1);

// npm run test:e2e -> levanta el Firebase falso y la API, y corre la prueba de punta a punta.
// No necesita internet ni un proyecto de Firebase.

$root = dirname(__DIR__, 4);
$db = sys_get_temp_dir() . '/refood-e2e-' . getmypid() . '.json';
@unlink($db);

$fakePort = 9198;
$apiPort = 8098;
$env = [
    'FAKE_DB' => $db,
    'FIREBASE_PROJECT_ID' => 'demo-refood',
    'FIREBASE_API_KEY' => 'fake-key',
    'FIRESTORE_EMULATOR_HOST' => "127.0.0.1:{$fakePort}",
    'FIREBASE_AUTH_EMULATOR_HOST' => "127.0.0.1:{$fakePort}",
    'PATH' => getenv('PATH') ?: '',
    'SYSTEMROOT' => getenv('SYSTEMROOT') ?: '',
];

$php = PHP_BINARY;
$null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
$io = [['pipe', 'r'], ['file', $null, 'w'], ['file', $null, 'w']];
$fakeProc = proc_open(
    [$php, '-S', "127.0.0.1:{$fakePort}", "{$root}/apps/api/tests/e2e/fake-firebase.php"],
    $io,
    $pipes1,
    $root,
    $env
);
$apiProc = proc_open(
    [$php, '-S', "127.0.0.1:{$apiPort}", '-t', "{$root}/apps/api/public", "{$root}/apps/api/router.php"],
    $io,
    $pipes2,
    $root,
    $env
);

// Espera a que los dos servidores respondan
for ($i = 0; $i < 50; $i++) {
    $a = @file_get_contents("http://127.0.0.1:{$fakePort}/reset");
    $b = @file_get_contents("http://127.0.0.1:{$apiPort}/api/v1/health");
    if ($a !== false && $b !== false) {
        break;
    }
    usleep(100000);
}

putenv("E2E_API=http://127.0.0.1:{$apiPort}/api/v1");
putenv("E2E_FAKE=http://127.0.0.1:{$fakePort}");
$code = 1;
try {
    $code = require __DIR__ . '/flow.php';
} finally {
    proc_terminate($apiProc);
    proc_terminate($fakeProc);
    @unlink($db);
}
exit($code);
