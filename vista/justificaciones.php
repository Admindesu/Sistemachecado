<?php
/**
 * Justificaciones (permisos) de entrada, salida o día completo.
 * Desde el dashboard se llega con ?dni=&fecha=&tipo= para llenar el formulario.
 * Justificación masiva: con "Varios empleados" se registra la misma justificación para cada
 * empleado marcado (p. ej. todos salen temprano por un evento). Comparten un `lote`
 * (migración 007) para poder eliminarlas juntas.
 */
require_once __DIR__ . '/../controlador/auth.php';
requerir_admin();   // en POST también valida el token CSRF
include "../modelo/conexion.php";
require_once __DIR__ . '/../modelo/calendario.php';

function leer_fecha(string $v): ?DateTimeImmutable
{
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $v);
    return ($d && $d->format('Y-m-d') === $v) ? $d : null;
}

/** ¿Está aplicada la migración 007 (columna lote)? */
function hay_lotes(mysqli $conexion): bool
{
    $r = consulta($conexion, "SHOW COLUMNS FROM justificacion LIKE 'lote'");
    return $r && $r->num_rows > 0;
}

// ---------- Acciones (POST -> redirección) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';
    $msg = 'error';
    $n = 0;
    if ($accion === 'agregar') {
        $masivo = ($_POST['modo'] ?? '') === 'varios';
        $dnis = $masivo
            ? array_values(array_unique(array_filter(array_map('strval', (array) ($_POST['dnis'] ?? [])), 'strlen')))
            : [(string) ($_POST['dni'] ?? '')];
        $tipo = (string) ($_POST['tipo'] ?? '');
        $motivo = (string) ($_POST['motivo'] ?? '');
        $inicio = leer_fecha((string) ($_POST['fecha_inicio'] ?? ''));
        $fin = leer_fecha((string) ($_POST['fecha_fin'] ?? '')) ?? $inicio;
        $observaciones = trim((string) ($_POST['observaciones'] ?? ''));

        // Solo empleados que existen
        $validos = [];
        if ($dnis && $dnis !== ['']) {
            $marcas = implode(',', array_fill(0, count($dnis), '?'));
            $r = consulta($conexion, "SELECT dni FROM empleado WHERE dni IN ($marcas)", str_repeat('s', count($dnis)), ...$dnis);
            $validos = $r ? array_column($r->fetch_all(MYSQLI_ASSOC), 'dni') : [];
        }

        if (!$validos || count($validos) !== count($dnis)) {
            $msg = $masivo ? 'sin_empleados' : 'empleado';
        } elseif (!isset(TIPOS_JUSTIFICACION[$tipo]) || !in_array($motivo, MOTIVOS_JUSTIFICACION, true)) {
            $msg = 'invalido';
        } elseif (!$inicio || !$fin || $fin < $inicio) {
            $msg = 'fechas';
        } elseif ($inicio->diff($fin)->days >= MAX_DIAS_JUSTIFICACION) {
            $msg = 'largo';
        } elseif (mb_strlen($observaciones) > 500) {
            $msg = 'invalido';
        } elseif ($masivo && !hay_lotes($conexion)) {
            $msg = 'migracion';
        } else {
            $lote = $masivo ? bin2hex(random_bytes(16)) : null;
            $obs = $observaciones !== '' ? $observaciones : null;
            $admin = (int) $_SESSION['id_usuario'];
            // Todas o ninguna: una captura masiva no debe quedar a medias
            $conexion->begin_transaction();
            $ok = true;
            foreach ($validos as $dni) {
                $ok = $masivo
                    ? consulta($conexion,
                        "INSERT INTO justificacion (dni, fecha_inicio, fecha_fin, tipo, motivo, observaciones, registrado_por, lote)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
                        "ssssssis", $dni, $inicio->format('Y-m-d'), $fin->format('Y-m-d'), $tipo, $motivo, $obs, $admin, $lote)
                    : consulta($conexion,
                        "INSERT INTO justificacion (dni, fecha_inicio, fecha_fin, tipo, motivo, observaciones, registrado_por)
                         VALUES (?, ?, ?, ?, ?, ?, ?)",
                        "ssssssi", $dni, $inicio->format('Y-m-d'), $fin->format('Y-m-d'), $tipo, $motivo, $obs, $admin);
                if (!$ok) break;
            }
            if ($ok) {
                $conexion->commit();
                $n = $masivo ? count($validos) : 0;
                $msg = $masivo ? 'agregado_masivo' : 'agregado';
            } else {
                $conexion->rollback();
            }
        }
    } elseif ($accion === 'eliminar') {
        $msg = consulta($conexion, "DELETE FROM justificacion WHERE id_justificacion = ?", "i", (int) ($_POST['id'] ?? 0))
            ? 'eliminado' : 'error';
    } elseif ($accion === 'eliminar_lote') {
        $lote = (string) ($_POST['lote'] ?? '');
        if (preg_match('/^[0-9a-f]{32}$/', $lote) && hay_lotes($conexion)) {
            $r = consulta($conexion, "SELECT COUNT(*) AS c FROM justificacion WHERE lote = ?", "s", $lote);
            $n = $r ? (int) $r->fetch_object()->c : 0;
            $ok = consulta($conexion, "DELETE FROM justificacion WHERE lote = ?", "s", $lote);
            $msg = $ok ? 'eliminado_lote' : 'error';
        }
    }
    header('Location: justificaciones.php?msg=' . $msg . ($n ? '&n=' . $n : ''));
    exit;
}

