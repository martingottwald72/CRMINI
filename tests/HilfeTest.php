<?php
declare(strict_types=1);

use App\Help\Guide;
use App\Help\Markdown;

/** Anleitung mit Kapitän (E-028): Vollständigkeit, Sicherheit des Renderers, Suche, Kontext. */

/** Seiten, die Kundinnen und Kunden sehen oder nur Rahmen sind – dort gibt es keinen Hilfe-Knopf. */
function hilfe_ohne_knopf(string $tpl): bool
{
    return str_starts_with($tpl, 'public/') || str_starts_with($tpl, 'help/') || str_starts_with($tpl, 'layout')
        || in_array($tpl, ['error', 'crm/quotes/document'], true);
}

/** @return array<string, list<string>> Vorlage => sichtbare Feldnamen (normalisiert) */
function hilfe_inventar(): array
{
    $out = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(CRMINI_ROOT . '/templates', FilesystemIterator::SKIP_DOTS)) as $f) {
        if ($f->getExtension() !== 'php') {
            continue;
        }
        $tpl = substr($f->getPathname(), strlen(CRMINI_ROOT . '/templates/'), -4);
        $raw = (string)file_get_contents($f->getPathname());
        // PHP-Ausgaben neutralisieren, damit Tag-Enden in PHP-Ausgaben die Erkennung nicht stören
        $src = preg_replace('/<\?(?:=|php)?.*?\?>/s', '#', $raw) ?? $raw;
        $names = [];
        preg_match_all('/<(input|select|textarea)\b([^>]*)>/s', $src, $m, PREG_SET_ORDER);
        foreach ($m as $tag) {
            $attrs = $tag[2];
            if (preg_match('/type="hidden"/', $attrs) || !preg_match('/name="([^"]*)"/', $attrs, $n)) {
                continue;
            }
            $name = str_replace('[#]', '[]', $n[1]);
            if ($name === '' || $name === '_csrf' || !preg_match('/^[a-z_\[\]]+$/', $name)) {
                continue; // vollständig dynamische Namen werden über die Feldlisten erfasst
            }
            $names[] = Guide::normalizeField($name);
        }
        preg_match_all("/\[\s*'([a-z_]+(?:\[\])?)'\s*,\s*'[^']+'\s*,\s*'(text|email|url|number|money|date|datetime|textarea|select|checkbox)'/", $raw, $fm, PREG_SET_ORDER);
        foreach ($fm as $x) {
            $names[] = Guide::normalizeField($x[1]);
        }
        if ($names) {
            $out[$tpl] = array_values(array_unique($names));
        }
    }
    ksort($out);
    return $out;
}

/** @return list<string> Lücken als lesbare Zeilen */
function hilfe_luecken(): array
{
    $g = new Guide();
    $gaps = [];
    foreach (hilfe_inventar() as $tpl => $names) {
        if (hilfe_ohne_knopf($tpl)) {
            continue;
        }
        foreach ($names as $n) {
            if (!$g->field($tpl, $n)) {
                $gaps[] = "Feld $tpl: $n";
            }
        }
    }
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(CRMINI_ROOT . '/templates', FilesystemIterator::SKIP_DOTS)) as $f) {
        $tpl = substr($f->getPathname(), strlen(CRMINI_ROOT . '/templates/'), -4);
        if ($f->getExtension() === 'php' && !str_starts_with($tpl, 'partials/') && !hilfe_ohne_knopf($tpl) && !$g->forTemplate($tpl)) {
            $gaps[] = "Seite ohne Kapitel: $tpl";
        }
    }
    sort($gaps);
    return $gaps;
}

