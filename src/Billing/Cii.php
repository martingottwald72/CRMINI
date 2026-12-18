<?php
declare(strict_types=1);

namespace App\Billing;

/**
 * Strukturierte Rechnung nach EN 16931 in der Syntax UN/CEFACT CII (E-039).
 * Eine Erzeugung für beide Formate: ZUGFeRD 2.3 / Factur-X Profil EN 16931 (eingebettet ins PDF/A-3) und
 * XRechnung 3.0 (CII-Syntax, reine XML-Datei). Unterschied sind Spezifikationskennung und Geschäftsprozess.
 */
final class Cii
{
    public const GUIDELINE = [
        'zugferd' => 'urn:cen.eu:en16931:2017',
        'xrechnung' => 'urn:cen.eu:en16931:2017#compliant#urn:xeinkauf.de:kosit:xrechnung_3.0',
    ];

    /** Einheiten (UN/ECE Rec. 20) aus freien Angaben der Positionen. */
    public static function unitCode(?string $unit): string
    {
        $u = mb_strtolower(trim((string)$unit));
        return match (true) {
            in_array($u, ['h', 'std', 'std.', 'stunde', 'stunden'], true) => 'HUR',
            in_array($u, ['t', 'tag', 'tage', 'pt', 'personentag', 'personentage', 'bt', 'beratertag', 'beratertage'], true) => 'DAY',
            in_array($u, ['monat', 'monate', 'mon', 'mon.'], true) => 'MON',
            in_array($u, ['jahr', 'jahre'], true) => 'ANN',
            in_array($u, ['woche', 'wochen'], true) => 'WEE',
            in_array($u, ['min', 'minute', 'minuten'], true) => 'MIN',
            in_array($u, ['pauschal', 'pausch.', 'psch', 'psch.', 'lizenz'], true) => 'LS',
            in_array($u, ['stk', 'stk.', 'stück'], true) => 'H87',
            default => 'C62',
        };
    }

    /** Steuerkategorie einer Position: S (Normal/ermäßigt), bei 0 % E (befreit) oder AE (Reverse Charge). */
    public static function category(int $rate, array $inv): string
    {
        return $rate > 0 ? 'S' : ($inv['zero_category'] ?? 'E');
    }

