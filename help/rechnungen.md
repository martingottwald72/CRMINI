---
titel: Rechnungen und E-Rechnung
gruppe: Vertrieb
reihenfolge: 165
vorlagen: billing/index, billing/show, billing/items, billing/settings
---
Aus einem **Auftrag** entsteht mit einem Klick eine Rechnung – als **E-Rechnung** nach EN 16931: wahlweise **ZUGFeRD** (PDF mit eingebetteten Rechnungsdaten, für die meisten Geschäftskunden) oder **XRechnung** (reine XML-Datei, z. B. für Behörden). Seit 2025 müssen Unternehmen in Deutschland E-Rechnungen empfangen können; ab 2027/2028 müssen sie im Geschäftsverkehr (B2B) auch E-Rechnungen ausstellen. Beide Formate erfüllen das.

Ablauf: **Auftrag → Rechnung erstellen (Entwurf) → prüfen → Festschreiben → Per E-Mail senden → Als bezahlt markieren**. Fehler korrigieren Sie nicht durch Ändern, sondern per **Storno** (Rechnungskorrektur).

## Einmal einrichten {#einrichten}

Unter *Einstellungen → Rechnungen* hinterlegen Sie die Pflichtangaben des Rechnungsstellers. Ohne sie lässt sich keine Rechnung festschreiben.

- `inv_name` **Firmenname laut Register** – leer: Name des Mandanten.
- `inv_street` **Straße und Hausnummer**
- `inv_postcode` **PLZ**
- `inv_city` **Ort**
- `inv_country` **Land** – zweistellig, z. B. DE.
- `inv_vat_id` **USt-IdNr.** – sie oder die Steuernummer ist Pflicht (§ 14 UStG).
- `inv_tax_number` **Steuernummer** – nötig, wenn Sie keine USt-IdNr. haben.
- `inv_contact` **Ansprechperson** – für Rückfragen; bei der XRechnung Pflicht (ebenso Telefon und E-Mail).
- `inv_phone` **Telefon**
- `inv_email` **E-Mail** – auch elektronische Adresse des Absenders in der E-Rechnung.
- `inv_iban` **IBAN** – Zahlungsweg auf der Rechnung und in den Rechnungsdaten; CRMini prüft die Prüfziffer.
- `inv_bic` **BIC**
- `inv_bank` **Bank**
- `inv_due_days` **Zahlungsziel (Tage)** – Vorgabe für neue Rechnungen, z. B. 14.
- `inv_format` **Standardformat** – gilt für Kunden ohne eigene Einstellung im Kundenstamm.
- `inv_exempt_reason` **Hinweis bei 0 % Umsatzsteuer** – Pflicht, sobald eine Position 0 % hat, z. B. „Steuerfrei nach § 4 Nr. 21 UStG“ oder Kleinunternehmerregelung. Bei Kunden im EU-Ausland mit USt-IdNr. setzt CRMini automatisch „Steuerschuldnerschaft des Leistungsempfängers (Reverse Charge)“.
- `inv_footer` **Zusatz in der Fußzeile** – z. B. Registergericht, HRB, Geschäftsführung.

Ein eigenes Logo (PNG, JPG, GIF, WebP) aus *Einstellungen → Eigenes Logo* erscheint oben rechts auf der Rechnung. SVG-Logos werden auf Rechnungen nicht gedruckt.

