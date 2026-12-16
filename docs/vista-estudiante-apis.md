# Vista de estudiante: respuestas de las APIs

La vista (`templates/student_view.mustache`) hace hasta cuatro peticiones a
Moodle. Solo las de conexiones salen de la API de informes, y todas van a
`POST /Informes/GetInformeAsistenciaAlumno`. Las medias de la clase y el
gráfico salen del log de Moodle.

| Cuándo | Petición del navegador | Origen de los datos |
| --- | --- | --- |
| Al cargar, si las tarjetas están caducadas | `GET conexiones.php?id&userid&refresh=1&sesskey` | Una sola llamada a `POST /Informes/GetInformeAsistenciaAlumno`, **sin** `Tipo`. La respuesta trae juntas las sesiones en directo y las grabaciones |
| Al abrir «Sesiones → Detalle», solo si no hay clases guardadas ni un refresco en curso | `GET conexiones.php?id&userid&visionado=1&sesskey` | La misma respuesta sin `Tipo`, de la caché MUC mientras duren 15 min. Si la caché está vacía, la pide otra vez |
| Al cargar la comparación y el gráfico | `GET student_extras.php?id&sesskey` | `logstore_standard_log` y finalización de Moodle |

La vista de estudiante, la tabla del profesor, su detalle de alumno y la
tarea programada piden solo ese informe. Ningún camino de las vistas llama a
`GetInformeConexionesAlumno`, `…General`, `…Detalle`, `GetVisionadoDirectoAlumno`
ni `GetVisionadoDiferidoAlumno`. `conexiones.php` ya no acepta `cards` ni `tipo`:
`visionado=1` siempre devuelve la lista de clases con el directo y la
grabación de cada una, sacada de esa única respuesta.
El código antiguo sigue en `conexiones_client` sin que nadie lo llame
(`fetch_visionado()`, `summarise_visionado()`, `merge_session_rows()`,
`apply_class_durations()`, `include_future_sessions()`, `post_many()` y las
constantes `PATH_INFORME`, `PATH_GENERAL` y `PATH_DETALLE`).

### Dónde se ve el detalle

- **Estudiante:** tarjeta «Sesiones», botón «Detalle». Pinta las clases que
  guardó el último refresco (columnas `liverows` y `delayedrows` de
  `report_courseradar_conex`, ya unidas por clase). Con el refresco de las
  tarjetas llegan en la misma respuesta (`data.sessions`), sin otra llamada.
- **Profesor:** al abrir la fila de un alumno, pestaña «Sesiones». Pide
  `conexiones.php?visionado=1` para ese alumno. Esa petición reutiliza las
  respuestas que el refresco de la tabla dejó en la caché MUC, así que no
  repite las llamadas a la API mientras duren los 15 minutos. Cuando el
  refresco de esa fila termina con la fila abierta, la lista se vuelve a pintar.

Los dos usan el mismo pintado (`templates/sessions_list.mustache`,
`window.crSessions.render()`), con las clases «Sesiones realizadas», «Sesiones
por realizar» y «Grabación no válida». La plantilla cambia según quién la
incluye:

- La vista de estudiante la incluye sin contexto: mantiene las barras de cada
  sesión y **no** muestra la asignatura ni el profesor.
- La vista de profesor (`index.php`) la incluye con `teacher = true`: deja
  solo el detalle por escrito, sin barras, y muestra la asignatura y el
  profesor de cada sesión.

El OAuth y las URL base salen de `block_zoom_udima` cuando `reusezoomapi`
no es `0`. Si no, salen de los ajustes del propio informe. El cuerpo es JSON
con `Authorization: Bearer`. Un HTTP 4xx termina el intento. Un HTTP 5xx o
un fallo de conexión prueba la siguiente URL base.

## Cuerpo de `GetInformeConexionesAlumno` (ya no se llama)

Esta sección y las de «Respuesta del informe» describen el informe antiguo.
Se conservan porque el parser sigue aceptando sus nombres como alternativa y
por si CEF lo retira. Ninguna vista lo pide.

```json
{
  "Origen": "udima",
  "AlumnoId": "nombre.apellido",
  "Tipo": 1,
  "Rol": "alumno",
  "AulaMoodle": "2026-27_10390_35891_50580"
}
```

