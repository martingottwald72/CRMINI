# Datenmodell

Konventionen: `id` Integer-PK, Zeiten UTC `DATETIME`/`TEXT`, Soft-Delete `deleted_at`, `version` für optimistische Sperre.

## Global (ohne `tenant_id`) – bewusst wenige

| Tabelle | Zweck |
| --- | --- |
| `users` | Konten: E-Mail (eindeutig), Name, Passwort-Hash, Status, `is_operator`, `session_epoch` |
| `tenants` | Mandanten: Slug, Name, Status (`trial`, `active`, `suspended`, `cancelled`), `is_demo`, Tarif, Zeitzone |
| `schema_migrations`, `seed_runs`, `locks` | Betrieb |
| `rate_limits` | Ratenbegrenzung Login/Wiederherstellung |
| `platform_audit` | Betreiberaktionen (ohne Kundendaten) |

## Mandanteneigen (alle mit `tenant_id NOT NULL`, `UNIQUE(tenant_id,id)`)

| Tabelle | Wichtige Felder / Regeln |
| --- | --- |
| `memberships` | `user_id`, `status`; `UNIQUE(tenant_id,user_id)` |
| `roles`, `role_permissions` | Rollenvorlage; Recht + Scope (`own`/`team`/`tenant`) |
| `membership_roles` | n:m Mitgliedschaft↔Rolle (FK über `tenant_id`) |
| `teams`, `team_members` | Teamzuordnung je Mitgliedschaft |
| `invitations` | E-Mail, Rolle, `token_hash` (SHA-256), Status, Ablauf, Versandstatus |
| `companies` | Name, Website, Branche, Ort, Verantwortliche, Team |
| `contacts` | → `companies(tenant_id,id)`; Name, E-Mail, Telefon, Position |
| `leads` | Titel, Firma/Kontakt (Freitext), Quelle, Status, Priorität, nächste Aktion; `converted_opportunity_id` UNIQUE |
| `pipelines`, `pipeline_stages` | Phasen mit Position, Wahrscheinlichkeit, Art (`open`/`won`/`lost`) |
| `opportunities` | Wert `amount_cents` + `currency`, Wahrscheinlichkeit, Entscheidungsdatum, Phase, Verlustgrund, `lead_id` |
| `activities` | Typ (`task`,`call`,`meeting`,`email`,`note`,`system`), Fälligkeit, erledigt, Zuständig, Bezug zu Unternehmen/Kontakt/Lead/Chance |
| `quotes` | Nummer `A-JJJJ-NNN` (je Mandant eindeutig), Chance (Pflicht), Status, aktuelle Version |
| `quote_versions` | unveränderlich: Version, Betrag, Währung, gültig bis, Leistungsbeschreibung; `UNIQUE(tenant_id, quote_id, version_no)` |
| `orders` | Nummer `AU-JJJJ-NNN`, `UNIQUE(tenant_id, opportunity_id)` → höchstens ein Auftrag je Chance; Bezug auf angenommene Angebotsversion |
| `invoices` | E-039: Entwurf ohne Nummer; festgeschrieben mit `RE-JJJJ-NNN` (`UNIQUE(tenant_id, number)`), Typ 380/381, Status `draft`/`issued`/`paid`/`cancelled`, Bezug Auftrag/Unternehmen/stornierte Rechnung (zusammengesetzte FK), Schnappschuss (JSON), `xml_doc`/`pdf_doc` mit SHA-256 – nach Festschreiben unveränderlich |
| `invoice_items` | Positionen (Menge in Tausendstel, Einzelpreis, Rabatt, Steuersatz, Betrag in Cent) |
| `projects` | `UNIQUE(tenant_id, order_id)`; Leistungsumfang, Zeitraum, Status, Feedback (1–5) |
| `milestones` | → `projects(tenant_id,id)`; Titel, Fälligkeit, erreicht |
| `record_shares` | explizite Freigabe eines Datensatzes an eine Mitgliedschaft |
| `audit_log` | Aktion, Ressource, ID, minimale Metadaten |