Im **Kundenstamm** (Unternehmen bearbeiten) stehen Rechnungsanschrift, USt-IdNr., Rechnungsformat, Rechnungs-E-Mail und Käuferreferenz/Leitweg-ID. Siehe [Unternehmen](/anleitung/unternehmen#rechnung).

## Rechnungsliste {#liste}

- Filter *Entwürfe*, *Offen*, *Überfällig*, *Bezahlt*, *Storniert*. Oben steht, wie viele Rechnungen offen sind und welcher Betrag aussteht.

## Entwurf prüfen und bearbeiten {#entwurf}

Die erste Rechnung zu einem Auftrag übernimmt die Positionen des angenommenen Angebots (ohne Angebot: den Auftragswert als eine Position). Jede weitere Rechnung (Teil- oder Schlussrechnung) startet mit dem noch nicht berechneten Restbetrag.

- `title` **Bezeichnung** – erscheint im Betreff der Rechnungsmail.
- `format` **Format** – ZUGFeRD oder XRechnung; vorbelegt aus dem Kundenstamm.
- `period_start` **Leistungszeitraum von** – Pflichtangabe nach § 14 UStG, wenn die Leistung über einen Zeitraum erbracht wurde. Ohne Zeitraum gilt das Rechnungsdatum als Leistungsdatum.
- `period_end` **bis** – Ende des Leistungszeitraums.
- `due_days` **Zahlungsziel (Tage)** – ab Rechnungsdatum; das Fälligkeitsdatum steht auf der Rechnung.
- `buyer_order_reference` **Bestellnummer des Kunden** – erscheint auf der Rechnung und in den Rechnungsdaten.
- `note` **Hinweistext auf der Rechnung** – z. B. ein Dank oder Projektbezug.
- `item_product` **Produkt** – übernimmt leere Felder aus dem Produktkatalog.
- `item_desc` **Beschreibung** der Leistung.
- `item_qty` **Menge** – z. B. 2,5.
- `item_unit` **Einheit** – z. B. „Std“, „Tag“, „pauschal“; wird für die E-Rechnung in den Einheitencode übersetzt.
- `item_price` **Einzelpreis netto**
- `item_discount` **Rabatt %**
- `item_tax` **USt %** – 0, 7 oder 19.
- **Vorschau (PDF)** zeigt den Entwurf mit dem Vermerk „ENTWURF“ statt einer Nummer. **Entwurf verwerfen** löscht ihn – Entwürfe haben noch keine Nummer, es entsteht keine Lücke.

## Festschreiben {#festschreiben}

- Fehlen Pflichtangaben, nennt CRMini sie oberhalb der Rechnung mit Link zur richtigen Stelle.
- **Festschreiben und Nummer vergeben** vergibt die nächste Nummer *RE-JJJJ-NNN*, setzt Rechnungsdatum und Fälligkeit und erzeugt PDF und Rechnungsdaten (XML). Beides wird mit Prüfsumme (SHA-256) archiviert und ist danach **unveränderlich** (GoBD). PDF und XML können jederzeit erneut geöffnet werden; CRMini liefert immer genau die archivierte Fassung aus.

## Versenden und bezahlt {#versand}

- `to_email` **An** – vorbelegt mit der Rechnungs-E-Mail des Kunden, sonst der Kontaktperson des Auftrags.
- `message` **Persönliche Nachricht** – optional, steht vor dem Standardtext.
- Bei ZUGFeRD hängt das PDF an, bei XRechnung die XML-Datei. Der Versand steht unter *Versand* auf der Rechnung und im Verlauf des Kunden. Der Testmandant versendet nie.
- `paid_at` **Zahlungseingang am** – **Als bezahlt markieren** schließt die Rechnung ab; **Zahlungseingang zurücknehmen** macht das rückgängig.

## Stornieren {#storno}

- `reason` **Grund** – erscheint auf der Rechnungskorrektur.
- **Stornieren** erzeugt eine **Rechnungskorrektur** mit eigener Nummer aus demselben Nummernkreis, die sich auf die Originalrechnung bezieht, und setzt das Original auf *Storniert*. Senden Sie die Rechnungskorrektur dem Kunden; danach können Sie zum Auftrag eine neue, richtige Rechnung erstellen.

## Rechte {#rechte}

- Rechnungen erstellen, festschreiben, senden und stornieren: Mandantenadministration und Teamleitung. Beratung/Vertrieb sieht Rechnungen im eigenen Team. Die Rechnungsangaben ändert nur die Mandantenadministration.
