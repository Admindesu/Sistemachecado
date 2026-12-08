<?php
require_once __DIR__ . '/../controlador/auth.php';
requerir_admin();
?>


<!-- primero se carga el topbar -->
<?php require('./layout/topbar.php'); ?>
<!-- luego se carga el sidebar -->
<?php require('./layout/sidebar.php'); ?>

<!-- inicio del contenido principal -->
<div class="page-content">
    <h4 class="text-center text-secondary">Asistencia de empleados</h4>

    <?php
    include "../modelo/conexion.php";
    include "../controlador/controlador_eliminar_asistencia.php";
    require_once __DIR__ . '/../modelo/correccion.php';
    $hay_correcciones = hay_bitacora_correcciones($conexion);
    // Motivo de la corrección (se muestra al pasar el cursor sobre la etiqueta "Corrección")
    $col_motivo = $hay_correcciones
        ? "(SELECT c.motivo FROM correccion_asistencia c WHERE c.id_asistencia = asistencia.id_asistencia
             AND c.accion = 'alta' ORDER BY c.id_correccion DESC LIMIT 1)"
        : "NULL";
    // Consulta para obtener los datos de asistencia, empleado y cargo
    // Se utiliza INNER JOIN para combinar las tablas asistencia, empleado y cargo
    $sql = $conexion->query("SELECT 
    asistencia.id_asistencia,
    asistencia.dni,
    asistencia.tipo,
    asistencia.fecha,
    asistencia.estado,
    asistencia.origen,
    $col_motivo AS motivo_correccion,
    empleado.nombre as 'nom_empleado',
    empleado.apellido,
    empleado.dni,
    empleado.cargo,
    empleado.activo,
    empleado.fecha_baja,
    cargo.id_cargo,
    cargo.nombre as 'nom_cargo'
    FROM 
    asistencia
    INNER JOIN empleado ON asistencia.dni = empleado.dni
    INNER JOIN cargo ON empleado.cargo = cargo.id_cargo
    ORDER BY asistencia.fecha DESC, asistencia.id_asistencia DESC");

    if (!$sql) {
        die("Error en la consulta: " . $conexion->error);
    }
    ?>

    <div class="container-fluid">
        <div class="mb-3">
            <button type="button" class="btn btn-primary" data-toggle="modal" data-target="#modalFiltros" data-formato="pdf">
                <i class="fas fa-file-pdf"></i> Generar Reporte PDF
            </button>
            <button type="button" class="btn btn-success" data-toggle="modal" data-target="#modalFiltros" data-formato="excel">
                <i class="fas fa-file-excel"></i> Exportar a Excel
            </button>
            <button type="button" class="btn btn-warning js-corregir" data-toggle="modal" data-target="#modalCorreccion"
                    title="Registrar una entrada o salida que el terminal no tomó o tomó mal">
                <i class="fas fa-user-clock"></i> Corregir entrada/salida
            </button>
        </div>

        <!-- Modal corrección de entrada/salida (controlador_corregir_asistencia.php) -->
        <div class="modal fade" id="modalCorreccion" tabindex="-1" aria-labelledby="modalCorreccionLabel" aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content">
                    <form action="../controlador/controlador_corregir_asistencia.php" method="POST">
<?= campo_csrf() ?>
                        <div class="modal-header">
                            <h5 class="modal-title" id="modalCorreccionLabel">Corregir entrada/salida</h5>
                            <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">
                                <span aria-hidden="true">&times;</span>
                            </button>
                        </div>
                        <div class="modal-body">
                            <p class="small text-muted">
                                Para cuando el terminal no registró el marcaje o lo registró mal. La corrección
                                reemplaza la entrada o salida de ese día, el estado se calcula con el horario del
                                empleado y queda anotada en la bitácora con tu usuario y el motivo.
                            </p>
                            <div class="form-group">
                                <label for="corr_dni">Empleado</label>
                                <select class="form-control" name="dni" id="corr_dni" required>
                                    <option value="">Selecciona un empleado</option>
                                    <?php
                                    $empleados_corr = $conexion->query("SELECT dni, nombre, apellido, activo FROM empleado ORDER BY activo DESC, nombre, apellido");
                                    while ($emp = $empleados_corr->fetch_object()): ?>
                                        <option value="<?= e($emp->dni) ?>"><?= e($emp->nombre . ' ' . $emp->apellido . ' (' . $emp->dni . ')') ?><?= $emp->activo ? '' : ' (baja)' ?></option>
                                    <?php endwhile; ?>
                                </select>
                            </div>
                            <div class="form-row">
                                <div class="form-group col-md-4">
                                    <label for="corr_tipo">Tipo</label>
                                    <select class="form-control" name="tipo" id="corr_tipo" required>
                                        <option value="entrada">Entrada</option>
                                        <option value="salida">Salida</option>
                                    </select>
                                </div>
                                <div class="form-group col-md-4">
                                    <label for="corr_fecha">Fecha</label>
                                    <input type="date" class="form-control" name="fecha" id="corr_fecha" max="<?= date('Y-m-d') ?>" required>
                                </div>
                                <div class="form-group col-md-4">
                                    <label for="corr_hora">Hora</label>
                                    <input type="time" class="form-control" name="hora" id="corr_hora" required>
                                </div>
                            </div>
                            <div class="form-group">
                                <label for="corr_motivo">Motivo</label>
                                <select class="form-control" name="motivo" id="corr_motivo" required>
                                    <?php foreach (MOTIVOS_CORRECCION as $m): ?>
                                        <option value="<?= e($m) ?>"><?= e($m) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label for="corr_detalle">Detalle <span class="text-muted small">(obligatorio con «Otro»; p. ej. número de oficio)</span></label>
                                <input type="text" class="form-control" name="detalle" id="corr_detalle" maxlength="200">
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                            <button type="submit" class="btn btn-warning"><i class="fas fa-save"></i> Guardar corrección</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        
        <!-- Modal Filtros -->
        <div class="modal fade" id="modalFiltros" tabindex="-1" aria-labelledby="modalFiltrosLabel" aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="modalFiltrosLabel">Filtros para Reporte</h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <form id="reportForm" method="POST" target="_blank">
<?= campo_csrf() ?>
                        <div class="modal-body">
                            <div class="form-group">
                                <label>Rango de Fechas (Opcional)</label>
                                <div class="row">
                                    <div class="col-md-6">
                                        <label>Fecha Inicio</label>
                                        <input type="date" class="form-control" name="fecha_inicio">
                                    </div>
                                    <div class="col-md-6">
                                        <label>Fecha Fin</label>
                                        <input type="date" class="form-control" name="fecha_fin">
                                    </div>
                                </div>
                            </div>

                            <div class="form-group">
                                <label>Empleado (Opcional)</label>
                                <select class="form-control" name="empleado">
                                    <option value="">Todos los empleados</option>
                                    <?php
                                    $empleados = $conexion->query("SELECT dni, nombre, apellido, activo FROM empleado ORDER BY activo DESC, nombre, apellido");
                                    while($emp = $empleados->fetch_object()): ?>
                                        <option value="<?= e($emp->dni) ?>"><?= e($emp->nombre . ' ' . $emp->apellido) ?><?= $emp->activo ? '' : ' (baja)' ?></option>
                                    <?php endwhile; ?>
                                </select>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-dismiss="modal">Cerrar</button>
                            <button type="submit" class="btn btn-primary" id="btnGenerarReporte">Generar Reporte</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-bordered table-hover w-100 table-striped" id="example" data-order='[[5, "desc"]]'>
                <thead>
                    <tr>
                        <th scope="col">ID</th>
                        <th scope="col">Empleado</th>
                        <th scope="col">NoEmpleado</th>
                        <th scope="col">Cargo</th>
                        <th scope="col">Tipo</th>
                        <th scope="col">Fecha/Hora</th>
                        <th scope="col">Estado</th>
                        <th scope="col">Origen</th>
                        <th scope="col">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    while ($datos = $sql->fetch_object()) { ?>
                    <tr>
                        <td><?= e($datos->id_asistencia) ?></td>
                        <td>
                            <?= e($datos->nom_empleado . " " . $datos->apellido) ?>
                            <?php if (!$datos->activo): ?>
                            <span class="badge badge-secondary" title="Dado de baja; sus registros se conservan">Baja<?= $datos->fecha_baja ? ' ' . e(date('d/m/Y', strtotime($datos->fecha_baja))) : '' ?></span>
                            <?php endif; ?>
                        </td>
                        <td><?= e($datos->dni) ?></td>
                        <td><?= e($datos->nom_cargo) ?></td>
                        <td><?= e(ucfirst($datos->tipo)) ?></td>
                        <td><?= e($datos->fecha) ?></td>
                        <td><?= e(str_replace('_', ' ', (string) $datos->estado)) ?></td>
                        <td><?php if ($datos->origen === 'hikvision'): ?>
                            <span style="background:#17a2b8;color:#fff;padding:2px 8px;border-radius:10px;font-size:12px;">Hikvision</span>
                            <?php elseif ($datos->origen === ORIGEN_CORRECCION): ?>
                            <span style="background:#e67e22;color:#fff;padding:2px 8px;border-radius:10px;font-size:12px;cursor:help;"
                                  title="<?= e($datos->motivo_correccion ?: 'Corrección del administrador') ?>">Corrección</span>
                            <?php else: ?>
                            <span style="background:#6c757d;color:#fff;padding:2px 8px;border-radius:10px;font-size:12px;">Web</span>
                            <?php endif; ?></td>
                        <td class="text-nowrap">
                            <button type="button" class="btn btn-warning js-corregir" data-toggle="modal" data-target="#modalCorreccion"
                                    data-dni="<?= e($datos->dni) ?>" data-tipo="<?= e($datos->tipo) ?>"
                                    data-fecha="<?= e(substr($datos->fecha, 0, 10)) ?>" data-hora="<?= e(substr($datos->fecha, 11, 5)) ?>"
                                    title="Corregir este registro">
                                <i class="fas fa-edit"></i>
                            </button>
                            <a href="inicio.php?id=<?= e($datos->id_asistencia) ?>" onclick="advertencia(event)" class="btn btn-danger">
                                <i class="fas fa-trash"></i>
                            </a>
                        </td>
                    </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
</div>
<!-- fin del contenido principal -->


<!-- por ultimo se carga el footer -->
<?php require('./layout/footer.php'); ?>

<script>
// El mismo modal de filtros sirve para el PDF y para Excel; el botón que lo abre elige el formato.
const formatosReporte = {
    pdf:   { action: 'reportes/pdf_report.php',   titulo: 'Filtros para Reporte PDF', boton: '<i class="fas fa-file-pdf"></i> Generar PDF',      clase: 'btn btn-primary', target: '_blank' },
    excel: { action: 'reportes/excel_report.php', titulo: 'Exportar a Excel',         boton: '<i class="fas fa-file-excel"></i> Descargar Excel', clase: 'btn btn-success', target: '_self' }
};
function elegirFormatoReporte(formato) {
    const f = formatosReporte[formato] || formatosReporte.pdf;
    const form = document.getElementById('reportForm');
    form.action = f.action;
    form.target = f.target;   // el Excel se descarga, no hace falta abrir otra pestaña
    document.getElementById('modalFiltrosLabel').textContent = f.titulo;
    const boton = document.getElementById('btnGenerarReporte');
    boton.innerHTML = f.boton;
    boton.className = f.clase;
}
document.querySelectorAll('[data-target="#modalFiltros"]').forEach(function (b) {
    b.addEventListener('click', function () { elegirFormatoReporte(this.dataset.formato); });
});
elegirFormatoReporte('pdf');

// Corrección: el botón de una fila llena el formulario con ese registro; el general lo deja vacío
$(document).on('click', '.js-corregir', function () {
    const d = this.dataset;
    $('#corr_dni').val(d.dni || '');
    $('#corr_tipo').val(d.tipo || 'entrada');
    $('#corr_fecha').val(d.fecha || '');
    $('#corr_hora').val(d.hora || '');
    $('#corr_motivo').prop('selectedIndex', 0);
    $('#corr_detalle').val('');
});
</script>
<?php
// Resultado de la corrección (controlador_corregir_asistencia.php)
$mensajes_correccion = [
    'ok'            => ['success', 'Corrección registrada', 'Quedó como ' . str_replace('_', ' ', (string) ($_GET['estado'] ?? '')) . ' y anotada en la bitácora'],
    'datos'         => ['error', 'Datos incompletos', 'Elige el empleado y si es entrada o salida'],
    'fecha'         => ['error', 'Fecha inválida', 'Indica la fecha y la hora'],
    'futuro'        => ['error', 'Fecha futura', 'No se puede registrar una corrección con fecha u hora futura'],
    'motivo'        => ['warning', 'Falta el motivo', 'Elige el motivo; con «Otro» escribe el detalle'],
    'no_existe'     => ['error', 'No encontrado', 'El empleado no existe'],
    'sin_horario'   => ['error', 'Sin horario', 'El empleado no tiene horario asignado'],
    'baja'          => ['error', 'Empleado dado de baja', 'La fecha es posterior a su baja'],
    'sin_migracion' => ['error', 'Falta la migración', 'Aplica sql/migraciones/006_correccion_asistencia.sql para usar las correcciones'],
    'bitacora'      => ['error', 'Error', 'No se pudo escribir la bitácora; no se aplicaron cambios'],
    'error'         => ['error', 'Error', 'No se pudo registrar la corrección'],
];
$mensaje = $mensajes_correccion[$_GET['correccion'] ?? ''] ?? null;
if ($mensaje): [$icono, $titulo, $texto] = $mensaje; ?>
<script>
    Swal.fire({ icon: <?= json_encode($icono) ?>, title: <?= json_encode($titulo) ?>, text: <?= json_encode($texto) ?> });
    window.history.replaceState(null, null, window.location.pathname);   // que no se repita al recargar
</script>
<?php endif; ?>