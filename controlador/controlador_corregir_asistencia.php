<?php
/**
 * Corrección de entrada o salida por el administrador (botón "Corregir" de vista/inicio.php),
 * para cuando el terminal Hikvision no registró un marcaje o lo registró mal.
 *
 * POST dni, tipo (entrada | salida), fecha (AAAA-MM-DD), hora (HH:MM), motivo, detalle.
 * Responde con una redirección a inicio.php?correccion=<resultado>.
 */
require_once __DIR__ . '/auth.php';
requerir_admin();   // en POST también valida el token CSRF

include_once __DIR__ . '/../modelo/conexion.php';
require_once __DIR__ . '/../modelo/correccion.php';

function volver_a_asistencias(string $resultado, array $extra = []): void
{
    header('Location: ../vista/inicio.php?' . http_build_query(['correccion' => $resultado] + $extra));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    volver_a_asistencias('');
}

$dni = trim((string) ($_POST['dni'] ?? ''));
$tipo = (string) ($_POST['tipo'] ?? '');
if ($dni === '' || !in_array($tipo, ['entrada', 'salida'], true)) {
    volver_a_asistencias('datos');
}

$texto = trim((string) ($_POST['fecha'] ?? '')) . ' ' . trim((string) ($_POST['hora'] ?? ''));
$momento = DateTime::createFromFormat('!Y-m-d H:i', $texto);
if (!$momento || $momento->format('Y-m-d H:i') !== $texto) {
    volver_a_asistencias('fecha');
}
if ($momento > new DateTime()) {
    volver_a_asistencias('futuro');
}

// Motivo de la lista + detalle libre; con "Otro" el detalle es obligatorio
$motivo = (string) ($_POST['motivo'] ?? '');
$detalle = trim((string) ($_POST['detalle'] ?? ''));
if (!in_array($motivo, MOTIVOS_CORRECCION, true) || ($motivo === 'Otro' && mb_strlen($detalle) < 5)) {
    volver_a_asistencias('motivo');
}
$motivo = mb_substr($detalle !== '' ? "$motivo: $detalle" : $motivo, 0, 255);

if (!hay_bitacora_correcciones($conexion)) {
    volver_a_asistencias('sin_migracion');
}

try {
    $r = registrar_correccion($conexion, $dni, $tipo, $momento, $motivo, (string) ($_SESSION['dni'] ?? ''));
} catch (Throwable $e) {
    error_log('Corrección de asistencia: ' . $e->getMessage());
    $r = ['ok' => false, 'error' => 'error'];
}
if (!$r['ok']) {
    volver_a_asistencias($r['error']);
}
volver_a_asistencias('ok', ['estado' => $r['estado']]);
