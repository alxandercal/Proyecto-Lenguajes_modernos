<?php
declare(strict_types=1);

// Prueba de punta a punta: la prueba final del maestro y las fallas controladas.
// La corre run.php. Cada paso llama a la API real por HTTP.

$api = getenv('E2E_API');
$fake = getenv('E2E_FAKE');
$passed = 0;
$failed = 0;

function call(string $method, string $url, ?array $body = null, ?string $token = null): array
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
        CURLOPT_TIMEOUT => 15,
    ]);
    if ($body !== null) {
        curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($body));
    }
    $raw = (string) curl_exec($curl);
    return [(int) curl_getinfo($curl, CURLINFO_HTTP_CODE), json_decode($raw, true) ?? []];
}

$step = function (string $name, bool $ok, string $detail = '') use (&$passed, &$failed): void {
    if ($ok) {
        $passed++;
        echo "  [OK]    {$name}" . PHP_EOL;
    } else {
        $failed++;
        echo "  [FALLA] {$name} {$detail}" . PHP_EOL;
    }
};

$account = function (string $email, string $role, string $org, string $zone) use ($api, $fake): array {
    [, $session] = call('POST', "{$fake}/identitytoolkit.googleapis.com/v1/accounts:signUp?key=x", [
        'email' => $email, 'password' => 'demo1234', 'returnSecureToken' => true,
    ]);
    $token = $session['idToken'] ?? '';
    [$code] = call('POST', "{$api}/profiles", [
        'name' => 'Persona ' . $org, 'role' => $role, 'organizationName' => $org, 'zone' => $zone,
    ], $token);
    return [$token, $code, $session['localId'] ?? ''];
};

$expires = gmdate('Y-m-d\TH:i:s\Z', time() + 24 * 3600);
$donationBody = [
    'title' => 'Pan dulce del día',
    'category' => 'PANADERIA',
    'quantity' => 5,
    'unit' => 'KG',
    'expiresAt' => $expires,
    'pickupAddress' => 'Av. Juárez 120, Centro',
    'zone' => 'GUANAJUATO',
    'notes' => 'Traer cajas',
];

echo PHP_EOL . 'Prueba de punta a punta' . PHP_EOL;

[$code, $res] = call('GET', "{$api}/health");
$step('La API responde /health', $code === 200 && ($res['ok'] ?? false));

[$code, $res] = call('GET', "{$api}/catalog");
$step('El catálogo trae 8 zonas', $code === 200 && count($res['data']['zones'] ?? []) === 8);

[$donor, $c1] = $account('espiga@demo.mx', 'DONOR', 'Panadería La Espiga', 'GUANAJUATO');
[$recA, $c2] = $account('banco@demo.mx', 'RECEIVER', 'Banco de Alimentos', 'SILAO');
[$recB, $c3] = $account('comedor@demo.mx', 'RECEIVER', 'Comedor San José', 'LEON');
$step('Se registran un donador y dos receptores', $c1 === 201 && $c2 === 201 && $c3 === 201);

[$code] = call('POST', "{$api}/profiles", [
    'name' => 'Otra vez', 'role' => 'DONOR', 'organizationName' => 'Duplicado', 'zone' => 'LEON',
], $donor);
$step('Un segundo perfil para la misma cuenta da 409', $code === 409, "({$code})");

[$code, $res] = call('GET', "{$api}/me", null, $donor);
$step('GET /me devuelve el rol DONOR', $code === 200 && ($res['data']['role'] ?? '') === 'DONOR');

[$code] = call('GET', "{$api}/me");
$step('GET /me sin token da 401', $code === 401, "({$code})");

[$code] = call('POST', "{$api}/donations", $donationBody, $recA);
$step('Un receptor no puede publicar (403)', $code === 403, "({$code})");

[$code, $res] = call('POST', "{$api}/donations", ['quantity' => 0] + $donationBody, $donor);
$step('Cantidad 0 se rechaza con 422', $code === 422, "({$code})");