$n_msg = (int) ($_GET['n'] ?? 0);
$mensajes = [
    'agregado' => ['success', 'Justificación registrada. Ya se refleja en el dashboard.'],
    'agregado_masivo' => ['success', "Se registró la justificación para $n_msg empleados. Ya se refleja en el dashboard."],
    'eliminado' => ['success', 'Justificación eliminada.'],
    'eliminado_lote' => ['success', "Se eliminó el lote: $n_msg justificaciones."],
    'empleado' => ['danger', 'Selecciona un empleado válido.'],
    'sin_empleados' => ['danger', 'Marca al menos un empleado válido para la justificación masiva.'],
    'migracion' => ['danger', 'Para justificaciones masivas falta aplicar la migración sql/migraciones/007_justificacion_lote.sql.'],
    'fechas' => ['danger', 'Revisa las fechas: la fecha final no puede ser anterior a la inicial.'],
    'largo' => ['danger', 'Una justificación no puede abarcar más de un año.'],
    'invalido' => ['danger', 'Revisa el tipo, el motivo y las observaciones (máximo 500 caracteres).'],
    'error' => ['danger', 'No se pudo guardar el cambio.'],
];
$mensaje = $mensajes[$_GET['msg'] ?? ''] ?? null;

// Valores iniciales del formulario (desde el enlace "Justificar" del dashboard)
$pre_dni = (string) ($_GET['dni'] ?? '');
$pre_fecha = leer_fecha((string) ($_GET['fecha'] ?? ''));
$pre_fecha = $pre_fecha ? $pre_fecha->format('Y-m-d') : date('Y-m-d');
$pre_tipo = isset(TIPOS_JUSTIFICACION[$_GET['tipo'] ?? '']) ? $_GET['tipo'] : 'entrada';

