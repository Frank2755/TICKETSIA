<?php
require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/../config/google_oauth.php';

if (!google_oauth_is_configured()) {
    header('Location: ../formulario.php?login=1&google_setup=1');
    exit();
}

if (!empty($_GET['error'])) {
    header('Location: ../formulario.php?login=1&error=google_cancel');
    exit();
}

$code  = $_GET['code'] ?? '';
$state = $_GET['state'] ?? '';

if ($code === '' || empty($_SESSION['oauth_state']) || !hash_equals($_SESSION['oauth_state'], $state)) {
    unset($_SESSION['oauth_state']);
    header('Location: ../formulario.php?login=1&error=google_state');
    exit();
}
unset($_SESSION['oauth_state']);

/**
 * Helper HTTP con cURL para intercambiar el código OAuth y consultar userinfo.
 */
function http_request_json(string $url, ?array $postFields = null, ?string $bearerToken = null): ?array
{
    $ch = curl_init($url);
    $headers = ['Accept: application/json'];
    if ($bearerToken) {
        $headers[] = 'Authorization: Bearer ' . $bearerToken;
    }

    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

    if ($postFields !== null) {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($postFields));
    }

    $resp = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($resp === false || $code < 200 || $code >= 300) {
        return null;
    }
    $data = json_decode($resp, true);
    return is_array($data) ? $data : null;
}

$tokenData = http_request_json('https://oauth2.googleapis.com/token', [
    'code'          => $code,
    'client_id'     => GOOGLE_CLIENT_ID,
    'client_secret' => GOOGLE_CLIENT_SECRET,
    'redirect_uri'  => GOOGLE_REDIRECT_URI,
    'grant_type'    => 'authorization_code',
]);

if (empty($tokenData['access_token'])) {
    header('Location: ../formulario.php?login=1&error=google_token');
    exit();
}

$perfil = http_request_json('https://www.googleapis.com/oauth2/v3/userinfo', null, $tokenData['access_token']);
if (empty($perfil['email']) || empty($perfil['email_verified'])) {
    header('Location: ../formulario.php?login=1&error=google_email');
    exit();
}

$correo   = strtolower(trim($perfil['email']));
$googleId = (string)($perfil['sub'] ?? '');
$nombre   = trim($perfil['given_name'] ?? ($perfil['name'] ?? 'Agente'));
$apellido = trim($perfil['family_name'] ?? 'Google');
$avatar   = trim($perfil['picture'] ?? '');

if (GOOGLE_ALLOWED_DOMAIN !== '') {
    $dominio = substr(strrchr($correo, '@') ?: '', 1);
    if (strtolower($dominio) !== strtolower(GOOGLE_ALLOWED_DOMAIN)) {
        header('Location: ../formulario.php?login=1&error=google_domain');
        exit();
    }
}

$stmt = $conexion->prepare("SELECT id, nombre, apellido, correo, rol, avatar_url, activo FROM usuarios WHERE google_id = ? OR correo = ? LIMIT 1");
$stmt->bind_param('ss', $googleId, $correo);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

if ($user) {
    if ((int)$user['activo'] !== 1) {
        header('Location: ../formulario.php?login=1&error=inactivo');
        exit();
    }
    $uid = (int)$user['id'];
    $up = $conexion->prepare("UPDATE usuarios SET google_id = ?, avatar_url = ? WHERE id = ?");
    if ($up) {
        $up->bind_param('ssi', $googleId, $avatar, $uid);
        $up->execute();
        $up->close();
    }
    $user['avatar_url'] = $avatar ?: $user['avatar_url'];
} else {
    if (!GOOGLE_AUTO_PROVISION) {
        header('Location: ../formulario.php?login=1&error=google_no_registrado');
        exit();
    }
    $randomPass = password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT);
    $ins = $conexion->prepare("INSERT INTO usuarios (nombre, apellido, correo, `contraseña`, rol, google_id, avatar_url, activo) VALUES (?, ?, ?, ?, 'agente', ?, ?, 1)");
    $ins->bind_param('ssssss', $nombre, $apellido, $correo, $randomPass, $googleId, $avatar);
    if (!$ins->execute()) {
        $ins->close();
        header('Location: ../formulario.php?login=1&error=servidor');
        exit();
    }
    $newId = (int)$conexion->insert_id;
    $ins->close();

    $user = [
        'id'         => $newId,
        'nombre'     => $nombre,
        'apellido'   => $apellido,
        'correo'     => $correo,
        'rol'        => 'agente',
        'avatar_url' => $avatar,
    ];
}

session_regenerate_id(true);
$_SESSION['usuario_id'] = (int)$user['id'];
$_SESSION['usuario_nombre'] = $user['nombre'];
$_SESSION['usuario_apellido'] = $user['apellido'];
$_SESSION['usuario_correo'] = $user['correo'];
$_SESSION['usuario_rol'] = $user['rol'];
$_SESSION['usuario_avatar'] = $user['avatar_url'] ?? '';
$_SESSION['auth_provider'] = 'google';

header('Location: ../index.php');
exit();
