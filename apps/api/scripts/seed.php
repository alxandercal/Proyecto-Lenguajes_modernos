<?php
declare(strict_types=1);

// npm run seed -> carga datos de demostración ficticios usando la API.
// Necesita la API encendida (npm run dev:api) y config/local.php lleno.
// Se puede correr varias veces: no duplica cuentas ni donaciones.

require dirname(__DIR__) . '/src/bootstrap.php';

use ReFood\Config;

$api = rtrim(getenv('SEED_API') ?: 'http://127.0.0.1:8000/api/v1', '/');
$password = 'demo1234';

function http(string $method, string $url, ?array $body = null, ?string $token = null): array
{
    $curl = curl_init($url);
    $headers = ['Content-Type: application/json'];
    if ($token) {
        $headers[] = 'Authorization: Bearer ' . $token;
    }
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => 20,
    ]);
    if ($body !== null) {
        curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($body));
    }
    $raw = curl_exec($curl);
    if ($raw === false) {
        fwrite(STDERR, "No hay conexión con {$url}. ¿Está encendida la API?\n");
        exit(1);
    }
    return [(int) curl_getinfo($curl, CURLINFO_HTTP_CODE), json_decode((string) $raw, true) ?? []];
}

// Crea la cuenta en Firebase Authentication o inicia sesión si ya existe.
function session(string $email, string $password): string
{
    $key = rawurlencode(Config::required('firebase_api_key'));
    $base = Config::identityUrl();
    $body = ['email' => $email, 'password' => $password, 'returnSecureToken' => true];
    [$code, $res] = http('POST', "{$base}/accounts:signUp?key={$key}", $body);
    if ($code !== 200) {
        [$code, $res] = http('POST', "{$base}/accounts:signInWithPassword?key={$key}", $body);
    }
    if ($code !== 200) {
        fwrite(STDERR, "No se pudo entrar con {$email}: " . json_encode($res) . "\n");
        exit(1);
    }
    return $res['idToken'];
}

$people = [
    'espiga' => ['espiga@demo.mx', 'DONOR', 'Marta Ruiz', 'Panadería La Espiga', 'GUANAJUATO'],
    'mercado' => ['mercado@demo.mx', 'DONOR', 'Jesús Cano', 'Frutas Don Chuy', 'SILAO'],
    'cafeteria' => ['cafeteria@demo.mx', 'DONOR', 'Ana Torres', 'Cafetería Central León', 'LEON'],
    'banco' => ['banco@demo.mx', 'RECEIVER', 'Luis Ortega', 'Banco de Alimentos Centro', 'SILAO'],
    'comedor' => ['comedor@demo.mx', 'RECEIVER', 'Rosa Medina', 'Comedor San José', 'LEON'],
];

$tokens = [];
foreach ($people as $key => [$email, $role, $name, $org, $zone]) {
    $tokens[$key] = session($email, $password);
    [$code] = http('POST', "{$api}/profiles", [
        'name' => $name, 'role' => $role, 'organizationName' => $org, 'zone' => $zone,
    ], $tokens[$key]);
    echo str_pad($email, 22) . ($code === 201 ? 'perfil creado' : 'ya existía') . PHP_EOL;
}

$in = static fn (int $hours): string => gmdate('Y-m-d\TH:i:s\Z', time() + $hours * 3600);
$donations = [
    'espiga' => [
        ['Pan dulce del día', 'PANADERIA', 5, 'KG', 20, 'Av. Juárez 120, Centro', 'GUANAJUATO'],
        ['Bolillos y teleras', 'PANADERIA', 60, 'PIEZA', 10, 'Av. Juárez 120, Centro', 'GUANAJUATO'],
        ['Pastel de chocolate', 'PANADERIA', 12, 'PORCION', 30, 'Av. Juárez 120, Centro', 'GUANAJUATO'],
    ],
    'mercado' => [
        ['Jitomate y calabaza', 'FRUTAS_VERDURAS', 18, 'KG', 40, 'Mercado Municipal local 14', 'SILAO'],
        ['Plátano maduro', 'FRUTAS_VERDURAS', 25, 'KG', 16, 'Mercado Municipal local 14', 'SILAO'],
    ],
    'cafeteria' => [
        ['Comida corrida del día', 'PREPARADOS', 30, 'PORCION', 5, 'Blvd. López Mateos 845', 'LEON'],
        ['Yogurt natural', 'LACTEOS', 12, 'L', 60, 'Blvd. López Mateos 845', 'LEON'],
        ['Café y jugos embotellados', 'BEBIDAS', 20, 'L', 96, 'Blvd. López Mateos 845', 'LEON'],
    ],
];

$created = [];
foreach ($donations as $donor => $list) {
    [, $existing] = http('GET', "{$api}/donor/donations", null, $tokens[$donor]);
    if (!empty($existing['data'])) {
        echo "{$people[$donor][3]} ya tiene donaciones, se omiten." . PHP_EOL;
        continue;
    }
    foreach ($list as [$title, $category, $quantity, $unit, $hours, $address, $zone]) {
        [$code, $res] = http('POST', "{$api}/donations", [
            'title' => $title, 'category' => $category, 'quantity' => $quantity, 'unit' => $unit,
            'expiresAt' => $in($hours), 'pickupAddress' => $address, 'zone' => $zone,
            'notes' => 'Dato de demostración',
        ], $tokens[$donor]);
        if ($code !== 201) {
            fwrite(STDERR, "No se creó {$title}: " . ($res['error'] ?? $code) . PHP_EOL);
            exit(1);
        }
        $created[$title] = $res['data']['id'];
        echo "Donación publicada: {$title}" . PHP_EOL;
    }
}

// Una reserva activa y una entrega completa, para que se vean todos los estados.
if (isset($created['Plátano maduro'], $created['Comida corrida del día'])) {
    http('POST', "{$api}/reservations", ['donationId' => $created['Plátano maduro']], $tokens['banco']);
    echo 'Banco de Alimentos reservó Plátano maduro' . PHP_EOL;

    $id = $created['Comida corrida del día'];
    http('POST', "{$api}/reservations", ['donationId' => $id], $tokens['comedor']);
    [$code] = http('POST', "{$api}/pickups", [
        'donationId' => $id, 'receivedBy' => 'Rosa Medina', 'note' => 'Se entregó completa',
    ], $tokens['cafeteria']);
    echo ($code === 201 ? 'Entrega registrada: Comida corrida del día' : 'No se registró la entrega') . PHP_EOL;
}

echo PHP_EOL . "Listo. Todas las cuentas usan la contraseña {$password}" . PHP_EOL;
