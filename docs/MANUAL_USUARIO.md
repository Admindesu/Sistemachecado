# Manual de usuario

- [Entrar al sistema](#entrar-al-sistema)
- [Empleados: checado web y reporte propio](#empleados-checado-web-y-reporte-propio)
- [Administradores](#administradores)
  - [Dashboard](#dashboard)
  - [Asistencias](#asistencias)
  - [Empleados](#empleados) (incluye [bajas de personal](#bajas-de-personal))
  - [Organigrama](#organigrama)
  - [Horarios](#horarios)
  - [Justificaciones](#justificaciones)
  - [Días inhábiles](#días-inhábiles)
- [Estados de asistencia](#estados-de-asistencia)
- [Preguntas frecuentes](#preguntas-frecuentes)

## Entrar al sistema

Abre la dirección del sistema (por ejemplo `http://192.168.0.207/checador/`) y escribe tu
**usuario** y **contraseña**. Los empleados importados desde el terminal tienen como usuario su
**número de empleado** y una contraseña temporal que les da el administrador.

Para cambiar tu contraseña: menú de tu nombre (arriba a la derecha) → **Cambiar contraseña**.

## Empleados: checado web y reporte propio

Al entrar verás un reloj y dos botones:

- **Entrada** y **Salida** registran tu asistencia con la hora del servidor. Normalmente se
  checa en el terminal (rostro o huella); el checado web es la alternativa.
- No se puede checar entrada más de 15 minutos antes de tu hora, ni salida antes de tiempo,
  ni registrar dos entradas o dos salidas el mismo día. El sistema te dice el motivo.
- También puedes descargar el **reporte PDF de tus asistencias** de un periodo.

Los administradores ven además el botón **Ingresar al sistema**, que lleva al panel.

## Administradores

El menú lateral tiene, en orden: Dashboard, Asistencias, Empleados, Organigrama, Horarios,
Justificaciones, Días inhábiles y Acerca de.

### Dashboard

Resumen de asistencia de un periodo: **Ayer** (último día hábil; es lo que se ve al abrir),
**Hoy**, **Esta semana**, **Este mes** o un **rango** de fechas.

- **Tarjetas**: puntuales, retardos, faltas y porcentaje de puntualidad; además *pendientes*
  (hoy, aún dentro de su horario de entrada) y *sin salida* (checaron entrada pero no salida).
- **Un solo día**: lista de personas agrupada por estado, con enlace **Justificar** en retardos,
  faltas y salidas sin checar.
- **Varios días**: gráfica por día y tabla por empleado, primero los que más faltan.
- Fines de semana y **días inhábiles** no generan faltas. Las **justificaciones** convierten el
  retardo o la falta en *Justificado*.

### Asistencias

Todos los registros de entrada y salida, **lo más reciente primero**. La columna **Origen**
indica si vino del terminal (*Hikvision*), de la web o de una *Corrección* del administrador
(al pasar el cursor se ve el motivo). Se puede buscar y ordenar por cualquier columna.

#### Corregir entrada/salida

Para cuando el terminal no registró un marcaje o lo registró mal (no reconoció al empleado,
estuvo sin servicio, tomó una hora equivocada):

- **Corregir entrada/salida** (botón de arriba) abre el formulario vacío; el botón naranja
  con el lápiz de cada fila lo abre con ese empleado, tipo, fecha y hora para solo ajustarlos.
- Se elige empleado, entrada o salida, fecha, hora y el **motivo** (con *Otro* hay que
  escribir el detalle; ahí también se puede anotar el número de oficio).
- La corrección **reemplaza** la entrada o salida de ese día: lo que marcó el terminal para ese
  tipo deja de contar (el marcaje original se conserva) y el estado se calcula con el horario
  del empleado, igual que en el terminal. Si la salida corregida es más de 2 h tarde, la
  entrada del día queda como falta.
- Para deshacerla, elimina el registro de *Corrección*: el día vuelve a calcularse con los
  marcajes del terminal.
- Cada corrección y cada eliminación queda en la bitácora `correccion_asistencia` (quién, cuándo,
  qué había antes y el motivo). En el PDF las corregidas se marcan con **(C)** y en Excel con
  Origen *Corrección*.
- No se permiten fechas futuras ni fechas posteriores a la baja del empleado.


- **Generar Reporte PDF**: elige fechas y, opcionalmente, un empleado. Sale en hoja horizontal
  con el encabezado institucional.
- **Exportar a Excel**: mismos filtros; descarga un `.xlsx` con fechas y horas reales de Excel,
  el estado coloreado, filtros y encabezado fijo.
- Sin fechas, ambos reportes toman el año en curso.
- Los **días inhábiles** del periodo (catálogo de *Días inhábiles*) aparecen intercalados por
  fecha como una fila azul claro con su descripción, y el encabezado indica cuántos hay. En
  Excel se pueden filtrar con *Estado = INHÁBIL*.

### Empleados

- **Agregar Empleado**: alta manual.
- **Importar desde Hikvision**: trae a las personas registradas en el terminal (ver
  [HIKVISION.md](HIKVISION.md#dar-de-alta-al-personal)). Anota las contraseñas temporales que
  aparecen al terminar; no se vuelven a mostrar.
- **Importar CSV**: alta en lote desde un archivo; hay una plantilla para descargar.
- **Editar** / **Dar de baja**: por empleado (ver [Bajas](#bajas-de-personal)).
- **Recalcular**: por empleado, solo en casos extraordinarios (ver
  [Recalcular asistencias](#recalcular-asistencias)).

**Edición masiva** — para cambiar cargo, dirección u horario a muchos a la vez:

1. Marca las casillas de la primera columna. Para seleccionar rápido, escribe en el buscador
   (por ejemplo el cargo provisional) y pulsa **Seleccionar todos los de la búsqueda**. La
   casilla del encabezado marca los de la página actual.
2. La selección se conserva al cambiar de página o de búsqueda. **Quitar selección** la limpia.
3. Pulsa **Editar seleccionados (N)**, elige solo lo que quieras cambiar (lo demás queda en
   *No cambiar*) y **Aplicar cambios**.
4. Un cambio de horario aplica desde ese momento; lo ya registrado se conserva. Si el horario
   anterior se asignó **por error**, usa [Recalcular](#recalcular-asistencias) en cada empleado.

#### Bajas de personal

Cuando un colaborador deja de laborar, usa **Dar de baja** en lugar de eliminarlo:

1. Indica la **fecha de baja** (su último día laborado) y, si quieres, el **motivo**.
2. Sus asistencias y justificaciones **se conservan** y siguen en los reportes PDF y Excel
   (en el filtro de empleado aparece con la marca *(baja)*).
3. Ya **no puede iniciar sesión** ni checar en la web, el terminal deja de generarle
   asistencias después de esa fecha y el dashboard deja de contarle faltas.
4. Bórralo también del terminal Hikvision para que no siga pudiendo pasar.

**Ver bajas (N)** muestra a los dados de baja con su fecha y motivo. Desde ahí se puede
**Reactivar** (si fue un error o regresa a laborar) o **Eliminar definitivamente**, que borra
al empleado **y todo su historial** y no se puede deshacer. Solo se puede eliminar
definitivamente a alguien que ya esté dado de baja, y nadie puede darse de baja a sí mismo.

#### Recalcular asistencias

Un cambio de horario se respalda con un documento firmado y aplica **desde la firma o
notificación**: lo registrado antes sigue siendo válido con el horario anterior. Por eso el
sistema nunca recalcula solo.

En casos extraordinarios (por ejemplo, un horario asignado por error) usa **Recalcular** en la
fila del empleado:

1. Elige el rango **Desde** / **Hasta** (sin fechas futuras, máximo un año).
2. Escribe el **motivo** (por ejemplo el número de oficio).
3. Marca la casilla de confirmación y pulsa **Recalcular**.

Los estados (a tiempo, retardo, falta, salida temprana…) de esas fechas se vuelven a calcular
con el horario **actual** del empleado, tanto los del terminal como los del checado web. Las
fechas fuera del rango y los días posteriores a una baja no se tocan. Cada recálculo queda en
una bitácora con quién lo hizo, el rango, el horario usado y el motivo.

### Organigrama

Catálogos de **cargos** y **direcciones** (y **subsecretarías**, solo si el sistema está
configurado para usarlas). El sistema no deja eliminar un cargo, una dirección o un horario que
tenga empleados asignados: primero hay que reasignarlos (la edición masiva sirve para eso).

### Horarios

Cada horario tiene hora de entrada y de salida, **tolerancia** y **límite de retardo**, ambos en
minutos contados desde la hora de entrada. Debajo del formulario aparece un resumen de las
franjas, por ejemplo con entrada 07:40, tolerancia 90 y límite 100:

> **A tiempo:** hasta las 9:10 · **Retardo:** de 9:11 a 9:20 · **Falta:** después de las 9:20

No hay tope de minutos; solo se exige que el retardo termine después de la tolerancia y antes
de la hora de salida.

Modificar un horario **no** cambia las asistencias ya registradas: aplica desde ese momento.

### Justificaciones

Registran permisos con documento: **empleado**, **qué se justifica** (entrada, salida o día
completo), **motivo** (permiso personal, incapacidad médica, comisión oficial, vacaciones u
otro), **rango de fechas** y observaciones.

**Justificación masiva**: cuando por un evento o actividad varias personas entran tarde, salen
temprano o no asisten, elige **Varios empleados** en el formulario. Puedes filtrar por dirección,
buscar por nombre y marcar a todos los visibles de una vez. Se crea una justificación por cada
empleado marcado, todas con el mismo motivo, fechas y observaciones. En la tabla aparecen con la
etiqueta *Lote* y el botón **Eliminar lote** borra todas las de esa captura si hubo un error.

Se reflejan en el **Dashboard** como *Justificado*. Los reportes PDF/Excel muestran el registro
tal como se checó.

### Días inhábiles

Festivos, asuetos o cierres. Marca **Se repite cada año** para fechas fijas (1 de enero,
25 de diciembre…). En esos días el dashboard no cuenta faltas.

## Estados de asistencia

| Estado | Entrada | Salida |
|---|---|---|
| **A tiempo** | Hasta la hora de entrada + tolerancia | — |
| **Retardo** | Después de la tolerancia, hasta el límite de retardo | — |
| **Falta** | Después del límite de retardo | Más de 2 h después de la hora de salida (también marca la entrada como falta) |
| **Normal** | — | Desde 15 min antes de la hora de salida hasta 2 h después |
| **Salida temprana** | — | Más de 15 min antes de la hora de salida (solo desde el terminal) |

## Preguntas frecuentes

**Un empleado marcó en el terminal y no aparece.** Revisa que su *número de empleado* en el
terminal sea igual a su *NoEmpleado* en el sistema y que tenga horario asignado.

**Solo hay un marcaje en la tarde y aparece como entrada con falta.** El primer marcaje del día
se toma como entrada. Si checó en la mañana y el terminal no lo registró, usa
[Corregir entrada/salida](#corregir-entradasalida) con la hora real de entrada: el marcaje de
la tarde pasa a ser la salida. Si de verdad no checó, registra una justificación de entrada.

**Cambié el horario de alguien y sus faltas anteriores siguen igual.** Es lo esperado: el cambio
aplica desde ese momento. Si el horario anterior fue un error, asigna el correcto y usa
[Recalcular](#recalcular-asistencias) con el rango afectado.
