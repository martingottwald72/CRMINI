<?php
declare(strict_types=1);

namespace App\Workflow;

use App\Core\HttpException;

/** Positivliste der Workflow-Bausteine (Auslöser, Bedingungen, Aktionen). Kein Code, kein SQL. */
final class Catalog
{
    /** Ereignis => [Bezeichnung, Ressource, zeitgesteuert] */
    public const TRIGGERS = [
        'lead.created' => ['Lead angelegt', 'lead', false],
        'lead.status_changed' => ['Lead-Status geändert', 'lead', false],
        'lead.unworked' => ['Lead seit 3 Tagen unbearbeitet', 'lead', true],
        'contact.created' => ['Kontakt angelegt', 'contact', false],
        'contact.lifecycle_changed' => ['Lebenszyklus des Kontakts geändert (z. B. Marketing-qualifiziert)', 'contact', false],
        'company.no_contact' => ['Kunde seit X Tagen ohne Kontakt (Kundenpflege)', 'company', true],
        'company.created' => ['Unternehmen angelegt', 'company', false],
        'opportunity.created' => ['Verkaufschance angelegt', 'opportunity', false],
        'opportunity.stage_changed' => ['Phase der Chance geändert', 'opportunity', false],
        'opportunity.won' => ['Chance gewonnen', 'opportunity', false],
        'opportunity.lost' => ['Chance verloren', 'opportunity', false],
        'opportunity.stale' => ['Chance seit 14 Tagen ohne Aktivität', 'opportunity', true],
        'quote.accepted' => ['Angebot angenommen', 'quote', false],
        'quote.rejected' => ['Angebot abgelehnt', 'quote', false],
        'order.created' => ['Auftrag angelegt', 'order', false],
        'project.completed' => ['Projekt abgeschlossen', 'project', false],
        'contract.created' => ['Vertrag angelegt', 'contract', false],
        'contract.renewal_due' => ['Vertragsverlängerung steht an', 'contract', true],
        'contract.cancelled' => ['Vertrag gekündigt', 'contract', false],
        'case.created' => ['Ticket angelegt', 'case', false],
        'case.status_changed' => ['Ticket-Status geändert', 'case', false],
        'case.sla_breached' => ['Ticket-SLA überschritten', 'case', true],
        'campaign.member_responded' => ['Kampagnenteilnehmer hat reagiert', 'campaign_member', false],
        'campaign.member_clicked' => ['Kampagnenteilnehmer hat geklickt', 'campaign_member', false],
        'form.submitted' => ['Webformular bestätigt (neuer Lead)', 'lead', false],
        'newsletter.subscribed' => ['Newsletter-Anmeldung bestätigt (Mail-Catcher)', 'contact', false],
        'survey.answered' => ['Umfrage beantwortet (NPS/CSAT)', 'survey', false],
        'activity.overdue' => ['Aufgabe überfällig', 'activity', true],
    ];

    public const OPS = [
        'eq' => 'ist gleich', 'neq' => 'ist ungleich', 'contains' => 'enthält', 'empty' => 'ist leer', 'not_empty' => 'ist nicht leer',
        'gt' => 'größer als', 'lt' => 'kleiner als', 'in' => 'ist einer von (kommagetrennt)',
    ];

    /** Aktion => [Bezeichnung, Parameter] */
    public const ACTIONS = [
        'create_task' => ['Aufgabe anlegen', ['subject', 'due_days', 'assignee', 'priority']],
        'notify' => ['Interne Benachrichtigung', ['to', 'text']],
        'set_field' => ['Feld setzen', ['field', 'value']],
        'assign' => ['Zuständigkeit setzen', ['user_id']],
        'add_tag' => ['Schlagwort hinzufügen', ['tag']],
        'send_email' => ['E-Mail aus Vorlage senden (nur mit Einwilligung)', ['template_id']],
        'add_to_campaign' => ['Zu Kampagne hinzufügen', ['campaign_id']],
        'create_case' => ['Ticket anlegen', ['subject', 'priority']],
        'create_opportunity' => ['Verkaufschance anlegen', ['title', 'amount']],
        'send_survey' => ['Umfrage senden (NPS)', ['survey_type']],
        'set_lifecycle' => ['Lebenszyklus des Kontakts setzen', ['stage']],
    ];

