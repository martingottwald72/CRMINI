---
titel: Eigene Felder, Pipelines und Phasen
gruppe: Administration
reihenfolge: 530
zielgruppe: admin
vorlagen: admin/fields, admin/pipelines
---
Mit **eigenen Feldern** ergänzt du Kontakte, Unternehmen, Leads, Verkaufschancen, Tickets und Verträge um Angaben, die dein Geschäft braucht. Mit **Pipelines** bildest du verschiedene Vertriebswege ab, z. B. Beratungsprojekte und Wartungsverträge, jeweils mit eigenen Phasen. Nötig ist das Recht `tenant.admin`.

## Eigene Felder {#eigene-felder}

- `label` **Bezeichnung** – so heißt das Feld unter *Weitere Angaben*, z. B. „Umsatzklasse“.
- `type` **Typ** – *Text*, *Zahl*, *Datum*, *Auswahl* oder *Ja/Nein*.
- `options` **Auswahlwerte** – nur bei *Auswahl*, einer je Zeile, z. B. A, B, C.

Höchstens 30 eigene Felder je Bereich. Eigene Felder erscheinen in Zielgruppen, CSV-Exporten (als zusätzliche Spalten) und – bei Auswahlfeldern – als Gruppierung im Berichtsbaukasten. Ein gelöschtes Feld nimmt seine Werte mit.

## Pipelines und Phasen {#pipelines}

- `name` **Name** – Name der Pipeline (z. B. „Wartungsverträge“) oder einer Phase (z. B. „Workshop vereinbart“).
- `kind` **Art** der Phase – *offen*, *gewonnen* oder *verloren*. Jede Pipeline braucht mindestens eine Phase jeder Art. Die Art einer Phase mit Chancen lässt sich nicht ändern – dann eine neue Phase anlegen und die Chancen verschieben.
- `probability` **Wahrscheinlichkeit in Prozent** – Vorschlag für Chancen in dieser Phase (gewonnen = 100, verloren = 0). Grundlage der gewichteten Prognose.
- `is_default` **Standard** – neue Chancen landen in der Standard-Pipeline.

Phasen sortierst du mit ↑ und ↓. Eine Phase mit Chancen lässt sich erst löschen, wenn die Chancen verschoben sind; die Standard-Pipeline und Pipelines mit Chancen lassen sich nicht löschen. Neue Pipelines starten mit den Phasen der Standard-Pipeline.
