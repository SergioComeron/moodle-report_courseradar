# AGENTS.md — report_courseradar

Guía corta para agentes (y personas) que trabajan en este plugin. CLAUDE.md apunta aquí.

## Qué es
Informe de UDIMA con la interacción de los alumnos con el curso (logs) y, con la API de CEF, las conexiones a sesiones en directo y grabaciones (vistas de profesor y de estudiante).

## Dónde vive
- Repo standalone en `~/moodles/plugins/report_courseradar` (GitHub SergioComeron/moodle-report_courseradar).
- Enlazado por symlink en `stable_405/moodle/report/courseradar` y `stable_502/moodle/public/report/courseradar`.
- En Moodle 5.x el código va bajo `public/` y `admin/cli` sigue en la raíz.
- Por el symlink, los endpoints web cargan `config.php` con `require_once(dirname($_SERVER['SCRIPT_FILENAME'], 3) . '/config.php');` (no con `__DIR__` ni `../../config.php`).

## Ramas
- Se trabaja en ramas sacadas de `dev` y se abre PR hacia `dev`. `main` es la rama por defecto y de release.
- Commits convencionales (`feat:`, `fix:`, `docs:`, `ci:`, `chore:`…): release-please los usa para la versión y el CHANGELOG.

## Lint
```bash
cd ~/moodles/plugins/report_courseradar
composer install                         # si falta vendor/
vendor/bin/phpcs --standard=phpcs.xml
vendor/bin/phpcbf --standard=phpcs.xml   # autocorrección
```

El CI usa codechecker con `--max-warnings 0`, más estricto que el local. `index.php` tiene un `// phpcs:disable` antes de la parte HTML/CSS/JS inline: el PHP de arriba tiene que quedar limpio.

## Tests
PHPUnit: `tests/lib_test.php` y `tests/hook/callbacks_test.php`.

```bash
# Moodle 5.2 (el init está bajo public/)
cd ~/moodles/stable_502/moodle
php public/admin/tool/phpunit/cli/init.php     # solo si cambia version.php o no aparece la testsuite
vendor/bin/phpunit --testsuite report_courseradar_testsuite
# Moodle 4.5
cd ~/moodles/stable_405/moodle
php admin/tool/phpunit/cli/init.php
vendor/bin/phpunit --testsuite report_courseradar_testsuite
```

Hook pre-push (`bash scripts/install-hooks.sh`): phpcs obligatorio y PHPUnit si encuentra un Moodle con PHPUnit (override de la raíz con variable de entorno, ver `scripts/pre-push`).

Purgar cachés tras cambiar cadenas, plantillas o callbacks: `php admin/cli/purge_caches.php` (en la raíz del Moodle).

## Compilar
No hay AMD ni build.

## Probar en un Moodle y sacar la prueba
- Moodle local: `~/moodles/stable_502/moodle` (5.2, como producción) y `~/moodles/stable_405/moodle` (4.5).
- Moodle de pruebas de UDIMA: des-aula y nuevo.udima.es (solo con VPN). Ahí despliega y prueba Sergio; los agentes no entran en servidores.
- **Cada PR lleva una prueba visible** en el apartado «Prueba» de la plantilla: la salida de PHPUnit (y de Behat si lo hay) y, si cambia la interfaz, una captura del Moodle de pruebas con el antes y el después. Que los tests pasen no basta.

## CI
`ci.yml`: push y PR hacia `main` y `dev`. phplint, phpcpd, codechecker `--max-warnings 0`, phpdoc, validate, savepoints y PHPUnit en 4.5 (PHP 8.1–8.3) y 5.2 (8.3–8.4), pgsql y mariadb. `release.yml` (release-please) no se toca.

## Qué no se toca
- Todo va por PR hacia la rama de trabajo, con el CI en verde. Nada de merge ni push directo a `dev`, `main` o `master` sin el OK de Sergio.
- No subir `$plugin->version`, ni crear tags o releases, sin el OK de Sergio (dispara el upgrade y los workflows de release).
- Nada de servidores de UDIMA ni producción.
- Sin `Co-Authored-By` en los commits.
- No versionar un `phpunit.xml` propio si el repo no lo tiene ya (moodle-plugin-ci genera el suyo).

## Notas que no se deducen del código
- Cadenas de idioma en orden alfabético estricto en `lang/en` y `lang/es` (el CI lo comprueba).
- SQL siempre con parámetros con nombre (`SQL_PARAMS_NAMED`).
- Alumnos con `report_courseradar_get_students($context)` (excluye a quien tiene `report/courseradar:view`).
- JS inline con prefijo `cr` y CSS con prefijo `cr-`. No usar `data-bs-toggle="collapse"` en `<tr>`: usar `crToggle()`.
- La API de CEF: `POST /Informes/GetInformeAsistenciaAlumno`; Tipo 1 = directo y Tipo 2 = grabación.