return [
    'Anleitung (E-028): jedes sichtbare Formularfeld und jede Seite hat eine Hilfe' => function () {
        $gaps = hilfe_luecken();
        T::eq([], $gaps, 'Lücken in der Anleitung');
    },

    'Anleitung (E-028): Kapitel vollständig aufgebaut, Platzhalter und Style-Guide beschrieben' => function () {
        $g = new Guide();
        $all = $g->all();
        T::ok(count($all) >= 15, 'mindestens 15 Kapitel');
        foreach ($all as $id => $a) {
            T::ok($a['titel'] !== $id && $a['kurz'] !== '', "Kapitel $id hat Titel und Einleitung");
        }
        $text = implode(' ', array_column($all, 'text'));
        foreach (['{{first_name}}', '{{last_name}}', '{{company}}', '{{tenant}}', '{{name}}', '{{ticket}}', '{{agent}}', '{{campaign}}', '--accent', 'override.css'] as $must) {
            T::contains($must, $text, "Anleitung erklärt $must");
        }
        T::ok(count(array_filter($all, fn($a) => $a['admin'])) >= 3, 'Kapitel für Administration');
        // Alle Workflow-Auslöser und -Aktionen sind erklärt
        foreach (App\Workflow\Catalog::TRIGGERS as $k => [$label]) {
            T::contains($label, $text, "Auslöser $k beschrieben");
        }
        foreach (App\Workflow\Catalog::ACTIONS as $k => [$label]) {
            T::contains($label, $text, "Aktion $k beschrieben");
        }
        foreach (App\Authz\Permissions::ADMIN_LABELS as $k => $label) {
            T::contains($k, $text, "Recht $k beschrieben");
        }
    },

    'Anleitung (E-028): Markdown wird sicher umgesetzt (kein HTML, keine javascript:-Links)' => function () {
        $md = new Markdown();
        $h = $md->render("# Titel <script>\n\nText <img src=x onerror=alert(1)> **fett** [böse](javascript:alert(1)) [gut](/anleitung) [web](https://example.com)\n\n- `feld` **Feld** – <b>x</b>\n\n| a | b |\n|---|---|\n| <i>1</i> | 2 |");
        T::ok(!str_contains($h, '<script') && !str_contains($h, '<img') && !str_contains($h, '<b>') && !str_contains($h, '<i>'), 'kein Roh-HTML');
        T::ok(!str_contains($h, 'javascript:') || !str_contains($h, 'href="javascript'), 'kein javascript:-Link');
        T::contains('href="/anleitung"', $h, 'interner Link');
        T::contains('rel="noopener noreferrer"', $h, 'externer Link abgesichert');
        T::contains('<strong>fett</strong>', $h, 'Fettdruck');
        T::ok(isset($md->fields['feld']), 'Feldhilfe erkannt');
    },

    'Anleitung (E-028): Seiten, Volltextsuche, Kontext am Feld, Knopf im Layout' => function () {
        $env = new Env();
        $t = $env->tenant('Alpha', 'alpha');
        $env->member($t, $env->user('chef@alpha.de'), 'admin');
        $br = $env->browser();
        // öffentlich lesbar (auch vor der Anmeldung)
        $r = $br->get('/anleitung');
        T::eq(200, $r->status, 'Inhaltsverzeichnis');
        T::contains('Volltextsuche', $r->body, 'Suchfeld');
        $s = $br->get('/anleitung?q=Textbaustein');
        T::contains('<mark>', $s->body, 'Treffer hervorgehoben');
        T::eq(200, $br->get('/anleitung/leads')->status, 'Kapitel');
        T::eq(404, $br->get('/anleitung/gibtsnicht')->status, 'unbekanntes Kapitel');
        $x = $br->get('/anleitung/suche?q=%3Cscript%3E');
        T::ok(!str_contains($x->body, '<script'), 'Suche gibt kein HTML zurück');
        $k = json_decode($br->get('/anleitung/kontext?vorlage=crm/leads/form&feld=title')->body, true);
        T::ok(!empty($k['feld']['html']), 'Feldhilfe für Lead-Bezeichnung');
        T::contains('/anleitung/leads#feld-title', $k['feld']['link'], 'Link zum Feld');
        $k2 = json_decode($br->get('/anleitung/kontext?vorlage=crm/leads/show&feld=assignee_user_id')->body, true);
        T::ok(!empty($k2['feld']), 'gemeinsames Feld (Verlauf) wird global gefunden');
        $k3 = json_decode($br->get('/anleitung/kontext?vorlage=../../etc/passwd&feld=x')->body, true);
        T::eq(null, $k3['seite'], 'ungültige Vorlage liefert nichts');
        // Knopf mit Kapitän auf Anmeldeseite und in der App, nicht auf Kundenseiten
        $login = $br->get('/login');
        T::contains('class="help-fab"', $login->body, 'Hilfe auf der Anmeldeseite');
        T::contains('data-help-vorlage="auth/login"', $login->body, 'Vorlage der Seite');
        $br->login('chef@alpha.de');
        $leads = $br->get('/t/alpha/leads/new');
        T::contains('data-help-vorlage="crm/leads/form"', $leads->body, 'Hilfe-Knopf kennt die Seite');
        T::contains('class="captain"', $leads->body, 'Kapitän');
        T::ok(!str_contains($br->get('/datenschutz')->body, 'help-fab'), 'kein Hilfe-Knopf auf öffentlichen Kundenseiten');
    },
];