[$code, $res] = call('POST', "{$api}/donations", ['expiresAt' => '2020-01-01T00:00:00Z'] + $donationBody, $donor);
$step('Vencimiento en el pasado se rechaza con 422', $code === 422, "({$code})");

[$code, $res] = call('POST', "{$api}/donations", $donationBody, $donor);
$id = $res['data']['id'] ?? '';
$step('El donador publica 5 kg de pan', $code === 201 && ($res['data']['status'] ?? '') === 'PUBLISHED');
$step('Se calculan los kilos equivalentes', ($res['data']['quantityKg'] ?? null) == 5);

[$code, $res] = call('GET', "{$api}/donations");
$found = array_values(array_filter($res['data'] ?? [], fn ($d) => $d['id'] === $id));
$step('El listado público la muestra', $code === 200 && count($found) === 1);
$step('Trae prioridad con 3 factores', count($found[0]['priority']['factors'] ?? []) === 3);

[$code, $res] = call('GET', "{$api}/donations?category=BEBIDAS");
$step('El filtro por categoría la oculta', $code === 200 && count($res['data']) === 0);

[$code, $res] = call('GET', "{$api}/donations?zone=GUANAJUATO&q=pan");
$step('El filtro por zona y texto la encuentra', $code === 200 && count($res['data']) === 1);

[$code, $res] = call('PATCH', "{$api}/donations/{$id}", ['title' => 'Pan dulce y bolillo'] + $donationBody, $donor);
$step('El donador edita su donación', $code === 200 && count($res['data']['history'] ?? []) === 2);

[$code] = call('PATCH', "{$api}/donations/{$id}", $donationBody, $recA);
$step('Un receptor no puede editarla (403)', $code === 403, "({$code})");

[$code, $res] = call('POST', "{$api}/reservations", ['donationId' => $id], $recA);
$step('El receptor A reserva', $code === 201 && ($res['data']['status'] ?? '') === 'ACTIVE');

[$code, $res] = call('POST', "{$api}/reservations", ['donationId' => $id], $recB);
$step('Una segunda reserva se rechaza con 409', $code === 409, "({$code}) " . ($res['error'] ?? ''));

[$code] = call('POST', "{$api}/reservations", ['donationId' => $id], $donor);
$step('Un donador no puede reservar (403)', $code === 403, "({$code})");

[$code, $res] = call('GET', "{$api}/donations");
$still = array_filter($res['data'] ?? [], fn ($d) => $d['id'] === $id);
$step('Ya no aparece en el listado público', count($still) === 0);

[$code, $res] = call('GET', "{$api}/reservations/mine", null, $recA);
$step('El receptor A ve su reserva activa', ($res['data'][0]['status'] ?? '') === 'ACTIVE');

[$code] = call('DELETE', "{$api}/reservations/{$id}", null, $recA);
[, $res] = call('GET', "{$api}/donations/{$id}");
$step('El receptor A libera y vuelve a estar publicada', ($res['data']['status'] ?? '') === 'PUBLISHED');

[$code] = call('POST', "{$api}/reservations", ['donationId' => $id], $recB);
$step('Ahora el receptor B sí puede reservar', $code === 201, "({$code})");

[$code] = call('DELETE', "{$api}/donations/{$id}", null, $donor);
$step('No se puede borrar una donación que tuvo reserva', $code === 422, "({$code})");

$pickupBody = ['donationId' => $id, 'receivedBy' => 'Laura Méndez', 'note' => 'Entregado completo'];
[$code] = call('POST', "{$api}/pickups", $pickupBody, $recB);
$step('El receptor no puede confirmar la entrega (403)', $code === 403, "({$code})");

[$code] = call('POST', "{$api}/pickups", ['evidenceUrl' => 'http://inseguro.mx/f.jpg'] + $pickupBody, $donor);
$step('Un enlace de evidencia sin https se rechaza', $code === 422, "({$code})");

