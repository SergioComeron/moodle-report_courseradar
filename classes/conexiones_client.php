<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace report_courseradar;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../locallib.php');

/**
 * Client for the UDIMA connection report and the on-demand per-class viewing endpoints.
 *
 * Reuses block_zoom_udima OAuth and failover when that plugin is installed.
 *
 * @package    report_courseradar
 * @copyright  2025 Sergio Comerón <sergiocomeron@icloud.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class conexiones_client {
    /** Live Zoom connections. */
    public const TIPO_DIRECTO = 1;

    /** Deferred Vimeo views. */
    public const TIPO_DIFERIDO = 2;

    /**
     * Old connection report. No view calls it any more: the live and recording
     * cards and the class detail all use PATH_ASISTENCIA.
     */
    public const PATH_INFORME = '/Informes/GetInformeConexionesAlumno';

    /** Student cards. Tipo 1 is live, tipo 2 is deferred. */
    public const PATH_GENERAL = '/Informes/GetInformeConexionesAlumnoGeneral';

    /** Student session detail. Tipo 1 is live, tipo 2 is deferred. */
    public const PATH_DETALLE = '/Informes/GetInformeConexionesAlumnoDetalle';

    /** Attendance report, called without Tipo: live sessions and recordings together. */
    public const PATH_ASISTENCIA = '/Informes/GetInformeAsistenciaAlumno';

    /**
     * Whether the API can be called (own settings or Zoom UDIMA credentials).
     *
     * @return bool
     */
    public static function is_configured(): bool {
        if (self::use_zoom_client()) {
            return true;
        }
        $clientid = get_config('report_courseradar', 'client_id');
        $secret   = get_config('report_courseradar', 'client_secret');
        $tokenurl = get_config('report_courseradar', 'token_url');
        $baseurl  = get_config('report_courseradar', 'baseurl');
        return ($clientid !== false && $clientid !== '')
            && ($secret !== false && $secret !== '')
            && ($tokenurl !== false && $tokenurl !== '')
            && ($baseurl !== false && $baseurl !== '');
    }

    /**
     * Fetch live and recording attendance for one student in a course.
     *
     * One call to GetInformeAsistenciaAlumno without Tipo returns live sessions
     * and recordings together. Both sides are built from that single response.
     *
     * @param \stdClass $course Course record.
     * @param \stdClass $user User record (needs username / idnumber).
     * @param bool $force Skip the short-lived MUC cache.
     * @return array{live: array, delayed: array}
     */
    public static function fetch_user(\stdClass $course, \stdClass $user, bool $force = false): array {
        $both = self::fetch_asistencia($course, $user, $force);
        return ['live' => $both['live'], 'delayed' => $both['delayed']];
    }

    /**
     * Card totals for the student view.
     *
     * GetInformeAsistenciaAlumno sends General and the class list in one response,
     * so this is the same single call as fetch_user().
     *
     * @param \stdClass $course Course record.
     * @param \stdClass $user User record (needs username / idnumber).
     * @param bool $force Skip the short-lived MUC cache.
     * @return array{live: array, delayed: array}
     */
    public static function fetch_cards(\stdClass $course, \stdClass $user, bool $force = false): array {
        return self::fetch_user($course, $user, $force);
    }

    /**
     * Fetch one report type, cached in MUC for 15 minutes.
     *
     * @param \stdClass $course Course record.
     * @param \stdClass $user User record.
     * @param int $tipo 1 or 2.
     * @param bool $force Skip the short-lived MUC cache.
     * @param string $path Informe path. GetInformeAsistenciaAlumno by default (no Rol in the body).
     * @return array Summarised payload.
     */
    public static function fetch_tipo(
        \stdClass $course,
        \stdClass $user,
        int $tipo,
        bool $force = false,
        string $path = self::PATH_ASISTENCIA
    ): array {
        $empty = [
            'ok'      => false,
            'label'   => '-',
            'count'   => 0,
            'seconds' => 0,
            'rows'    => [],
            'error'   => '',
            'request' => null,
        ];
        if ($tipo !== self::TIPO_DIRECTO && $tipo !== self::TIPO_DIFERIDO) {
            return $empty;
        }
        if ($path === self::PATH_ASISTENCIA) {
            // The attendance report is asked once, without Tipo. Return the requested side.
            $both = self::fetch_asistencia($course, $user, $force);
            return $tipo === self::TIPO_DIRECTO ? $both['live'] : $both['delayed'];
        }
        if (!self::is_configured()) {
            $empty['error'] = 'notconfigured';
            return $empty;
        }

        $cache    = \cache::make('report_courseradar', 'conexiones');
        $cachetag = '_v15';
        if ($path === self::PATH_GENERAL) {
            $cachetag = '_general_v1';
        } else if ($path === self::PATH_DETALLE) {
            $cachetag = '_detalle_v1';
        }
        $cachekey = $course->id . '_' . $user->id . '_' . $tipo . $cachetag;
        if (!$force) {
            $cached = $cache->get($cachekey);
            if (is_array($cached) && isset($cached['ok'])) {
                return $cached;
            }
        }

        $body = self::request_body($course, $user, $tipo, $path);

        try {
            $result = self::post($path, $body);
        } catch (\Throwable $e) {
            $empty['error'] = $e->getMessage();
            $empty['request'] = [
                'method' => 'POST',
                'path'   => $path,
                'body'   => $body,
            ];
            return $empty;
        }

        $request = [
            'method'    => 'POST',
            'url'       => $result['url'] ?? '',
            'path'      => $path,
            'body'      => $body,
            'http_code' => $result['http_code'] ?? 0,
            'raw'       => $result['raw'] ?? '',
        ];

        if (!empty($result['error']) || ($result['http_code'] ?? 0) >= 400 || ($result['http_code'] ?? 0) < 1) {
            $empty['error'] = $result['error'] ?? ('HTTP ' . ($result['http_code'] ?? 0));
            $empty['request'] = $request;
            return $empty;
        }

        $summary = self::summarise($result['data'] ?? null, $tipo);
        $summary['request'] = $request;
        $cache->set($cachekey, $summary);
        return $summary;
    }

    /**
     * Live and recording attendance from one call without Tipo, cached in MUC for 15 minutes.
     *
     * The cache key is {courseid}_{userid}_asistencia_v2. The class detail
     * (fetch_sessions) reads the same entry, so it does not repeat the call.
     * A failed call is not cached.
     *
     * @param \stdClass $course Course record.
     * @param \stdClass $user User record.
     * @param bool $force Skip the short-lived MUC cache.
     * @return array{ok: bool, live: array, delayed: array, error: string, request: array|null}
     */
    public static function fetch_asistencia(\stdClass $course, \stdClass $user, bool $force = false): array {
        $empty = [
            'ok'      => false,
            'label'   => '-',
            'count'   => 0,
            'seconds' => 0,
            'rows'    => [],
            'error'   => '',
            'request' => null,
        ];
        $fail = static function (string $error, ?array $request) use ($empty): array {
            $side = $empty;
            $side['error'] = $error;
            $side['request'] = $request;
            return ['ok' => false, 'live' => $side, 'delayed' => $side, 'error' => $error, 'request' => $request];
        };
        if (!self::is_configured()) {
            return $fail('notconfigured', null);
        }

        $cache = \cache::make('report_courseradar', 'conexiones');
        $cachekey = $course->id . '_' . $user->id . '_asistencia_v2';
        if (!$force) {
            $cached = $cache->get($cachekey);
            if (is_array($cached) && isset($cached['live'], $cached['delayed'])) {
                return $cached;
            }
        }

        $body = self::request_body($course, $user, 0, self::PATH_ASISTENCIA);
        try {
            $result = self::post(self::PATH_ASISTENCIA, $body);
        } catch (\Throwable $e) {
            return $fail($e->getMessage(), ['method' => 'POST', 'path' => self::PATH_ASISTENCIA, 'body' => $body]);
        }

        $request = [
            'method'    => 'POST',
            'url'       => $result['url'] ?? '',
            'path'      => self::PATH_ASISTENCIA,
            'body'      => $body,
            'http_code' => $result['http_code'] ?? 0,
            'raw'       => $result['raw'] ?? '',
        ];
        if (!empty($result['error']) || ($result['http_code'] ?? 0) >= 400 || ($result['http_code'] ?? 0) < 1) {
            return $fail($result['error'] ?? ('HTTP ' . ($result['http_code'] ?? 0)), $request);
        }

        $sides = self::split_asistencia($result['data'] ?? null);
        $out = ['ok' => true, 'error' => '', 'request' => $request];
        foreach (['live' => self::TIPO_DIRECTO, 'delayed' => self::TIPO_DIFERIDO] as $side => $tipo) {
            $summary = self::summarise($sides[$side], $tipo);
            $summary['request'] = $request;
            $out[$side] = $summary;
        }
        $cache->set($cachekey, $out);
        return $out;
    }

    /**
     * Separate the live side and the recording side of one attendance response.
     *
     * The response without Tipo has not been seen yet, so several shapes are
     * accepted:
     * - Two blocks, one per side, for example datosInforme.Directo and
     *   datosInforme.Grabaciones, or a list of two reports with Tipo.
     * - One General with the totals of both sides, told apart by name
     *   (live: PorcentajeDirecto, HorasZoom, HorasDirecto...; recordings:
     *   PorcentajeGrabacion, PorcentajeDiferido, HorasGrabacion, HorasVimeo...).
     * - One class list where each class carries both sides, either as fields
     *   with those names or as nested Directo / Grabacion objects, or where
     *   each class says its side with Tipo.
     * - Classes repeated once per side.
     * When a side has no field of its own, it keeps the answer of summarise()
     * for that tipo, as when Tipo was sent. A class with no side mark and no
     * side fields (for example a future class) is listed on both sides.
     *
     * @param mixed $data Decoded JSON.
     * @return array{live: array, delayed: array} Payloads that summarise() can read.
     */
    public static function split_asistencia($data): array {
        $livekeys = [
            'PorcentajeDirecto', 'PorcentajeZoom', 'PorcentajeEnDirecto', 'HorasZoom', 'HorasDirecto',
            'HorasEnDirecto', 'HorasTelepresencia', 'HorasClaseDirecto', 'TiempoZoom', 'TiempoDirecto',
        ];
        $delayedkeys = [
            'PorcentajeGrabacion', 'PorcentajeDiferido', 'PorcentajeVimeo', 'HorasGrabacion', 'HorasVimeo',
            'HorasDiferido', 'HorasClaseGrabacion', 'TiempoVimeo', 'TiempoGrabacion', 'GrabacionValida',
            'GrabacionDisponible', 'IdsGrabacion',
        ];
        $report = $data;
        if (is_array($report) && isset($report['datosInforme']) && is_array($report['datosInforme'])) {
            $report = $report['datosInforme'];
        }
        if (!is_array($report)) {
            return ['live' => [], 'delayed' => []];
        }

        // Two blocks, one per side.
        $blocks = self::asistencia_side_blocks($report);
        if ($blocks !== null) {
            return $blocks;
        }

        $general = (isset($report['General']) && is_array($report['General'])) ? $report['General'] : [];
        if (!$general && !$report) {
            $general = [];
        }
        $list = [];
        foreach (['Asistencias', 'asistencias', 'Clases', 'clases'] as $key) {
            if (!empty($report[$key]) && is_array($report[$key])) {
                $list = $report[$key];
                break;
            }
        }
        if (!$list && !$general) {
            $list = self::extract_list($report);
        }

        $sides = [
            'live'    => ['General' => self::asistencia_general_side($general, 'live', $livekeys, $delayedkeys), 'Clases' => []],
            'delayed' => ['General' => self::asistencia_general_side($general, 'delayed', $livekeys, $delayedkeys), 'Clases' => []],
        ];
        foreach ($list as $item) {
            if (!is_array($item)) {
                continue;
            }
            foreach (self::asistencia_class_sides($item, $livekeys, $delayedkeys) as $side => $classitem) {
                $sides[$side]['Clases'][] = $classitem;
            }
        }
        return $sides;
    }

    /**
     * Two separate blocks in the response, one per side, or null when there are none.
     *
     * @param array $report Response, already unwrapped from datosInforme.
     * @return array{live: array, delayed: array}|null
     */
    private static function asistencia_side_blocks(array $report): ?array {
        $names = [
            'live'    => ['Directo', 'directo', 'EnDirecto', 'SesionesDirecto', 'Zoom', 'Live', 'Tipo1'],
            'delayed' => ['Grabaciones', 'Grabacion', 'grabaciones', 'Diferido', 'diferido', 'Vimeo', 'Recordings', 'Tipo2'],
        ];
        $found = [];
        foreach ($names as $side => $keys) {
            foreach ($keys as $key) {
                if (isset($report[$key]) && is_array($report[$key])) {
                    $found[$side] = $report[$key];
                    break;
                }
            }
        }
        if (count($found) === 2) {
            return ['live' => $found['live'], 'delayed' => $found['delayed']];
        }

        // A list of reports, each with its Tipo.
        if (self::is_list($report) && count($report) >= 2) {
            $bytipo = [];
            foreach ($report as $entry) {
                if (!is_array($entry)) {
                    continue;
                }
                $inner = (isset($entry['datosInforme']) && is_array($entry['datosInforme'])) ? $entry['datosInforme'] : $entry;
                $tipo = self::asistencia_tipo($entry['Tipo'] ?? $inner['Tipo'] ?? ($inner['General']['Tipo'] ?? null));
                if ($tipo !== null && !isset($bytipo[$tipo])) {
                    $bytipo[$tipo] = $inner;
                }
            }
            if (isset($bytipo[self::TIPO_DIRECTO], $bytipo[self::TIPO_DIFERIDO])) {
                return ['live' => $bytipo[self::TIPO_DIRECTO], 'delayed' => $bytipo[self::TIPO_DIFERIDO]];
            }
        }
        return null;
    }

    /**
     * General totals that belong to one side.
     *
     * Fields of the other side are removed, so the live card never shows the
     * recording percentage and the other way round. When this side has no field
     * of its own and the other side is named, its fields are removed so this side
     * does not borrow them. When neither side is named, General is left as it came.
     *
     * @param array $general General object.
     * @param string $side live or delayed.
     * @param array $livekeys Field names of the live side.
     * @param array $delayedkeys Field names of the recording side.
     * @return array
     */
    private static function asistencia_general_side(array $general, string $side, array $livekeys, array $delayedkeys): array {
        $own = $side === 'live' ? $livekeys : $delayedkeys;
        $other = $side === 'live' ? $delayedkeys : $livekeys;
        // A side is recognised by its totals, not by planned hours alone.
        $planned = ['HorasTelepresencia', 'HorasClaseDirecto', 'HorasClaseGrabacion'];
        $hasown = false;
        foreach ($own as $key) {
            if (in_array($key, $planned, true)) {
                continue;
            }
            if (array_key_exists($key, $general) && !is_array($general[$key])) {
                $hasown = true;
                break;
            }
        }
        $hasother = false;
        foreach ($other as $key) {
            if (in_array($key, $planned, true)) {
                continue;
            }
            if (array_key_exists($key, $general) && !is_array($general[$key])) {
                $hasother = true;
                break;
            }
        }
        if (!$hasown && !$hasother) {
            // Neither side is named: same names as when Tipo was sent.
            return $general;
        }
        if (!$hasown) {
            // Only the other side is named: this side has no total of its own,
            // so it must not borrow the other side's figures.
            foreach ($other as $key) {
                unset($general[$key]);
            }
            foreach (['Horas', 'Porcentaje'] as $key) {
                unset($general[$key]);
            }
            return $general;
        }
        foreach ($other as $key) {
            unset($general[$key]);
        }
        return $general;
    }

    /**
     * The class as it belongs to each side, keyed by live and/or delayed.
     *
     * @param array $item One class.
     * @param array $livekeys Field names of the live side.
     * @param array $delayedkeys Field names of the recording side.
     * @return array<string, array>
     */
    private static function asistencia_class_sides(array $item, array $livekeys, array $delayedkeys): array {
        $tipo = self::asistencia_tipo($item['Tipo'] ?? $item['tipo'] ?? null);
        if ($tipo !== null) {
            return [$tipo === self::TIPO_DIRECTO ? 'live' : 'delayed' => $item];
        }

        $nested = [
            'live' => ['Directo', 'directo', 'EnDirecto', 'Zoom'],
            'delayed' => ['Grabacion', 'Grabaciones', 'Diferido', 'Vimeo'],
        ];
        $nestedfound = [];
        foreach ($nested as $side => $keys) {
            foreach ($keys as $key) {
                if (isset($item[$key]) && is_array($item[$key])) {
                    $nestedfound[$side] = $item[$key];
                    break;
                }
            }
        }

        $common = $item;
        foreach ($livekeys as $key) {
            unset($common[$key]);
        }
        foreach ($delayedkeys as $key) {
            unset($common[$key]);
        }
        foreach ($nested as $keys) {
            foreach ($keys as $key) {
                unset($common[$key]);
            }
        }

        $parts = [];
        foreach (['live', 'delayed'] as $side) {
            $own = $side === 'live' ? $livekeys : $delayedkeys;
            $part = [];
            foreach ($own as $key) {
                if (array_key_exists($key, $item)) {
                    $part[$key] = $item[$key];
                }
            }
            if (isset($nestedfound[$side])) {
                $part = array_merge($part, $nestedfound[$side]);
            }
            if ($part) {
                $parts[$side] = $part;
            }
        }

        if (!$parts) {
            // No side mark: a shared class, listed on both sides.
            return ['live' => $item, 'delayed' => $item];
        }

        $out = [];
        foreach ($parts as $side => $part) {
            $classitem = array_merge($common, $part);
            // The live percentage is read through the names summarise() knows.
            if ($side === 'live') {
                foreach (['PorcentajeDirecto', 'PorcentajeZoom', 'PorcentajeEnDirecto'] as $key) {
                    if (
                        isset($classitem[$key]) && !is_array($classitem[$key])
                        && !isset($classitem['PorcentajeVisionado']) && !isset($classitem['PorcentajeGrabacion'])
                    ) {
                        $classitem['PorcentajeVisionado'] = $classitem[$key];
                        break;
                    }
                }
            } else if (
                isset($classitem['PorcentajeDiferido']) && !isset($classitem['PorcentajeGrabacion'])
                && !isset($classitem['PorcentajeVisionado'])
            ) {
                $classitem['PorcentajeGrabacion'] = $classitem['PorcentajeDiferido'];
            }
            $out[$side] = $classitem;
        }
        return $out;
    }

    /**
     * Side of a Tipo value: 1 live, 2 recordings, null when unknown.
     *
     * @param mixed $value
     * @return int|null
     */
    private static function asistencia_tipo($value): ?int {
        if ($value === null || is_array($value) || is_bool($value)) {
            return null;
        }
        $text = strtolower(trim((string)$value));
        if ($text === '1' || in_array($text, ['directo', 'endirecto', 'live', 'zoom'], true)) {
            return self::TIPO_DIRECTO;
        }
        if ($text === '2' || in_array($text, ['diferido', 'grabacion', 'grabación', 'grabaciones', 'vimeo', 'delayed'], true)) {
            return self::TIPO_DIFERIDO;
        }
        return null;
    }

    /**
     * JSON body for an Informes endpoint.
     *
     * The connection reports send Rol and Tipo. GetInformeAsistenciaAlumno sends neither.
     *
     * @param \stdClass $course Course record.
     * @param \stdClass $user User record (needs username / idnumber).
     * @param int $tipo 1 live, 2 on-demand.
     * @param string $path Informe path.
     * @return array
     */
    public static function request_body(\stdClass $course, \stdClass $user, int $tipo, string $path): array {
        $campus   = self::campus_info();
        $field    = $campus['userid_field'];
        $alumnoid = (string)($user->$field ?? $user->username);
        $aula     = trim((string)$course->idnumber);
        if ($aula === '') {
            $aula = trim((string)$course->shortname);
        }

        $body = [
            'Origen'     => $campus['origen'],
            'AlumnoId'   => $alumnoid,
            'Tipo'       => $tipo,
            'Rol'        => 'alumno',
            'AulaMoodle' => $aula,
        ];
        if ($path === self::PATH_ASISTENCIA) {
            // Without Tipo, GetInformeAsistenciaAlumno returns live sessions and recordings together.
            unset($body['Rol'], $body['Tipo']);
        }
        return $body;
    }

    /**
     * Per-class viewing time, fetched when the student opens a card.
     *
     * Direct calls POST /Informes/GetVisionadoDirectoAlumno.
     * On-demand calls POST /Informes/GetVisionadoDiferidoAlumno.
     * The body matches GetInformeConexionesAlumno without Tipo.
     * This is not used while loading the page or refreshing the stored totals.
     *
     * @param \stdClass $course Course record.
     * @param \stdClass $user User record (needs username / idnumber).
     * @param int $tipo 1 live, 2 on-demand.
     * @return array Summarised classes. The card label is left unchanged.
     */
    public static function fetch_visionado(\stdClass $course, \stdClass $user, int $tipo): array {
        $empty = [
            'ok'      => false,
            'label'   => '0',
            'count'   => 0,
            'seconds' => 0,
            'rows'    => [],
            'error'   => '',
        ];
        if ($tipo === self::TIPO_DIRECTO) {
            $path = '/Informes/GetVisionadoDirectoAlumno';
        } else if ($tipo === self::TIPO_DIFERIDO) {
            $path = '/Informes/GetVisionadoDiferidoAlumno';
        } else {
            $empty['error'] = 'badtipo';
            return $empty;
        }
        if (!self::is_configured()) {
            $empty['error'] = 'notconfigured';
            return $empty;
        }

        $campus   = self::campus_info();
        $field    = $campus['userid_field'];
        $alumnoid = (string)($user->$field ?? $user->username);
        $aula     = trim((string)$course->idnumber);
        if ($aula === '') {
            $aula = trim((string)$course->shortname);
        }
        $body = [
            'Origen'     => $campus['origen'],
            'AlumnoId'   => $alumnoid,
            'Rol'        => 'alumno',
            'AulaMoodle' => $aula,
        ];

        try {
            $result = self::post($path, $body);
        } catch (\Throwable $e) {
            $empty['error'] = $e->getMessage();
            return $empty;
        }

        if (!empty($result['error']) || ($result['http_code'] ?? 0) >= 400 || ($result['http_code'] ?? 0) < 1) {
            $empty['error'] = $result['error'] ?? ('HTTP ' . ($result['http_code'] ?? 0));
            return $empty;
        }

        return self::summarise_visionado($result['data'] ?? null, $tipo);
    }

    /**
     * One row per class, with live time and recording time side by side.
     *
     * Both sides come from one call to GetInformeAsistenciaAlumno without Tipo,
     * the same response fetch_user() caches (same MUC key), so opening the detail
     * does not repeat the call while the 15 minutes last. Each side shows the
     * percentage as written (PorcentajeGrabacion, PorcentajeDirecto or
     * PorcentajeVisionado). The bar uses ValorClase times that percentage.
     * ValorClase is the 100 % of the bar. Asignatura and Profesor travel with the row.
     *
     * @param \stdClass $course Course record.
     * @param \stdClass $user User record (needs username / idnumber).
     * @return array
     */
    public static function fetch_sessions(\stdClass $course, \stdClass $user): array {
        $empty = [
            'ok'    => false,
            'rows'  => [],
            'error' => '',
        ];
        $both = self::fetch_asistencia($course, $user, false);
        if (empty($both['ok'])) {
            $empty['error'] = $both['error'] ?: 'All APIs failed';
            return $empty;
        }

        return [
            'ok'    => true,
            'rows'  => self::sessions_from_informe($both['live']['rows'], $both['delayed']['rows']),
            'error' => '',
        ];
    }

    /**
     * Join the two connection reports into one class list.
     *
     * The key is the scheduled day and start time. Live seconds are the tipo 1
     * student time. Recording seconds are the tipo 2 student time. Zero is a real
     * value, not a missing class. The same future class on both reports is listed once.
     *
     * @param array $liverows summarise() rows for tipo 1.
     * @param array $delayedrows summarise() rows for tipo 2.
     * @return array
     */
    public static function sessions_from_informe(array $liverows, array $delayedrows): array {
        $map = [];
        self::accumulate_informe_session($map, $liverows, 'live');
        self::accumulate_informe_session($map, $delayedrows, 'delayed');

        $rows = [];
        foreach ($map as $session) {
            $attended = trim((string)($session['livewatch'] ?? ''));
            $session['livelabel'] = $attended !== ''
                ? $attended
                : self::informe_time_label((int)$session['live']);
            $watched = trim((string)($session['delayedwatch'] ?? ''));
            $session['delayedlabel'] = $watched !== ''
                ? $watched
                : self::informe_time_label((int)$session['delayed']);
            unset($session['livewatch'], $session['delayedwatch']);
            $classsecs = (int)$session['classseconds'];
            $session['classlabel'] = $classsecs > 0
                ? \report_courseradar_format_dedication($classsecs)
                : '';
            $session['sort'] = self::session_sort($session);
            $rows[] = $session;
        }
        usort($rows, [self::class, 'compare_sessions']);
        foreach ($rows as $index => $session) {
            unset($rows[$index]['sort']);
        }
        return $rows;
    }

    /**
     * Join live and on-demand class rows into one list.
     *
     * The key is IdReunion. Without it, the scheduled date and start time are used.
     * Oldest class first. A class present on only one side keeps a zero on the other.
     *
     * @param array $liverows Rows from summarise_visionado for live classes.
     * @param array $delayedrows Rows from summarise_visionado for recordings.
     * @return array
     */
    public static function merge_session_rows(array $liverows, array $delayedrows): array {
        $map = [];
        foreach ($liverows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $key = self::session_key($row);
            if (!isset($map[$key])) {
                $map[$key] = self::blank_session($row);
            }
            $map[$key]['live'] += (int)($row['seconds'] ?? 0);
            if ($map[$key]['scheduled'] <= 0) {
                $map[$key]['scheduled'] = (int)($row['scheduled'] ?? 0);
            }
        }
        foreach ($delayedrows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $key = self::session_key($row);
            if (!isset($map[$key])) {
                $map[$key] = self::blank_session($row);
            }
            $map[$key]['delayed'] += (int)($row['seconds'] ?? 0);
            if ($map[$key]['scheduled'] <= 0) {
                $map[$key]['scheduled'] = (int)($row['scheduled'] ?? 0);
            }
            if ($map[$key]['end'] === '' && !empty($row['end'])) {
                $map[$key]['end'] = (string)$row['end'];
            }
            if ($map[$key]['start'] === '' && !empty($row['start'])) {
                $map[$key]['start'] = (string)$row['start'];
            }
            if ($map[$key]['when'] === '' && !empty($row['when'])) {
                $map[$key]['when'] = (string)$row['when'];
                $map[$key]['sort'] = self::session_sort($row);
            }
        }

        $rows = [];
        foreach ($map as $row) {
            $row['livelabel'] = \report_courseradar_format_dedication((int)$row['live']);
            $row['delayedlabel'] = \report_courseradar_format_dedication((int)$row['delayed']);
            $rows[] = $row;
        }
        usort($rows, [self::class, 'compare_sessions']);
        foreach ($rows as $index => $row) {
            unset($rows[$index]['sort']);
        }
        return $rows;
    }

    /**
     * Copy each class's DuracionReal onto the matching visionado row.
     *
     * Visionado has the scheduled clock and the time the student watched.
     * The connection report has DuracionReal, the length of the class.
     * A live row is kept. The same length on the deferred report is not added again.
     * One length on a day is used for each class that day. Several lengths are paired
     * by the nearest start time.
     *
     * @param array $sessions Merged visionado rows.
     * @param array $liverows summarise() rows for live connections.
     * @param array $delayedrows summarise() rows for recordings.
     * @return array
     */
    public static function apply_class_durations(array $sessions, array $liverows, array $delayedrows): array {
        $byday = [];
        foreach ($liverows as $row) {
            self::collect_class_duration($byday, $row);
        }
        foreach ($delayedrows as $row) {
            self::collect_class_duration($byday, $row);
        }
        foreach ($sessions as $index => $session) {
            if (!is_array($session)) {
                continue;
            }
            $secs = self::take_class_seconds(
                $byday,
                trim((string)($session['when'] ?? '')),
                (string)($session['start'] ?? '')
            );
            $sessions[$index]['classseconds'] = $secs;
            $sessions[$index]['classlabel'] = $secs > 0
                ? \report_courseradar_format_dedication($secs)
                : '';
        }
        return $sessions;
    }

    /**
     * Add scheduled classes that have not been held yet.
     *
     * Visionado only lists classes that already happened. A future asistencia has
     * no student time, so both bars stay at 0. ValorClase is kept as the class length.
     * The same class on the live and recording reports is added once.
     *
     * @param array $sessions Merged visionado rows.
     * @param array $liverows summarise() rows for live connections.
     * @param array $delayedrows summarise() rows for recordings.
     * @return array
     */
    public static function include_future_sessions(array $sessions, array $liverows, array $delayedrows): array {
        $seen = [];
        foreach ($sessions as $session) {
            if (!is_array($session)) {
                continue;
            }
            $seen[self::schedule_key($session)] = true;
        }
        $added = false;
        foreach ([$liverows, $delayedrows] as $rows) {
            foreach ($rows as $row) {
                if (!is_array($row) || empty($row['future'])) {
                    continue;
                }
                $key = self::schedule_key($row);
                if ($key === '|' || isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $session = self::blank_session($row);
                $session['future'] = true;
                $session['livelabel'] = '0';
                $session['delayedlabel'] = '0';
                $classsecs = (int)($row['classseconds'] ?? 0);
                $session['classseconds'] = $classsecs;
                $session['classlabel'] = $classsecs > 0
                    ? \report_courseradar_format_dedication($classsecs)
                    : '';
                $sessions[] = $session;
                $added = true;
            }
        }
        if (!$added) {
            return $sessions;
        }
        foreach ($sessions as $index => $session) {
            if (!isset($session['sort'])) {
                $sessions[$index]['sort'] = self::session_sort($session);
            }
        }
        usort($sessions, [self::class, 'compare_sessions']);
        foreach ($sessions as $index => $session) {
            unset($sessions[$index]['sort']);
        }
        return $sessions;
    }

    /**
     * Add one informe side onto the class map.
     *
     * @param array $map Schedule key to session. Updated in place.
     * @param array $rows summarise() rows.
     * @param string $side live or delayed.
     */
    private static function accumulate_informe_session(array &$map, array $rows, string $side): void {
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $key = self::schedule_key($row);
            if ($key === '|') {
                continue;
            }
            if (!isset($map[$key])) {
                $session = self::blank_session($row);
                $session['future'] = !empty($row['future']);
                $session['classseconds'] = 0;
                $session['planseconds'] = 0;
                $session['subject'] = '';
                $session['teacher'] = '';
                $map[$key] = $session;
            }
            $secs = (int)($row['seconds'] ?? 0);
            $watched = trim((string)($row['watchlabel'] ?? ''));
            if ($watched !== '' && $secs >= (int)$map[$key][$side]) {
                $map[$key][$side . 'watch'] = $watched;
            }
            if ($secs > (int)$map[$key][$side]) {
                $map[$key][$side] = $secs;
            }
            // A held class wins when the two reports disagree about Futura.
            if (empty($row['future'])) {
                $map[$key]['future'] = false;
            }
            $classsecs = (int)($row['classseconds'] ?? 0);
            if ((int)$map[$key]['classseconds'] <= 0 && $classsecs > 0) {
                $map[$key]['classseconds'] = $classsecs;
            }
            $plansecs = (int)($row['planseconds'] ?? 0);
            if ((int)$map[$key]['planseconds'] <= 0 && $plansecs > 0) {
                $map[$key]['planseconds'] = $plansecs;
            }
            foreach (['subject', 'teacher'] as $field) {
                if ($map[$key][$field] === '' && !empty($row[$field])) {
                    $map[$key][$field] = (string)$row[$field];
                }
            }
            // Delayed is applied second, so its GrabacionValida wins.
            if (array_key_exists('recordingvalid', $row)) {
                $map[$key]['recordingvalid'] = $row['recordingvalid'];
            }
            if ($map[$key]['end'] === '' && !empty($row['end'])) {
                $map[$key]['end'] = (string)$row['end'];
            }
            if ($map[$key]['start'] === '' && !empty($row['start'])) {
                $map[$key]['start'] = (string)$row['start'];
            }
        }
    }

    /**
     * Label for a student time that the informe did return.
     *
     * Zero stays 0. The dedication formatter uses an em dash for an unknown zero.
     *
     * @param int $seconds
     * @return string
     */
    private static function informe_time_label(int $seconds): string {
        if ($seconds <= 0) {
            return '0';
        }
        return \report_courseradar_format_dedication($seconds);
    }

    /**
     * Student text for one class, copied from the informe.
     *
     * TiempoZoom or TiempoVimeo wins when the response still sends it.
     * Otherwise the sentence uses PorcentajeVisionado (or PorcentajeGrabacion) as written. An absent
     * field stays empty so the caller can keep its own zero.
     *
     * @param array $item One asistencia.
     * @return string
     */
    private static function reported_watch_label(array $item): string {
        foreach (['TiempoZoom', 'TiempoVimeo'] as $key) {
            if (!isset($item[$key]) || is_array($item[$key])) {
                continue;
            }
            $time = trim((string)$item[$key]);
            if ($time !== '') {
                return $time;
            }
        }
        $key = self::class_percent_key($item);
        return $key === null ? '' : trim((string)$item[$key]);
    }

    /**
     * Key that holds the student's percentage for one class.
     *
     * PorcentajeVisionado is the connection reports. PorcentajeGrabacion is
     * GetInformeAsistenciaAlumno. Both are a percentage of ValorClase.
     *
     * @param array $item One asistencia or clase.
     * @return string|null Null when neither key carries a value.
     */
    private static function class_percent_key(array $item): ?string {
        foreach (['PorcentajeVisionado', 'PorcentajeGrabacion'] as $key) {
            if (isset($item[$key]) && !is_array($item[$key]) && trim((string)$item[$key]) !== '') {
                return $key;
            }
        }
        return null;
    }

    /**
     * Date and start time, used to avoid listing a future class twice.
     *
     * @param array $row
     * @return string
     */
    private static function schedule_key(array $row): string {
        return trim((string)($row['when'] ?? '')) . '|' . trim((string)($row['start'] ?? ''));
    }

    /**
     * Keep one DuracionReal for a day. A repeated length from the other report is skipped.
     *
     * @param array $byday Day to list of candidates. Updated in place.
     * @param mixed $row One summarise() row.
     */
    private static function collect_class_duration(array &$byday, $row): void {
        if (!is_array($row)) {
            return;
        }
        $secs = (int)($row['classseconds'] ?? 0);
        $day = trim((string)($row['when'] ?? ''));
        if ($secs <= 0 || $day === '') {
            return;
        }
        if (!isset($byday[$day])) {
            $byday[$day] = [];
        }
        foreach ($byday[$day] as $existing) {
            if ((int)$existing['seconds'] === $secs) {
                return;
            }
        }
        $byday[$day][] = [
            'seconds' => $secs,
            'start'   => self::clock_to_minutes((string)($row['start'] ?? '')),
        ];
    }

    /**
     * Class length for one visionado row.
     *
     * A single length is shared by every class that day. Several lengths are paired
     * by the nearest start time, and each of those is used once.
     *
     * @param array $byday Day to remaining candidates. Updated in place.
     * @param string $day Session date, d/m/Y.
     * @param string $start Scheduled start, HH:MM.
     * @return int
     */
    private static function take_class_seconds(array &$byday, string $day, string $start): int {
        if ($day === '' || empty($byday[$day])) {
            return 0;
        }
        $distinct = [];
        foreach ($byday[$day] as $candidate) {
            $distinct[(int)$candidate['seconds']] = true;
        }
        if (count($distinct) === 1) {
            return (int)array_key_first($distinct);
        }
        $target = self::clock_to_minutes($start);
        $best = 0;
        $bestdist = null;
        foreach ($byday[$day] as $index => $candidate) {
            $candidatestart = $candidate['start'];
            if ($target === null || $candidatestart === null) {
                $dist = 0;
            } else {
                $dist = abs($candidatestart - $target);
            }
            if ($bestdist === null || $dist < $bestdist) {
                $bestdist = $dist;
                $best = $index;
            }
        }
        $secs = (int)$byday[$day][$best]['seconds'];
        array_splice($byday[$day], $best, 1);
        return $secs;
    }

    /**
     * Minutes from midnight for an HH:MM clock.
     *
     * @param string $clock
     * @return int|null
     */
    private static function clock_to_minutes(string $clock): ?int {
        if (!preg_match('/^(\d{1,2}):(\d{2})$/', trim($clock), $match)) {
            return null;
        }
        return ((int)$match[1]) * 60 + (int)$match[2];
    }

    /**
     * Turn an unknown API payload into a short label plus optional rows.
     *
     * @param mixed $data Decoded JSON.
     * @param int $tipo 1 live, 2 on-demand, 0 when unknown.
     * @return array
     */
    public static function summarise($data, int $tipo = 0): array {
        $out = [
            'ok'      => true,
            'label'   => '0',
            'percent' => '',
            'count'   => 0,
            'seconds' => 0,
            'rows'    => [],
            'error'   => '',
            'request' => null,
        ];
        if ($data === null) {
            return $out;
        }
        if (!is_array($data)) {
            $out['label'] = (string)$data;
            return $out;
        }

        if (isset($data['datosInforme']) && is_array($data['datosInforme'])) {
            $data = $data['datosInforme'];
        }

        $list = [];
        if (!empty($data['Asistencias']) && is_array($data['Asistencias'])) {
            $list = $data['Asistencias'];
        } else if (!empty($data['asistencias']) && is_array($data['asistencias'])) {
            $list = $data['asistencias'];
        } else if (!empty($data['Clases']) && is_array($data['Clases'])) {
            $list = $data['Clases'];
        } else if (!empty($data['clases']) && is_array($data['clases'])) {
            $list = $data['clases'];
        } else {
            $list = self::extract_list($data);
        }
        $seconds     = 0;
        $rows        = [];
        $general = (isset($data['General']) && is_array($data['General'])) ? $data['General'] : [];
        foreach ($list as $item) {
            if (!is_array($item)) {
                continue;
            }
            $secs = self::extract_seconds($item);
            $classsecs = self::class_seconds($item);
            $start = self::first_string($item, ['Inicio', 'HoraInicio', 'HoraInicioZoom']);
            $title = self::first_string($item, [
                'Sesion', 'Sesión', 'Titulo', 'Título', 'Nombre', 'Descripcion', 'Descripción',
            ]);
            // A day total with no start, no class length and no title is not a
            // session. Keep it only when it carries watch time, so that side
            // can be drawn on its own.
            if ($start === '' && $classsecs <= 0 && $title === '' && $secs <= 0) {
                continue;
            }
            $seconds += $secs;
            $when  = self::first_string($item, ['Dia', 'Fecha', 'FechaInicio', 'FechaSesion', 'Date']);
            $end   = self::first_string($item, ['Fin', 'HoraFin', 'HoraFinZoom']);
            $sess  = self::first_string($item, ['Sesion', 'Sesión']);
            $row = [
                'title'         => $title !== '' ? $title : ($sess !== '' ? $sess : $when),
                'when'          => $when,
                'session'       => $sess,
                'start'         => $start,
                'end'           => $end,
                'duration'      => $secs > 0 ? \report_courseradar_format_dedication($secs) : '',
                'seconds'       => $secs,
                'watchlabel'    => self::reported_watch_label($item),
                'classseconds'  => $classsecs,
                'classduration' => $classsecs > 0 ? \report_courseradar_format_dedication($classsecs) : '',
                'planseconds'   => self::plan_seconds($item),
                'subject'       => self::first_string($item, ['Asignatura']),
                'teacher'       => self::first_string($item, ['Profesor']),
                'future'        => !empty($item['Futura']),
            ];
            // The attendance report without Tipo sends GrabacionDisponible instead of GrabacionValida.
            $valid = self::optional_bool($item, 'GrabacionValida');
            if ($valid === null) {
                $valid = self::optional_bool($item, 'GrabacionDisponible');
            }
            if ($valid !== null) {
                $row['recordingvalid'] = $valid;
            }
            $rows[] = $row;
        }

        // The card total is the figure General already sends. The per-class sum
        // is only a fallback when that figure is absent, because rounding each
        // percentage up to a minute makes the sum larger than HorasZoom or
        // HorasVimeo.
        $explicit = self::explicit_general_seconds($general, $tipo);
        if ($explicit !== null) {
            $seconds = $explicit;
        }
        $out['seconds'] = $seconds;
        $out['count']   = count($rows);
        $out['rows']    = $rows;
        if ($seconds > 0) {
            $out['label'] = \report_courseradar_format_dedication($seconds);
        } else if ($out['count'] > 0 && !self::has_explicit_hours($general)) {
            $out['label'] = (string)$out['count'];
        }
        $percent = self::extract_percent($general, $tipo);
        if ($percent !== null) {
            $out['percent'] = $percent;
            $out['label'] .= ' · ' . $percent;
        }
        return $out;
    }

    /**
     * One row per class from GetVisionadoDirectoAlumno or GetVisionadoDiferidoAlumno.
     *
     * Dates are the class scheduled in CefSalas, not the moment the student watched it.
     * FechaFin exists only on the live report. IdsGrabacion exists only on the recording report.
     *
     * @param mixed $data Decoded JSON.
     * @param int $tipo 1 live, 2 on-demand.
     * @return array
     */
    public static function summarise_visionado($data, int $tipo = 0): array {
        $out = [
            'ok'      => true,
            'label'   => '0',
            'count'   => 0,
            'seconds' => 0,
            'rows'    => [],
            'error'   => '',
        ];
        if (!is_array($data)) {
            return $out;
        }
        if (isset($data['datosInforme']) && is_array($data['datosInforme'])) {
            $data = $data['datosInforme'];
        }

        $list = [];
        if (!empty($data['Grabaciones']) && is_array($data['Grabaciones'])) {
            $list = $data['Grabaciones'];
        } else if (!empty($data['grabaciones']) && is_array($data['grabaciones'])) {
            $list = $data['grabaciones'];
        } else if (self::is_list($data) && $data !== [] && is_array(reset($data))) {
            $list = $data;
        }

        $rowseconds = 0;
        $rows = [];
        foreach ($list as $item) {
            if (!is_array($item)) {
                continue;
            }
            $rawtime = $item['TiempoTotalUnico'] ?? ($item['TiempoTotal'] ?? null);
            $secs = self::visionado_seconds($rawtime);
            $rowseconds += $secs;
            $inicio = self::first_string($item, ['FechaInicio']);
            $fin = ($tipo === self::TIPO_DIFERIDO) ? '' : self::first_string($item, ['FechaFin']);
            $when = self::first_string($item, ['Fecha']);
            if ($when === '' && preg_match('/^(\d{2}\/\d{2}\/\d{4})/', $inicio, $datematch)) {
                $when = $datematch[1];
            }
            $recordings = [];
            if (!empty($item['IdsGrabacion']) && is_array($item['IdsGrabacion'])) {
                foreach ($item['IdsGrabacion'] as $recordingid) {
                    if (!is_array($recordingid) && (string)$recordingid !== '') {
                        $recordings[] = (string)$recordingid;
                    }
                }
            }
            $rows[] = [
                'title'      => $when,
                'when'       => $when,
                'session'    => '',
                'start'      => self::scheduled_clock($inicio),
                'end'        => self::scheduled_clock($fin),
                'duration'   => $secs > 0 ? \report_courseradar_format_dedication($secs) : '',
                'seconds'    => $secs,
                'scheduled'  => self::scheduled_span($inicio, $fin),
                'reunion'    => self::first_string($item, ['IdReunion']),
                'recordings' => $recordings,
            ];
        }

        $seconds = $rowseconds;
        if (isset($data['General']) && is_array($data['General']) && array_key_exists('TiempoTotal', $data['General'])) {
            $seconds = self::visionado_seconds($data['General']['TiempoTotal']);
        }
        $out['seconds'] = $seconds;
        $out['count'] = count($rows);
        $out['rows'] = $rows;
        if ($seconds > 0) {
            $out['label'] = \report_courseradar_format_dedication($seconds);
        }
        return $out;
    }

    /**
     * Duration in seconds for a visionado time field.
     *
     * Accepts the same strings as the connection report, or a number of seconds.
     * A scheduled clock such as "13/10/2026 18:00" is not a duration.
     *
     * @param mixed $value
     * @return int
     */
    private static function visionado_seconds($value): int {
        if (is_int($value) || is_float($value)) {
            return max(0, (int)round($value));
        }
        if (!is_string($value)) {
            return 0;
        }
        $value = trim($value);
        if ($value === '' || $value === '-') {
            return 0;
        }
        $parsed = self::parse_duration_string($value, true);
        if ($parsed !== null) {
            return $parsed;
        }
        if (is_numeric($value)) {
            return max(0, (int)round((float)$value));
        }
        return 0;
    }

    /**
     * Clock (HH:MM) from a scheduled class datetime.
     *
     * @param string $value For example "13/10/2026 18:00".
     * @return string
     */
    private static function scheduled_clock(string $value): string {
        if (preg_match('/(\d{1,2}:\d{2})(?::\d{2})?\s*$/', trim($value), $match)) {
            return $match[1];
        }
        return '';
    }

    /**
     * Scheduled class length in seconds, from FechaInicio to FechaFin.
     *
     * @param string $inicio Scheduled start.
     * @param string $fin Scheduled end. Empty on the recording report.
     * @return int Zero when either clock is missing.
     */
    private static function scheduled_span(string $inicio, string $fin): int {
        $start = self::parse_scheduled($inicio);
        $end   = self::parse_scheduled($fin);
        if ($start === null || $end === null || $end <= $start) {
            return 0;
        }
        return $end - $start;
    }

    /**
     * Unix time for a CefSalas datetime such as "13/10/2026 18:00".
     *
     * @param string $value
     * @return int|null
     */
    private static function parse_scheduled(string $value): ?int {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        foreach (['d/m/Y H:i:s', 'd/m/Y H:i'] as $format) {
            $parsed = \DateTime::createFromFormat('!' . $format, $value);
            if (!$parsed instanceof \DateTime) {
                continue;
            }
            $errors = \DateTime::getLastErrors();
            if (is_array($errors) && ($errors['warning_count'] || $errors['error_count'])) {
                continue;
            }
            return $parsed->getTimestamp();
        }
        return null;
    }

    /**
     * True when a visionado POST returned a usable body.
     *
     * @param array|null $result Result from post() or post_many().
     * @return bool
     */
    private static function visionado_result_ok(?array $result): bool {
        if ($result === null) {
            return false;
        }
        if (!empty($result['error']) || ($result['http_code'] ?? 0) >= 400 || ($result['http_code'] ?? 0) < 1) {
            return false;
        }
        return true;
    }

    /**
     * POST the same JSON body to several endpoints at once.
     *
     * Each base URL is tried in order. An endpoint is finished when a host
     * answers with HTTP 1-499, matching the failover of post().
     *
     * @param array $paths Keyed endpoint paths, each starting with /.
     * @param array $body JSON body.
     * @return array Keyed like $paths, each value shaped as post().
     */
    private static function post_many(array $paths, array $body): array {
        [$token, $urls] = self::token_and_urls();
        $headers = [
            'Authorization: Bearer ' . $token,
            'Content-Type: application/json',
        ];
        $json = json_encode($body, JSON_UNESCAPED_UNICODE);
        $pending = $paths;
        $done = [];
        $lasterror = [];

        foreach ($urls as $base) {
            if ($pending === []) {
                break;
            }
            $multi = curl_multi_init();
            $handles = [];
            foreach ($pending as $key => $path) {
                $curl = curl_init(rtrim($base, '/') . $path);
                curl_setopt_array($curl, [
                    CURLOPT_POST           => true,
                    CURLOPT_POSTFIELDS     => $json,
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_HTTPHEADER     => $headers,
                    CURLOPT_SSL_VERIFYPEER => true,
                    CURLOPT_SSL_VERIFYHOST => 2,
                    CURLOPT_CONNECTTIMEOUT => 5,
                    CURLOPT_TIMEOUT        => 15,
                ]);
                curl_multi_add_handle($multi, $curl);
                $handles[$key] = $curl;
            }
            $running = null;
            do {
                $status = curl_multi_exec($multi, $running);
                if ($running) {
                    if (curl_multi_select($multi, 1.0) === -1) {
                        usleep(10000);
                    }
                }
            } while ($running && $status === CURLM_OK);

            foreach ($handles as $key => $curl) {
                $response = curl_multi_getcontent($curl);
                $code = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
                $err = curl_error($curl);
                curl_multi_remove_handle($multi, $curl);
                curl_close($curl);
                if ($code > 0 && $code < 500) {
                    $done[$key] = [
                        'data'      => json_decode((string)$response, true),
                        'http_code' => $code,
                        'error'     => $code >= 400 ? ('HTTP ' . $code) : null,
                    ];
                    unset($pending[$key]);
                    continue;
                }
                $lasterror[$key] = [
                    'data'      => null,
                    'http_code' => $code,
                    'error'     => $err !== '' ? $err : ('HTTP ' . $code),
                ];
            }
            curl_multi_close($multi);
        }

        foreach (array_keys($pending) as $key) {
            $done[$key] = $lasterror[$key] ?? [
                'data'      => null,
                'http_code' => 0,
                'error'     => 'All APIs failed',
            ];
        }
        return $done;
    }

    /**
     * Empty combined session, filled from whichever report arrived first.
     *
     * @param array $row One summarise_visionado row.
     * @return array
     */
    private static function blank_session(array $row): array {
        return [
            'when'      => (string)($row['when'] ?? ''),
            'start'     => (string)($row['start'] ?? ''),
            'end'       => (string)($row['end'] ?? ''),
            'live'      => 0,
            'delayed'   => 0,
            'scheduled' => (int)($row['scheduled'] ?? 0),
            'sort'      => self::session_sort($row),
        ];
    }

    /**
     * Join key for one class. IdReunion wins over the scheduled clock.
     *
     * @param array $row
     * @return string
     */
    private static function session_key(array $row): string {
        $reunion = trim((string)($row['reunion'] ?? ''));
        if ($reunion !== '') {
            return 'r:' . $reunion;
        }
        return 't:' . trim((string)($row['when'] ?? '')) . '|' . trim((string)($row['start'] ?? ''));
    }

    /**
     * Sort value for a class date. Missing dates sort last.
     *
     * @param array $row
     * @return int
     */
    private static function session_sort(array $row): int {
        $when = trim((string)($row['when'] ?? ''));
        $start = trim((string)($row['start'] ?? ''));
        if ($when === '') {
            return PHP_INT_MAX;
        }
        $raw = $start === '' ? $when : ($when . ' ' . $start);
        $format = $start === '' ? 'd/m/Y' : 'd/m/Y H:i';
        $parsed = \DateTime::createFromFormat('!' . $format, $raw);
        if (!$parsed instanceof \DateTime) {
            return PHP_INT_MAX;
        }
        $errors = \DateTime::getLastErrors();
        if (is_array($errors) && ($errors['warning_count'] || $errors['error_count'])) {
            return PHP_INT_MAX;
        }
        return $parsed->getTimestamp();
    }

    /**
     * Oldest scheduled class first. A missing date stays at the end.
     *
     * @param array $a
     * @param array $b
     * @return int
     */
    private static function compare_sessions(array $a, array $b): int {
        return ($a['sort'] ?? PHP_INT_MAX) <=> ($b['sort'] ?? PHP_INT_MAX);
    }

    /**
     * Percentage string from General, for the requested report type.
     *
     * Live reports use PorcentajeDirecto. On-demand reports use PorcentajeDiferido,
     * or PorcentajeGrabacion in GetInformeAsistenciaAlumno.
     *
     * @param array $item General object.
     * @param int $tipo 1 live, 2 on-demand.
     * @return string|null For example "75%".
     */
    private static function extract_percent(array $item, int $tipo): ?string {
        if ($tipo === self::TIPO_DIFERIDO) {
            // PorcentajeGrabacion is the recordings percentage of GetInformeAsistenciaAlumno.
            $keys = ['PorcentajeDiferido', 'PorcentajeGrabacion'];
        } else if ($tipo === self::TIPO_DIRECTO) {
            // The live answer of GetInformeAsistenciaAlumno is not known yet: accept the
            // live names and, as fallback, the same names as the recordings answer.
            $keys = ['PorcentajeDirecto', 'PorcentajeGrabacion'];
        } else {
            return null;
        }
        foreach ($keys as $key) {
            if (!array_key_exists($key, $item) || is_array($item[$key])) {
                continue;
            }
            $value = trim((string)$item[$key]);
            if ($value === '' || $value === '-') {
                continue;
            }
            if (substr($value, -1) === '%') {
                return $value;
            }
            if (!is_numeric($value)) {
                continue;
            }
            $number = (float)$value;
            $shown = abs($number - round($number)) < 0.05
                ? (string)(int)round($number)
                : rtrim(rtrim(number_format($number, 1, '.', ''), '0'), '.');
            return $shown . '%';
        }
        return null;
    }

    /**
     * POST JSON to the UDIMA API.
     *
     * @param string $endpoint Path starting with /.
     * @param array $body JSON body.
     * @return array{data: mixed, http_code: int, error: ?string}
     */
    private static function post(string $endpoint, array $body): array {
        [$token, $urls] = self::token_and_urls();
        $headers = [
            'Authorization: Bearer ' . $token,
            'Content-Type: application/json',
        ];
        $json = json_encode($body, JSON_UNESCAPED_UNICODE);
        $lasterror = 'All APIs failed';
        $lasturl = '';
        $lastraw = '';
        $lastcode = 0;

        foreach ($urls as $base) {
            $url = rtrim($base, '/') . $endpoint;
            $ch  = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $json,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER     => $headers,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_TIMEOUT        => 15,
            ]);
            $response = curl_exec($ch);
            $code     = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err      = ($response === false) ? curl_error($ch) : '';
            curl_close($ch);
            $raw = is_string($response) ? substr($response, 0, 2000) : '';
            $lasturl = $url;
            $lastraw = $raw;
            $lastcode = $code;
            if ($code > 0 && $code < 500) {
                return [
                    'data'      => json_decode((string)$response, true),
                    'http_code' => $code,
                    'error'     => $code >= 400 ? ('HTTP ' . $code) : null,
                    'url'       => $url,
                    'raw'       => $raw,
                ];
            }
            $lasterror = $err ?: ('HTTP ' . $code);
        }

        return [
            'data'      => null,
            'http_code' => $lastcode,
            'error'     => $lasterror,
            'url'       => $lasturl,
            'raw'       => $lastraw,
        ];
    }

    /**
     * OAuth token and API base URLs (Zoom UDIMA or this plugin).
     *
     * @return array{0: string, 1: string[]}
     */
    private static function token_and_urls(): array {
        if (self::use_zoom_client()) {
            $client = new \block_zoom_udima\api_client();
            return [$client->get_access_token(), $client->get_api_urls()];
        }
        return [self::own_access_token(), self::own_api_urls()];
    }

    /**
     * Whether to delegate HTTP to block_zoom_udima.
     *
     * @return bool
     */
    private static function use_zoom_client(): bool {
        $reuse = get_config('report_courseradar', 'reusezoomapi');
        if ($reuse === '0') {
            return false;
        }
        return class_exists(\block_zoom_udima\api_client::class);
    }

    /**
     * Campus origin and which user field the API expects.
     *
     * @return array{origen: string, userid_field: string}
     */
    private static function campus_info(): array {
        if (self::use_zoom_client()) {
            return \block_zoom_udima\api_client::get_campus_info();
        }
        $campus = get_config('report_courseradar', 'campus') ?: 'udima';
        if ($campus === 'cef') {
            return ['origen' => 'cef', 'userid_field' => 'idnumber'];
        }
        return ['origen' => 'udima', 'userid_field' => 'username'];
    }

    /**
     * Request an OAuth token using this plugin's own settings.
     *
     * @return string
     */
    private static function own_access_token(): string {
        $cache = \cache::make('report_courseradar', 'oauth_tokens');
        $hit   = $cache->get('token');
        if (is_array($hit) && !empty($hit['access_token']) && time() < (($hit['expires_at'] ?? 0) - 300)) {
            return $hit['access_token'];
        }

        $postdata = 'grant_type=client_credentials'
            . '&client_id=' . urlencode((string)get_config('report_courseradar', 'client_id'))
            . '&client_secret=' . urlencode((string)get_config('report_courseradar', 'client_secret'))
            . '&scope=' . urlencode((string)get_config('report_courseradar', 'scope'));

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => (string)get_config('report_courseradar', 'token_url'),
            CURLOPT_POST           => 1,
            CURLOPT_POSTFIELDS     => $postdata,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/x-www-form-urlencoded'],
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 15,
        ]);
        $response = curl_exec($ch);
        $code     = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $decoded = json_decode((string)$response, true);
        $token   = $decoded['access_token'] ?? null;
        if (!$token) {
            throw new \moodle_exception('conexioneserror', 'report_courseradar', '', null, 'HTTP ' . $code);
        }
        $expires = (int)($decoded['expires_in'] ?? 3600);
        $cache->set('token', [
            'access_token' => $token,
            'expires_at'   => time() + $expires,
        ]);
        return $token;
    }

    /**
     * Parse the plugin's baseurl setting into a list of URLs.
     *
     * @return string[]
     */
    private static function own_api_urls(): array {
        $raw  = (string)get_config('report_courseradar', 'baseurl');
        $urls = [];
        foreach (preg_split('/\R/', $raw) as $url) {
            $url = trim($url);
            if ($url !== '' && filter_var($url, FILTER_VALIDATE_URL)) {
                $urls[] = $url;
            }
        }
        return $urls;
    }

    /**
     * Find a list of session rows inside an arbitrary JSON object.
     *
     * @param array $data Decoded payload.
     * @return array
     */
    private static function extract_list(array $data): array {
        if (self::is_list($data)) {
            return $data;
        }
        $keys = [
            'Asistencias', 'asistencias', 'Clases', 'clases', 'Sesiones', 'sesiones',
            'Conexiones', 'conexiones', 'Informe', 'informe',
            'Items', 'items', 'Resultado', 'resultado', 'data', 'Data',
        ];
        foreach ($keys as $key) {
            $isnonemptylist = isset($data[$key]) && is_array($data[$key])
                && self::is_list($data[$key]) && $data[$key] !== [];
            if ($isnonemptylist) {
                return $data[$key];
            }
        }
        foreach ($data as $value) {
            if (is_array($value) && self::is_list($value) && $value !== [] && is_array(reset($value))) {
                return $value;
            }
        }
        return [];
    }

    /**
     * Whether the array is a JSON list (0..n keys).
     *
     * @param array $data
     * @return bool
     */
    private static function is_list(array $data): bool {
        if ($data === []) {
            return true;
        }
        return array_keys($data) === range(0, count($data) - 1);
    }

    /**
     * Best-effort duration in seconds from one object.
     *
     * @param array $item
     * @return int
     */
    private static function extract_seconds(array $item): int {
        $preferred = [
            'TiempoZoom', 'TiempoTotal', 'TiempoVimeo', 'TiempoParcial',
            'HorasZoom', 'Horas', 'HorasVimeo', 'Duracion',
        ];
        foreach ($preferred as $key) {
            if (!isset($item[$key]) || is_array($item[$key]) || self::skip_duration_key($key)) {
                continue;
            }
            $parsed = self::value_to_seconds($item[$key], true);
            if ($parsed > 0) {
                return $parsed;
            }
        }
        // Named durations win. A percentage is the student time only when those
        // fields are missing or zero, which is the current informe.
        $frompercent = self::seconds_from_visionado_percent($item);
        if ($frompercent > 0) {
            return $frompercent;
        }
        foreach ($item as $key => $value) {
            $k = strtolower((string)$key);
            if (is_array($value) || self::skip_duration_key($k)) {
                continue;
            }
            $isclock = strpos($k, 'inicio') !== false || strpos($k, 'fin') !== false;
            if ($isclock) {
                continue;
            }
            $lookslike = strpos($k, 'tiempo') !== false
                || strpos($k, 'duracion') !== false
                || strpos($k, 'duration') !== false
                || strpos($k, 'horas') !== false
                || strpos($k, 'vimeo') !== false;
            // ValorClase is the class length. Student time from it is only the
            // percentage handled above. Only keys that name a duration may be
            // parsed from the remaining fields.
            if ($lookslike) {
                $parsed = self::value_to_seconds($value, true);
                if ($parsed > 0) {
                    return $parsed;
                }
            }
            if (!is_numeric($value)) {
                continue;
            }
            $num = (float)$value;
            if ($num <= 0) {
                continue;
            }
            if (strpos($k, 'min') !== false) {
                return (int)round($num * 60);
            }
            if (strpos($k, 'hora') !== false || strpos($k, 'hour') !== false) {
                return (int)round($num * 3600);
            }
            $isduration = strpos($k, 'seg') !== false
                || strpos($k, 'sec') !== false
                || strpos($k, 'tiempo') !== false
                || strpos($k, 'duracion') !== false
                || strpos($k, 'duration') !== false;
            if ($isduration) {
                return (int)round($num);
            }
        }
        return 0;
    }

    /**
     * Whether General already states the student's total, including an explicit zero.
     *
     * A list of classes must not replace that zero with the number of rows.
     *
     * @param array $general General object from the connection report.
     * @return bool
     */
    private static function has_explicit_hours(array $general): bool {
        return self::explicit_general_seconds($general, self::TIPO_DIRECTO) !== null
            || self::explicit_general_seconds($general, self::TIPO_DIFERIDO) !== null;
    }

    /**
     * Seconds of the total General already states for this report type.
     *
     * An explicit zero is kept. Null means the response did not send the field.
     *
     * @param array $general General object from the connection report.
     * @param int $tipo 1 live, 2 on-demand.
     * @return int|null
     */
    private static function explicit_general_seconds(array $general, int $tipo): ?int {
        // HorasGrabacion is the student's recording time in GetInformeAsistenciaAlumno.
        $keys = $tipo === self::TIPO_DIFERIDO
            ? ['HorasVimeo', 'HorasGrabacion', 'Horas', 'HorasZoom']
            : ['HorasZoom', 'HorasDirecto', 'Horas', 'HorasGrabacion', 'HorasVimeo'];
        $sawzero = false;
        foreach ($keys as $key) {
            if (!array_key_exists($key, $general) || is_array($general[$key])) {
                continue;
            }
            $parsed = self::value_to_seconds($general[$key], true);
            if ($parsed > 0) {
                return $parsed;
            }
            $sawzero = true;
        }
        return $sawzero ? 0 : null;
    }

    /**
     * HorasTelepresencia, HorasClaseDirecto and HorasClaseGrabacion are the planned length.
     * DuracionReal and ValorClase are the class length, not the student time.
     *
     * @param string $key
     * @return bool
     */
    private static function skip_duration_key(string $key): bool {
        $key = strtolower($key);
        return strpos($key, 'telepresencia') !== false
            || $key === 'horasclasegrabacion'
            || $key === 'horasclasedirecto'
            || $key === 'duracionreal'
            || $key === 'valorclase';
    }

    /**
     * Student seconds from PorcentajeVisionado (or PorcentajeGrabacion) of ValorClase.
     *
     * 99.97% of 1h 4' is 1.2 seconds under a full minute. A value within 2 seconds
     * of a whole minute snaps to that minute, so the label stays 1h 4m. The result
     * never exceeds ValorClase. GrabacionValida does not change the time.
     *
     * @param array $item One asistencia.
     * @return int Zero when the percentage is missing or not positive.
     */
    private static function seconds_from_visionado_percent(array $item): int {
        $percentkey = self::class_percent_key($item);
        if ($percentkey === null) {
            return 0;
        }
        $percent = self::parse_percent_number($item[$percentkey]);
        if ($percent === null || $percent <= 0) {
            return 0;
        }
        $plan = self::plan_seconds($item);
        if ($plan <= 0) {
            // No ValorClase: the percentage is of the class length, DuracionReal.
            $plan = self::class_seconds($item);
        }
        if ($plan <= 0) {
            return 0;
        }
        if ($percent >= 100) {
            return $plan;
        }
        $exact = $plan * ($percent / 100);
        $nearestminute = (int)round($exact / 60) * 60;
        if ($nearestminute > 0 && $nearestminute <= $plan && abs($exact - $nearestminute) < 2) {
            return $nearestminute;
        }
        return (int)round($exact);
    }

    /**
     * Numeric percentage, with or without a trailing % sign.
     *
     * @param mixed $value
     * @return float|null
     */
    private static function parse_percent_number($value): ?float {
        if (is_int($value) || is_float($value)) {
            return (float)$value;
        }
        if (!is_string($value)) {
            return null;
        }
        $value = trim($value);
        if ($value === '' || $value === '-') {
            return null;
        }
        if (substr($value, -1) === '%') {
            $value = trim(substr($value, 0, -1));
        }
        if (!is_numeric($value)) {
            return null;
        }
        return (float)$value;
    }

    /**
     * Bool from the informe, or null when the field was not sent.
     *
     * A future class omits GrabacionValida. The string "false" must stay false.
     *
     * @param array $item
     * @param string $key
     * @return bool|null
     */
    private static function optional_bool(array $item, string $key): ?bool {
        if (!array_key_exists($key, $item) || is_array($item[$key])) {
            return null;
        }
        $value = $item[$key];
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value)) {
            return (int)$value !== 0;
        }
        $text = strtolower(trim((string)$value));
        if ($text === '1' || $text === 'true') {
            return true;
        }
        if ($text === '0' || $text === 'false') {
            return false;
        }
        return null;
    }

    /**
     * Scheduled length in seconds. This is the 100 % of a session bar.
     *
     * ValorClase is the estimate for the slot. The informe does not report
     * student time above it, so a longer DuracionReal must not shrink the bar.
     *
     * @param array $item One asistencia.
     * @return int
     */
    private static function plan_seconds(array $item): int {
        if (!isset($item['ValorClase']) || is_array($item['ValorClase'])) {
            return 0;
        }
        return self::visionado_seconds($item['ValorClase']);
    }

    /**
     * Class length in seconds.
     *
     * DuracionReal is how long the class actually lasted. ValorClase is the
     * estimate, used when the session has not been held yet.
     *
     * @param array $item One asistencia.
     * @return int
     */
    private static function class_seconds(array $item): int {
        if (isset($item['DuracionReal']) && !is_array($item['DuracionReal'])) {
            $real = self::visionado_seconds($item['DuracionReal']);
            if ($real > 0) {
                return $real;
            }
        }
        if (!isset($item['ValorClase']) || is_array($item['ValorClase'])) {
            return 0;
        }
        return self::visionado_seconds($item['ValorClase']);
    }

    /**
     * Convert a scalar to seconds, or 0 if it is not a duration.
     *
     * @param mixed $value
     * @param bool $allowhhmm
     * @return int
     */
    private static function value_to_seconds($value, bool $allowhhmm): int {
        if (is_string($value)) {
            $parsed = self::parse_duration_string($value, $allowhhmm);
            return $parsed !== null ? $parsed : 0;
        }
        return 0;
    }

    /**
     * Parse HH:MM:SS or "5h 43'" into seconds.
     *
     * @param string $value
     * @param bool $allowhhmm Whether a two-part HH:MM value may be a duration.
     * @return int|null
     */
    private static function parse_duration_string(string $value, bool $allowhhmm = false): ?int {
        $value = trim($value);
        if (preg_match('/^\d{1,2}:\d{2}:\d{2}$/', $value)) {
            $parts = array_map('intval', explode(':', $value));
            return $parts[0] * 3600 + $parts[1] * 60 + $parts[2];
        }
        if ($allowhhmm && preg_match('/^\d{1,2}:\d{2}$/', $value)) {
            $parts = array_map('intval', explode(':', $value));
            return $parts[0] * 60 + $parts[1];
        }
        if (preg_match("/^(\d+)\s*h\s*(\d+)\s*['’′´]?\s*m?$/iu", $value, $m)) {
            return ((int)$m[1] * 3600) + ((int)$m[2] * 60);
        }
        if (preg_match_all('/(\d+)\s*(hora|minuto|segundo)/iu', $value, $m, PREG_SET_ORDER)) {
            $secs = 0;
            foreach ($m as $part) {
                $n = (int)$part[1];
                $u = function_exists('mb_strtolower') ? mb_strtolower($part[2]) : strtolower($part[2]);
                if (strpos($u, 'hora') === 0) {
                    $secs += $n * 3600;
                } else if (strpos($u, 'minuto') === 0) {
                    $secs += $n * 60;
                } else {
                    $secs += $n;
                }
            }
            return $secs;
        }
        return null;
    }

    /**
     * First non-empty string among the given keys.
     *
     * @param array $item
     * @param string[] $keys
     * @return string
     */
    private static function first_string(array $item, array $keys): string {
        foreach ($keys as $key) {
            if (isset($item[$key]) && !is_array($item[$key]) && (string)$item[$key] !== '') {
                return (string)$item[$key];
            }
        }
        return '';
    }
}
