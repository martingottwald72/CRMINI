---
titel: Angebote
gruppe: Vertrieb
reihenfolge: 150
vorlagen: crm/quotes/index, crm/quotes/form, crm/quotes/show, crm/quotes/version-fields
---
Angebote entstehen immer aus einer Verkaufschance. Sie haben Positionen mit Steuersätzen, laufende Nummern und Versionen: jede Überarbeitung erzeugt eine neue Version, frühere bleiben nachvollziehbar. Versendet wird ein persönlicher Link, über den der Kunde das Angebot ansieht, als PDF druckt und verbindlich online annimmt.

## Ablauf {#ablauf}

1. In der Chance **Angebot erstellen** → Titel, Positionen, Gültigkeit, Leistungsbeschreibung → **Angebot anlegen** (Version 1, Status *Entwurf*).
2. **Dokument drucken / PDF** zeigt das Angebot so, wie der Kunde es sieht – mit Logo, Absender, Bedingungen und Fußzeile aus der [Dokumentvorlage](/anleitung/dokumentvorlagen) (ohne Vorlage aus *Einstellungen → Angebotsdokumente*).
3. **An Kunden senden** – Mail mit persönlichem Link. Der Status wird *Versendet*, und der Wert der Chance wird auf den Angebotswert gesetzt (wenn sie noch offen ist und du sie ändern darfst).
4. Der Kunde nimmt **online an** (Name eintippen, bestätigen). CRMini speichert den Nachweis (Prüfsumme des Dokuments, Zeitpunkt, gekürzte IP), setzt das Angebot auf *Angenommen* und die Chance auf *Gewonnen*. Alternativ erfasst du Annahme oder Ablehnung von Hand.
5. Weiter mit **Auftrag & Projekt anlegen** in der Chance.

## Felder {#felder}

- `title` **Titel** – erscheint auf dem Dokument, z. B. „Prozessberatung Lager – Phase 1“. Pflichtfeld.
- `item_product` **Produkt** – wählt eine Leistung aus dem Produktkatalog; Beschreibung, Preis und Steuersatz werden vorgeschlagen.
- `item_desc` **Beschreibung** der Position, z. B. „Workshop Ist-Analyse (2 Tage)“.
- `item_qty` **Menge** – auch mit Komma, z. B. 1,5 (Tage).
- `item_price` **Einzelpreis netto** – z. B. 1.200,00.
- `item_discount` **Rabatt** in Prozent je Position.
- `item_tax` **Umsatzsteuer** – 0, 7 oder 19 %; leer übernimmt den Satz aus dem Produkt (sonst 19 %).
- `amount` **Pauschalbetrag netto** – nur wenn du keine Positionen angibst.
- `currency` **Währung** – ISO-Kürzel, Standard EUR.
- `valid_until` **Gültig bis** – bis dahin funktioniert auch der Annahme-Link. Ohne Datum gilt der Link 60 Tage.
- `scope_text` **Leistungsbeschreibung** – was genau geliefert wird; erscheint im Dokument.
- `to_email` **Empfänger** – an wen der Link geht.
- `snippet_id` **Textbaustein** – übernimmt einen gültigen Vertriebsbaustein in die Nachricht (siehe [Textbausteine](/anleitung/textbausteine)).
- `message` **Persönliche Nachricht (optional)** – kurzer Begleittext in der Mail.
- **Dokument bearbeiten** – Texte, Logo, Farben und Größen nur für dieses Angebot ändern (siehe [Dokumentvorlagen](/anleitung/dokumentvorlagen#ablauf)); beim Versand wird die Gestaltung festgehalten.
- `template_id` **Dokumentvorlage** – erscheint, wenn es mehrere [Dokumentvorlagen](/anleitung/dokumentvorlagen) gibt; leer heißt Standardvorlage.

## Versionen und Status {#status}

- **Angebot überarbeiten → Neue Version anlegen** – ändert Positionen oder Texte; der Annahme-Link zeigt immer die aktuelle Version.
- Status: *Entwurf → Versendet → Angenommen / Abgelehnt*. Mit den Knöpfen **Als versendet markieren**, **Annahme erfassen**, **Ablehnung erfassen** und **Zurück in Entwurf** setzt du ihn von Hand, z. B. bei Annahme per Mail.
- Workflow-Auslöser: „Angebot angenommen“ und „Angebot abgelehnt“.