| Campo | Valor |
| --- | --- |
| `Origen` | `udima` o `cef`, según el campus de Zoom UDIMA |
| `AlumnoId` | En UDIMA, `username`. En CEF, `idnumber` |
| `Tipo` | `1` directo (Zoom). `2` diferido (Vimeo) |
| `Rol` | Siempre `alumno` |
| `AulaMoodle` | `course.idnumber`. Si está vacío, `course.shortname` |

Con este informe, la tarjeta de directo pedía el tipo 1 y la de grabación el
tipo 2. Cada tipo se guardaba 15 minutos en la caché MUC `conexiones`, con
clave `{courseid}_{userid}_{tipo}_v15`. `refresh=1` salta esa caché. La tarjeta
enseña solo el porcentaje que viene en `PorcentajeDirecto` o
`PorcentajeDiferido`.

## Endpoint nuevo: `GetInformeAsistenciaAlumno`

Desde la versión 1.13.0-dev las dos tarjetas salen de
`POST /Informes/GetInformeAsistenciaAlumno`. Desde el 15 dic 2026 se llama
**una sola vez y sin el campo `Tipo`**: según CEF, así devuelve juntas las
sesiones en directo y las grabaciones. Antes se hacían dos llamadas, con
`Tipo` 1 (directo) y `Tipo` 2 (grabaciones). No hay ajuste para elegirlo.

El 15 dic 2026 se probó en Dev sin `Tipo` y funciona: la respuesta trae en
`General` los totales del directo y de las grabaciones, y cada clase trae los
dos porcentajes (ver «Respuesta sin Tipo»).

`fetch_tipo()` pide este informe si el que llama no indica otra ruta, y
`fetch_cards()` y `fetch_sessions()` también. Las rutas antiguas
(`PATH_INFORME`, `PATH_GENERAL`, `PATH_DETALLE`) solo salen si un código nuevo
las nombra a propósito.

Mismo token y mismas URL base que el resto de Informes. Para probarlo en
Dev: `reusezoomapi = 0` y, en el propio informe, la URL base
`https://desapicef.cef.es` con sus credenciales OAuth.

### Cuerpo

Igual que el de conexiones, **sin `Rol` y sin `Tipo`**. Se hace una sola
llamada para el directo y las grabaciones:

```json
{
  "Origen": "udima",
  "AlumnoId": "nombre.apellido",
  "AulaMoodle": "2026-27_10069_29491_16694"
}
```

`Origen`, `AlumnoId` y `AulaMoodle` se calculan igual que antes. La caché
MUC `conexiones` guarda esta respuesta con la clave
`{courseid}_{userid}_asistencia_v2`, así que no se mezcla con las
respuestas del informe de conexiones (`_v15`) ni con las antiguas respuestas
por tipo (`{tipo}_asistencia_v1`). La misma entrada sirve a las tarjetas, a la
tabla, a la tarea y al detalle de clases de las dos vistas.

### Respuesta sin Tipo

La respuesta real de Dev sin `Tipo` (15 dic 2026) tiene esta forma. Es un
`General` con los totales de los dos lados y una lista `Clases` en la que cada
clase trae los dos porcentajes:

```json
{
  "correcto": true,
  "resultado": 1,
  "datosInforme": {
    "General": {
      "AlumnoId": "nombre.apellido",
      "Curso": "Grado",
      "CursoId": "-34",
      "FechaActualizacion": "15/12/2026",
      "HorasClaseDirecto": "14h 36'",
      "HorasDirecto": "0h 0'",
      "PorcentajeDirecto": "0%",
      "HorasClaseGrabacion": "14h 36'",
      "HorasGrabacion": "0h 0'",
      "PorcentajeGrabacion": "0%"
    },
    "Clases": [
      {
        "Dia": "01/10/2026",
        "Inicio": "13:30",
        "Fin": "15:00",
        "Profesor": "Nombre Del Profesor",
        "Asignatura": "Lengua Española",
        "ValorClase": "1h 20'",
        "PorcentajeDirecto": "0%",
        "PorcentajeGrabacion": "0%",
        "GrabacionDisponible": true,
        "Futura": false
      }
    ]
  }
}
```

