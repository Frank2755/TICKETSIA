<?php
/**
 * Configuración para Inicio de Sesión con Google / Gmail (OAuth 2.0).
 *
 * Pasos para activarlo en Google Cloud Console (https://console.cloud.google.com/):
 * 1. Crea un proyecto o selecciona uno existente.
 * 2. Ve a "APIs y servicios" -> "Pantalla de consentimiento de OAuth" y configúrala.
 * 3. Ve a "Credenciales" -> "Crear credenciales" -> "ID de cliente de OAuth 2.0" (Aplicación web).
 * 4. Agrega como URI de redirección autorizado exactamente el valor de GOOGLE_REDIRECT_URI
 *    (por defecto: http://localhost/STICKETS/php/google_callback.php).
 * 5. Copia el Client ID y Client Secret en las constantes de abajo (o variables de entorno).
 */

define('GOOGLE_CLIENT_ID', getenv('GOOGLE_CLIENT_ID') ?: '');
define('GOOGLE_CLIENT_SECRET', getenv('GOOGLE_CLIENT_SECRET') ?: '');

if (!defined('GOOGLE_REDIRECT_URI')) {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    // Detectar ruta base del proyecto (funciona en /STICKETS o raíz)
    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/STICKETS/index.php');
    $basePath = preg_replace('#/(php|config)/[^/]+$#', '', dirname($scriptName));
    if (basename($scriptName) === 'formulario.php' || basename($scriptName) === 'index.php') {
        $basePath = rtrim(dirname($scriptName), '/');
    }
    $basePath = ($basePath === '/' || $basePath === '.') ? '' : rtrim($basePath, '/');
    define('GOOGLE_REDIRECT_URI', $scheme . '://' . $host . $basePath . '/php/google_callback.php');
}

/**
 * Opcional: restringir el acceso por Google únicamente a un dominio (ej. 'tuempresa.com').
 * Dejar vacío '' para permitir cualquier cuenta @gmail.com o Google Workspace registrada.
 */
define('GOOGLE_ALLOWED_DOMAIN', '');

/**
 * Si es true, cualquier cuenta de Google válida que no exista en `usuarios`
 * se registrará automáticamente como agente activo.
 * Si es false, solo podrán entrar cuentas de Gmail cuyo correo ya exista en `usuarios`.
 */
define('GOOGLE_AUTO_PROVISION', true);

/**
 * Indica si las credenciales de Google OAuth ya están configuradas.
 */
function google_oauth_is_configured(): bool
{
    return GOOGLE_CLIENT_ID !== '' && GOOGLE_CLIENT_SECRET !== '';
}
