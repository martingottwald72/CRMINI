---
titel: Unternehmen
gruppe: Vertrieb
reihenfolge: 120
vorlagen: crm/companies/index, crm/companies/form, crm/companies/show
---
Unternehmen bündeln Kontakte, Verkaufschancen, Aufträge, Verträge und Tickets eines Kunden. Die Unternehmensseite zeigt außerdem den **Kundenwert** – das gesamte Geschäft mit diesem Kunden.

## Unternehmensliste {#liste}

- `q` **Unternehmen durchsuchen** – sucht in Name und Ort.
- Spaltenköpfe sortieren die Liste; **CSV-Export** für Excel.

## Felder {#felder}

- `name` **Name** – Firmenname, Pflichtfeld. CRMini warnt bei gleichem Namen vor Dubletten.
- `industry` **Branche** – frei, z. B. „Logistik“. Nutzbar in Zielgruppen und im Berichtsbaukasten.
- `city` **Ort** – Sitz bzw. Standort.
- `customer_status` **Kundenstatus** – *Interessent*, *Kunde*, *Ehemaliger Kunde* oder *Partner*. Wird für Kundenpflege und Abwanderungsauswertung genutzt.
- `employees` **Mitarbeitende** – ungefähre Anzahl.
- `parent_company_id` **Gehört zu (Muttergesellschaft)** – baut eine Firmenhierarchie auf. Die Mutter zeigt dann ihre Töchter; Kreise (A gehört zu B gehört zu A) verhindert CRMini.
- `website` **Website** – mit oder ohne https://.
- `notes` **Notizen** – Hintergrund zum Kunden.

## Rechnungsanschrift und E-Rechnung {#rechnung}

- `street` **Straße und Hausnummer** – Rechnungsanschrift; mit PLZ und Ort Pflicht für jede Rechnung.
- `postal_code` **PLZ**
- `country_code` **Land** – zweistellig, z. B. DE, AT, CH.
- `vat_id` **USt-IdNr.** des Kunden – erscheint auf der Rechnung; bei Kunden im EU-Ausland mit USt-IdNr. werden 0-%-Positionen als Reverse Charge ausgewiesen.
- `einvoice_format` **Rechnungsformat** – *ZUGFeRD* (PDF mit Rechnungsdaten) oder *XRechnung* (XML); leer: Standard aus *Einstellungen → Rechnungen*.
- `invoice_email` **E-Mail für Rechnungen** – Rechnungen gehen an diese Adresse, sonst an die Kontaktperson des Auftrags.
- `payment_term_id` **Zahlungsbedingung** – aus *Einstellungen → [Zahlungsbedingungen](/anleitung/zahlungsbedingungen)*; leer: Standardbedingung. Erscheint auf Angeboten und Rechnungen, das Zahlungsziel gilt für neue Rechnungen.
- `buyer_reference` **Käuferreferenz / Leitweg-ID** – bei öffentlichen Auftraggebern Pflicht (XRechnung). Leer: Bestellnummer bzw. Auftragsnummer. Siehe [Rechnungen](/anleitung/rechnungen).

## Unternehmensseite {#detail}

- **Geschäft mit diesem Kunden** – gewonnene Chancen, Aufträge, laufende Verträge (MRR) und Umsatz bisher, ohne Doppelzählung.
- **Kontakte** (mit *Kontakt hinzufügen*) und **Verkaufschancen** (mit *Chance anlegen*).
- Verlauf, Dateien und weitere Angaben wie überall.

## Kundenpflege {#kundenpflege}

Hat ein Kunde länger keinen Kontakt gehabt (Standard 90 Tage, einstellbar unter *Einstellungen → Service-Level*), löst CRMini den Workflow-Auslöser „Kunde seit X Tagen ohne Kontakt (Kundenpflege)“ aus – höchstens einmal im Monat je Kunde.