| Campo | Lado | Cómo se usa |
| --- | --- | --- |
| `General.HorasDirecto` | Directo | Total del alumno de la tarjeta «En directo». Un `0h 0'` es un cero real |
| `General.PorcentajeDirecto` | Directo | Porcentaje de esa tarjeta |
| `General.HorasClaseDirecto` | Directo | Horas de directo programadas. Nunca es tiempo del alumno |
| `General.HorasGrabacion`, `PorcentajeGrabacion`, `HorasClaseGrabacion` | Grabaciones | Como antes |
| `Clases[].PorcentajeDirecto` | Directo | Porcentaje de `ValorClase` en directo |
| `Clases[].PorcentajeGrabacion` | Grabaciones | Porcentaje de `ValorClase` en la grabación |
| `Clases[].GrabacionDisponible` | Grabaciones | Como `GrabacionValida`: `false` muestra «Grabación no válida». Si vienen los dos, manda `GrabacionValida` |
| `General.FechaActualizacion` | — | No se lee |

Por si la respuesta cambia, `split_asistencia()` también separa estas formas:

| Forma | Cómo se separa |
| --- | --- |
| Dos bloques, por ejemplo `datosInforme.Directo` y `datosInforme.Grabaciones` (también `Diferido`, `Grabacion`, `Zoom`, `Vimeo`), o una lista de dos informes con `Tipo` | Cada bloque va a su lado |
| Un `General` con los totales de los dos lados | Por nombre. Directo: `PorcentajeDirecto`, `HorasZoom`, `HorasDirecto`… Grabaciones: `PorcentajeGrabacion`, `PorcentajeDiferido`, `HorasGrabacion`, `HorasVimeo`… Los campos del otro lado se quitan antes de leer cada tarjeta |
| Clases con los campos de los dos lados, o con objetos `Directo` / `Grabacion` dentro | Cada clase da una fila de directo y otra de grabación |
| Clases repetidas, cada una con `Tipo` 1 o 2 (o `"Directo"` / `"Grabacion"`) | Cada clase va al lado que dice su `Tipo` |
| Clase sin ninguna marca de lado (por ejemplo, una futura) | Sale en los dos lados y se junta en una sola fila |
| Respuesta con la forma del tipo 2 (`PorcentajeGrabacion`) y nada de directo | Las grabaciones se leen como antes. El directo queda vacío, sin copiar las cifras de las grabaciones |

`GrabacionValida` y `GrabacionDisponible` cuentan como campos de grabaciones.

### Respuesta con Tipo 2 (ejemplo de CEF)

```json
{
  "correcto": true,
  "resultado": 1,
  "datosInforme": {
    "General": {
      "Alumno": "Nombre Apellido Apellido",
      "AlumnoId": "nombre.apellido",
      "Curso": "Grado en Magisterio de Educación Primaria",
      "CursoId": "-34",
      "HorasClaseGrabacion": "14h 36'",
      "HorasGrabacion": "7h 52'",
      "PorcentajeGrabacion": "56%"
    },
    "Clases": [
      {
        "Dia": "01/10/2026",
        "Inicio": "13:30",
        "Fin": "15:00",
        "Profesor": "Nombre Del Profesor",
        "Asignatura": "Lengua Española",
        "ValorClase": "1h 20'",
        "PorcentajeGrabacion": "94%",
        "GrabacionValida": true,
        "Futura": false
      },
      {
        "Dia": "17/12/2026",
        "Inicio": "13:30",
        "Fin": "15:00",
        "Profesor": "Nombre Del Profesor",
        "Asignatura": "Lengua Española",
        "ValorClase": "1h 30'",
        "PorcentajeGrabacion": "0%",
        "Futura": true
      }
    ]
  }
}
```

El ejemplo es la respuesta con `Tipo` 2. Si llegan los nombres del informe de
directo (`PorcentajeDirecto`, `HorasZoom`, `HorasTelepresencia`,
`Asistencias`, `PorcentajeVisionado`), el parser también los usa.

El parser es el mismo. Lo que cambia son los nombres:

