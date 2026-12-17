<?php
declare(strict_types=1);

use App\Support\Themes;

/** Farbsets (E-029): jedes Set vollständig, Kontraste WCAG 2.2 AA, Auswahl je Mandant. */

function design_lum(string $hex): float
{
    $hex = ltrim($hex, '#');
    $c = array_map(fn($i) => hexdec(substr($hex, $i, 2)) / 255, [0, 2, 4]);
    $c = array_map(fn($v) => $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4, $c);
    return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
}

function design_contrast(string $a, string $b): float
{
    [$x, $y] = [design_lum($a), design_lum($b)];
    return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
}

/** @return array<string, array<string, string>> Farbset => Variablen */
function design_sets(): array
{
    $css = (string)file_get_contents(CRMINI_ROOT . '/public/assets/app.css');
    preg_match_all('/\[data-theme="([a-z]+)"\]\s*\{([^}]*)\}/', $css, $m, PREG_SET_ORDER);
    $out = [];
    foreach ($m as [, $key, $body]) {
        preg_match_all('/--([a-z0-9-]+):\s*(#[0-9a-fA-F]{6})/', $body, $v, PREG_SET_ORDER);
        foreach ($v as [, $name, $val]) {
            $out[$key][$name] = $val;
        }
    }
    return $out;
}

return [
    'Farbsets (E-029): 15 Sets, jedes vollständig und mit AA-Kontrasten' => function () {
        $sets = design_sets();
        T::eq(15, count(Themes::SETS), '15 Farbsets');
        T::eq(array_keys(Themes::SETS), array_keys($sets), 'jedes Set hat CSS, keine Waisen');
        foreach ($sets as $k => $v) {
            foreach (['accent', 'accent-hover', 'accent-soft', 'accent-2', 'page-bg', 'side-bg', 'side-fg', 'side-muted', 'side-hover', 'side-active-bg', 'side-active-fg'] as $need) {
                T::ok(isset($v[$need]), "$k setzt --$need");
            }
            $pairs = [
                ['#ffffff', $v['accent'], 'weiße Schrift auf Hauptfarbe'], ['#ffffff', $v['accent-hover'], 'weiße Schrift auf Hover'],
                [$v['accent'], $v['accent-soft'], 'Hauptfarbe auf heller Fläche'], [$v['accent'], $v['page-bg'], 'Links auf Seitenhintergrund'],
                ['#1b1f24', $v['page-bg'], 'Text auf Seite'], ['#5b6470', $v['page-bg'], 'Nebentext auf Seite'],
                [$v['side-fg'], $v['side-bg'], 'Menütext'], [$v['side-muted'], $v['side-bg'], 'Menü-Zwischenüberschriften'],
                [$v['side-fg'], $v['side-hover'], 'Menü beim Überfahren'], [$v['side-active-fg'], $v['side-active-bg'], 'aktiver Menüpunkt'],
            ];
            foreach ($pairs as [$fg, $bg, $what]) {
                T::ok(design_contrast($fg, $bg) >= 4.5, sprintf('%s: %s mindestens 4,5:1 (ist %.2f)', $k, $what, design_contrast($fg, $bg)));
            }
        }
    },

    'Farbsets (E-029): Auswahl je Mandant, nur gültige Werte, nur mit tenant.admin' => function () {
        $env = new Env();
        $t = $env->tenant('Alpha', 'alpha');
        $b = $env->tenant('Beta', 'beta');
        $env->member($t, $env->user('chef@alpha.de'), 'admin');
        $env->member($t, $env->user('berater@alpha.de'), 'consultant');
        $env->member($b, $env->user('chef@beta.de'), 'admin');
        $br = $env->browser();
        $br->login('chef@alpha.de');
        T::contains('data-theme="hafenblau"', $br->get('/t/alpha')->body, 'Standard-Farbset');
        $page = $br->get('/t/alpha/settings')->body;
        T::eq(15, substr_count($page, 'name="color_set"'), '15 Auswahlmöglichkeiten');
        T::ok(!str_contains($page, 'style="'), 'keine Inline-Styles (CSP)');
        T::eq(303, $br->post('/t/alpha/settings', ['section' => 'design', 'color_set' => 'petrol'])->status, 'gespeichert');
        T::contains('data-theme="petrol"', $br->get('/t/alpha')->body, 'Farbset aktiv');
        $br->post('/t/alpha/settings', ['section' => 'design', 'color_set' => '"><script>']);
        T::contains('data-theme="hafenblau"', $br->get('/t/alpha')->body, 'ungültiger Wert fällt auf Standard zurück');
        $other = $env->browser();
        $other->login('chef@beta.de');
        $br->post('/t/alpha/settings', ['section' => 'design', 'color_set' => 'graphit']);
        T::contains('data-theme="hafenblau"', $other->get('/t/beta')->body, 'anderer Mandant unberührt');
        $cons = $env->browser();
        $cons->login('berater@alpha.de');
        T::eq(403, $cons->post('/t/alpha/settings', ['section' => 'design', 'color_set' => 'koralle'])->status, 'ohne tenant.admin verboten');
    },
];