$empleados = consulta($conexion,
    "SELECT e.dni, e.nombre, e.apellido, e.activo, e.direccion AS id_direccion, d.nombre AS direccion
     FROM empleado e LEFT JOIN direccion d ON d.id_direccion = e.direccion
     ORDER BY e.activo DESC, e.nombre, e.apellido")->fetch_all(MYSQLI_ASSOC);
$direcciones = [];
foreach ($empleados as $emp) {
    if ($emp['activo'] && $emp['id_direccion'] !== null && $emp['direccion'] !== null) {
        $direcciones[$emp['id_direccion']] = $emp['direccion'];
    }
}
asort($direcciones);
$con_lotes = hay_lotes($conexion);
$lista = consulta($conexion,
    "SELECT j.id_justificacion, j.dni, j.fecha_inicio, j.fecha_fin, j.tipo, j.motivo, j.observaciones, j.creado_en,
            " . ($con_lotes ? "j.lote" : "NULL AS lote") . ",
            CONCAT(e.nombre, ' ', e.apellido) AS empleado,
            CONCAT(a.nombre, ' ', a.apellido) AS registrado_por
     FROM justificacion j
     JOIN empleado e ON e.dni = j.dni
     LEFT JOIN empleado a ON a.id_empleado = j.registrado_por
     ORDER BY j.fecha_inicio DESC, j.id_justificacion DESC");
$lista = $lista ? $lista->fetch_all(MYSQLI_ASSOC) : null;   // null: falta aplicar la migración
$tam_lote = $lista ? array_count_values(array_filter(array_column($lista, 'lote'))) : [];
$pre_modo = ($_GET['modo'] ?? '') === 'varios' ? 'varios' : 'uno';
$tipos_cortos = ['entrada' => 'Entrada', 'salida' => 'Salida', 'dia_completo' => 'Día completo'];
?>
<?php require('./layout/topbar.php'); ?>
<?php require('./layout/sidebar.php'); ?>

<div class="page-content">
    <div class="container-fluid">
        <h4 class="text-center text-secondary">Justificaciones de asistencia</h4>
        <p class="text-center text-muted">Permisos que justifican una entrada, una salida o días completos. No modifican los registros de checado: el dashboard los toma en cuenta.</p>

        <?php if ($mensaje): ?>
            <div class="alert alert-<?= $mensaje[0] ?>"><?= e($mensaje[1]) ?></div>
        <?php endif; ?>

        <?php if ($lista === null): ?>
            <div class="alert alert-danger">Falta aplicar la migración <code>sql/migraciones/002_dias_inhabiles_justificaciones.sql</code>.</div>
        <?php else: ?>

        <div class="card mb-4">
            <div class="card-body">
                <h5 class="card-title">Nueva justificación</h5>
                <form method="POST">
                    <?= campo_csrf() ?>
                    <input type="hidden" name="accion" value="agregar">
                    <div class="mb-2">
                        <div class="custom-control custom-radio custom-control-inline">
                            <input type="radio" id="modo_uno" name="modo" value="uno" class="custom-control-input" <?= $pre_modo === 'uno' ? 'checked' : '' ?>>
                            <label class="custom-control-label" for="modo_uno">Un empleado</label>
                        </div>
                        <div class="custom-control custom-radio custom-control-inline">
                            <input type="radio" id="modo_varios" name="modo" value="varios" class="custom-control-input" <?= $pre_modo === 'varios' ? 'checked' : '' ?>>
                            <label class="custom-control-label" for="modo_varios">Varios empleados (evento o actividad)</label>
                        </div>
                    </div>

                    <div id="panelVarios" class="border rounded p-2 mb-3" style="display: none;">
                        <?php if (!$con_lotes): ?>
                            <div class="alert alert-warning small mb-2">Falta aplicar la migración <code>sql/migraciones/007_justificacion_lote.sql</code> para registrar justificaciones masivas.</div>
                        <?php endif; ?>
                        <div class="form-row align-items-end">
                            <div class="col-md-4 mb-2">
                                <label for="filtroDireccion">Dirección</label>
                                <select id="filtroDireccion" class="form-control form-control-sm">
                                    <option value="">Todas</option>
                                    <?php foreach ($direcciones as $id => $nombre): ?>
                                        <option value="<?= e($id) ?>"><?= e($nombre) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4 mb-2">
                                <label for="filtroNombre">Buscar</label>
                                <input type="search" id="filtroNombre" class="form-control form-control-sm" placeholder="Nombre o número de empleado">
                            </div>
                            <div class="col-md-4 mb-2">
                                <button type="button" class="btn btn-outline-primary btn-sm" id="btnMarcarVisibles">
                                    <i class="fas fa-check-double" aria-hidden="true"></i> Marcar visibles
                                </button>
                                <button type="button" class="btn btn-outline-secondary btn-sm" id="btnDesmarcar">
                                    <i class="fas fa-times" aria-hidden="true"></i> Desmarcar todos
                                </button>
                            </div>
                        </div>
                        <div id="listaVarios" style="max-height: 260px; overflow-y: auto;">
                            <?php foreach ($empleados as $i => $emp): if (!$emp['activo']) continue; ?>
                                <div class="custom-control custom-checkbox js-emp"
                                     data-direccion="<?= e($emp['id_direccion']) ?>"
                                     data-texto="<?= e(mb_strtolower($emp['nombre'] . ' ' . $emp['apellido'] . ' ' . $emp['dni'])) ?>">
                                    <input type="checkbox" class="custom-control-input" id="emp_<?= $i ?>" name="dnis[]" value="<?= e($emp['dni']) ?>">
                                    <label class="custom-control-label" for="emp_<?= $i ?>">
                                        <?= e($emp['nombre'] . ' ' . $emp['apellido']) ?> <small class="text-muted">(<?= e($emp['dni']) ?><?= $emp['direccion'] ? ' · ' . e($emp['direccion']) : '' ?>)</small>
                                    </label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <small class="text-muted"><strong id="numMarcados">0</strong> empleados marcados. Solo aparecen empleados activos.</small>
                    </div>

                    <div class="form-row">
                        <div class="col-md-4 mb-2" id="campoUno">
                            <label for="dni">Empleado</label>
                            <select id="dni" name="dni" class="form-control" required>
                                <option value="">Seleccionar...</option>
                                <?php foreach ($empleados as $emp): ?>
                                    <option value="<?= e($emp['dni']) ?>" <?= $emp['dni'] === $pre_dni ? 'selected' : '' ?>>
                                        <?= e($emp['nombre'] . ' ' . $emp['apellido']) ?> (<?= e($emp['dni']) ?>)<?= $emp['activo'] ? '' : ' — baja' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4 mb-2">
                            <label for="tipo">Qué se justifica</label>
                            <select id="tipo" name="tipo" class="form-control" required>
                                <?php foreach (TIPOS_JUSTIFICACION as $clave => $texto): ?>
                                    <option value="<?= $clave ?>" <?= $clave === $pre_tipo ? 'selected' : '' ?>><?= e($texto) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4 mb-2">
                            <label for="motivo">Motivo</label>
                            <select id="motivo" name="motivo" class="form-control" required>
                                <?php foreach (MOTIVOS_JUSTIFICACION as $m): ?>
                                    <option value="<?= e($m) ?>"><?= e($m) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="col-md-3 mb-2">
                            <label for="fecha_inicio">Desde</label>
                            <input type="date" id="fecha_inicio" name="fecha_inicio" class="form-control" required value="<?= e($pre_fecha) ?>">
                        </div>
                        <div class="col-md-3 mb-2">
                            <label for="fecha_fin">Hasta</label>
                            <input type="date" id="fecha_fin" name="fecha_fin" class="form-control" required value="<?= e($pre_fecha) ?>">
                        </div>
                        <div class="col-md-6 mb-2">
                            <label for="observaciones">Observaciones (opcional)</label>
                            <input type="text" id="observaciones" name="observaciones" class="form-control" maxlength="500"
                                   placeholder="Ej. Oficio 123/2026, cita en IMSS">
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary" id="btnRegistrar">Registrar justificación</button>
                </form>
            </div>
        </div>

        <table class="table table-bordered table-hover w-100" id="example" data-order='[]'>
            <thead><tr>
                <th>Empleado</th><th>Justifica</th><th>Desde</th><th>Hasta</th><th>Motivo</th><th>Observaciones</th><th>Registró</th><th>Acciones</th>
            </tr></thead>
            <tbody>
            <?php foreach ($lista as $j): ?>
                <tr>
                    <td><?= e($j['empleado']) ?><br><small class="text-muted"><?= e($j['dni']) ?></small></td>
                    <td><?= e($tipos_cortos[$j['tipo']] ?? $j['tipo']) ?>
                        <?php if ($j['lote']): ?><br><span class="badge badge-info" title="Registrada en una justificación masiva">Lote · <?= (int) $tam_lote[$j['lote']] ?> empleados</span><?php endif; ?>
                    </td>
                    <td data-order="<?= e($j['fecha_inicio']) ?>"><?= e(date('d/m/Y', strtotime($j['fecha_inicio']))) ?></td>
                    <td data-order="<?= e($j['fecha_fin']) ?>"><?= e(date('d/m/Y', strtotime($j['fecha_fin']))) ?></td>
                    <td><?= e($j['motivo']) ?></td>
                    <td><?= e($j['observaciones']) ?></td>
                    <td><?= e($j['registrado_por']) ?><br><small class="text-muted"><?= e(date('d/m/Y H:i', strtotime($j['creado_en']))) ?></small></td>
                    <td>
                        <a href="justificaciones.php?accion=eliminar&id=<?= (int) $j['id_justificacion'] ?>" onclick="advertencia(event)" class="btn btn-danger btn-sm">
                            <i class="fas fa-trash" aria-hidden="true"></i> Eliminar
                        </a>
                        <?php if ($j['lote']): ?>
                            <a href="justificaciones.php?accion=eliminar_lote&lote=<?= e($j['lote']) ?>" onclick="advertencia(event)" class="btn btn-outline-danger btn-sm mt-1"
                               title="Elimina las <?= (int) $tam_lote[$j['lote']] ?> justificaciones de esta captura masiva">
                                <i class="fas fa-layer-group" aria-hidden="true"></i> Eliminar lote
                            </a>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
</div>

<script>
// "Hasta" no puede ser anterior a "Desde"
document.getElementById('fecha_inicio') && document.getElementById('fecha_inicio').addEventListener('change', function () {
    var fin = document.getElementById('fecha_fin');
    fin.min = this.value;
    if (fin.value < this.value) fin.value = this.value;
});

// Un empleado / varios empleados
(function () {
    var form = document.getElementById('modo_uno') && document.getElementById('modo_uno').form;
    if (!form) return;
    var panel = document.getElementById('panelVarios');
    var campoUno = document.getElementById('campoUno');
    var selectUno = document.getElementById('dni');
    var filas = Array.prototype.slice.call(document.querySelectorAll('#listaVarios .js-emp'));
    var filtroDir = document.getElementById('filtroDireccion');
    var filtroNombre = document.getElementById('filtroNombre');
    var contador = document.getElementById('numMarcados');
    var boton = document.getElementById('btnRegistrar');

    function varios() { return document.getElementById('modo_varios').checked; }
    function marcados() { return form.querySelectorAll('input[name="dnis[]"]:checked').length; }
    function actualizar() {
        var v = varios();
        panel.style.display = v ? '' : 'none';
        campoUno.style.display = v ? 'none' : '';
        selectUno.disabled = v;          // deshabilitado no se envía ni se valida
        selectUno.required = !v;
        var n = marcados();
        contador.textContent = n;
        boton.textContent = v ? 'Registrar para ' + n + ' empleados' : 'Registrar justificación';
    }
    function filtrar() {
        var dir = filtroDir.value;
        var texto = filtroNombre.value.trim().toLowerCase();
        filas.forEach(function (f) {
            var ok = (!dir || f.dataset.direccion === dir) && (!texto || f.dataset.texto.indexOf(texto) !== -1);
            f.style.display = ok ? '' : 'none';
        });
    }

    form.querySelectorAll('input[name="modo"]').forEach(function (r) { r.addEventListener('change', actualizar); });
    filtroDir.addEventListener('change', filtrar);
    filtroNombre.addEventListener('input', filtrar);
    document.getElementById('listaVarios').addEventListener('change', actualizar);
    document.getElementById('btnMarcarVisibles').addEventListener('click', function () {
        filas.forEach(function (f) { if (f.style.display !== 'none') f.querySelector('input').checked = true; });
        actualizar();
    });
    document.getElementById('btnDesmarcar').addEventListener('click', function () {
        filas.forEach(function (f) { f.querySelector('input').checked = false; });
        actualizar();
    });
    form.addEventListener('submit', function (ev) {
        if (!varios()) return;   // el servidor ignora las casillas en modo individual
        var n = marcados();
        if (n === 0) {
            ev.preventDefault();
            Swal.fire({ icon: 'warning', title: 'Sin empleados', text: 'Marca al menos un empleado.' });
            return;
        }
        if (form.dataset.confirmado) return;
        ev.preventDefault();
        Swal.fire({
            icon: 'question',
            title: '¿Registrar ' + n + ' justificaciones?',
            text: 'Se creará la misma justificación para cada empleado marcado.',
            showCancelButton: true,
            confirmButtonText: 'Sí, registrar',
            cancelButtonText: 'Cancelar',
            reverseButtons: true
        }).then(function (r) {
            if (r.isConfirmed) { form.dataset.confirmado = '1'; form.submit(); }
        });
    });
    actualizar();
})();
</script>

<?php require('./layout/footer.php'); ?>