| Campo nuevo | Equivale a | Cómo se usa |
| --- | --- | --- |
| `Clases[]` | `Asistencias[]` | Si vienen las dos, gana `Asistencias` |
| `General.HorasGrabacion` | `General.HorasVimeo` / `HorasZoom` | Total del alumno de la tarjeta. En el tipo 2, `HorasVimeo` va primero si viniera. En el tipo 1 se usa si no vienen `HorasZoom` ni `Horas` |
| `General.PorcentajeGrabacion` | `General.PorcentajeDiferido` / `PorcentajeDirecto` | Porcentaje de la tarjeta. En el tipo 2, `PorcentajeDiferido` va primero si viniera. En el tipo 1, `PorcentajeDirecto` va primero |
| `Clases[].PorcentajeGrabacion` | `Asistencias[].PorcentajeVisionado` | Porcentaje de `ValorClase`. `PorcentajeVisionado` va primero si viniera |
| `General.HorasClaseGrabacion` | `General.HorasTelepresencia` | Duración programada. Nunca es tiempo del alumno y no se pinta |
| `Clases[].Profesor`, `Asignatura` | — | Se guardan en la respuesta. Solo se pintan en la vista de profesor |
| `General.Alumno`, `AlumnoId`, `Curso`, `CursoId` | — | No se leen |

Siguen igual `Dia`, `Inicio`, `Fin`, `ValorClase`, `GrabacionValida` y
`Futura`. Una clase futura no trae `GrabacionValida`. Su `0%` se enseña tal
cual. `correcto` y `resultado` tampoco se leen en este informe. Un HTTP 4xx
termina el intento y un 5xx prueba la siguiente URL base, como antes.

