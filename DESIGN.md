# DESIGN.md · CRMini-Designsystem

Leitbild: ruhig, klar, dicht genug für tägliche Arbeit. Orientierung an Apples Human Interface Guidelines (klare Hierarchie, Inhalte vor Chrom, konsistente Interaktionen, Systemschrift, zugängliche Bedienung) und an verbreiteten SaaS-Mustern (Seitenleiste, Seitenkopf mit Primäraktion, filterbare Tabellen, Detailseite mit Kopf + Verlauf). Eigenständige Gestaltung, keine Nachbildung fremder Marken.

## Abgeleitete Entscheidungen

| Prinzip (HIG/SaaS) | Entscheidung im CRM |
| --- | --- |
| Hierarchie durch Typografie, nicht Rahmen | Wenige Linien, Flächen in zwei Grautönen, Titel 22 px/600 |
| Vertraute Navigation | Kompakte linke Seitenleiste, aktiver Punkt hervorgehoben, Mandantenname oben fest sichtbar |
| Eine Primäraktion je Ansicht | Primärbutton rechts im Seitenkopf („Lead erfassen“) |
| Tiefe sparsam | Sehr weicher Kartenschatten (`--shadow-card`), deutlicher Schatten nur für Overlays/Menüs; Transparenz (Blur) nur in der mobilen Kopfleiste |
| Flexible Layouts | 12-Spalten-Raster ab 1024 px, einspaltig < 768 px; Tabellen blenden Nebenspalten aus |
| Zugänglichkeit | WCAG 2.2 AA, sichtbarer Fokus, Ziele ≥ 24 px (Buttons 36 px), `prefers-reduced-motion` |

## Tokens (`public/assets/app.css`, `:root`)

- **Schrift:** `system-ui, -apple-system, "Segoe UI", Roboto, sans-serif`. Skala: 12 / 13 / 14 (Basis) / 16 / 18 / 22 / 28.
- **Abstände:** 4er-Raster: 4, 8, 12, 16, 24, 32, 48.
- **Flächen:** `--surface` #ffffff, `--surface-2` #f5f6f8, `--border` #e2e5ea, Text `--text` #1b1f24, `--text-2` #5b6470 (Kontrast 5,9:1 auf Weiß).
- **Akzent:** je Farbset (E-029), Standard *Hafenblau* `--accent` #1f5fbf, Hover #174a96, Zweitfarbe `--accent-2` #f2a33a (nur dekorativ). 15 Farbsets, je Mandant unter Einstellungen wählbar; alle Kontraste ≥ 4,5:1 (Test `DesignTest`).
- **Seitenleiste:** farbig je Set (`--side-*`), hell oder dunkel; aktiver Punkt mit Fläche und Markierung in der Zweitfarbe.
- **Status:** Erfolg #1e7a3d, Warnung #8a5a00, Fehler #b42318, Info = Akzent. Badges mit hellem Hintergrund und dunklem Text.
- **Radien:** 8 (Felder, Buttons), 14 (Karten), 999 (Badges). **Schatten:** `--shadow-card` (Karten, sehr weich), `--shadow-overlay` (Menüs, Dialoge).
- Mandanten-Branding überschreibt ausschließlich dokumentierte Variablen (`--accent`, `--accent-hover`, `--accent-soft`, `--accent-2`, `--page-bg`, `--side-*`, `--brand-logo-text`) – über das Farbset oder `override.css`.

## Komponenten (`templates/partials/`)

page-header (Titel, Untertitel, Aktionen) · data-table (Sortierlink, Leerzustand) · filter-bar · form-field (Label, Hilfe, Fehler) · badge · card · flash (Erfolg/Fehler, `role=status`/`alert`) · empty-state · forbidden · confirm-dialog (`<dialog>`), menu.

## Zustände

Leer: Erklärung + Primäraktion. Fehler: was passiert ist + was tun. Keine Rechte: neutraler Hinweis, keine Datenspuren. Erfolg: Flash oben, verschwindet nicht automatisch. Laden: serverseitig gerendert, Buttons zeigen `aria-busy` beim Absenden.

## Muster

- **Lead-Liste:** Name/Titel, Unternehmen, Status, Verantwortlich, Nächste Aktion, Fällig (überfällig rot markiert + Text „überfällig“).
- **Chance-Detail:** Kopf mit Phase (Auswahl = Tastatur-Alternative zum Kanban), Wert, nächster Schritt; darunter Verlauf und Verknüpfungen.
- **Kanban:** Spalten je Phase, Karten als Links; Phasenwechsel per Formular in der Karte (kein Drag-only).

## Texte

Deutsch, Sie-Form vermeiden → neutrale Imperative („Lead erfassen“, „Speichern“). Begriffe fest: Unternehmen, Kontakt, Lead, Verkaufschance (kurz Chance), Aufgabe, Mandant.

## Eigenes CSS je Mandant (Etappe 4)

Separates Stylesheet `/t/{slug}/theme.css`, nur für `tenant.admin`; Versionen, Vorschau in isoliertem Fenster, Rücksetzen; serverseitig `@import`, `url(`, `expression(`, `behavior:` abgelehnt; Login und `/reset-theme` ohne Mandanten-CSS. Weitergehendes Styling: `public/assets/override.css` per Release.
