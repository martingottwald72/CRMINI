<?php
declare(strict_types=1);

namespace App\Marketing;

use App\Core\Db;
use App\Core\HttpException;

/**
 * Formulardesigner (E-042): Feldtypen, Gestaltungselemente (Bereich, Trennlinie, Hinweis, Seitenumbruch), Prüfung der Eingaben,
 * Punktwertung für Tests und Speicherung der Antworten in form_answers (eine Zeile je Feld und Eingang).
 * Nur geprüfte Werte: Typen aus der Positivliste, Texte mit Längengrenzen, Ausgabe immer escaped.
 */
final class FormDesigner
{
    /** Eingabefelder: Typ => Bezeichnung */
    public const INPUTS = [
        'text' => 'Textzeile', 'textarea' => 'Textfeld (mehrzeilig)', 'email' => 'E-Mail', 'phone' => 'Telefon', 'number' => 'Zahl', 'date' => 'Datum',
        'select' => 'Auswahlliste', 'radio' => 'Einfachauswahl (Optionen)', 'checkbox' => 'Mehrfachauswahl (Häkchen)', 'check' => 'Einzelnes Häkchen (Ja/Zustimmung)',
        'rating' => 'Bewertung (Skala)',
    ];
    /** Gestaltungselemente ohne Eingabe */
    public const LAYOUT = ['section' => 'Bereich (Überschrift mit Text)', 'divider' => 'Trennlinie', 'info' => 'Hinweistext', 'page' => 'Seitenumbruch'];
    /** Typen mit Antwortoptionen */
    public const CHOICE = ['select', 'radio', 'checkbox'];
    /** Zuordnung zu Lead-/Ticket-/Kontaktfeldern */
    public const MAPS = ['name' => 'Name (vollständig)', 'first_name' => 'Vorname', 'last_name' => 'Nachname', 'email' => 'E-Mail', 'company' => 'Firma',
        'phone' => 'Telefon', 'message' => 'Nachricht'];
    public const MODES = ['form' => 'Formular', 'survey' => 'Umfrage', 'test' => 'Test / Quiz'];
    public const TARGETS = ['lead' => 'Lead anlegen (Interessent, mit Double-Opt-In)', 'case' => 'Ticket anlegen (Service-Anfrage)',
        'store' => 'Nur Ergebnisse speichern (Umfrage, Test, Anmeldung)', 'newsletter' => 'Newsletter-Anmeldung (Mail-Catcher, Double-Opt-In)'];
    public const TOPIC_CHOICE = ['confirm' => 'Auf der Bestätigungsseite (Standard)', 'form' => 'Im Formular', 'fixed' => 'Keine Auswahl – alle angebotenen Kategorien'];
    /** Feldnamen, die das öffentliche Formular selbst nutzt */
    private const RESERVED = ['website', 'consent', 'embed', 'topics', 'token', 'csrf', '_csrf', 'page'];
    public const MAX_FIELDS = 150;

    public static function isInput(string $type): bool
    {
        return isset(self::INPUTS[$type]);
    }

    public static function typeLabel(string $type): string
    {
        return self::INPUTS[$type] ?? self::LAYOUT[$type] ?? $type;
    }

    /** Standardfelder älterer Formulare (ohne eigene Felder): gleiche Feldnamen wie bisher, damit eingebundener Code weiter funktioniert. */
    public static function defaultFields(): array
    {
        $f = static fn(string $key, string $type, string $label, bool $req, ?string $map) => ['id' => null, 'type' => $type, 'field_key' => $key, 'label' => $label,
            'help' => null, 'required' => (int)$req, 'options' => [], 'points' => 0, 'maps_to' => $map];
        return [$f('name', 'text', 'Name', true, 'name'), $f('email', 'email', 'E-Mail', true, 'email'), $f('company', 'text', 'Firma', false, 'company'),
            $f('phone', 'phone', 'Telefon', false, 'phone'), $f('message', 'textarea', 'Ihre Nachricht', false, 'message')];
    }