[$code, $res] = call('POST', "{$api}/pickups", ['evidenceUrl' => 'https://fotos.mx/e.jpg'] + $pickupBody, $donor);
$step('El donador confirma la entrega con evidencia', $code === 201 && ($res['data']['quantityKg'] ?? 0) == 5);

[, $res] = call('GET', "{$api}/donations/{$id}", null, $donor);
$actions = array_column($res['data']['history'] ?? [], 'action');
$step('La donación queda Entregada con su historial', ($res['data']['status'] ?? '') === 'DELIVERED'
    && $actions === ['PUBLISHED', 'EDITED', 'RESERVED', 'RELEASED', 'RESERVED', 'DELIVERED']);

[$code] = call('POST', "{$api}/pickups", $pickupBody, $donor);
$step('No se puede entregar dos veces (422)', $code === 422, "({$code})");

[$code, $res] = call('GET', "{$api}/metrics/mine", null, $donor);
$step('Aumenta el total recuperado del donador a 5 kg', $code === 200
    && ($res['data']['kgRecovered'] ?? 0) == 5 && ($res['data']['deliveries'] ?? 0) === 1);

[$code, $res] = call('GET', "{$api}/metrics/mine", null, $recB);
$step('El receptor B ve 5 kg recibidos', $code === 200 && ($res['data']['kgRecovered'] ?? 0) == 5);

[$code] = call('GET', "{$api}/pickups/{$id}", null, $recB);
[$code2] = call('GET', "{$api}/pickups/{$id}", null, $recA);
$step('La evidencia la ve B pero no A', $code === 200 && $code2 === 403, "({$code}, {$code2})");

[$code, $res] = call('POST', "{$api}/donations", ['title' => 'Fruta para cancelar'] + $donationBody, $donor);
$second = $res['data']['id'] ?? '';
call('POST', "{$api}/reservations", ['donationId' => $second], $recA);
[$code, $res] = call('PATCH', "{$api}/donations/{$second}", ['action' => 'cancel'], $donor);
[, $mine] = call('GET', "{$api}/reservations/mine", null, $recA);
$cancelled = array_values(array_filter($mine['data'] ?? [], fn ($r) => $r['id'] === $second));
$step('Cancelar una reservada cancela también la reserva', ($res['data']['status'] ?? '') === 'CANCELLED'
    && ($cancelled[0]['status'] ?? '') === 'CANCELLED');

[$code, $res] = call('POST', "{$api}/donations", ['title' => 'Tortillas sin reservar'] + $donationBody, $donor);
[$code] = call('DELETE', "{$api}/donations/" . ($res['data']['id'] ?? 'x'), null, $donor);
$step('Una donación nunca reservada sí se puede borrar', $code === 200, "({$code})");

[$code] = call('GET', "{$api}/metrics", null, $donor);
$step('Un donador no ve los indicadores globales (403)', $code === 403, "({$code})");

[$admin, , $adminUid] = $account('admin@demo.mx', 'RECEIVER', 'ReFood Connect', 'GUANAJUATO');
call('PATCH', "{$fake}/v1/projects/demo-refood/databases/(default)/documents/users/{$adminUid}"
    . '?updateMask.fieldPaths=role', ['fields' => ['role' => ['stringValue' => 'ADMIN']]]);
[$code, $res] = call('GET', "{$api}/metrics", null, $admin);
$step('El ADMIN ve 1 entrega y 5 kg en toda la plataforma', $code === 200
    && ($res['data']['deliveries'] ?? 0) === 1 && ($res['data']['kgRecovered'] ?? 0) == 5);

[$code] = call('GET', "{$api}/no-existe");
[$code2] = call('PUT', "{$api}/donations");
$step('Ruta desconocida da 404 y método equivocado 405', $code === 404 && $code2 === 405, "({$code}, {$code2})");

echo PHP_EOL . "Pasos aprobados: {$passed}  |  Fallidos: {$failed}" . PHP_EOL;
return $failed === 0 ? 0 : 1;
