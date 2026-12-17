<?php
declare(strict_types=1);

namespace App\Api;

use App\Sync\Registry;

/**
 * OpenAPI-3.1-Beschreibung der Agenten-API (E-030), erzeugt aus der Positivliste in App\Sync\Registry.
 * So bleiben Felder, Pflichtfelder und Aufzählungen automatisch gleich mit dem, was der Server annimmt.
 */
final class OpenApi
{
    private const TITLES = ['company' => 'Unternehmen', 'contact' => 'Kontakt', 'lead' => 'Lead', 'activity' => 'Aktivität'];

    public static function spec(string $server): array
    {
        $schemas = ['Error' => ['type' => 'object', 'properties' => ['error' => ['type' => 'object', 'properties' => [
            'status' => ['type' => 'integer'], 'message' => ['type' => 'string']]]]]];
        foreach (ApiController::AGENT_RESOURCES as $res) {
            $name = self::schemaName($res);
            $spec = Registry::spec($res);
            $schemas[$name] = ['type' => 'object', 'description' => self::TITLES[$res] . ' (gelesener Stand)', 'properties' => [
                'resource' => ['type' => 'string', 'const' => $res],
                'id' => ['type' => 'string', 'format' => 'uuid'],
                'version' => ['type' => 'integer', 'description' => 'Für Änderungen als If-Match oder base_version mitsenden (Schutz vor Überschreiben).'],
                'updated_at' => ['type' => 'string', 'description' => 'UTC, Y-m-d H:i:s'],
                'deleted' => ['type' => 'boolean'],
                'data' => ['type' => 'object', 'properties' => self::props($res, $spec['read'], $spec)],
            ]];
            $schemas[$name . 'Input'] = ['type' => 'object', 'description' => 'Schreibbare Felder; unbekannte oder geschützte Felder werden ignoriert.',
                'properties' => self::props($res, $spec['write'], $spec), 'required' => array_values(array_diff($spec['required'], $res === 'activity' ? ['type'] : []))];
        }
        $schemas['MutationResult'] = ['type' => 'object', 'properties' => [
            'mutation_id' => ['type' => 'string'], 'status' => ['type' => 'string', 'enum' => ['applied', 'conflict', 'rejected']],
            'error' => ['type' => 'string'], 'replayed' => ['type' => 'boolean'], 'record' => ['type' => 'object']]];

        $paths = [];
        $collections = ['companies' => 'company', 'contacts' => 'contact', 'leads' => 'lead', 'notes' => 'activity', 'tasks' => 'activity', 'activities' => 'activity'];
        foreach ($collections as $seg => $res) {
            $label = match ($seg) { 'notes' => 'Notizen', 'tasks' => 'Aufgaben', 'activities' => 'Aktivitäten (alle Typen)', default => self::TITLES[$res] };
            $schema = self::schemaName($res);
            $paths["/api/v1/$seg"] = [
                'get' => ['operationId' => "list_$seg", 'summary' => "$label auflisten und suchen", 'parameters' => self::listParams($res, $seg),
                    'responses' => ['200' => self::json(['type' => 'object', 'properties' => ['items' => ['type' => 'array', 'items' => ['$ref' => "#/components/schemas/$schema"]],
                        'limit' => ['type' => 'integer'], 'offset' => ['type' => 'integer']]])]],
                'post' => ['operationId' => "create_$seg", 'summary' => "$label anlegen", 'parameters' => [['$ref' => '#/components/parameters/IdempotencyKey']],
                    'requestBody' => self::json(['$ref' => "#/components/schemas/{$schema}Input"]),
                    'responses' => self::writeResponses('201')],
            ];
            $paths["/api/v1/$seg/{id}"] = [
                'parameters' => [['$ref' => '#/components/parameters/Id']],
                'get' => ['operationId' => "get_$seg", 'summary' => "$label lesen", 'responses' => ['200' => self::json(['$ref' => "#/components/schemas/$schema"]), '404' => self::error()]],
                'patch' => ['operationId' => "update_$seg", 'summary' => "$label ändern (nur gesendete Felder)",
                    'parameters' => [['$ref' => '#/components/parameters/IfMatch'], ['$ref' => '#/components/parameters/IdempotencyKey']],
                    'requestBody' => self::json(['$ref' => "#/components/schemas/{$schema}Input"]), 'responses' => self::writeResponses('200')],
                'delete' => ['operationId' => "delete_$seg", 'summary' => "$label löschen (nur mit Löschrecht des Schlüssels)",
                    'parameters' => [['$ref' => '#/components/parameters/IfMatch']], 'responses' => self::writeResponses('200')],
            ];
        }
        foreach (['leads' => 'Lead', 'companies' => 'Unternehmen', 'contacts' => 'Kontakt'] as $parent => $label) {
            foreach (['notes' => 'Notizen', 'tasks' => 'Aufgaben', 'activities' => 'Aktivitäten'] as $sub => $subLabel) {
                $paths["/api/v1/$parent/{id}/$sub"] = [
                    'parameters' => [['$ref' => '#/components/parameters/Id']],
                    'get' => ['operationId' => "list_{$parent}_$sub", 'summary' => "$subLabel zu einem $label",
                        'parameters' => [['name' => 'open', 'in' => 'query', 'schema' => ['type' => 'boolean']], ...self::pageParams()],
                        'responses' => ['200' => self::json(['type' => 'object', 'properties' => ['items' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/Activity']]]]), '404' => self::error()]],
                    'post' => ['operationId' => "create_{$parent}_$sub", 'summary' => "$subLabel zu einem $label anlegen (Verknüpfung wird gesetzt)",
                        'parameters' => [['$ref' => '#/components/parameters/IdempotencyKey']],
                        'requestBody' => self::json(['$ref' => '#/components/schemas/ActivityInput']), 'responses' => self::writeResponses('201')],
                ];
            }
        }
        foreach (['complete' => 'Aufgabe erledigen (done_at = jetzt)', 'reopen' => 'Aufgabe wieder öffnen'] as $act => $summary) {
            $paths["/api/v1/tasks/{id}/$act"] = ['parameters' => [['$ref' => '#/components/parameters/Id']],
                'post' => ['operationId' => "task_$act", 'summary' => $summary, 'responses' => self::writeResponses('200')]];
        }
        $paths['/api/v1/me'] = ['get' => ['operationId' => 'me', 'summary' => 'Eigene Person, Mandant, Rechte und Schlüsselrechte',
            'responses' => ['200' => self::json(['type' => 'object'])]]];
        $paths['/api/v1/meta'] = ['get' => ['operationId' => 'meta', 'summary' => 'Auswahllisten: Personen (id, Name für assignee_user_id), Bereiche, Aufzählungen',
            'responses' => ['200' => self::json(['type' => 'object'])]]];

        return [
            'openapi' => '3.1.0',
            'info' => ['title' => 'CRMini Agenten-API', 'version' => '1',
                'description' => "Leads, Unternehmen, Kontakte, Notizen und Aufgaben lesen, anlegen und ändern.\n"
                    . "Anmeldung: Agenten-Schlüssel aus „Apps & Geräte“ als `Authorization: Bearer crm_…`. Der Schlüssel handelt mit den Rechten der Person, "
                    . "die ihn erstellt hat, und sieht nur deren Sichtbereich im Mandanten.\n"
                    . "Verweise (company_id, contact_id, lead_id …) sind UUIDs. Zeiten in UTC (Y-m-d H:i:s oder ISO 8601). "
                    . "Änderungen mit `If-Match: <version>` schützen vor dem Überschreiben fremder Änderungen (409 = Konflikt, Datensatz neu lesen). "
                    . "Wiederholungen nach Netzfehlern mit gleichem `Idempotency-Key` legen nichts doppelt an. "
                    . "Vor dem Anlegen per `?email=` oder `?q=` nach Dubletten suchen."],
            'servers' => [['url' => $server !== '' ? $server : '/']],
            'security' => [['bearer' => []]],
            'paths' => $paths,
            'components' => [
                'securitySchemes' => ['bearer' => ['type' => 'http', 'scheme' => 'bearer', 'description' => 'Agenten-Schlüssel crm_…']],
                'parameters' => [
                    'Id' => ['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string', 'format' => 'uuid']],
                    'IfMatch' => ['name' => 'If-Match', 'in' => 'header', 'schema' => ['type' => 'string'], 'description' => 'Zuletzt gelesene version; bei Abweichung 409.'],
                    'IdempotencyKey' => ['name' => 'Idempotency-Key', 'in' => 'header', 'schema' => ['type' => 'string', 'pattern' => '^[A-Za-z0-9._:-]{8,128}$'],
                        'description' => 'Gleicher Schlüssel = gleiche Änderung; Wiederholungen liefern das erste Ergebnis (replayed: true).'],
                ],
                'schemas' => $schemas,
            ],
        ];
    }

    private static function schemaName(string $res): string
    {
        return ucfirst($res);
    }

    private static function props(string $res, array $fields, array $spec): array
    {
        $out = [];
        foreach ($fields as $f) {
            if (isset($spec['refs'][$f]) && !in_array($spec['refs'][$f], ApiController::AGENT_RESOURCES, true)) {
                continue;   // Verweise auf Chancen, Tickets, Kampagnen … sind für Agenten gesperrt
            }
            $p = match (true) {
                isset($spec['refs'][$f]) => ['type' => ['string', 'null'], 'format' => 'uuid', 'description' => 'UUID eines ' . (self::TITLES[$spec['refs'][$f]] ?? $spec['refs'][$f]) . '-Datensatzes'],
                in_array($f, Registry::DATETIME_FIELDS, true) => ['type' => ['string', 'null'], 'description' => 'Zeitpunkt; ohne Zeitzonenangabe UTC, z. B. 2026-12-24 09:00:00 oder 2026-12-24T09:00:00+01:00'],
                in_array($f, Registry::DATE_FIELDS, true) => ['type' => ['string', 'null'], 'format' => 'date'],
                in_array($f, Registry::INT_FIELDS, true), in_array($f, ['owner_user_id', 'team_id', 'score'], true) => ['type' => ['integer', 'null']],
                default => ['type' => ['string', 'null']],
            };
            if (isset(Registry::ENUMS["$res.$f"])) {
                $p['enum'] = Registry::ENUMS["$res.$f"];
            }
            if ($f === 'assignee_user_id') {
                $p['description'] = 'Person-ID aus /api/v1/meta (members); Standard: Schlüsselinhaber';
            }
            if ($res === 'lead' && $f === 'status') {
                $p['description'] = 'Erlaubte Wechsel: ' . implode('; ', array_map(fn($from, $to) => "$from → " . implode('/', $to),
                    array_keys(\App\Crm\LeadController::TRANSITIONS), \App\Crm\LeadController::TRANSITIONS)) . '. Überführen in eine Chance nur im Web.';
            }
            $out[$f] = $p;
        }
        return $out;
    }

    private static function listParams(string $res, string $seg): array
    {
        $spec = Registry::spec($res);
        $out = [['name' => 'q', 'in' => 'query', 'schema' => ['type' => 'string'], 'description' => 'Volltext (Name, Titel, Betreff, E-Mail …)']];
        foreach (['email', 'status', 'type', 'priority', 'customer_status', 'lifecycle_stage', 'source'] as $f) {
            if (in_array($f, $spec['read'], true) && !($f === 'type' && $seg !== 'activities')) {
                $out[] = ['name' => $f, 'in' => 'query', 'schema' => ['type' => 'string'], 'description' => 'exakter Wert'];
            }
        }
        foreach ($spec['refs'] as $f => $target) {
            if (!in_array($target, ApiController::AGENT_RESOURCES, true)) {
                continue;
            }
            $out[] = ['name' => $f, 'in' => 'query', 'schema' => ['type' => 'string', 'format' => 'uuid']];
        }
        if ($res === 'activity') {
            $out[] = ['name' => 'open', 'in' => 'query', 'schema' => ['type' => 'boolean'], 'description' => 'true = offen (done_at leer), false = erledigt'];
            $out[] = ['name' => 'due_before', 'in' => 'query', 'schema' => ['type' => 'string'], 'description' => 'fällig vor diesem Zeitpunkt'];
        }
        $out[] = ['name' => 'updated_since', 'in' => 'query', 'schema' => ['type' => 'string']];
        return [...$out, ...self::pageParams()];
    }

    private static function pageParams(): array
    {
        return [['name' => 'limit', 'in' => 'query', 'schema' => ['type' => 'integer', 'maximum' => 500, 'default' => 100]],
            ['name' => 'offset', 'in' => 'query', 'schema' => ['type' => 'integer', 'default' => 0]]];
    }

    private static function json(array $schema, string $description = 'OK'): array
    {
        return ['description' => $description, 'content' => ['application/json' => ['schema' => $schema]]];
    }

    private static function error(string $description = 'Nicht gefunden'): array
    {
        return self::json(['$ref' => '#/components/schemas/Error'], $description);
    }

    private static function writeResponses(string $ok): array
    {
        return [$ok => self::json(['$ref' => '#/components/schemas/MutationResult']),
            '403' => self::error('Recht fehlt (Person oder Schlüssel)'),
            '409' => self::json(['$ref' => '#/components/schemas/MutationResult'], 'Versionskonflikt – aktuellen Stand lesen'),
            '422' => self::json(['$ref' => '#/components/schemas/MutationResult'], 'Ungültige Eingabe'),
            '429' => self::error('Zu viele Anfragen')];
    }
}
