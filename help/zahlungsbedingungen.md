---
titel: Zahlungsbedingungen
gruppe: Administration
reihenfolge: 517
zielgruppe: admin
vorlagen: admin/payment-terms
---
Zahlungsbedingungen pflegst du einmal unter *Einstellungen → Zahlungsbedingungen* und ordnest sie im Unternehmensstamm zu. Sie erscheinen auf Angeboten (Platzhalter `{{zahlungsbedingung}}` in der Dokumentvorlage) und auf Rechnungen; das Zahlungsziel gilt für neue Rechnungsentwürfe. Pflegen darf, wer das Recht `tenant.admin` hat.

## So gehst du vor {#ablauf}

1. **Einstellungen → Zahlungsbedingungen → Neue Zahlungsbedingung**, z. B. „14 Tage netto“ mit dem Text „Zahlbar innerhalb von {{tage}} Tagen ohne Abzug.“ Die erste Bedingung wird automatisch **Standard**.
2. Im Unternehmen unter *Bearbeiten → Rechnungsanschrift und E-Rechnung → Zahlungsbedingung* eine Bedingung wählen. Leer heißt: die Standardbedingung gilt.
3. Neue Rechnungen übernehmen das Zahlungsziel; der Zahlungshinweis auf der Rechnung kommt aus dem Text. Ändert ihr das Zahlungsziel einer einzelnen Rechnung, folgt `{{tage}}` dem geänderten Wert.

Ohne jede Zahlungsbedingung gilt auf Rechnungen weiter das Zahlungsziel aus *Einstellungen → Rechnungen* mit dem Hinweis „Zahlbar bis … ohne Abzug.“

## Felder {#felder}

- `name` **Bezeichnung** – intern und in der Auswahl im Unternehmensstamm, z. B. „30 Tage netto“ oder „Vorkasse“. Eindeutig.
- `due_days` **Zahlungsziel (Tage)** – 0 bis 365. Fälligkeit einer Rechnung = Rechnungsdatum + Zahlungsziel.
- `text` **Text auf Dokumenten** – bis 500 Zeichen. Platzhalter: `{{tage}}` (Zahlungsziel), auf Rechnungen zusätzlich `{{faellig_am}}` (Fälligkeitsdatum). Ohne `{{faellig_am}}` ergänzt die Rechnung „Fällig am …“.
- `is_default` **Als Standard verwenden** – gilt für alle Unternehmen ohne eigene Zuordnung. Die Standardbedingung lässt sich nicht löschen und ist immer aktiv.
- `active` **Aktiv** – nur aktive Bedingungen stehen im Unternehmensstamm zur Auswahl; bestehende Zuordnungen bleiben.

**Löschen** setzt betroffene Unternehmen auf den Standard zurück. Bereits festgeschriebene Rechnungen ändern sich nie.
