<?php
require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/../config/google_oauth.php';

if (!google_oauth_is_configured()) {
    header('Location: ../formulario.php?login=1&google_setup=1');
    exit();
}

$state = bin2hex(random_bytes(24));
$_SESSION['oauth_state'] = $state;

$params = [
    'client_id'     => GOOGLE_CLIENT_ID,
    'redirect_uri'  => GOOGLE_REDIRECT_URI,
    'response_type' => 'code',
    'scope'         => 'openid email profile',
    'access_type'   => 'online',
    'prompt'        => 'select_account',
    'state'         => $state,
];

$authUrl = 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($params);
header('Location: ' . $authUrl);
exit();
