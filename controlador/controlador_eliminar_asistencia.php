
<?php
require_once __DIR__ . '/auth.php';
requerir_admin();

/**
 * Este script elimina un registro de asistencia de la base de datos según el ID recibido por GET.
 * 
 * Proceso:
 * - Verifica que el parámetro 'id' esté presente en la URL.
 * - Incluye el archivo de conexión a la base de datos.
 * - Ejecuta la consulta DELETE sobre la tabla 'asistencia' usando el ID proporcionado.
 * - Si era un registro web o una corrección, recalcula el día con los marcajes del terminal
 *   (y la eliminación de una corrección queda en la bitácora correccion_asistencia).
 * - Muestra una notificación (PNotify) en el frontend indicando si la eliminación fue exitosa o fallida.
 * - Utiliza JavaScript para limpiar la URL después de la operación.
 * 
 */
if (!empty($_POST['id'])) {
    include "../modelo/conexion.php";
    require_once __DIR__ . '/../modelo/correccion.php';
    $id = (int) $_POST['id'];
    $res = consulta($conexion, "SELECT id_asistencia, dni, tipo, fecha, estado, origen FROM asistencia WHERE id_asistencia = ?", "i", $id);
    $registro = $res ? $res->fetch_assoc() : null;
    $sql = $registro && consulta($conexion, "DELETE FROM asistencia WHERE id_asistencia = ?", "i", $id);
    if ($sql) {
        // Sin el registro web o la corrección, el día se vuelve a calcular con los marcajes del terminal
        despues_de_eliminar_asistencia($conexion, $registro, (string) ($_SESSION['dni'] ?? ''));
    }

    if ($sql==true) {?>
        <script>
            $(function notificacion(){
                new PNotify({
                    title: "Eliminación Exitosa",
                    text: "Registro eliminado correctamente.",
                    type: "success",
                    styling: "bootstrap3"
            })
            })
        </script>
    <?php } else {?>
         <script>
            $(function notificacion(){
                new PNotify({
                    title: "Eliminación Fallida",
                    text: "No se pudo eliminar el registro.",
                    type: "error",
                    styling: "bootstrap3"
            })
            })
        </script>
    <?php } ?>
<script>

setTimeout(() => {
   window.history.replaceState(null, null, window.location.pathname); 
}, 0);

</script>



        <?php }