---
titel: Verkaufschancen und Pipeline
gruppe: Vertrieb
reihenfolge: 140
vorlagen: crm/opportunities/index, crm/opportunities/board, crm/opportunities/form, crm/opportunities/show
---
Eine Verkaufschance (kurz Chance) ist ein konkretes mögliches Geschäft mit Wert, Phase und erwartetem Abschluss. In der **Pipeline** siehst du alle offenen Chancen als Spalten je Phase und schiebst sie weiter, bis sie gewonnen oder verloren sind.

## Pipeline-Ansicht {#pipeline}

- Jede Spalte ist eine Phase, z. B. *Erstgespräch → Bedarfsanalyse → Angebot → Verhandlung → Gewonnen / Verloren*. Über jeder Spalte steht die Summe der Werte.
- `stage_id` **Phase** – auf jeder Karte per Auswahl ändern (Maus oder Tastatur) und mit **Verschieben** bestätigen. Ziehen ist nicht nötig.
- *Listenansicht* zeigt dieselben Chancen als Tabelle mit CSV-Export; *Phasen pflegen* führt Administratoren zu den Pipelines.

## Felder {#felder}

- `title` **Bezeichnung** – z. B. „Prozessberatung Lager 2027“. Pflichtfeld.
- `company_id` **Unternehmen** – der Kunde.
- `contact_id` **Kontakt** – die wichtigste Ansprechperson.
- `amount` **Wert** – erwarteter Auftragswert netto, z. B. 12.500 oder 12500,00. Gespeichert wird centgenau.
- `currency` **Währung** – ISO-Kürzel, Standard EUR.
- `probability` **Wahrscheinlichkeit in %** – wird beim Phasenwechsel aus der Phase übernommen und kann angepasst werden. Wert × Wahrscheinlichkeit ergibt die gewichtete Prognose.
- `expected_close_date` **Erwartete Entscheidung** – wann der Kunde entscheidet. Grundlage der Auswertung *Prognose*.
- `next_action` **Nächster Schritt** – jede offene Chance braucht einen. Chancen ohne nächsten Schritt erscheinen auf der Startseite.
- `next_action_at` **Fällig am** – Termin für den nächsten Schritt.
- `lost_reason` **Verlustgrund** – Pflicht, wenn die Chance in die Phase *Verloren* geht, z. B. „Preis“ oder „Kein Budget“. Daraus entsteht die Auswertung *Verlustgründe*.

## Chance gewonnen – und dann? {#gewonnen}

1. Phase auf *Gewonnen* setzen. Der Workflow-Auslöser „Chance gewonnen“ feuert (Standard-Regel: Übergabeaufgabe).
2. **Auftrag & Projekt anlegen** – erzeugt Auftrag und Beratungsprojekt und plant Übergabeaufgaben. Siehe [Aufträge und Projekte](/anleitung/auftraege-projekte).
3. Für wiederkehrende Leistungen aus dem Auftrag einen **Vertrag** anlegen.

## Angebote zur Chance {#angebote}

Mit **Angebot erstellen** entsteht ein Angebot mit Positionen und Versionen. Wird es online angenommen, übernimmt die Chance den Angebotswert. Siehe [Angebote](/anleitung/angebote).

## Stillstand {#stillstand}

Chancen ohne Aktivität seit 14 Tagen lösen den Workflow-Auslöser „Chance seit 14 Tagen ohne Aktivität“ aus.
