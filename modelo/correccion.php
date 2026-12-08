<?php
/**
 * Correcciones de entrada/salida hechas por el administrador cuando el terminal Hikvision no
 * registró un marcaje o lo registró mal (botón "Corregir" de vista/inicio.php).
 *
 * Una corrección es un registro de asistencia con origen 'correccion': igual que un checado
 * web, manda sobre lo que marcó el terminal ese día para su tipo, así que recalcular_dia()
 * ya no genera esa entrada o salida desde los marcajes. Los marcajes crudos no se tocan y al
 * eliminar la corrección el día vuelve a calcularse con ellos.
 * Cada alta o eliminación queda en la bitácora correccion_asistencia
 * (sql/migraciones/006_correccion_asistencia.sql).
 */
require_once __DIR__ . '/hikvision.php';

const MOTIVOS_CORRECCION = [
    'El terminal no registró el marcaje',
    'El terminal no reconoció al empleado',
    'Terminal sin servicio o sin conexión',
    'Marcaje registrado con hora equivocada',
    'Otro',
];

/** ¿Ya se aplicó la migración 006? */
function hay_bitacora_correcciones(mysqli $conexion): bool
{
    $res = $conexion->query("SHOW TABLES LIKE 'correccion_asistencia'");
    return $res && $res->num_rows > 0;
}

/** Descripción corta de un registro para la bitácora: "Terminal 09:42 RETARDO". */
function describir_registro(array $r): string
{
    return (NOMBRES_ORIGEN[$r['origen']] ?? $r['origen']) . ' ' . substr($r['fecha'], 11, 5) . ' ' . $r['estado'];
}

/** Estado de una entrada o salida con las mismas reglas que el terminal. */
function estado_correccion(array $horario, string $tipo, DateTimeInterface $momento): string
{
    if ($tipo === 'entrada') {
        $estado = estado_entrada($horario, $momento);
        return $estado === 'ANTICIPADA' ? 'A_TIEMPO' : $estado;
    }
    $estado = estado_salida($horario, $momento);
    return $estado === 'TEMPRANA' ? 'SALIDA_TEMPRANA' : $estado;
}

/**
 * Si alguna salida del día es FALTA (más de 2 h tarde), las entradas web y corregidas del día
 * también quedan como FALTA: la misma regla que el checado web y el terminal.
 */
function aplicar_falta_por_salida(mysqli $conexion, string $dni, string $dia): void
{
    $registros = registros_del_dia($conexion, $dni, $dia);
    foreach ($registros as $r) {
        if ($r['tipo'] === 'salida' && $r['estado'] === 'FALTA') {
            foreach ($registros as $e) {
                if ($e['tipo'] === 'entrada' && $e['estado'] !== 'FALTA' && in_array($e['origen'], ORIGENES_MANUALES, true)) {
                    consulta($conexion, "UPDATE asistencia SET estado = 'FALTA' WHERE id_asistencia = ?", "i", $e['id_asistencia']);
                }
            }
            return;
        }
    }
}

/**
 * Registra la entrada o salida corregida de un empleado.
 * Reemplaza lo que hubiera de ese tipo en el día: el registro del terminal deja de generarse
 * y un registro web o una corrección anterior se eliminan (quedan descritos en la bitácora).
 * Devuelve ['ok' => true, 'estado' => ...] o ['ok' => false, 'error' => código].
 */
