# Vista de estudiante: respuestas de las APIs

La vista (`templates/student_view.mustache`) hace tres peticiones a Moodle.
Solo las de conexiones salen de la API de informes. Las medias de la clase
y el gráfico salen del log de Moodle.

| Cuándo | Petición del navegador | Origen de los datos |
| --- | --- | --- |
| Al cargar, si las tarjetas están caducadas | `GET conexiones.php?id&userid&refresh=1&sesskey` | `POST /Informes/GetInformeConexionesAlumno`, tipo 1 y tipo 2. La tarjeta muestra solo el porcentaje |
| Al cargar la comparación y el gráfico | `GET student_extras.php?id&sesskey` | `logstore_standard_log` y finalización de Moodle |

La vista de estudiante y la tabla del profesor piden solo ese informe.
Ninguna de las dos muestra el detalle de sesiones.

`GetVisionadoDirectoAlumno` y `GetVisionadoDiferidoAlumno` no se llaman en
esta vista. Siguen en `conexiones_client::fetch_visionado()` por si
`conexiones.php` recibe `visionado=1` y `tipo=1` o `tipo=2`.

El OAuth y las URL base salen de `block_zoom_udima` cuando `reusezoomapi`
no es `0`. Si no, salen de los ajustes del propio informe. El cuerpo es JSON
con `Authorization: Bearer`. Un HTTP 4xx termina el intento. Un HTTP 5xx o
un fallo de conexión prueba la siguiente URL base.

## Cuerpo de `GetInformeConexionesAlumno`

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

La tarjeta de directo pide el tipo 1. La de grabación pide el tipo 2. Cada
tipo se guarda 15 minutos en la caché MUC `conexiones`, con clave
`{courseid}_{userid}_{tipo}_v15`. `refresh=1` salta esa caché. La tarjeta
enseña solo el porcentaje que viene en `PorcentajeDirecto` o
`PorcentajeDiferido`.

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

Una asistencia sin `Inicio`, sin duración de clase y sin título no se lista si el tiempo es cero. Si trae tiempo, se lista sola y la vista pinta solo la barra de ese lado, llena, porque no hay duración de clase. El detalle une el tipo 1 y el tipo 2 por `Dia` + `Inicio`. Una clase que solo está en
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
      "classlabel": "1h 4m"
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
| `classlabel` | Duración total | `DuracionReal`, o `ValorClase` si no hay duración real. Si los dos tipos traen una, se queda la primera que no sea cero (el tipo 1 va antes) |
| `livelabel` / `live` | Has asistido … en directo. `live` es el numerador de la barra azul | `TiempoZoom` tal cual, o `PorcentajeVisionado` tal cual. Si no viene ninguno, `0` |
| `delayedlabel` / `delayed` | Has visto … en diferido. `delayed` es el numerador de la barra verde | `TiempoVimeo` tal cual, o `PorcentajeVisionado` tal cual. Si no viene ninguno, `0` |
| `recordingvalid` | «Grabación no válida» cuando es `false` | `GrabacionValida`. Si los dos tipos lo traen, se queda el del tipo 2 |
| `future` | Bloque «Sesiones por realizar» y la pastilla «Próximamente» | `Futura` |
| `classseconds` | No se escribe. Es la duración real, la misma que `classlabel` | `DuracionReal`, o `ValorClase` si la clase no se ha impartido |
| `planseconds` | No se escribe. Es el 100 % de las dos barras | `ValorClase`. Si no viene, la barra usa `classseconds` |
| `scheduled` | No se usa en esta respuesta. Queda en `0` | Solo lo rellena el visionado, que esta vista no llama |
| `end` | No se pinta | `Fin` |

La barra es el tiempo del alumno partido por `planseconds` (`ValorClase`),
con tope en 100 %. En el 07/10 de Pedro, 1 h 30 min sobre 1 h 30 min llena
la barra, y «Duración total» sigue en 1 h 48 min. Sin `ValorClase` la barra
usa `classseconds`. Sin ninguna de las dos no crece. El orden de las filas es
la fecha y hora programadas, de más antigua a más nueva.

Si las dos llamadas fallan:

```json
{ "ok": false, "rows": [], "error": "HTTP 401" }
```

La vista enseña el texto de error y no las filas. Si solo falla un tipo,
`ok` sigue en `true` y el lado que falta queda a cero.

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