Zusätzliche Spalten: `companies.street/postal_code/country_code/vat_id/invoice_email/einvoice_format/buyer_reference` und `outbound_messages.invoice_id` (E-039), `activities.project_id`, `opportunities.source_project_id` (Folgechance). In MariaDB mit zusammengesetztem FK, in SQLite ohne (E-009).

Geplant (Ausbau): `tags`, `taggings`, `custom_fields`, `custom_values`, `saved_views`, `files`, `workflows`, `workflow_versions`, `workflow_runs`, `tenant_css_versions`, `exports`.

## Isolationsregeln

- Jede Referenz auf eine Mandantentabelle ist zusammengesetzt: `FOREIGN KEY (tenant_id, company_id) REFERENCES companies(tenant_id, id)`. Damit ist eine Verknüpfung über Mandantengrenzen in der DB unmöglich.
- Referenzen auf `users` sind global, die Mitgliedschaft wird im Service geprüft.
- Eindeutigkeit immer mandantenbezogen (`UNIQUE(tenant_id, key)`).

## Statusübergänge

**Lead:** `new → contacted → qualified → converted`; aus jedem offenen Status `→ disqualified`; `disqualified → new` (Reaktivierung). `converted` ist endgültig.
**Chance:** Phase frei innerhalb der Pipeline; Wechsel in `won`-Phase setzt `won_at/closed_at`, in `lost`-Phase verlangt Verlustgrund.
**Angebot:** `draft → sent → accepted | rejected`, `sent → draft` (Überarbeitung). Neue Version nur in `draft`/`sent`, setzt `draft`. `accepted`/`rejected` endgültig; `accepted` setzt eine offene Chance auf die `won`-Phase.
**Auftrag:** nur aus Chance in `won`-Phase; legt in einer Transaktion Auftrag, Projekt und zwei Übergabeaufgaben an; `open → in_progress → completed`, `cancelled` aus offenen Zuständen.
**Projekt:** `planned`, `active`, `on_hold`, `completed`, `cancelled` frei wählbar; `completed` setzt `completed_at`.
**Konvertierung Lead → Chance:** Transaktion; legt fehlendes Unternehmen/Kontakt an; setzt `converted_opportunity_id`; wiederholter Aufruf liefert dieselbe Chance.

## Vollausbau (Migration `2026_12_16_0003`)

Alle neuen Mandantentabellen mit `tenant_id`, `UNIQUE(tenant_id,id)` und zusammengesetzten FKs; synchronisierte Tabellen zusätzlich `uuid` (`UNIQUE(tenant_id, uuid)`).

| Bereich | Tabellen |
| --- | --- |
| Einstellungen | `tenant_settings` (Schlüssel/Wert), `areas` (Bereiche: Art Vertrieb/Service, E-Mail-Alias, Schlüsselwörter, Standard-Zuständige), `tags`, `taggings` |
| Marketing | `segments` (Regeln JSON), `message_templates`, `campaigns` (Budget/Ist/erwarteter Umsatz, Segment, Bereich), `campaign_steps` (Ablauf), `campaign_members` (Status, Schrittposition, nächster Schritt, Token), `campaign_events`, `outbound_messages` (Warteschlange, Status, Grund, Links), `consent_log`, `suppressions` (Hash der E-Mail), `web_forms` (Designer: `mode`, `intro`, `topic_choice`, `version`, E-042), `form_fields` (Felder und Gestaltungselemente des Designers), `form_answers` (eine Zeile je Feld und Eingang), `web_form_lists` (Kategorien eines Mail-Catchers), `form_submissions` (DOI-Token-Hash, Punktzahl, Themen, Kontakt), `import_jobs`, `scoring_rules`, `mailing_lists` (zugleich Newsletter-Kategorie mit `public_name`/`public_description`) + `mailing_list_members` (Verteiler, Abmeldung je Verteiler), `newsletters` + `newsletter_lists` (E-037; Versand über `outbound_messages.newsletter_id`, `body_html`) |
| Vertrieb | `products`, `quote_items`, `contracts` (Nummer `V-JJJJ-NNN`, Laufzeit, Kündigungsfrist, Auto-Verlängerung, Abrechnung, Wert, Verlängerungs-Chance), `sales_targets` |
| Servicedesk (E-035) | `service_mailboxes` (IMAP/SMTP je Mandant, Passwörter verschlüsselt, UIDVALIDITY/letzte UID, letzter Fehler), `inbound_emails` (Eingangsprotokoll, eindeutige Prüfsumme je Mandant), `cases.resolution`/`reopen_count`/`last_reopened_at`/`mailbox_id`, `outbound_messages.mailbox_id`/`message_id`/`in_reply_to`/`is_human` |
| Mail-Editor (E-038) | `outbound_messages.body_html`, `activities.body_html`, `case_messages.body_html` (bereinigtes HTML, Textfassung bleibt in `body`), `outbound_attachments` (Anhänge je Nachricht → `attachments`, zusammengesetzte Fremdschlüssel) |
| Service | `sla_policies` (je Priorität), `cases` (Nummer `T-JJJJ-NNN`, Status, Priorität, Kanal, Bereich, Fristen, Erstreaktion, gelöst, SLA verletzt, CSAT), `case_messages` (in/out/note; Betreff, Message-ID, Rückfrage-Kennzeichen, Verweis auf die versendete Mail), `kb_articles`, `survey_responses` (NPS/CSAT, Token-Hash) |
| Automatisierung | `workflow_rules`, `workflow_runs` (`UNIQUE(rule, event_key)`), `workflow_queue` (verzögerte Aktionen), `notifications` |
| Client-Server | `api_tokens` (Hash, Gerät, Ablauf, Widerruf; `kind` device/agent, `can_write`, `can_delete` für Agenten-Schlüssel, E-030), `change_log` (per Trigger), `sync_mutations` (Idempotenz), `sync_state` |

