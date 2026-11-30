---
name: design-system
description: Designregeln, Komponenten und Barrierefreiheit der CRM-Oberfläche. Verwenden beim Bauen oder Prüfen von Templates, CSS und Mandanten-CSS.
---

# Designsystem

**Zweck:** Ruhige, konsistente, zugängliche Oberfläche (WCAG 2.2 AA).

**Aktivierung:** Neue Seite/Komponente, CSS-Änderung, Mandanten-Branding, Review.

**Verbindliche Regeln** (Details: `DESIGN.md`)
- Nur Tokens aus `:root` in `public/assets/app.css` verwenden; keine Hex-Werte in Komponenten.
- Komponenten über `templates/partials/` (page-header, table, empty-state, flash, form-field, badge).
- Jede Seite: Titel, Primäraktion rechts im Seitenkopf, Zustände Leer/Fehler/keine Rechte.
- Fokus sichtbar (`:focus-visible`), Ziele ≥ 24×24 px, Labels an allen Feldern, Kanban hat Tastatur-Alternative (Phase-Auswahl).
- Mandanten-CSS: separates Stylesheet, keine `@import`/`url()`, nicht auf Login und Rücksetzweg.

**Eingaben:** Seitenzweck, Daten, Aktionen, Rechte.
**Ergebnisse:** Template + ggf. Komponenten-CSS.

**Abnahme**
- [ ] Tastatur: alle Aktionen erreichbar, Reihenfolge logisch
- [ ] Kontrast ≥ 4,5:1 Text, ≥ 3:1 UI
- [ ] 360 px, 768 px, 1280 px geprüft
- [ ] Deutsche Texte konkret, Begriffe konsistent
