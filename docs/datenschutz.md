# Datenschutz – Konzept und offene Entscheidungen

Keine Rechtsberatung. Vor Einsatz mit echten Kundendaten mit einer fachkundigen Person prüfen.

## Rollenverteilung

- Für eigene CRM-Daten im eigenen Mandanten: Martins Beratungshaus = Verantwortlicher.
- Für Kundenmandanten: Kunde = Verantwortlicher, Betreiber = **Auftragsverarbeiter** → AV-Vertrag mit jedem Kunden; ALL-INKL = Unterauftragsverarbeiter (dessen AV-Vertrag prüfen).

## Umsetzung im System

| Pflicht | Umsetzung |
| --- | --- |
| Berichtigung | Bearbeiten im CRM, Audit-Eintrag |
| Auskunft (Art. 15) | Kontakt/Lead → „Datenschutz“ → Auskunft als JSON: alle Kontakte und Leads mit derselben E-Mail, Einwilligungen, Kampagnen, Mails, Aktivitäten, Tickets mit Nachrichten, Chancen, Verträge, Bewertungen, Formulareingaben, Dateien, eigene Felder (Recht `privacy.admin`, E-021) |
| Löschung (Art. 17) | Anonymisierung der Person samt Dubletten gleicher Adresse: Namen, Kontaktdaten, Notizen, Formulareingaben samt Antworten je Feld, Mailinhalte, Dateien, eigene Felder, Ticketinhalte und -nachrichten, verknüpfte Leads; Namen, Telefon und Ort in Verlauf, Benachrichtigungen und Protokoll der Person geschwärzt, E-Mail-Adressen mandantenweit, Sync-Antwortspeicher gelöscht (E-024); Geschäftsunterlagen bleiben ohne Personenbezug; Widerspruch bleibt als Prüfsumme; Audit-Eintrag |
| Mandantenkündigung | Sperre → Export bereitstellen → Löschfrist → Löschung durch den Betreiber unter *Plattformbetrieb* (Kürzel + Betriebsschlüssel, E-034); dabei automatische Sicherung unter `storage/backups/tenants/`, die `tick` nach 30 Tagen entfernt; Protokoll in `platform_audit` |
| Protokolle | minimal: Aktion, Ressource, ID, Zeit, Akteur – keine Inhalte |

## ⚠ Von Martin vor Echtbetrieb zu entscheiden

1. Aufbewahrungsfristen (Vorschlag: Audit 12 Monate, gelöschte Datensätze 30 Tage, Backups 30 Tage)
2. AV-Vertrag-Vorlage für Kunden und TOM-Dokumentation
3. Prüfung des ALL-INKL-AV-Vertrags für SaaS-Weitergabe
4. Datenschutzhinweise und Impressum der Produktseite
5. Umgang mit Supportzugriff (Freigabeprozess)
6. MFA-Pflicht für alle Nutzer oder nur Admins
7. KI-Export von Servicetickets (E-035): Zweck und Rechtsgrundlage für das Anlernen (eigenes Modell vs. externer Anbieter, AV-Vertrag, Drittland), Hinweis in den Datenschutzhinweisen für Kunden

## Marketing & Service (Vollausbau)

- **Einwilligung** (Art. 6 Abs. 1 lit. a, Art. 7 DSGVO; § 7 UWG): Status am Kontakt/Lead, jede Änderung mit Zeitpunkt, Herkunft und Person in `consent_log`. Import übernimmt Einwilligungen nur mit Herkunftsangabe; Webformulare und Mail-Catcher nutzen Double-Opt-In (Bestätigungslink 14 Tage gültig); Mail-Catcher protokollieren zusätzlich die gewählten Newsletter-Kategorien (E-042).
- **Widerruf/Abmeldung**: Link in jeder Werbe-Mail, Bestätigung per Klick (POST), Sperrliste als SHA-256 der Adresse (auch nach Löschung des Kontakts wirksam). Newsletter (E-037): wahlweise nur vom Verteiler abmelden (Einwilligung bleibt, protokolliert) oder ganz; Ein-Klick-Abmeldung im Postfach (`List-Unsubscribe`, RFC 8058) wirkt wie der vollständige Widerruf. Auskunft enthält Verteiler-Mitgliedschaften, Anonymisierung entfernt sie. Bilder im Newsletter sind über einen Zufallsschlüssel öffentlich abrufbar – keine personenbezogenen Bilder verwenden.
- **Öffnungsmessung nur als Opt-in** (E-026): standardmäßig aus; eingeschaltet nur für Werbe-Mails an Personen mit Einwilligung. Der Einwilligungstext muss die Messung von Öffnungen und Klicks nennen. Klickzählung je Mandant abschaltbar. Datenauskunft enthält den Öffnungszeitpunkt.
- **Testmandant**: kein Versand jeglicher Mails.
- **Umfragen/Formulare**: Tokens nur als Hash gespeichert, Honeypot statt CAPTCHA (keine Drittanbieter), Ratenbegrenzung je IP-Hash.
- **App**: Daten lokal in der App-Sandbox, Zugang im Schlüsselbund (nur dieses Gerät), Abmelden löscht lokale Daten und widerruft das Geräte-Token; Privacy Manifest ohne Tracking.
- **Dateien**: außerhalb des Webroots, Zugriff nur über den Datensatz, Typ-Positivliste (E-019); bei Anonymisierung gelöscht.
- **Angebotslink** `/q/{token}`: zeitlich begrenzt, nur Inhalt des Angebots, Token nur als Hash.
- **Öffentliche Hilfe** `/hilfe/{mandant}`: nur ausdrücklich als öffentlich markierte, veröffentlichte Artikel.
- **Servicepostfach** (E-035): Zugangsdaten AES-256-GCM-verschlüsselt, nie angezeigt oder protokolliert; Eingangsprotokoll speichert nur Absender, Betreff, Ergebnis. Eingangsbestätigung ist Service-Mail (keine Werbung), nie an automatische Absender. Anonymisieren leert auch Lösungstext und Eingangsprotokoll.
- **KI-Export** (E-035): nur mit `case.export`, Standard pseudonymisiert (E-Mail, Telefon, IBAN, Namen, Ticketnummer) ohne interne Notizen, jeder Export im Audit-Log. Die Ersetzung ist keine Anonymisierung im Sinne der DSGVO (Freitext kann weitere Angaben enthalten).
- **NPS-Sammelumfrage**: gilt als Werbung (BGH VI ZR 225/17) → nur mit Einwilligung, höchstens alle 90 Tage.
- **Datenschutzerklärung für die App**: `/datenschutz` (Angaben über `config/app.local.php` → `privacy`, oder Weiterleitung auf eigene URL).
- Offen (Martin): Aufbewahrungsfristen für Kampagnenereignisse und Umfrageantworten, Hinweis in der Datenschutzerklärung der Website zu Webformularen.
