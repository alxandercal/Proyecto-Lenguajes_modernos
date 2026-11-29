<?php
declare(strict_types=1);

// Firebase FALSO para probar sin internet: imita Authentication y Firestore por REST.
// Uso: php -S 127.0.0.1:9199 apps/api/tests/e2e/fake-firebase.php
// No aplica las reglas de seguridad. Para borrar todo abre http://127.0.0.1:9199/reset

const PROJECT = 'demo-refood';
$dbFile = getenv('FAKE_DB') ?: __DIR__ . '/.fake-db.json';

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: *');
header('Access-Control-Allow-Methods: GET, POST, PATCH, DELETE, OPTIONS');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];
$path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
$raw = file_get_contents('php://input') ?: '';
$body = json_decode($raw, true);
if (!is_array($body)) {
    parse_str($raw, $body); // securetoken manda formulario
}

function reply(mixed $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function fail(int $status, string $code, string $message = ''): never
{
    reply(['error' => ['code' => $status, 'status' => $code, 'message' => $message ?: $code]], $status);
}

// ---------- Base de datos en un archivo JSON (con candado) ----------
$handle = fopen($dbFile, 'c+');
flock($handle, LOCK_EX);
$db = json_decode(stream_get_contents($handle) ?: '', true) ?: ['users' => [], 'docs' => []];
register_shutdown_function(static function () use ($handle, &$db): void {
    ftruncate($handle, 0);
    rewind($handle);
    fwrite($handle, json_encode($db, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    flock($handle, LOCK_UN);
    fclose($handle);
});

function now(): string
{
    return gmdate('Y-m-d\TH:i:s') . '.' . sprintf('%06d', (int) (microtime(true) * 1e6) % 1e6) . 'Z';
}

function b64(array $data): string
{
    return rtrim(strtr(base64_encode(json_encode($data)), '+/', '-_'), '=');
}

function makeToken(array $user): string
{
    $time = time();
    return b64(['alg' => 'none', 'typ' => 'JWT']) . '.' . b64([
        'iss' => 'https://securetoken.google.com/' . PROJECT,
        'aud' => PROJECT,
        'auth_time' => $time,
        'user_id' => $user['localId'],
        'sub' => $user['localId'],
        'iat' => $time,
        'exp' => $time + 3600,
        'email' => $user['email'],
        'email_verified' => false,
        'firebase' => ['identities' => ['email' => [$user['email']]], 'sign_in_provider' => 'password'],
    ]) . '.fake';
}

function userFromToken(?string $token, array $db): ?array
{
    $parts = explode('.', (string) $token);
    $payload = json_decode(base64_decode(strtr($parts[1] ?? '', '-_', '+/')), true);
    $uid = $payload['user_id'] ?? null;
    foreach ($db['users'] as $user) {
        if ($user['localId'] === $uid) {
            return $user;
        }
    }
    return null;
}

function session(array $user): array
{
    return [
        'kind' => 'identitytoolkit#VerifyPasswordResponse',
        'localId' => $user['localId'],
        'email' => $user['email'],
        'displayName' => '',
        'idToken' => makeToken($user),
        'refreshToken' => 'refresh-' . $user['localId'],
        'expiresIn' => '3600',
        'registered' => true,
    ];
}

// ---------- Utilidades ----------
if ($path === '/reset') {
    $db = ['users' => [], 'docs' => []];
    reply(['ok' => true, 'message' => 'Firebase falso vacío']);
}
if ($path === '/dump') {
    reply($db);
}

// ---------- Authentication ----------
if (str_starts_with($path, '/identitytoolkit.googleapis.com/v1/accounts:')) {
    $action = substr($path, strlen('/identitytoolkit.googleapis.com/v1/accounts:'));
    $email = strtolower(trim((string) ($body['email'] ?? '')));
    if ($action === 'signUp') {
        foreach ($db['users'] as $user) {
            if ($user['email'] === $email) {
                fail(400, 'INVALID_ARGUMENT', 'EMAIL_EXISTS');
            }
        }
        if (strlen((string) ($body['password'] ?? '')) < 6) {
            fail(400, 'INVALID_ARGUMENT', 'WEAK_PASSWORD : Password should be at least 6 characters');
        }
        $user = [
            'localId' => substr(hash('sha256', $email . microtime()), 0, 28),
            'email' => $email,
            'password' => (string) $body['password'],
            'createdAt' => (string) (time() * 1000),
        ];
        $db['users'][] = $user;
        reply(session($user));
    }
    if ($action === 'signInWithPassword') {
        foreach ($db['users'] as $user) {
            if ($user['email'] === $email && $user['password'] === ($body['password'] ?? null)) {
                reply(session($user));
            }
        }
        fail(400, 'INVALID_ARGUMENT', 'INVALID_LOGIN_CREDENTIALS');
    }
    if ($action === 'lookup') {
        $user = userFromToken($body['idToken'] ?? null, $db);
        if ($user === null) {
            fail(400, 'INVALID_ARGUMENT', 'INVALID_ID_TOKEN');
        }
        reply(['kind' => 'identitytoolkit#GetAccountInfoResponse', 'users' => [[
            'localId' => $user['localId'],
            'email' => $user['email'],
            'emailVerified' => false,
            'createdAt' => $user['createdAt'],
            'lastLoginAt' => $user['createdAt'],
            'providerUserInfo' => [[
                'providerId' => 'password',
                'email' => $user['email'],
                'federatedId' => $user['email'],
                'rawId' => $user['email'],
            ]],
        ]]]);
    }
    reply(new stdClass());
}
if (str_starts_with($path, '/securetoken.googleapis.com/v1/token')) {
    $uid = substr((string) ($body['refresh_token'] ?? ''), strlen('refresh-'));
    foreach ($db['users'] as $user) {
        if ($user['localId'] === $uid) {
            $token = makeToken($user);
            reply([
                'access_token' => $token,
                'id_token' => $token,
                'expires_in' => '3600',
                'token_type' => 'Bearer',
                'refresh_token' => 'refresh-' . $uid,
                'user_id' => $uid,
                'project_id' => PROJECT,
            ]);
        }
    }
    fail(400, 'INVALID_ARGUMENT', 'INVALID_REFRESH_TOKEN');
}
if (str_starts_with($path, '/emulator/')) {
    reply(['signIn' => ['allowDuplicateEmails' => false]]);
}

// ---------- Firestore ----------
$prefix = '/v1/projects/' . PROJECT . '/databases/(default)/documents';
if (!str_starts_with($path, $prefix)) {
    fail(404, 'NOT_FOUND', 'Ruta desconocida en el Firebase falso: ' . $path);
}
$rest = substr($path, strlen($prefix));
$rootName = 'projects/' . PROJECT . '/databases/(default)/documents';

function docOut(string $key, array $doc, string $rootName): array
{
    return [
        'name' => $rootName . '/' . $key,
        'fields' => $doc['fields'] ?: new stdClass(),
        'createTime' => $doc['createTime'],
        'updateTime' => $doc['updateTime'],
    ];
}

function keyFromName(string $name, string $rootName): string
{
    return substr($name, strlen($rootName) + 1);
}

function applyWrite(array &$db, array $write, string $rootName): void
{
    $time = now();
    if (isset($write['delete'])) {
        unset($db['docs'][keyFromName($write['delete'], $rootName)]);
        return;
    }
    $key = keyFromName($write['update']['name'], $rootName);
    $current = $db['docs'][$key] ?? null;
    $fields = $write['update']['fields'] ?? [];
    if (isset($write['updateMask']) && $current !== null) {
        $merged = $current['fields'];
        foreach ($write['updateMask']['fieldPaths'] ?? [] as $field) {
            if (array_key_exists($field, $fields)) {
                $merged[$field] = $fields[$field];
            } else {
                unset($merged[$field]);
            }
        }
        $fields = $merged;
    }
    foreach ($write['updateTransforms'] ?? [] as $transform) {
        $field = $transform['fieldPath'];
        $old = $fields[$field] ?? ['integerValue' => '0'];
        $add = $transform['increment'];
        $oldNumber = (float) ($old['integerValue'] ?? $old['doubleValue'] ?? 0);
        $addNumber = (float) ($add['integerValue'] ?? $add['doubleValue'] ?? 0);
        $bothInt = isset($old['integerValue'], $add['integerValue']);
        $fields[$field] = $bothInt
            ? ['integerValue' => (string) (int) ($oldNumber + $addNumber)]
            : ['doubleValue' => $oldNumber + $addNumber];
    }
    $db['docs'][$key] = [
        'fields' => $fields,
        'createTime' => $current['createTime'] ?? $time,
        'updateTime' => $time,
    ];
}

function checkPrecondition(array $db, string $key, array $write): void
{
    $exists = isset($db['docs'][$key]);
    $wanted = $write['currentDocument']['exists'] ?? null;
    if ($wanted === true && !$exists) {
        fail(404, 'NOT_FOUND', 'No document to update: ' . $key);
    }
    if ($wanted === false && $exists) {
        fail(409, 'ALREADY_EXISTS', 'Document already exists: ' . $key);
    }
}

function matches(array $doc, array $where): bool
{
    if (isset($where['compositeFilter'])) {
        foreach ($where['compositeFilter']['filters'] as $filter) {
            if (!matches($doc, $filter)) {
                return false;
            }
        }
        return true;
    }
    $filter = $where['fieldFilter'];
    $value = $doc['fields'][$filter['field']['fieldPath']] ?? null;
    return $value == $filter['value'];
}

// documents:commit
if ($method === 'POST' && $rest === ':commit') {
    foreach ($body['writes'] ?? [] as $write) {
        $name = $write['delete'] ?? $write['update']['name'];
        checkPrecondition($db, keyFromName($name, $rootName), $write);
    }
    foreach ($body['writes'] ?? [] as $write) {
        applyWrite($db, $write, $rootName);
    }
    $time = now();
    $results = array_fill(0, count($body['writes'] ?? []), ['updateTime' => $time]);
    reply(['writeResults' => $results, 'commitTime' => $time]);
}

// documents:runQuery
if ($method === 'POST' && $rest === ':runQuery') {
    $query = $body['structuredQuery'];
    $collection = $query['from'][0]['collectionId'];
    $rows = [];
    foreach ($db['docs'] as $key => $doc) {
        if (dirname($key) !== $collection) {
            continue;
        }
        if (isset($query['where']) && !matches($doc, $query['where'])) {
            continue;
        }
        $rows[] = ['document' => docOut($key, $doc, $rootName), 'readTime' => now()];
        if (count($rows) >= ($query['limit'] ?? 1000)) {
            break;
        }
    }
    reply($rows ?: [['readTime' => now()]]);
}

$segments = explode('/', trim($rest, '/'));
$params = [];
foreach (explode('&', (string) ($_SERVER['QUERY_STRING'] ?? '')) as $pair) {
    if ($pair === '') {
        continue;
    }
    [$k, $v] = array_pad(explode('=', $pair, 2), 2, '');
    $params[rawurldecode($k)][] = rawurldecode($v);
}

// POST /documents/{coleccion}?documentId=ID  -> crear
if ($method === 'POST' && count($segments) === 1) {
    $key = $segments[0] . '/' . ($params['documentId'][0] ?? bin2hex(random_bytes(10)));
    if (isset($db['docs'][$key])) {
        fail(409, 'ALREADY_EXISTS', 'Document already exists: ' . $key);
    }
    applyWrite($db, ['update' => ['name' => $rootName . '/' . $key, 'fields' => $body['fields'] ?? []]], $rootName);
    reply(docOut($key, $db['docs'][$key], $rootName));
}

$key = implode('/', $segments);
if (count($segments) !== 2) {
    fail(400, 'INVALID_ARGUMENT', 'Ruta de documento inválida');
}
if ($method === 'GET') {
    isset($db['docs'][$key]) || fail(404, 'NOT_FOUND', 'Document not found: ' . $key);
    reply(docOut($key, $db['docs'][$key], $rootName));
}
if ($method === 'PATCH') {
    $write = ['update' => ['name' => $rootName . '/' . $key, 'fields' => $body['fields'] ?? []]];
    if (isset($params['updateMask.fieldPaths'])) {
        $write['updateMask'] = ['fieldPaths' => $params['updateMask.fieldPaths']];
    }
    if (isset($params['currentDocument.exists'])) {
        $write['currentDocument'] = ['exists' => $params['currentDocument.exists'][0] === 'true'];
    }
    checkPrecondition($db, $key, $write);
    applyWrite($db, $write, $rootName);
    reply(docOut($key, $db['docs'][$key], $rootName));
}
if ($method === 'DELETE') {
    unset($db['docs'][$key]);
    reply(new stdClass());
}
fail(405, 'METHOD_NOT_ALLOWED');
