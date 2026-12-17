---
titel: Plattformbetrieb (Betreiber)
gruppe: Administration
reihenfolge: 560
zielgruppe: admin
vorlagen: platform/index, platform/form, platform/delete
---
Der Plattformbetrieb ist nur für den Betreiber von CRMini sichtbar (Betreiberkonto). Hier legst du neue Mandanten (Kunden deines CRM-Dienstes) an und änderst ihren Status. Ein Betreiberkonto ist kein Mitglied der Mandanten und sieht deren Daten nur, wenn es dort eingeladen wurde.

## Mandant anlegen {#anlegen}

- `name` **Name der Organisation** – z. B. „Muster Beratung GmbH“.
- `slug` **Kürzel für die Adresse** – Kleinbuchstaben, Ziffern, Bindestriche, z. B. `muster-beratung`; leer = aus dem Namen. Erscheint in allen Adressen (`/t/muster-beratung/…`) und lässt sich später nicht ändern.
- `admin_email` **E-Mail der ersten Administration** – bekommt sofort eine Einladung als Mandantenadministration.
- `status` **Start-Status** bzw. **Status** – *Aktiv*, *Testphase*, *Gesperrt* oder *Gekündigt*. Gesperrte und gekündigte Mandanten sind für alle Mitglieder unerreichbar, ihre Daten bleiben erhalten.
- `is_demo` **Testmandant** – mit erfundenen Beispieldaten, ohne Versand an Kontakte.

## Mandant endgültig löschen {#loeschen}

Testmandanten sowie gesperrte oder gekündigte Mandanten lassen sich endgültig löschen (*Endgültig löschen …* in der Liste). Aktive Mandanten zuerst sperren. Die Bestätigungsseite zeigt, wie viele Datensätze und Dateien betroffen sind – keine Inhalte. Vor dem Löschen legt CRMini automatisch eine Sicherung unter `storage/backups/tenants/` an (nur per FTP erreichbar) und entfernt sie nach 30 Tagen. Benutzerkonten bleiben bestehen, verlieren aber den Zugang. Jedes Löschen und jeder abgelehnte Versuch steht im Plattformprotokoll.

- `confirm_slug` **Kürzel zur Bestätigung** – das Kürzel des Mandanten genau so eintippen, wie es angezeigt wird. Schützt vor dem Löschen des falschen Mandanten.
- `key` **Betriebsschlüssel** – der Schlüssel aus `config/app.local.php` (`ops.key`), derselbe wie für den Cronjob. Ohne gesetzten Schlüssel ist Löschen abgeschaltet.
- `confirm_final` **Bestätigung** – Häkchen setzen, dass das Löschen nicht rückgängig zu machen ist.

## Standardlogo {#logo}

- `logo` **Logodatei** – Logo für Seiten ohne Mandant: Anmeldung, Mandantenwahl und Fehlerseiten vor der Anmeldung. SVG, PNG, JPG, GIF oder WebP, höchstens 1 MB. Seiten eines Mandanten zeigen nur dessen eigenes Logo (*Einstellungen → Eigenes Logo*), nie das Standardlogo.
