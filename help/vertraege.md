---
titel: Verträge
gruppe: Vertrieb
reihenfolge: 170
vorlagen: sales/contracts/index, sales/contracts/form, sales/contracts/show
---
Verträge bilden wiederkehrende Leistungen ab – Wartung, Retainer, Lizenzen, Service-Pakete. CRMini überwacht Laufzeit, Kündigungsfrist und Verlängerung, berechnet den monatlichen wiederkehrenden Umsatz (MRR) und legt rechtzeitig eine Verlängerungs-Chance an.

## Felder {#felder}

- `title` **Titel** – z. B. „Wartungsvertrag Lagersoftware“.
- `company_id` **Kunde** – das Unternehmen.
- `product_id` **Produkt** – die vertragliche Leistung aus dem Produktkatalog (optional).
- `value` **Wert je Abrechnung (€ netto)** – Betrag pro Abrechnungszeitraum.
- `billing_interval` **Abrechnung** – *monatlich*, *quartalsweise*, *jährlich* oder *einmalig*. Daraus rechnet CRMini den MRR (z. B. jährlich 1.200 € = 100 € MRR).
- `start_date` **Beginn** des Vertrags.
- `end_date` **Ende der Laufzeit** – aktuelles Laufzeitende.
- `renewal_term_months` **Verlängerung um (Monate)** – um wie viel sich der Vertrag verlängert, wenn er nicht gekündigt wird.
- `notice_period_days` **Kündigungsfrist (Tage)** – vor dem Laufzeitende.
- `auto_renew` **Verlängert sich automatisch, wenn nicht gekündigt** – dann verlängert CRMini das Laufzeitende selbst.

## Verlängerung {#verlaengerung}

Rechtzeitig vor Ablauf (Standard 30 Tage, einstellbar unter *Einstellungen → Allgemein*, „Verlängerungs-Vorlauf“) löst CRMini den Auslöser „Vertragsverlängerung steht an“ aus und legt eine **Verlängerungs-Chance** an. Die Standard-Regel plant zusätzlich ein Verlängerungsgespräch.

## Kündigung {#kuendigung}

- `cancel_reason` **Grund** – Pflichtfeld, z. B. „Budget gestrichen“. Fließt in die Auswertung *Abwanderung*.
- `immediate` **sofort beenden (statt zum Laufzeitende)** – ohne Haken läuft der Vertrag bis zum nächstmöglichen Termin (unter Beachtung der Kündigungsfrist) aus, Status *Gekündigt (läuft aus)*. Mit Haken endet er sofort.

Status: *Entwurf*, *Aktiv*, *Gekündigt (läuft aus)*, *Beendet*, *Abgelaufen*. Workflow-Auslöser: „Vertrag angelegt“ und „Vertrag gekündigt“. Tickets können einem Vertrag zugeordnet werden (Leistungsanspruch); die Vertragsseite zeigt sie.
