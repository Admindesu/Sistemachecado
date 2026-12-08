<?php
/**
 * Días inhábiles y justificaciones (permisos) de asistencia.
 */
require_once __DIR__ . '/db.php';

const TIPOS_JUSTIFICACION = [
    'entrada' => 'Entrada (retardo o entrada no checada)',
    'salida' => 'Salida (salida no checada o anticipada)',
    'dia_completo' => 'Día completo',
];

const MOTIVOS_JUSTIFICACION = ['Permiso personal', 'Incapacidad médica', 'Comisión oficial', 'Vacaciones', 'Otro'];

const MAX_DIAS_JUSTIFICACION = 366;

/**
 * Catálogo de días inhábiles que afectan al rango:
 * ['fijos' => ['2026-11-16' => 'Revolución'], 'anuales' => ['01-01' => 'Año nuevo']]
 */
function cargar_dias_inhabiles(mysqli $conexion, DateTimeInterface $desde, DateTimeInterface $hasta): array
{
    $catalogo = ['fijos' => [], 'anuales' => []];
    $res = consulta($conexion,
        "SELECT fecha, descripcion, anual FROM dia_inhabil
         WHERE anual = 1 OR (fecha BETWEEN ? AND ?)",
        "ss", $desde->format('Y-m-d'), $hasta->format('Y-m-d'));
    if (!$res) {
        return $catalogo; // tabla aún no creada: se comporta como antes
    }
    while ($d = $res->fetch_assoc()) {
        if ((int) $d['anual'] === 1) {
            $catalogo['anuales'][substr($d['fecha'], 5)] = $d['descripcion'];
        } else {
            $catalogo['fijos'][$d['fecha']] = $d['descripcion'];
        }
    }
    return $catalogo;
}

/** Descripción del día inhábil, o null si el día es hábil según el catálogo. */
function dia_inhabil(array $catalogo, DateTimeInterface $dia): ?string
{
    return $catalogo['fijos'][$dia->format('Y-m-d')] ?? $catalogo['anuales'][$dia->format('m-d')] ?? null;
}

/** Justificaciones que se cruzan con el rango, agrupadas por dni. */
function cargar_justificaciones(mysqli $conexion, DateTimeInterface $desde, DateTimeInterface $hasta): array
{
    $por_dni = [];
    $res = consulta($conexion,
        "SELECT dni, fecha_inicio, fecha_fin, tipo, motivo, observaciones FROM justificacion
         WHERE fecha_inicio <= ? AND fecha_fin >= ?",
        "ss", $hasta->format('Y-m-d'), $desde->format('Y-m-d'));
    if (!$res) {
        return $por_dni;
    }
    while ($j = $res->fetch_assoc()) {
        $por_dni[$j['dni']][] = $j;
    }
    return $por_dni;
}

/**
 * Qué está justificado para un empleado en un día:
 * ['entrada' => 'Permiso personal' | null, 'salida' => ..., 'dia_completo' => ...]
 */
function justificacion_del_dia(array $justificaciones, string $dia): array
{
    $resultado = ['entrada' => null, 'salida' => null, 'dia_completo' => null];
    foreach ($justificaciones as $j) {
        if ($j['fecha_inicio'] <= $dia && $j['fecha_fin'] >= $dia && array_key_exists($j['tipo'], $resultado)) {
            $resultado[$j['tipo']] = $resultado[$j['tipo']] ?? $j['motivo'];
        }
    }
    return $resultado;
}

const NOMBRES_DIA = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'];

/**
 * Días inhábiles del catálogo que caen dentro del rango, del más reciente al más antiguo:
 * ['2026-11-16' => 'Revolución', ...]
 */
function dias_inhabiles_en_rango(array $catalogo, DateTimeInterface $desde, DateTimeInterface $hasta): array
{
    $dias = [];
    $dia = DateTime::createFromFormat('!Y-m-d', $hasta->format('Y-m-d'));
    $inicio = $desde->format('Y-m-d');
    for (; $dia->format('Y-m-d') >= $inicio; $dia->modify('-1 day')) {
        if (($descripcion = dia_inhabil($catalogo, $dia)) !== null) {
            $dias[$dia->format('Y-m-d')] = $descripcion;
        }
    }
    return $dias;
}

/**
 * Intercala los días inhábiles entre registros ordenados por fecha descendente.
 * Produce ['inhabil', 'AAAA-MM-DD', descripcion] o ['registro', $fila]; un día inhábil
 * va antes de los registros de ese mismo día.
 */
function intercalar_inhabiles(iterable $registros, array $inhabiles, callable $fecha_de): Generator
{
    foreach ($registros as $fila) {
        $dia = substr($fecha_de($fila), 0, 10);
        while ($inhabiles && array_key_first($inhabiles) >= $dia) {
            $fecha = array_key_first($inhabiles);
            yield ['inhabil', $fecha, array_shift($inhabiles)];
        }
        yield ['registro', $fila];
    }
    foreach ($inhabiles as $fecha => $descripcion) {
        yield ['inhabil', $fecha, $descripcion];
    }
}

/** "Lunes 16/11/2026" */
function fecha_con_dia(string $fecha): string
{
    $d = new DateTime($fecha);
    return NOMBRES_DIA[(int) $d->format('w')] . ' ' . $d->format('d/m/Y');
}
