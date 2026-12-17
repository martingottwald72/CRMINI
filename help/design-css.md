---
titel: Design und CSS-Style-Guide
gruppe: Administration
reihenfolge: 540
zielgruppe: admin
---
CRMini folgt einem ruhigen, klaren Designsystem: Systemschrift, wenige Linien, ein Akzentton, gut lesbare Kontraste (WCAG 2.2 AA) und sichtbarer Tastaturfokus. Dieses Kapitel beschreibt die Gestaltungsregeln und wie du das Aussehen anpasst, ohne Bedienbarkeit oder Barrierefreiheit zu verschlechtern.

## Wo das CSS liegt {#dateien}

- `public/assets/app.css` – das Standard-Stylesheet. Bitte nicht direkt ändern: Jedes Update überschreibt es.
- `public/assets/override.css` – dein eigenes Stylesheet. Existiert die Datei, lädt CRMini sie auf jeder App-Seite **nach** `app.css`; deine Regeln gewinnen also. Die Datei gehört nicht zum Release-Paket, ein Update lässt sie unangetastet. Hochladen per FTPS nach `public/assets/override.css`.

## Design-Variablen (Tokens) {#tokens}

Ändere zuerst Variablen, nicht einzelne Komponenten. Das hält alles stimmig.

| Variable | Standard | Wofür |
|---|---|---|
| `--accent` | #2557d6 | Hauptfarbe: Buttons, Links, aktiver Menüpunkt |
| `--accent-hover` | #1d47b3 | Hover-Zustand der Hauptfarbe |
| `--accent-soft` | #e8eefc | helle Flächen in Akzentfarbe (Hinweise, Hover) |
| `--brand-logo-text` | "CRMini" | Text oben in der Seitenleiste |
| `--surface` | #ffffff | Karten und Inhaltsflächen |
| `--surface-2` | #f5f6f8 | Seitenhintergrund, Tabellenköpfe |
| `--surface-3` | #eceef2 | abgesetzte Flächen |
| `--border` / `--border-strong` | #e2e5ea / #c9ced6 | Linien und Feldränder |
| `--text` / `--text-2` | #1b1f24 / #5b6470 | Haupt- und Nebentext |
| `--success` / `--success-soft` | #1e7a3d / #e6f4ea | Erfolg, gewonnen |
| `--warning` / `--warning-soft` | #8a5a00 / #fdf3dc | Warnung, Testmandant |
| `--danger` / `--danger-soft` | #b42318 / #fdecea | Fehler, überfällig, verloren |
| `--font` | Systemschrift | Schriftfamilie |
| `--fs-xs` … `--fs-3xl` | 12 · 13 · 14 · 16 · 18 · 22 · 28 px | Schriftgrößen (Basis 14 px) |
| `--sp-1` … `--sp-7` | 4 · 8 · 12 · 16 · 24 · 32 · 48 px | Abstände im 4er-Raster |
| `--radius-sm` / `--radius-md` / `--radius-pill` | 6 / 10 / 999 px | Ecken von Feldern, Karten, Badges |
| `--shadow-overlay` | weicher Schatten | nur für Menüs, Dialoge, Hilfe |
| `--focus` | blauer Ring | Tastaturfokus – nie entfernen |
| `--sidebar-w` | 232 px | Breite der Seitenleiste |

## Beispiel: eigene Hausfarbe {#beispiel}

```css
/* public/assets/override.css */
:root {
  --accent: #0b6e69;        /* Petrol */
  --accent-hover: #08524e;
  --accent-soft: #e3f3f2;
  --brand-logo-text: "Hafenkante CRM";
}
```

## Regeln für eigene Anpassungen {#regeln}

1. **Kontrast:** Text auf Fläche mindestens 4,5 : 1, große Schrift und Bedienelemente mindestens 3 : 1. `--accent` muss auf Weiß lesbar sein (Buttons tragen weiße Schrift). Prüfen z. B. mit dem WebAIM Contrast Checker.
2. **Fokus sichtbar lassen:** `outline: none` nur zusammen mit einem eigenen, deutlich sichtbaren Fokusrahmen (`box-shadow: var(--focus)`).
3. **Größen:** Klickziele mindestens 24 px, Buttons 36 px hoch. Schriftgröße nicht unter 12 px.
4. **Bewegung:** Animationen nur mit `@media (prefers-reduced-motion: no-preference)`.
5. **Keine fremden Inhalte:** kein `@import` und keine Schriften oder Bilder von fremden Servern – das wäre eine Datenübertragung an Dritte.
6. **Komponenten statt Einzelregeln:** lieber Variablen ändern als einzelne Seiten umbauen; Klassen können sich mit Updates ändern.

## Komponenten und Klassen {#komponenten}

| Klasse | Verwendung |
|---|---|
| `.page-header` | Seitenkopf mit Titel und Hauptaktion rechts |
| `.card` | weiße Karte mit Rand und Radius |
| `.btn`, `.btn-primary`, `.btn-danger`, `.btn-sm`, `.btn-link` | Buttons: neutral, Hauptaktion, gefährlich, klein, als Link |
| `.badge`, `.badge-accent`, `.badge-success`, `.badge-warning`, `.badge-danger` | Statusmarken |
| `.data`, `.table-wrap` | Tabellen (scrollen auf kleinen Bildschirmen waagerecht) |
| `.form`, `.field`, `.form-row`, `.hint`, `.req` | Formulare, Feld, zweispaltige Zeile, Hilfetext, Pflichtsternchen |
| `.flash-success`, `.flash-error`, `.flash-info` | Meldungen oben auf der Seite |
| `.kpis`, `.kpi` | Kennzahlenkacheln |
| `.board`, `.column`, `.opp-card` | Pipeline-Ansicht |
| `.timeline` | Verlauf |
| `.demo-banner` | Hinweis „Testmandant“ |
| `.help-fab`, `.help-pop` | Hilfe-Knopf mit Kapitän und Hilfefenster |

## Texte im Design {#texte}

Deutsch, neutrale Imperative („Lead erfassen“, „Speichern“), feste Begriffe: Unternehmen, Kontakt, Lead, Verkaufschance (kurz Chance), Aufgabe, Mandant. Leere Listen erklären, was zu tun ist; Fehlermeldungen sagen, was passiert ist und was hilft.
