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

## Unternehmensseite {#detail}

- **Geschäft mit diesem Kunden** – gewonnene Chancen, Aufträge, laufende Verträge (MRR) und Umsatz bisher, ohne Doppelzählung.
- **Kontakte** (mit *Kontakt hinzufügen*) und **Verkaufschancen** (mit *Chance anlegen*).
- Verlauf, Dateien und weitere Angaben wie überall.

## Kundenpflege {#kundenpflege}

Hat ein Kunde länger keinen Kontakt gehabt (Standard 90 Tage, einstellbar unter *Einstellungen → Service-Level*), löst CRMini den Workflow-Auslöser „Kunde seit X Tagen ohne Kontakt (Kundenpflege)“ aus – höchstens einmal im Monat je Kunde.