    public static function build(array $inv, string $profile): string
    {
        $x = new \XMLWriter();
        $x->openMemory();
        $x->setIndent(true);
        $x->setIndentString('  ');
        $x->startDocument('1.0', 'UTF-8');
        $x->startElementNs('rsm', 'CrossIndustryInvoice', 'urn:un:unece:uncefact:data:standard:CrossIndustryInvoice:100');
        $x->writeAttribute('xmlns:qdt', 'urn:un:unece:uncefact:data:standard:QualifiedDataType:100');
        $x->writeAttribute('xmlns:ram', 'urn:un:unece:uncefact:data:standard:ReusableAggregateBusinessInformationEntity:100');
        $x->writeAttribute('xmlns:udt', 'urn:un:unece:uncefact:data:standard:UnqualifiedDataType:100');
        $cur = $inv['currency'];
        $el = static function (string $name, ?string $value, array $attrs = []) use ($x): void {
            if ($value === null || $value === '') {
                return;
            }
            $x->startElement($name);
            foreach ($attrs as $k => $v) {
                $x->writeAttribute($k, $v);
            }
            $x->text($value);
            $x->endElement();
        };
        $date = static function (string $name, ?string $ymd, string $ns = 'udt') use ($x): void {
            if (!$ymd) {
                return;
            }
            $x->startElement($name);
            $x->startElement("$ns:DateTimeString");
            $x->writeAttribute('format', '102');
            $x->text(str_replace('-', '', substr($ymd, 0, 10)));
            $x->endElement();
            $x->endElement();
        };

        $x->startElement('rsm:ExchangedDocumentContext');
        if ($profile === 'xrechnung') {
            $x->startElement('ram:BusinessProcessSpecifiedDocumentContextParameter');
            $el('ram:ID', 'urn:fdc:peppol.eu:2017:poacc:billing:01:1.0');
            $x->endElement();
        }
        $x->startElement('ram:GuidelineSpecifiedDocumentContextParameter');
        $el('ram:ID', self::GUIDELINE[$profile]);
        $x->endElement();
        $x->endElement();

        $x->startElement('rsm:ExchangedDocument');
        $el('ram:ID', $inv['number']);
        $el('ram:TypeCode', (string)$inv['type']);
        $date('ram:IssueDateTime', $inv['issue_date']);
        foreach (array_filter([$inv['note'] ?? null, $inv['legal_note'] ?? null]) as $note) {
            $x->startElement('ram:IncludedNote');
            $el('ram:Content', $note);
            $x->endElement();
        }
        $x->endElement();

        $x->startElement('rsm:SupplyChainTradeTransaction');
        foreach ($inv['lines'] as $i => $l) {
            $rate = (int)$l['tax_rate'];
            $x->startElement('ram:IncludedSupplyChainTradeLineItem');
            $x->startElement('ram:AssociatedDocumentLineDocument');
            $el('ram:LineID', (string)($i + 1));
            $x->endElement();
            $x->startElement('ram:SpecifiedTradeProduct');
            $el('ram:Name', $l['description']);
            $x->endElement();
            $x->startElement('ram:SpecifiedLineTradeAgreement');
            $disc = (int)$l['discount_pct'];
            if ($disc > 0) {
                // Bruttopreis mit Rabatt als Preisnachlass; Nettopreis = Bruttopreis − Nachlass (BR-27/BT-147/148)
                $x->startElement('ram:GrossPriceProductTradePrice');
                $el('ram:ChargeAmount', self::amount((int)$l['unit_price_cents']));
                $x->startElement('ram:AppliedTradeAllowanceCharge');
                $x->startElement('ram:ChargeIndicator');
                $el('udt:Indicator', 'false');
                $x->endElement();
                $el('ram:ActualAmount', self::price((int)$l['unit_price_cents'] * $disc / 100));
                $x->endElement();
                $x->endElement();
            }
            $x->startElement('ram:NetPriceProductTradePrice');
            $el('ram:ChargeAmount', self::price((int)$l['unit_price_cents'] * (100 - $disc) / 100));
            $x->endElement();
            $x->endElement();
            $x->startElement('ram:SpecifiedLineTradeDelivery');
            $el('ram:BilledQuantity', self::qty((int)$l['quantity_milli']), ['unitCode' => self::unitCode($l['unit'] ?? null)]);
            $x->endElement();
            $x->startElement('ram:SpecifiedLineTradeSettlement');
            $x->startElement('ram:ApplicableTradeTax');
            $el('ram:TypeCode', 'VAT');
            $el('ram:CategoryCode', self::category($rate, $inv));
            $el('ram:RateApplicablePercent', (string)$rate);
            $x->endElement();
            $x->startElement('ram:SpecifiedTradeSettlementLineMonetarySummation');
            $el('ram:LineTotalAmount', self::amount((int)$l['total_cents']));
            $x->endElement();
            $x->endElement();
            $x->endElement();
        }

        $s = $inv['seller'];
        $b = $inv['buyer'];
        $address = static function (array $p) use ($x, $el): void {
            $x->startElement('ram:PostalTradeAddress');
            $el('ram:PostcodeCode', $p['postcode'] ?? null);
            $el('ram:LineOne', $p['street'] ?? null);
            $el('ram:CityName', $p['city'] ?? null);
            $el('ram:CountryID', $p['country'] ?: 'DE');
            $x->endElement();
        };
        $x->startElement('ram:ApplicableHeaderTradeAgreement');
        $el('ram:BuyerReference', $inv['buyer_reference'] ?? null);
        $x->startElement('ram:SellerTradeParty');
        $el('ram:Name', $s['name']);
        if (($s['contact_name'] ?? '') !== '' || ($s['phone'] ?? '') !== '' || ($s['email'] ?? '') !== '') {
            $x->startElement('ram:DefinedTradeContact');
            $el('ram:PersonName', $s['contact_name'] ?? null);
            if (($s['phone'] ?? '') !== '') {
                $x->startElement('ram:TelephoneUniversalCommunication');
                $el('ram:CompleteNumber', $s['phone']);
                $x->endElement();
            }
            if (($s['email'] ?? '') !== '') {
                $x->startElement('ram:EmailURIUniversalCommunication');
                $el('ram:URIID', $s['email']);
                $x->endElement();
            }
            $x->endElement();
        }
        $address($s);
        if (($s['email'] ?? '') !== '') {
            $x->startElement('ram:URIUniversalCommunication');
            $el('ram:URIID', $s['email'], ['schemeID' => 'EM']);
            $x->endElement();
        }
        foreach (['FC' => $s['tax_number'] ?? '', 'VA' => $s['vat_id'] ?? ''] as $scheme => $id) {
            if ($id !== '') {
                $x->startElement('ram:SpecifiedTaxRegistration');
                $el('ram:ID', $id, ['schemeID' => $scheme]);
                $x->endElement();
            }
        }
        $x->endElement();
        $x->startElement('ram:BuyerTradeParty');
        $el('ram:Name', $b['name']);
        $address($b);
        if (($b['email'] ?? '') !== '') {
            $x->startElement('ram:URIUniversalCommunication');
            $el('ram:URIID', $b['email'], ['schemeID' => 'EM']);
            $x->endElement();
        }
        if (($b['vat_id'] ?? '') !== '') {
            $x->startElement('ram:SpecifiedTaxRegistration');
            $el('ram:ID', $b['vat_id'], ['schemeID' => 'VA']);
            $x->endElement();
        }
        $x->endElement();
        if (($inv['order_reference'] ?? '') !== '') {
            $x->startElement('ram:SellerOrderReferencedDocument');
            $el('ram:IssuerAssignedID', $inv['order_reference']);
            $x->endElement();
        }
        if (($inv['buyer_order_reference'] ?? '') !== '') {
            $x->startElement('ram:BuyerOrderReferencedDocument');
            $el('ram:IssuerAssignedID', $inv['buyer_order_reference']);
            $x->endElement();
        }
        $x->endElement();

        $x->startElement('ram:ApplicableHeaderTradeDelivery');
        // Leistungsdatum (BT-72); ohne eigenes Datum das Ende des Leistungszeitraums bzw. das Rechnungsdatum
        $x->startElement('ram:ActualDeliverySupplyChainEvent');
        $date('ram:OccurrenceDateTime', $inv['delivery_date'] ?? null ?: ($inv['period_end'] ?? null ?: $inv['issue_date']));
        $x->endElement();
        $x->endElement();

        $x->startElement('ram:ApplicableHeaderTradeSettlement');
        $el('ram:PaymentReference', $inv['number']);
        $el('ram:InvoiceCurrencyCode', $cur);
        if (($s['iban'] ?? '') !== '') {
            $x->startElement('ram:SpecifiedTradeSettlementPaymentMeans');
            $el('ram:TypeCode', '58');
            $x->startElement('ram:PayeePartyCreditorFinancialAccount');
            $el('ram:IBANID', $s['iban']);
            $el('ram:AccountName', $s['account_holder'] ?? null);
            $x->endElement();
            if (($s['bic'] ?? '') !== '') {
                $x->startElement('ram:PayeeSpecifiedCreditorFinancialInstitution');
                $el('ram:BICID', $s['bic']);
                $x->endElement();
            }
            $x->endElement();
        }
        $t = $inv['totals'];
        $basis = self::basisByRate($inv['lines']);
        foreach ($t['taxes'] as $rate => $taxCents) {
            $cat = self::category((int)$rate, $inv);
            $x->startElement('ram:ApplicableTradeTax');
            $el('ram:CalculatedAmount', self::amount((int)$taxCents));
            $el('ram:TypeCode', 'VAT');
            if ($cat !== 'S') {
                $el('ram:ExemptionReason', $inv['exempt_reason'] ?? null);
            }
            $el('ram:BasisAmount', self::amount($basis[$rate] ?? 0));
            $el('ram:CategoryCode', $cat);
            if ($cat === 'AE') {
                $el('ram:ExemptionReasonCode', 'VATEX-EU-AE');
            }
            $el('ram:RateApplicablePercent', (string)$rate);
            $x->endElement();
        }
        if (!empty($inv['period_start']) && !empty($inv['period_end'])) {
            $x->startElement('ram:BillingSpecifiedPeriod');
            $date('ram:StartDateTime', $inv['period_start']);
            $date('ram:EndDateTime', $inv['period_end']);
            $x->endElement();
        }
        if (($inv['payment_terms'] ?? '') !== '' || !empty($inv['due_date'])) {
            $x->startElement('ram:SpecifiedTradePaymentTerms');
            $el('ram:Description', $inv['payment_terms'] ?? null);
            $date('ram:DueDateDateTime', $inv['due_date'] ?? null);
            $x->endElement();
        }
        $x->startElement('ram:SpecifiedTradeSettlementHeaderMonetarySummation');
        $el('ram:LineTotalAmount', self::amount($t['net']));
        $el('ram:TaxBasisTotalAmount', self::amount($t['net']));
        $el('ram:TaxTotalAmount', self::amount(array_sum($t['taxes'])), ['currencyID' => $cur]);
        $el('ram:GrandTotalAmount', self::amount($t['gross']));
        $el('ram:DuePayableAmount', self::amount($t['gross']));
        $x->endElement();
        if (!empty($inv['preceding'])) {
            $x->startElement('ram:InvoiceReferencedDocument');
            $el('ram:IssuerAssignedID', $inv['preceding']['number']);
            $date('ram:FormattedIssueDateTime', $inv['preceding']['date'], 'qdt');
            $x->endElement();
        }
        $x->endElement();
        $x->endElement();
        $x->endElement();
        $x->endDocument();
        return $x->outputMemory();
    }