function registrar_correccion(mysqli $conexion, string $dni, string $tipo, DateTime $momento,
                              string $motivo, string $realizado_por): array
{
    $horario = horario_empleado($conexion, $dni);
    if (!$horario) return ['ok' => false, 'error' => 'no_existe'];
    if (empty($horario['hora_entrada']) || empty($horario['hora_salida'])) {
        return ['ok' => false, 'error' => 'sin_horario'];
    }
    $dia = $momento->format('Y-m-d');
    if (!empty($horario['fecha_baja']) && $dia > $horario['fecha_baja']) {
        return ['ok' => false, 'error' => 'baja'];
    }

    $anteriores = array_filter(registros_del_dia($conexion, $dni, $dia), fn($r) => $r['tipo'] === $tipo);
    $anterior = $anteriores ? implode('; ', array_map('describir_registro', $anteriores)) : null;
    $estado = estado_correccion($horario, $tipo, $momento);
    $fecha = $momento->format('Y-m-d H:i:s');

    // La bitácora se escribe primero: si no se puede registrar, no se corrige nada
    if (!consulta($conexion,
        "INSERT INTO correccion_asistencia (dni, tipo, fecha, estado, accion, anterior, motivo, realizado_por)
         VALUES (?, ?, ?, ?, 'alta', ?, ?, ?)",
        "sssssss", $dni, $tipo, $fecha, $estado, $anterior, $motivo, $realizado_por)) {
        return ['ok' => false, 'error' => 'bitacora'];
    }
    $id_correccion = $conexion->insert_id;

    $conexion->begin_transaction();
    try {
        foreach ($anteriores as $r) {
            if (in_array($r['origen'], ORIGENES_MANUALES, true)) {
                consulta($conexion, "DELETE FROM asistencia WHERE id_asistencia = ?", "i", $r['id_asistencia']);
            }
        }
        if (!insertar_asistencia($conexion, $dni, $tipo, $momento, $estado, ORIGEN_CORRECCION)) {
            throw new RuntimeException('No se pudo insertar la corrección: ' . $conexion->error);
        }
        $id_asistencia = $conexion->insert_id;
        $conexion->commit();
    } catch (Throwable $e) {
        $conexion->rollback();
        consulta($conexion, "UPDATE correccion_asistencia SET motivo = LEFT(CONCAT('[FALLÓ] ', motivo), 255) WHERE id_correccion = ?",
            "i", $id_correccion);
        error_log('Corrección de asistencia: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'error'];
    }
    consulta($conexion, "UPDATE correccion_asistencia SET id_asistencia = ? WHERE id_correccion = ?",
        "ii", $id_asistencia, $id_correccion);

    // Rehace los registros del terminal de ese día tomando en cuenta la corrección
    recalcular_dia($conexion, $dni, $dia);
    aplicar_falta_por_salida($conexion, $dni, $dia);

    $res = consulta($conexion, "SELECT estado FROM asistencia WHERE id_asistencia = ?", "i", $id_asistencia);
    $fila = $res ? $res->fetch_assoc() : null;
    return ['ok' => true, 'estado' => $fila['estado'] ?? $estado];
}

/**
 * Después de eliminar un registro web o una corrección, vuelve a calcular el día con los
 * marcajes del terminal. Si era una corrección, deja constancia en la bitácora.
 */
function despues_de_eliminar_asistencia(mysqli $conexion, array $registro, string $realizado_por): void
{
    if (!in_array($registro['origen'], ORIGENES_MANUALES, true)) {
        return;   // un registro del terminal se vuelve a generar con el siguiente marcaje del día
    }
    if ($registro['origen'] === ORIGEN_CORRECCION && hay_bitacora_correcciones($conexion)) {
        consulta($conexion,
            "INSERT INTO correccion_asistencia (id_asistencia, dni, tipo, fecha, estado, accion, motivo, realizado_por)
             VALUES (?, ?, ?, ?, ?, 'eliminada', 'Corrección eliminada desde Asistencias', ?)",
            "isssss", $registro['id_asistencia'], $registro['dni'], $registro['tipo'], $registro['fecha'],
            $registro['estado'], $realizado_por);
    }
    try {
        recalcular_dia($conexion, $registro['dni'], substr($registro['fecha'], 0, 10));
    } catch (Throwable $e) {
        error_log('Recalcular tras eliminar asistencia: ' . $e->getMessage());
    }
}