    /** Vorlagen für neue Formulare je Zweck. */
    public static function starterFields(string $preset): array
    {
        $f = static fn(string $type, string $label, bool $req = false, ?string $map = null, array $options = [], ?string $help = null) => ['id' => null, 'type' => $type,
            'field_key' => '', 'label' => $label, 'help' => $help, 'required' => (int)$req, 'options' => $options, 'points' => 0, 'maps_to' => $map];
        $o = static fn(string ...$l) => array_map(fn($x) => ['label' => $x, 'correct' => false], $l);
        return match ($preset) {
            'catcher' => [$f('email', 'E-Mail-Adresse', true, 'email')],
            'catcher_name' => [$f('text', 'Vorname', false, 'first_name'), $f('text', 'Nachname', false, 'last_name'), $f('email', 'E-Mail-Adresse', true, 'email')],
            'survey' => [$f('section', 'Über Sie', false, null, [], 'Die Umfrage dauert etwa zwei Minuten.'), $f('rating', 'Wie zufrieden sind Sie insgesamt?', true, null, $o('5')),
                $f('radio', 'Wie sind Sie auf uns aufmerksam geworden?', false, null, $o('Empfehlung', 'Suchmaschine', 'Veranstaltung', 'Sonstiges')),
                $f('page', 'Ihre Meinung'), $f('textarea', 'Was können wir besser machen?')],
            'test' => [$f('section', 'Wissenstest', false, null, [], 'Wählen Sie jeweils die richtige Antwort.'),
                $f('radio', 'Frage 1', true, null, [['label' => 'Richtige Antwort', 'correct' => true], ['label' => 'Falsche Antwort', 'correct' => false]])],
            'empty' => [],
            default => self::defaultFields(),
        };
    }

    /** Felder eines Formulars in Reihenfolge (ohne gelöschte); ohne eigene Felder die Standardfelder. */
    public static function fields(Db $db, array $form, bool $withDefaults = true): array
    {
        $rows = $db->all('SELECT * FROM form_fields WHERE tenant_id = ? AND form_id = ? AND deleted_at IS NULL ORDER BY position, id', [$form['tenant_id'], $form['id']]);
        foreach ($rows as &$r) {
            $r['options'] = self::decodeOptions($r['options']);
        }
        unset($r);
        if (!$rows && $withDefaults && !self::hasDesign($db, $form)) {
            return self::defaultFields();
        }
        return $rows;
    }

    /** Wurde das Formular schon im Designer bearbeitet (auch wenn heute alle Felder gelöscht sind)? */
    public static function hasDesign(Db $db, array $form): bool
    {
        return (bool)$db->value('SELECT designed FROM web_forms WHERE tenant_id = ? AND id = ?', [$form['tenant_id'], $form['id']]);
    }

    public static function decodeOptions(?string $json): array
    {
        $out = [];
        foreach (json_decode((string)$json, true) ?: [] as $o) {
            if (is_array($o) && isset($o['label']) && is_string($o['label'])) {
                $out[] = ['label' => $o['label'], 'correct' => !empty($o['correct'])];
            }
        }
        return $out;
    }