Dudas abiertas con CEF: qué forma tiene la respuesta sin `Tipo` y con qué
nombres distingue el directo de las grabaciones, qué otros valores de `Tipo`
hay, cómo se calcula `PorcentajeGrabacion` del total (en el ejemplo, 7h 52' de
14h 36' son 54 %, no 56 %), si cuentan las pausas y qué es un `CursoId`
negativo.

## Respuesta del informe

El PHP acepta el objeto suelto o envuelto. Si existe `datosInforme`,
trabaja dentro de él. `correcto` no se lee.

Hay tres formas vivas. El parser usa la primera que encaje, así que conviven.

### Forma actual

El tiempo del alumno ya no llega como duración. Cada asistencia trae
`PorcentajeVisionado` sobre `ValorClase`. No vienen `DuracionReal`,
`TiempoZoom` ni `TiempoVimeo`. `Sesion` puede faltar. Una clase futura no
trae `PorcentajeVisionado` ni `GrabacionValida`.

El ejemplo es el tipo 2. El tipo 1 usa el mismo esqueleto: en `General`
llegan `HorasZoom` y `PorcentajeDirecto`, y `PorcentajeVisionado` es la
asistencia en directo de esa llamada.

```json
{
  "correcto": true,
  "datosInforme": {
    "General": {
      "Tipo": 2,
      "HorasTelepresencia": "33h 36'",
      "HorasVimeo": "4h 7'",
      "PorcentajeDiferido": "12.29%"
    },
    "Asistencias": [
      {
        "Dia": "30/09/2026",
        "Sesion": "1",
        "Inicio": "16:30",
        "Fin": "18:00",
        "ValorClase": "1h 4'",
        "PorcentajeVisionado": "99.97%",
        "GrabacionValida": true,
        "Futura": false
      },
      {
        "Dia": "01/10/2026",
        "Inicio": "12:00",
        "Fin": "13:30",
        "ValorClase": "1h 13'",
        "PorcentajeVisionado": "0%",
        "GrabacionValida": true,
        "Futura": false
      },
      {
        "Dia": "25/11/2026",
        "Inicio": "16:30",
        "Fin": "18:00",
        "ValorClase": "1h 30'",
        "Futura": true
      }
    ],
    "Conexiones": []
  }
}
```

`HorasVimeo` (4 h 7 min) es la suma de `ValorClase` por `PorcentajeVisionado`.
Un 0 % es un cero real. `GrabacionValida: false` no anula ese porcentaje:
el detalle avisa de que la grabación no es válida. `Profesor`, `Curso`,
`Alumno` y `DNI` no se pintan.

### Forma con tiempos

Sigue apareciendo. Tipo 1 trae `TiempoZoom`. Tipo 2 trae `TiempoVimeo`.
`DuracionReal` es lo que duró la clase y `ValorClase` lo programado.

```json
{
  "correcto": true,
  "datosInforme": {
    "General": {
      "HorasTelepresencia": "18h 0'",
      "HorasZoom": "0h 18'",
      "PorcentajeDirecto": "1.69%"
    },
    "Asistencias": [
      {
        "Dia": "23/09/2026",
        "Sesion": "1",
        "Inicio": "19:00",
        "Fin": "20:30",
        "ValorClase": "1h 30'",
        "DuracionReal": "1h 44'",
        "TiempoZoom": "0h 18'",
        "Futura": false
      },
      {
        "Dia": "04/11/2026",
        "Inicio": "19:00",
        "Fin": "20:30",
        "ValorClase": "1h 30'",
        "Futura": true
      }
    ],
    "Conexiones": [
      { "TiempoZoom": "9h 0'", "TiempoParcial": "9h 0'", "Cuenta": true }
    ]
  }
}
```

Tipo 2: el mismo esqueleto. En `General` llegan `HorasVimeo` y
`PorcentajeDiferido`. En cada asistencia, el tiempo del alumno es
`TiempoVimeo`. Si ese tiempo es mayor que cero, gana a `PorcentajeVisionado`.

### Forma anterior

Sigue apareciendo en algunos hosts. No trae `HorasZoom`, `TiempoZoom`,
`ValorClase` ni `Futura`.

```json
{
  "datosInforme": {
    "General": {
      "Horas": "2h 40'",
      "HorasVimeo": "0h 0'",
      "HorasTelepresencia": "18h 0'",
      "PorcentajeDirecto": "75%",
      "Duracion": 0
    },
    "Asistencias": [
      {
        "Dia": "10/03/2026",
        "Inicio": "15:59",
        "Fin": "16:54",
        "TiempoTotal": "55 minutos y 7 segundos",
        "DuracionReal": "1h 3'"
      }
    ],
    "Conexiones": []
  }
}
```

En el tipo 2 de esta forma el total está en `HorasVimeo` y el tiempo de
cada clase en `TiempoVimeo` o `TiempoTotal`.

### Qué campo pinta cada cosa

Los textos de duración llegan como `"1h 44'"`, `"0h 0'"`, `HH:MM:SS`
(`"00:51:34"`) o `"55 minutos y 7 segundos"`. Un `"0h 0'"` es un cero
real: la tarjeta se queda en `0` y no se sustituye por el número de filas.

| Campo | Dónde se usa |
| --- | --- |
| `General.HorasZoom` | Total de la tarjeta «En directo» (tipo 1, forma actual) |
| `General.Horas` | El mismo total cuando la respuesta es la forma anterior. Si vale más de cero, gana a `HorasVimeo` |
| `General.PorcentajeDirecto` | Porcentaje de esa tarjeta. Se muestra tal cual, detrás del tiempo: `18m · 1.69%` |
| `General.HorasVimeo` | Total de la tarjeta «Grabación» (tipo 2) |
| `General.PorcentajeDiferido` | Porcentaje de esa tarjeta |
| `General.HorasGrabacion` | Total de la tarjeta con el informe de asistencia. En directo, si no vienen `HorasZoom` ni `Horas` |
| `General.PorcentajeGrabacion` | Porcentaje de la tarjeta con el informe de asistencia. En directo, si no viene `PorcentajeDirecto` |
| `General.HorasClaseGrabacion` | No se muestra. Es el tiempo planificado, como `HorasTelepresencia` |
| `Clases[]` | Lista de clases del informe de asistencia. Se lee como `Asistencias[]`, y `Asistencias` gana si vienen las dos |
| `Clases[].PorcentajeGrabacion` | Igual que `PorcentajeVisionado` (porcentaje de `ValorClase`). `PorcentajeVisionado` va primero |
| `General.HorasTelepresencia` | No se muestra. Es el tiempo planificado del aula |
| `General.Duracion` | No se muestra. Suele llegar a `0` |
| `Asistencias[].PorcentajeVisionado` | Tiempo del alumno cuando no hay una duración con valor. Es un porcentaje de `ValorClase` |
| `Asistencias[].TiempoZoom` | «Has asistido … en directo» de esa clase, si viene y es mayor que cero |
| `Asistencias[].TiempoVimeo` | «Has visto … en diferido» de esa clase, si viene y es mayor que cero |
| `Asistencias[].TiempoTotal` | Tiempo del alumno solo si no hay `TiempoZoom` ni `TiempoVimeo` con valor |
| `Asistencias[].DuracionReal` | «Duración total» de la clase ya realizada. La forma actual no lo envía |
| `Asistencias[].ValorClase` | «Duración total» cuando no hay `DuracionReal`. También es el 100 % de la barra |
| `Asistencias[].GrabacionValida` | `false` muestra «Grabación no válida». No cambia el tiempo |
| `Asistencias[].Futura` | `true` pasa la fila a «Sesiones por realizar» y muestra «Próximamente» |
| `Asistencias[].Dia` | Fecha de la fila (`30/09/2026`) |
| `Asistencias[].Inicio` / `Fin` | Hora de inicio en la misma línea (`a las 19:00`). `Fin` se guarda y no se pinta |
| `Asistencias[].Sesion` | Título interno. La vista de alumno no lo pinta |
| `Conexiones` | No se usa cuando `Asistencias` trae filas |

Orden del tiempo del alumno: el primer campo de duración que supere cero
(`TiempoZoom`, `TiempoTotal`, `TiempoVimeo`, `TiempoParcial`, `HorasZoom`,
`Horas`, `HorasVimeo`, `Duracion`). Si ninguno viene, `PorcentajeVisionado`
por `ValorClase`, con tope en `ValorClase`. Un valor a menos de 2 segundos
de un minuto entero se redondea a ese minuto, para que un 99,97 % de 1 h 4 min
se lea como 1 h 4 min. `DuracionReal`, `ValorClase` y `HorasTelepresencia`
no son tiempo del alumno por sí solos. `Inicio` y `Fin` son relojes.

El total de la tarjeta es el mayor entre `General` y la suma de las
asistencias. Si las filas suman más, gana esa suma.

## JSON que recibe la vista

### Tarjetas: `conexiones.php?refresh=1`

```json
{
  "live": {
    "ok": true,
    "label": "18m · 1.69%",
    "seconds": 1080,
    "rows": [],
    "error": "",
    "request": null
  },
  "delayed": {
    "ok": true,
    "label": "2h 34m · 14.33%",
    "seconds": 9240,
    "rows": [],
    "error": "",
    "request": null
  },
  "timefetched": 1762000000,
  "stale": false,
  "table": true
}
```

La plantilla solo pinta `live.label` y `delayed.label`. El tiempo va en
grande y el porcentaje debajo. Esos dos textos también quedan en
`report_courseradar_conex` (`livelabel`, `delayedlabel`) durante 15 minutos.
Una purga de cachés de Moodle no los borra.

`rows` aquí es el desglose de un solo tipo, antes de unir directo y
grabación. Cada elemento tiene `when`, `start`, `end`, `seconds`,
`duration`, `classseconds`, `classduration` y `future`. La vista de alumno
no pinta estas filas: el detalle pide el otro endpoint.

Si todavía no hay fila guardada, `label` es `…`.

### Detalle: `conexiones.php?visionado=1`

Una asistencia sin `Inicio`, sin duración de clase y sin título no se lista si el tiempo es cero. Si trae tiempo, se lista sola y la vista pinta solo la barra de ese lado, llena, porque no hay duración de clase. El detalle une el directo y la grabación por `Dia` + `Inicio`. Una clase que solo está en
un tipo conserva un `0` en el otro. La misma clase futura en los dos tipos
sale una vez. Si un tipo dice `Futura` y el otro no, se queda como realizada.

```json
{
  "ok": true,
  "rows": [
    {
      "when": "30/09/2026",
      "start": "16:30",
      "end": "18:00",
      "live": 0,
      "delayed": 3840,
      "scheduled": 0,
      "future": false,
      "classseconds": 3840,
      "planseconds": 5400,
      "livelabel": "0",
      "delayedlabel": "1h 4m",
      "classlabel": "1h 4m",
      "subject": "Lengua Española",
      "teacher": "Nombre Del Profesor"
    },
    {
      "when": "05/11/2026",
      "start": "12:00",
      "end": "",
      "live": 0,
      "delayed": 0,
      "scheduled": 0,
      "future": true,
      "classseconds": 5400,
      "livelabel": "0",
      "delayedlabel": "0",
      "classlabel": "1h 30m"
    }
  ],
  "error": ""
}
```

| Campo devuelto | En pantalla | Sale de |
| --- | --- | --- |
| `when` + `start` | `30/09/2026 a las 16:30` | `Dia` e `Inicio` |
| `classlabel` | Duración total | `DuracionReal`, o `ValorClase` si no hay duración real (el informe de asistencia solo manda `ValorClase`). Si los dos tipos traen una, se queda la primera que no sea cero (el tipo 1 va antes) |
| `livelabel` / `live` | Has asistido … en directo. `live` es el numerador de la barra azul | `TiempoZoom` tal cual, o `PorcentajeGrabacion` / `PorcentajeVisionado` tal cual. Si no viene ninguno, `0`. La vista muestra solo el porcentaje, sin el tiempo calculado: «Has asistido un 50% en directo». Un valor vacío o `0` se muestra como `0%` |
| `delayedlabel` / `delayed` | Has visto … en diferido. `delayed` es el numerador de la barra verde | `TiempoVimeo` tal cual, o `PorcentajeGrabacion` / `PorcentajeVisionado` tal cual. Si no viene ninguno, `0`. La vista muestra solo el porcentaje, sin el tiempo calculado: «Has visto un 94% en diferido». Un valor vacío o `0` se muestra como `0%` |
| `subject` | «Asignatura: …» bajo la fecha, solo en la vista de profesor | `Asignatura`. Se queda la primera que no esté vacía (tipo 1 antes) |
| `teacher` | «Profesor: …» bajo la fecha, solo en la vista de profesor | `Profesor`. Igual que `subject` |
| `recordingvalid` | «Grabación no válida» cuando es `false` | `GrabacionValida`, o `GrabacionDisponible` si no viene `GrabacionValida`. Si los dos tipos lo traen, se queda el del tipo 2 |
| `future` | Bloque «Sesiones por realizar» y la pastilla «Próximamente» | `Futura` |
| `classseconds` | No se escribe. Es la duración real, la misma que `classlabel` | `DuracionReal`, o `ValorClase` si la clase no se ha impartido |
| `planseconds` | No se escribe. Es el 100 % de las dos barras | `ValorClase`. Si no viene, la barra usa `classseconds` |
| `scheduled` | No se usa en esta respuesta. Queda en `0` | Solo lo rellenaba el visionado antiguo, que ninguna vista llama |
| `end` | No se pinta | `Fin` |

El tiempo del alumno de cada clase es el porcentaje (`PorcentajeGrabacion` o
`PorcentajeVisionado`) por `ValorClase`, o por `DuracionReal` si la clase no
trae `ValorClase`. Un tiempo con nombre (`TiempoZoom`, `TiempoVimeo`…) gana al
porcentaje. La barra es ese tiempo partido por `planseconds` (`ValorClase`),
con tope en 100 %. En el 07/10 de Pedro, 1 h 30 min sobre 1 h 30 min llena
la barra, y «Duración total» sigue en 1 h 48 min. Sin `ValorClase` la barra
usa `classseconds`. Sin ninguna de las dos no crece. El orden de las filas es
la fecha y hora programadas, de más antigua a más nueva.

Si la llamada falla:

```json
{ "ok": false, "rows": [], "error": "HTTP 401" }
```

La vista enseña el texto de error y no las filas. Si solo falla un tipo (por
ejemplo, el directo, cuya respuesta todavía no se conoce), `ok` sigue en
`true` y el lado que falta queda a cero.

### Comparación y gráfico: `student_extras.php`

No llama a la API de informes.

```json
{
  "classscore": 58,
  "classcoverage": 55,
  "classcompletion": 41,
  "classdedication": "3h 10m",
  "classdedicationpct": 73,
  "dedicationpct": 100,
  "chartdata": {
    "labels": ["1 Nov"],
    "values": [4],
    "weekly": false
  }
}
```

`classscore`, `classcoverage` y `classcompletion` son enteros de 0 a 100.
`classdedication` es el texto de la media. `dedicationpct` y
`classdedicationpct` llegan solo si la comparación de tiempo está activa,
y redimensionan las dos barras entre sí.
`chartdata` es `null` cuando el alumno no tiene vistas de actividad.
Con un rango de más de 90 días, `weekly` pasa a `true` y cada punto es
una semana. Las cifras del propio alumno (puntuación, cobertura,
finalización, tiempo) ya vienen pintadas en el HTML y no salen de este JSON.