    /** Felder, die Bedingungen lesen dürfen, je Ressource. */
    public const CONDITION_FIELDS = [
        'lead' => ['title', 'status', 'priority', 'source', 'email', 'phone', 'score', 'company_name', 'campaign_id', 'area_id', 'owner_user_id'],
        'contact' => ['last_name', 'email', 'position', 'lifecycle_stage', 'score', 'email_consent', 'source', 'city', 'owner_user_id'],
        'company' => ['name', 'industry', 'city', 'customer_status', 'employees', 'owner_user_id'],
        'opportunity' => ['title', 'amount_cents', 'probability', 'stage_id', 'campaign_id', 'owner_user_id', 'lost_reason'],
        'quote' => ['title', 'status'],
        'order' => ['title', 'amount_cents', 'status'],
        'project' => ['title', 'status', 'feedback_score'],
        'contract' => ['title', 'status', 'value_cents', 'billing_interval', 'auto_renew'],
        'case' => ['subject', 'status', 'priority', 'channel', 'category', 'area_id', 'csat_score', 'assignee_user_id'],
        'campaign_member' => ['status', 'campaign_id'],
        'survey' => ['type', 'score'],
        'activity' => ['type', 'subject', 'priority', 'assignee_user_id'],
    ];

    /** Felder, die „Feld setzen“ ändern darf, je Ressource (niemals Rechte/Mandant/Zuständigkeit). */
    public const SETTABLE = [
        'lead' => ['status' => ['new', 'contacted', 'qualified', 'disqualified'], 'priority' => ['low', 'normal', 'high'], 'next_action' => null],
        'contact' => ['lifecycle_stage' => ['subscriber', 'lead', 'mql', 'sql', 'opportunity', 'customer', 'evangelist', 'churned']],
        'company' => ['customer_status' => ['prospect', 'customer', 'former', 'partner']],
        'opportunity' => ['next_action' => null],
        'case' => ['priority' => ['low', 'normal', 'high', 'urgent'], 'status' => ['open', 'pending'], 'category' => null],
        'contract' => [],
        'campaign_member' => ['status' => ['responded', 'registered', 'attended', 'excluded']],
    ];

    public static function resourceOf(string $trigger): string
    {
        return self::TRIGGERS[$trigger][1] ?? throw new HttpException(422, 'Unbekannter Auslöser.');
    }

    /**
     * Validiert eine Regel gegen die Positivliste. Wirft 422 mit verständlicher Meldung.
     * @return array{0:array,1:array} bereinigte Bedingungen und Aktionen
     */
    public static function validate(string $trigger, array $conditions, array $actions): array
    {
        $resource = self::resourceOf($trigger);
        $fields = self::CONDITION_FIELDS[$resource] ?? [];
        $outC = [];
        foreach ($conditions as $c) {
            if (($c['field'] ?? '') === '') {
                continue;
            }
            if (!in_array($c['field'], [...$fields, '_from', '_to'], true) || !isset(self::OPS[$c['op'] ?? ''])) {
                throw new HttpException(422, 'Ungültige Bedingung: ' . ($c['field'] ?? ''));
            }
            $outC[] = ['field' => $c['field'], 'op' => $c['op'], 'value' => mb_substr((string)($c['value'] ?? ''), 0, 190)];
        }
        $outA = [];
        foreach ($actions as $a) {
            $type = $a['type'] ?? '';
            if ($type === '') {
                continue;
            }
            if (!isset(self::ACTIONS[$type])) {
                throw new HttpException(422, 'Unbekannte Aktion.');
            }
            $clean = ['type' => $type];
            foreach (self::ACTIONS[$type][1] as $p) {
                if (isset($a[$p]) && $a[$p] !== '') {
                    $clean[$p] = mb_substr((string)$a[$p], 0, 255);
                }
            }
            $delay = (int)($a['delay_days'] ?? 0);
            if ($delay < 0 || $delay > 365) {
                throw new HttpException(422, 'Verzögerung muss zwischen 0 und 365 Tagen liegen.');
            }
            if ($delay) {
                $clean['delay_days'] = $delay;
            }
            if ($type === 'set_field') {
                $allowed = self::SETTABLE[$resource] ?? [];
                $f = $clean['field'] ?? '';
                if (!array_key_exists($f, $allowed) || ($allowed[$f] !== null && !in_array($clean['value'] ?? '', $allowed[$f], true))) {
                    throw new HttpException(422, 'Dieses Feld darf ein Workflow nicht oder nicht auf diesen Wert setzen.');
                }
            }
            if (in_array($type, ['create_task', 'create_case', 'create_opportunity'], true) && ($clean['subject'] ?? $clean['title'] ?? '') === '') {
                throw new HttpException(422, 'Bitte einen Betreff/Titel für die Aktion angeben.');
            }
            $outA[] = $clean;
        }
        if (!$outA) {
            throw new HttpException(422, 'Bitte mindestens eine Aktion festlegen.');
        }
        if (count($outA) > 20) {
            throw new HttpException(422, 'Höchstens 20 Aktionen je Regel.');
        }
        return [$outC, $outA];
    }
}