    /** Optionen aus dem Textfeld: eine je Zeile, richtige Antwort mit vorangestelltem „*“. */
    public static function parseOptions(string $text): array
    {
        $out = [];
        $seen = [];
        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            $line = trim($line);
            $correct = str_starts_with($line, '*');
            $label = mb_substr(trim(ltrim($line, '*')), 0, 190);
            if ($label === '' || isset($seen[$label])) {
                continue;
            }
            $seen[$label] = true;
            $out[] = ['label' => $label, 'correct' => $correct];
            if (count($out) >= 50) {
                break;
            }
        }
        return $out;
    }

    public static function optionsText(array $options): string
    {
        return implode("\n", array_map(fn($o) => ($o['correct'] ? '* ' : '') . $o['label'], $options));
    }

    /** Höchstwert einer Bewertungsskala (3–10, Standard 5). */
    public static function ratingMax(array $field): int
    {
        $n = (int)($field['options'][0]['label'] ?? 5);
        return $n >= 3 && $n <= 10 ? $n : 5;
    }

    /** Technischer Feldname aus der Bezeichnung (a–z, 0–9, _), eindeutig im Formular. */
    public static function makeKey(string $label, array $taken, string $type): string
    {
        $s = mb_strtolower($label);
        $s = strtr($s, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);
        $s = (string)preg_replace('/[^a-z0-9]+/', '_', (string)iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s));
        $s = trim($s, '_');
        $s = substr($s, 0, 32);
        if ($s === '' || ctype_digit($s[0]) || in_array($s, self::RESERVED, true)) {
            $s = ($s === '' ? (self::isInput($type) ? 'feld' : $type) : 'feld_' . $s);
        }
        $key = $s;
        for ($i = 2; in_array($key, $taken, true); $i++) {
            $key = substr($s, 0, 36) . '_' . $i;
        }
        return $key;
    }

    /**
     * Designer anwenden: übermittelte Felder prüfen, Aktion (hinzufügen, verschieben, entfernen) ausführen und speichern.
     * @param array $posted fields[i][id,type,label,help,required,options,points,maps_to]
     * @param string $op save | add:<typ> | up:<i> | down:<i> | del:<i>
     * @return int|null Position des zuletzt berührten Feldes (für den Sprung auf der Seite)
     */
    public static function apply(Db $db, array $form, array $posted, string $op): ?int
    {
        $tid = (int)$form['tenant_id'];
        $existing = [];
        foreach ($db->all('SELECT * FROM form_fields WHERE tenant_id = ? AND form_id = ? AND deleted_at IS NULL', [$tid, $form['id']]) as $r) {
            $existing[(int)$r['id']] = $r;
        }
        $list = [];
        foreach (array_slice(is_array($posted) ? $posted : [], 0, self::MAX_FIELDS) as $p) {
            if (!is_array($p)) {
                continue;
            }
            $type = (string)($p['type'] ?? '');
            if (!self::isInput($type) && !isset(self::LAYOUT[$type])) {
                continue;
            }
            $id = (int)($p['id'] ?? 0);
            if ($id && !isset($existing[$id])) {
                throw new HttpException(422, 'Unbekanntes Feld.');
            }
            if ($id) {
                $type = (string)$existing[$id]['type'];   // Typ bleibt fest, damit gespeicherte Antworten passen
            }
            $map = (string)($p['maps_to'] ?? '');
            $options = in_array($type, self::CHOICE, true) ? self::parseOptions((string)($p['options'] ?? '')) : [];
            if ($type === 'rating') {
                $n = (int)($p['options'] ?? 5);
                $options = [['label' => (string)($n >= 3 && $n <= 10 ? $n : 5), 'correct' => false]];
            }
            $list[] = ['id' => $id ?: null, 'type' => $type, 'field_key' => $id ? '' : (string)($p['key'] ?? ''), 'label' => mb_substr(trim((string)($p['label'] ?? '')), 0, 255),
                'help' => mb_substr(trim((string)($p['help'] ?? '')), 0, 2000) ?: null,
                'required' => self::isInput($type) && !empty($p['required']) ? 1 : 0, 'options' => $options,
                'points' => self::isInput($type) ? max(0, min(100, (int)($p['points'] ?? 0))) : 0,
                'maps_to' => self::isInput($type) && isset(self::MAPS[$map]) ? $map : null];
        }
        $focus = null;
        [$verb, $arg] = array_pad(explode(':', $op, 2), 2, '');
        $i = (int)$arg;
        if ($verb === 'add' && (self::isInput($arg) || isset(self::LAYOUT[$arg]))) {
            if (count($list) >= self::MAX_FIELDS) {
                throw new HttpException(422, 'Höchstens ' . self::MAX_FIELDS . ' Elemente je Formular.');
            }
            $label = ['section' => 'Neuer Bereich', 'divider' => '', 'info' => 'Hinweis', 'page' => ''][$arg] ?? 'Neue Frage';
            $new = ['id' => null, 'type' => $arg, 'label' => $label, 'help' => null, 'required' => 0, 'points' => 0, 'maps_to' => null,
                'options' => in_array($arg, self::CHOICE, true) ? [['label' => 'Option 1', 'correct' => false], ['label' => 'Option 2', 'correct' => false]]
                    : ($arg === 'rating' ? [['label' => '5', 'correct' => false]] : [])];
            if ($arg === 'email' && !in_array('email', array_column($list, 'maps_to'), true)) {
                $new['maps_to'] = 'email';
                $new['label'] = 'E-Mail-Adresse';
            }
            $list[] = $new;
            $focus = count($list) - 1;
        } elseif ($verb === 'up' && $i > 0 && isset($list[$i])) {
            [$list[$i - 1], $list[$i]] = [$list[$i], $list[$i - 1]];
            $focus = $i - 1;
        } elseif ($verb === 'down' && isset($list[$i + 1])) {
            [$list[$i + 1], $list[$i]] = [$list[$i], $list[$i + 1]];
            $focus = $i + 1;
        } elseif ($verb === 'del' && isset($list[$i])) {
            array_splice($list, $i, 1);
            $focus = max(0, $i - 1);
        }
        // Jede Zuordnung höchstens einmal
        $usedMaps = [];
        foreach ($list as &$f) {
            if ($f['maps_to'] !== null) {
                if (isset($usedMaps[$f['maps_to']])) {
                    throw new HttpException(422, 'Die Zuordnung „' . self::MAPS[$f['maps_to']] . '“ ist mehreren Feldern zugewiesen. Bitte nur einem Feld zuordnen.');
                }
                $usedMaps[$f['maps_to']] = true;
            }
            if (self::isInput($f['type']) && $f['label'] === '') {
                $f['label'] = 'Frage ohne Titel';
            }
            if (in_array($f['type'], self::CHOICE, true) && !$f['options']) {
                throw new HttpException(422, 'Das Feld „' . $f['label'] . '“ braucht mindestens eine Option (eine je Zeile).');
            }
        }
        unset($f);
        self::save($db, $form, $list, $existing);
        return $focus;
    }

    /** Liste speichern: vorhandene aktualisieren, neue anlegen, entfernte löschen (mit Antworten: nur ausblenden, Ergebnisse bleiben). */
    public static function save(Db $db, array $form, array $list, ?array $existing = null): void
    {
        $tid = (int)$form['tenant_id'];
        $fid = (int)$form['id'];
        if ($existing === null) {
            $existing = [];
            foreach ($db->all('SELECT * FROM form_fields WHERE tenant_id = ? AND form_id = ? AND deleted_at IS NULL', [$tid, $fid]) as $r) {
                $existing[(int)$r['id']] = $r;
            }
        }
        $db->tx(function () use ($db, $tid, $fid, $list, $existing) {
            $now = utc_now();
            $db->run('UPDATE web_forms SET designed = 1 WHERE tenant_id = ? AND id = ?', [$tid, $fid]);
            $keep = array_filter(array_column($list, 'id'));
            foreach ($existing as $id => $r) {
                if (!in_array($id, $keep, true)) {
                    if ($db->value('SELECT 1 FROM form_answers WHERE tenant_id = ? AND field_id = ?', [$tid, $id])) {
                        // Schlüssel freigeben, damit ein neues Feld gleichen Namens möglich bleibt
                        $db->run('UPDATE form_fields SET deleted_at = ?, field_key = ?, updated_at = ? WHERE tenant_id = ? AND id = ?',
                            [$now, substr('x' . $id . '_' . $r['field_key'], 0, 40), $now, $tid, $id]);
                    } else {
                        $db->run('DELETE FROM form_fields WHERE tenant_id = ? AND id = ?', [$tid, $id]);
                    }
                }
            }
            // Feldnamen bleiben nach dem Anlegen fest (eingebundener HTML-Code und Auswertung hängen daran);
            // neue Felder übernehmen einen mitgegebenen Namen (Standardfelder: name, email …) oder bilden ihn aus der Bezeichnung
            $taken = array_column($db->all('SELECT field_key FROM form_fields WHERE tenant_id = ? AND form_id = ?', [$tid, $fid]), 'field_key');
            $keys = [];
            foreach ($list as $pos => $f) {
                if ($f['id']) {
                    $cur = (string)$existing[$f['id']]['field_key'];
                    // Platzhaltername („Neue Frage“ → neue_frage) einmalig durch die echte Bezeichnung ersetzen, solange es keine Antworten gibt
                    if (preg_match('/^(neue_frage|neuer_bereich|hinweis|divider|page|section|info|feld)(_\d+)?$/', $cur) && $f['label'] !== ''
                        && !$db->value('SELECT 1 FROM form_answers WHERE tenant_id = ? AND field_id = ?', [$tid, $f['id']])) {
                        $other = array_values(array_diff($taken, [$cur]));
                        $better = self::makeKey($f['label'], $other, $f['type']);
                        if (!preg_match('/^(neue_frage|neuer_bereich|hinweis)(_\d+)?$/', $better)) {
                            $taken = $other;
                            $keys[$pos] = $better;
                            $taken[] = $better;
                            continue;
                        }
                    }
                    $keys[$pos] = $cur;
                    continue;
                }
                $want = (string)($f['field_key'] ?? '');
                $keys[$pos] = preg_match('/^[a-z][a-z0-9_]{0,39}$/', $want) && !in_array($want, $taken, true) && !in_array($want, self::RESERVED, true)
                    ? $want : self::makeKey($f['label'] !== '' ? $f['label'] : $f['type'], $taken, $f['type']);
                $taken[] = $keys[$pos];
            }
            foreach ($list as $pos => $f) {
                if ($f['id'] && $keys[$pos] !== $existing[$f['id']]['field_key']) {
                    $db->run('UPDATE form_fields SET field_key = ? WHERE tenant_id = ? AND id = ?', ['tmp_' . $f['id'], $tid, $f['id']]);
                }
            }
            foreach ($list as $pos => $f) {
                $data = ['position' => $pos, 'field_key' => $keys[$pos], 'label' => $f['label'], 'help' => $f['help'], 'required' => $f['required'],
                    'options' => $f['options'] ? json_encode(array_values($f['options']), JSON_UNESCAPED_UNICODE) : null, 'points' => $f['points'],
                    'maps_to' => $f['maps_to'], 'updated_at' => $now];
                if ($f['id']) {
                    $db->update('form_fields', $data, 'tenant_id = ? AND id = ?', [$tid, $f['id']]);
                } else {
                    $db->insert('form_fields', $data + ['tenant_id' => $tid, 'form_id' => $fid, 'type' => $f['type'], 'created_at' => $now]);
                }
            }
        });
    }

    /** Felder in Seiten aufteilen (Seitenumbruch beginnt eine neue Seite; seine Bezeichnung ist die Seitenüberschrift). */
    public static function pages(array $fields): array
    {
        $pages = [['title' => '', 'fields' => []]];
        foreach ($fields as $f) {
            if ($f['type'] === 'page') {
                if ($pages[count($pages) - 1]['fields'] || count($pages) > 1) {
                    $pages[] = ['title' => (string)$f['label'], 'fields' => []];
                } else {
                    $pages[0]['title'] = (string)$f['label'];
                }
                continue;
            }
            $pages[count($pages) - 1]['fields'][] = $f;
        }
        return array_values(array_filter($pages, fn($p, $i) => $p['fields'] || $i === 0, ARRAY_FILTER_USE_BOTH));
    }

    /** Feld mit Zuordnung suchen. */
    public static function mapped(array $fields, string $map): ?array
    {
        foreach ($fields as $f) {
            if (($f['maps_to'] ?? null) === $map) {
                return $f;
            }
        }
        return null;
    }

    /**
     * Eingaben prüfen und aufbereiten.
     * @return array{values: array<string,mixed>, mapped: array<string,string>, score: ?int, max: ?int, correct: array<string,?bool>}
     */
    public static function collect(array $fields, array $in, bool $scoring): array
    {
        $values = [];
        $mapped = [];
        $correct = [];
        $score = 0;
        $max = 0;
        foreach ($fields as $f) {
            if (!self::isInput($f['type'])) {
                continue;
            }
            $key = (string)$f['field_key'];
            $label = (string)$f['label'];
            $raw = $in[$key] ?? null;
            $val = null;
            switch ($f['type']) {
                case 'checkbox':
                    $allowed = array_column($f['options'], 'label');
                    $val = array_values(array_intersect($allowed, array_map('strval', is_array($raw) ? $raw : ($raw === null || $raw === '' ? [] : [$raw]))));
                    if (!$val) {
                        $val = null;
                    }
                    break;
                case 'select':
                case 'radio':
                    $v = is_string($raw) ? trim($raw) : '';
                    if ($v !== '' && !in_array($v, array_column($f['options'], 'label'), true)) {
                        throw new HttpException(422, 'Bitte wählen Sie bei „' . $label . '“ eine der angebotenen Antworten.');
                    }
                    $val = $v !== '' ? $v : null;
                    break;
                case 'check':
                    $val = !empty($raw) && $raw !== '0' ? 'ja' : null;
                    break;
                case 'rating':
                    $n = is_string($raw) && ctype_digit($raw) ? (int)$raw : 0;
                    if ($raw !== null && $raw !== '' && ($n < 1 || $n > self::ratingMax($f))) {
                        throw new HttpException(422, 'Bitte geben Sie bei „' . $label . '“ einen Wert von 1 bis ' . self::ratingMax($f) . ' an.');
                    }
                    $val = $n ? (string)$n : null;
                    break;
                case 'number':
                    $v = is_string($raw) ? str_replace(',', '.', trim($raw)) : '';
                    if ($v !== '' && (!is_numeric($v) || abs((float)$v) >= 1e13)) {
                        throw new HttpException(422, 'Bitte geben Sie bei „' . $label . '“ eine Zahl ein.');
                    }
                    $val = $v !== '' ? $v : null;
                    break;
                case 'date':
                    $v = is_string($raw) ? trim($raw) : '';
                    $d = $v !== '' ? \DateTimeImmutable::createFromFormat('!Y-m-d', $v) : null;
                    if ($v !== '' && (!$d || $d->format('Y-m-d') !== $v)) {
                        throw new HttpException(422, 'Bitte geben Sie bei „' . $label . '“ ein gültiges Datum an.');
                    }
                    $val = $v !== '' ? $v : null;
                    break;
                case 'email':
                    $v = is_string($raw) ? mb_strtolower(trim($raw)) : '';
                    if ($v !== '' && (!filter_var($v, FILTER_VALIDATE_EMAIL) || mb_strlen($v) > 190)) {
                        throw new HttpException(422, 'Bitte geben Sie bei „' . $label . '“ eine gültige E-Mail-Adresse an.');
                    }
                    $val = $v !== '' ? $v : null;
                    break;
                default:
                    $v = is_string($raw) ? trim(str_replace("\0", '', $raw)) : '';
                    $val = $v !== '' ? mb_substr($v, 0, $f['type'] === 'textarea' ? 4000 : ($f['type'] === 'phone' ? 60 : 190)) : null;
            }
            if ($val === null && (int)$f['required']) {
                throw new HttpException(422, in_array($f['type'], ['check'], true) ? 'Bitte bestätigen Sie „' . $label . '“.' : 'Bitte füllen Sie „' . $label . '“ aus.');
            }
            $values[$key] = $val;
            if ($f['maps_to'] && $val !== null) {
                $mapped[$f['maps_to']] = is_array($val) ? implode(', ', $val) : (string)$val;
            }
            // Punktwertung (Test): Auswahlfelder mit mindestens einer richtigen Option
            $right = array_column(array_filter($f['options'], fn($o) => $o['correct']), 'label');
            if ($scoring && $right && in_array($f['type'], self::CHOICE, true)) {
                $pts = max(1, (int)$f['points']);
                $max += $pts;
                $given = is_array($val) ? $val : ($val === null ? [] : [$val]);
                sort($given);
                sort($right);
                $ok = $given === $right;
                $correct[$key] = $ok;
                $score += $ok ? $pts : 0;
            }
        }
        if (isset($mapped['first_name']) || isset($mapped['last_name'])) {
            $mapped['name'] ??= trim(($mapped['first_name'] ?? '') . ' ' . ($mapped['last_name'] ?? ''));
        }
        return ['values' => $values, 'mapped' => $mapped, 'score' => $scoring && $max ? $score : null, 'max' => $scoring && $max ? $max : null, 'correct' => $correct];
    }

    /** Antworten als Zeilen in form_answers schreiben (nur gespeicherte Felder). */
    public static function storeAnswers(Db $db, int $tid, int $submissionId, array $fields, array $collected): void
    {
        foreach ($fields as $f) {
            if (!$f['id'] || !self::isInput($f['type'])) {
                continue;
            }
            $val = $collected['values'][$f['field_key']] ?? null;
            if ($val === null) {
                continue;
            }
            $text = is_array($val) ? implode("\n", $val) : (string)$val;
            $num = in_array($f['type'], ['number', 'rating'], true) && is_numeric($text) ? $text : null;
            $db->insert('form_answers', ['tenant_id' => $tid, 'submission_id' => $submissionId, 'field_id' => (int)$f['id'], 'value' => $text, 'value_num' => $num,
                'is_correct' => array_key_exists($f['field_key'], $collected['correct']) ? (int)$collected['correct'][$f['field_key']] : null]);
        }
    }

    /** Lesbare Fassung der Antworten ohne zugeordnete Felder (für Notizen am Lead/Ticket). */
    public static function summary(array $fields, array $values, bool $skipMapped = true): string
    {
        $lines = [];
        foreach ($fields as $f) {
            if (!self::isInput($f['type']) || ($skipMapped && $f['maps_to'])) {
                continue;
            }
            $v = $values[$f['field_key']] ?? null;
            if ($v !== null) {
                $lines[] = $f['label'] . ': ' . (is_array($v) ? implode(', ', $v) : $v);
            }
        }
        return implode("\n", $lines);
    }

    /** Auswertung je Feld: Anzahl je Option, Mittelwert bei Zahlen/Bewertungen, Anteil richtig. */
    public static function stats(Db $db, array $form, array $fields): array
    {
        $tid = (int)$form['tenant_id'];
        $out = [];
        foreach ($fields as $f) {
            if (!$f['id'] || !self::isInput($f['type'])) {
                continue;
            }
            $s = ['answers' => (int)$db->value('SELECT COUNT(*) FROM form_answers WHERE tenant_id = ? AND field_id = ?', [$tid, $f['id']])];
            if (in_array($f['type'], self::CHOICE, true) || $f['type'] === 'rating' || $f['type'] === 'check') {
                $counts = [];
                foreach ($db->all('SELECT value FROM form_answers WHERE tenant_id = ? AND field_id = ?', [$tid, $f['id']]) as $a) {
                    foreach (explode("\n", (string)$a['value']) as $v) {
                        $counts[$v] = ($counts[$v] ?? 0) + 1;
                    }
                }
                $labels = match ($f['type']) {
                    'rating' => array_map('strval', range(1, self::ratingMax($f))),
                    'check' => ['ja'],
                    default => array_column($f['options'], 'label'),
                };
                $s['counts'] = [];
                foreach ($labels as $l) {
                    $s['counts'][$l] = $counts[$l] ?? 0;
                }
            }
            if (in_array($f['type'], ['number', 'rating'], true)) {
                $avg = $db->value('SELECT AVG(value_num) FROM form_answers WHERE tenant_id = ? AND field_id = ? AND value_num IS NOT NULL', [$tid, $f['id']]);
                $s['avg'] = $avg !== null ? (float)$avg : null;
            }
            $judged = (int)$db->value('SELECT COUNT(*) FROM form_answers WHERE tenant_id = ? AND field_id = ? AND is_correct IS NOT NULL', [$tid, $f['id']]);
            if ($judged) {
                $s['correct_rate'] = (int)$db->value('SELECT COUNT(*) FROM form_answers WHERE tenant_id = ? AND field_id = ? AND is_correct = 1', [$tid, $f['id']]) / $judged;
            }
            $out[(int)$f['id']] = $s;
        }
        return $out;
    }
}