    /** @return array<int,int> Steuersatz => Summe der Positionsbeträge */
    public static function basisByRate(array $lines): array
    {
        $out = [];
        foreach ($lines as $l) {
            $out[(int)$l['tax_rate']] = ($out[(int)$l['tax_rate']] ?? 0) + (int)$l['total_cents'];
        }
        ksort($out);
        return $out;
    }

    public static function amount(int $cents): string
    {
        return ($cents < 0 ? '-' : '') . intdiv(abs($cents), 100) . '.' . str_pad((string)(abs($cents) % 100), 2, '0', STR_PAD_LEFT);
    }

    /** Preis in Cent (ggf. mit Bruchteil) mit bis zu vier Nachkommastellen. */
    public static function price(float $cents): string
    {
        $s = number_format($cents / 100, 4, '.', '');
        $s = rtrim($s, '0');
        return str_ends_with($s, '.') ? $s . '00' : (strlen(substr($s, strpos($s, '.') + 1)) < 2 ? $s . '0' : $s);
    }

    public static function qty(int $milli): string
    {
        return intdiv($milli, 1000) . '.' . str_pad((string)($milli % 1000), 3, '0', STR_PAD_LEFT);
    }

    /** XMP-Erweiterungsschema und Eigenschaften für ZUGFeRD/Factur-X (Pflicht in PDF/A-3). */
    public static function facturXXmp(): array
    {
        $ns = 'urn:factur-x:pdfa:CrossIndustryDocument:invoice:1p0#';
        $prop = static fn(string $name, string $desc) => '<rdf:li rdf:parseType="Resource"><pdfaProperty:name>' . $name . '</pdfaProperty:name><pdfaProperty:valueType>Text</pdfaProperty:valueType><pdfaProperty:category>external</pdfaProperty:category><pdfaProperty:description>' . $desc . '</pdfaProperty:description></rdf:li>';
        $schema = '<rdf:Description rdf:about="" xmlns:pdfaExtension="http://www.aiim.org/pdfa/ns/extension/" xmlns:pdfaSchema="http://www.aiim.org/pdfa/ns/schema#" xmlns:pdfaProperty="http://www.aiim.org/pdfa/ns/property#">'
            . '<pdfaExtension:schemas><rdf:Bag><rdf:li rdf:parseType="Resource">'
            . '<pdfaSchema:schema>Factur-X PDFA Extension Schema</pdfaSchema:schema><pdfaSchema:namespaceURI>' . $ns . '</pdfaSchema:namespaceURI><pdfaSchema:prefix>fx</pdfaSchema:prefix>'
            . '<pdfaSchema:property><rdf:Seq>'
            . $prop('DocumentFileName', 'name of the embedded XML invoice file')
            . $prop('DocumentType', 'INVOICE')
            . $prop('Version', 'The actual version of the Factur-X XML schema')
            . $prop('ConformanceLevel', 'The conformance level of the embedded Factur-X data')
            . '</rdf:Seq></pdfaSchema:property></rdf:li></rdf:Bag></pdfaExtension:schemas></rdf:Description>';
        $props = '<rdf:Description rdf:about="" xmlns:fx="' . $ns . '"><fx:DocumentType>INVOICE</fx:DocumentType><fx:DocumentFileName>factur-x.xml</fx:DocumentFileName><fx:Version>1.0</fx:Version><fx:ConformanceLevel>EN 16931</fx:ConformanceLevel></rdf:Description>';
        return [$schema, $props];
    }
}
