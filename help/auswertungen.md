---
titel: Auswertungen und Berichtsbaukasten
gruppe: Steuerung
reihenfolge: 400
vorlagen: reports/index, reports/builder
---
Die Auswertungen beantworten die typischen Fragen aus Marketing, Vertrieb und Service – immer nur über die Daten, die du sehen darfst. Jede Tabelle lässt sich als CSV herunterladen. Für eigene Fragen gibt es den Berichtsbaukasten. Nötig ist das Recht `reports.read`.

## Zeitraum {#zeitraum}

- `from` **von** / **Angelegt ab** – Beginn des Zeitraums.
- `to` **bis** – Ende des Zeitraums. Ohne Angabe gelten sinnvolle Standardzeiträume.

## Die Auswertungen {#berichte}

- **Marketing:** Kampagnen (Teilnehmer, Öffnungs-, Klick- und Reaktionsrate, Leads, Chancen, Gewonnen, Kosten pro Lead, ROI), Lead-Quellen, Lebenszyklus & Einwilligung.
- **Vertrieb:** Pipeline nach Phase, Prognose (erwarteter Abschluss, gewichtet), Nach Verantwortlichen, Verlustgründe, Angebote (erstellt, angenommen, abgelehnt, offen, Annahmequote), Vertriebsziele.
- **Service:** Offen nach Zuständigkeit, Nach Priorität, Nach Bereich, Alter offener Tickets (inkl. überfälliger Erstreaktion), Meistgelesene Wissensartikel.
- **Kunden:** Top-Kunden nach Kundenwert (Summe gewonnener Chancen + bisheriger Vertragsumsatz), Verlängerungen in 90 Tagen, Abwanderung (gekündigte/beendete Verträge in 12 Monaten, entgangener MRR), Gefährdete Kunden (offene dringende oder hohe Tickets, NPS 6 oder schlechter im letzten Jahr, gekündigte Verträge), Offene Aufgaben je Person.

## Berichtsbaukasten {#baukasten}

- `source` **Datenquelle** – *Verkaufschancen, Leads, Tickets, Kontakte, Verträge, Aktivitäten*. Nach einem Wechsel einmal **Anzeigen** wählen, damit die passenden Gruppierungen erscheinen.
- `group` **Gruppieren nach** – je nach Quelle z. B. Phase, Ergebnis (offen/gewonnen/verloren), Kampagne, Branche, Verlustgrund, Status, Quelle, Bereich, Priorität, Kanal, Kategorie, Zuständig, SLA verletzt, Lebenszyklus, Werbeeinwilligung, Ort, Rolle im Kaufprozess, Abrechnung, Produkt, Art, Verantwortlich, Monat oder ein eigenes Auswahlfeld.
- `measure` **Kennzahl** – *Anzahl*, *Summe* oder *Durchschnitt*.
- `field` **Feld (für Summe/Durchschnitt)** – z. B. Betrag, Zufriedenheit, Punkte, Wert je Abrechnung.

Die Einstellungen stehen in der Adresse – Bericht als Lesezeichen speichern und später wieder aufrufen. **Als CSV herunterladen** exportiert das Ergebnis.