Neue Spalten: `contacts` (`email_consent`, `consent_at`, `do_not_contact`, `lifecycle_stage`, `score`, `source`, `city`), `companies` (`customer_status`, `employees`), `leads` (`campaign_id`, `area_id`, `score`, `email_consent`), `opportunities.campaign_id`, `activities.case_id`, `activities.campaign_id` – FKs in MariaDB (E-009).

## Dokumentvorlagen (Migration `2026_12_18_0013`, E-040)

| Tabelle | Inhalt |
| --- | --- |
| `document_templates` | Vorlagen je Mandant und Art (`kind` = `quote`, später Rechnungen): Name (`UNIQUE(tenant_id, kind, name)`), `is_default`, `config` (geprüftes JSON: Logo-Modus/-Position/-Breite, Farbe, Schrift, Texte, Fußspalten), `logo_key` (eigenes Dokumentlogo unter `storage/logos`), `version` |

Neue Spalte: `quotes.template_id` (optional, FK `(tenant_id, template_id)` in MariaDB; leer = Standardvorlage).
## Dokumente ausbauen (Migration `2026_12_18_0015`, E-041)

| Tabelle | Inhalt |
| --- | --- |
| `payment_terms` | Zahlungsbedingungen je Mandant: `name` (`UNIQUE(tenant_id, name)`), `text` (Platzhalter `{{tage}}`, `{{faellig_am}}`), `due_days`, `is_default`, `active`, `version` |

Neue Spalten: `companies.payment_term_id` (FK `(tenant_id, payment_term_id)` in MariaDB; leer = Standardbedingung), `quotes.doc_config` (eigene oder beim Versand eingefrorene Gestaltung, JSON; leer = Vorlage), `document_templates.logo_name` (Anzeigename des Dokumentlogos). Einstellung `logo_name` für das Mandantenlogo.

## Textbausteine (Migration `2026_12_17_0011`, E-036)

`text_snippets` (aus `2026_12_17_0004`) erhält: `mode` (`insert` zum Einfügen | `append` automatisch an Mails), `channel` (`all` | `service` | `sales` | `marketing`), `valid_from`/`valid_until` (DATE, einschließlich, Mandanten-Zeitzone), `active`, `position`, `version` (Regel 7), `updated_by_user_id`. `area_id` ist jetzt in Gebrauch, auf MariaDB mit FK `(tenant_id, area_id) → areas(tenant_id, id)`. Bestand bleibt `insert`/`service`. Index `(tenant_id, mode, channel, active)`.
