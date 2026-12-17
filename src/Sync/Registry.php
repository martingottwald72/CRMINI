<?php
declare(strict_types=1);

namespace App\Sync;

/**
 * Katalog der synchronisierbaren Ressourcen für API und App.
 * Positivliste: Nur hier genannte Felder werden ausgeliefert bzw. dürfen geschrieben werden.
 * Verweise (refs) werden nach außen als UUID ausgegeben und beim Schreiben zurück in interne IDs übersetzt.
 */
final class Registry
{
    public const TABLES = [
        'company' => 'companies', 'contact' => 'contacts', 'lead' => 'leads', 'opportunity' => 'opportunities',
        'activity' => 'activities', 'quote' => 'quotes', 'order' => 'orders', 'project' => 'projects',
        'campaign' => 'campaigns', 'campaign_member' => 'campaign_members', 'case' => 'cases',
        'case_message' => 'case_messages', 'contract' => 'contracts', 'product' => 'products',
        'kb' => 'kb_articles', 'notification' => 'notifications',
    ];

    /** Reihenfolge für Erstabgleich (Eltern vor Kindern). */
    public const ORDER = ['product', 'company', 'contact', 'campaign', 'lead', 'opportunity', 'quote', 'order', 'project',
        'contract', 'case', 'case_message', 'campaign_member', 'activity', 'kb', 'notification'];

    /**
     * read: ausgelieferte Felder (zusätzlich immer id=uuid, version, created_at, updated_at, deleted)
     * write: per API änderbare Felder; refs: Feld => Ressource; parent: Sichtbarkeit über Elterndatensatz
     * ops: erlaubte Schreibvorgänge
     */
    public static function spec(string $resource): array
    {
        $own = ['owner_user_id', 'team_id'];
        $s = match ($resource) {
            'company' => [
                'read' => ['name', 'website', 'industry', 'city', 'notes', 'customer_status', 'employees', 'parent_company_id', ...$own],
                'write' => ['name', 'website', 'industry', 'city', 'notes', 'customer_status', 'employees', 'parent_company_id'],
                'required' => ['name'], 'refs' => ['parent_company_id' => 'company'], 'ops' => ['create', 'update', 'delete'],
            ],
            'contact' => [
                'read' => ['company_id', 'first_name', 'last_name', 'email', 'phone', 'position', 'city', 'lifecycle_stage',
                    'source', 'score', 'email_consent', 'consent_at', 'do_not_contact', 'contact_role', ...$own],
                'write' => ['company_id', 'first_name', 'last_name', 'email', 'phone', 'position', 'city', 'lifecycle_stage', 'source', 'do_not_contact', 'contact_role'],
                'required' => ['last_name'], 'refs' => ['company_id' => 'company'], 'ops' => ['create', 'update', 'delete'],
            ],
            'lead' => [
                'read' => ['title', 'company_name', 'contact_name', 'email', 'phone', 'source', 'status', 'priority', 'next_action',
                    'next_action_at', 'notes', 'company_id', 'contact_id', 'converted_opportunity_id', 'campaign_id', 'area_id', 'score', ...$own],
                'write' => ['title', 'company_name', 'contact_name', 'email', 'phone', 'source', 'status', 'priority', 'next_action',
                    'next_action_at', 'notes', 'campaign_id', 'area_id'],
                'required' => ['title'],
                'refs' => ['company_id' => 'company', 'contact_id' => 'contact', 'converted_opportunity_id' => 'opportunity', 'campaign_id' => 'campaign'],
                'ops' => ['create', 'update', 'delete'],
            ],
            'opportunity' => [
                'read' => ['title', 'company_id', 'contact_id', 'lead_id', 'pipeline_id', 'stage_id', 'amount_cents', 'currency', 'probability',
                    'expected_close_date', 'next_action', 'next_action_at', 'lost_reason', 'won_at', 'closed_at', 'campaign_id', ...$own],
                'write' => ['title', 'company_id', 'contact_id', 'stage_id', 'amount_cents', 'currency', 'probability', 'expected_close_date',
                    'next_action', 'next_action_at', 'lost_reason', 'campaign_id'],
                'required' => ['title'],
                'refs' => ['company_id' => 'company', 'contact_id' => 'contact', 'lead_id' => 'lead', 'campaign_id' => 'campaign'],
                'ops' => ['create', 'update', 'delete'],
            ],
            'activity' => [
                'read' => ['type', 'subject', 'body', 'due_at', 'done_at', 'priority', 'assignee_user_id', 'company_id', 'contact_id', 'lead_id',
                    'opportunity_id', 'project_id', 'case_id', 'campaign_id', ...$own],
                'write' => ['type', 'subject', 'body', 'due_at', 'done_at', 'priority', 'assignee_user_id', 'company_id', 'contact_id', 'lead_id',
                    'opportunity_id', 'case_id', 'campaign_id'],
                'required' => ['type', 'subject'],
                'refs' => ['company_id' => 'company', 'contact_id' => 'contact', 'lead_id' => 'lead', 'opportunity_id' => 'opportunity',
                    'project_id' => 'project', 'case_id' => 'case', 'campaign_id' => 'campaign'],
                'ops' => ['create', 'update', 'delete'],
            ],
            'quote' => [
                'read' => ['opportunity_id', 'company_id', 'number', 'title', 'status', 'current_version', 'sent_at', 'decided_at', ...$own],
                'write' => [], 'required' => [], 'refs' => ['opportunity_id' => 'opportunity', 'company_id' => 'company'], 'ops' => [],
            ],
            'order' => [
                'read' => ['opportunity_id', 'quote_id', 'company_id', 'number', 'title', 'amount_cents', 'currency', 'status', 'ordered_at', ...$own],
                'write' => [], 'required' => [], 'refs' => ['opportunity_id' => 'opportunity', 'quote_id' => 'quote', 'company_id' => 'company'], 'ops' => [],
            ],
            'project' => [
                'read' => ['order_id', 'company_id', 'title', 'scope_text', 'start_date', 'end_date', 'status', 'feedback_score', 'completed_at', ...$own],
                'write' => [], 'required' => [], 'refs' => ['order_id' => 'order', 'company_id' => 'company'], 'ops' => [],
            ],
            'campaign' => [
                'read' => ['name', 'type', 'status', 'objective', 'description', 'start_date', 'end_date', 'budget_cents', 'actual_cost_cents',
                    'expected_revenue_cents', 'currency', 'segment_id', 'area_id', ...$own],
                // Status nur über Fachaktion (Start braucht marketing.send und einen Ablauf)
                'write' => ['name', 'type', 'objective', 'description', 'start_date', 'end_date', 'budget_cents', 'actual_cost_cents',
                    'expected_revenue_cents', 'currency'],
                'required' => ['name'], 'refs' => [], 'ops' => ['create', 'update', 'delete'],
            ],
            'campaign_member' => [
                'read' => ['campaign_id', 'contact_id', 'lead_id', 'status', 'step_position', 'next_step_at', 'responded_at', 'converted_opportunity_id'],
                'write' => ['status'], 'required' => [],
                'refs' => ['campaign_id' => 'campaign', 'contact_id' => 'contact', 'lead_id' => 'lead', 'converted_opportunity_id' => 'opportunity'],
                'ops' => ['update'], 'parent' => ['campaign_id', 'campaign'],
            ],
            'case' => [
                'read' => ['number', 'subject', 'description', 'status', 'priority', 'channel', 'category', 'area_id', 'company_id', 'contact_id',
                    'contract_id', 'assignee_user_id', 'requester_email', 'requester_name', 'first_response_due_at', 'resolution_due_at',
                    'first_responded_at', 'resolved_at', 'closed_at', 'sla_breached', 'csat_score', ...$own],
                'write' => ['subject', 'description', 'status', 'priority', 'channel', 'category', 'area_id', 'company_id', 'contact_id',
                    'contract_id', 'assignee_user_id', 'requester_email', 'requester_name'],
                'required' => ['subject'], 'refs' => ['company_id' => 'company', 'contact_id' => 'contact', 'contract_id' => 'contract'],
                'ops' => ['create', 'update', 'delete'],
            ],
            'case_message' => [
                'read' => ['case_id', 'direction', 'author_user_id', 'from_email', 'body'],
                'write' => ['case_id', 'direction', 'body'], 'required' => ['case_id', 'direction', 'body'],
                'refs' => ['case_id' => 'case'], 'ops' => ['create'], 'parent' => ['case_id', 'case'],
            ],
            'contract' => [
                'read' => ['number', 'title', 'company_id', 'contact_id', 'order_id', 'product_id', 'status', 'start_date', 'end_date', 'auto_renew',
                    'renewal_term_months', 'notice_period_days', 'billing_interval', 'value_cents', 'currency', 'cancelled_at', 'cancel_reason',
                    'renewal_opportunity_id', ...$own],
                'write' => ['title', 'company_id', 'contact_id', 'product_id', 'status', 'start_date', 'end_date', 'auto_renew', 'renewal_term_months',
                    'notice_period_days', 'billing_interval', 'value_cents', 'currency', 'cancel_reason'],
                'required' => ['title', 'start_date'],
                'refs' => ['company_id' => 'company', 'contact_id' => 'contact', 'order_id' => 'order', 'product_id' => 'product', 'renewal_opportunity_id' => 'opportunity'],
                'ops' => ['create', 'update', 'delete'],
            ],
            'product' => [
                'read' => ['name', 'sku', 'description', 'unit', 'price_cents', 'currency', 'tax_rate', 'recurring', 'is_active', ...$own],
                'write' => ['name', 'sku', 'description', 'unit', 'price_cents', 'currency', 'tax_rate', 'recurring', 'is_active'],
                'required' => ['name'], 'refs' => [], 'ops' => ['create', 'update', 'delete'],
            ],
            'kb' => [
                'read' => ['title', 'body', 'category', 'status', 'is_public', 'views', 'helpful_yes', 'helpful_no', ...$own],
                'write' => ['title', 'body', 'category', 'status'],
                'required' => ['title', 'body'], 'refs' => [], 'ops' => ['create', 'update', 'delete'],
            ],
            'notification' => [
                'read' => ['text', 'link', 'read_at'], 'write' => ['read_at'], 'required' => [], 'refs' => [], 'ops' => ['update'],
            ],
            default => throw new \InvalidArgumentException('Unbekannte Ressource'),
        };
        return $s + ['parent' => null, 'table' => self::TABLES[$resource]];
    }

    /** Felder mit Datum/Zeit-Validierung. */
    public const DATETIME_FIELDS = ['next_action_at', 'due_at', 'done_at', 'read_at'];
    public const DATE_FIELDS = ['expected_close_date', 'start_date', 'end_date'];
    public const INT_FIELDS = ['amount_cents', 'probability', 'budget_cents', 'actual_cost_cents', 'expected_revenue_cents', 'value_cents',
        'price_cents', 'tax_rate', 'renewal_term_months', 'notice_period_days', 'employees', 'stage_id', 'area_id', 'assignee_user_id',
        'auto_renew', 'is_active', 'do_not_contact'];

    /** Zulässige Werte für Aufzählungsfelder (gemeinsam für Web, API und App). */
    public const ENUMS = [
        'contact.contact_role' => ['decider', 'influencer', 'user', 'buyer', 'gatekeeper', 'champion'],
        'lead.status' => ['new', 'contacted', 'qualified', 'disqualified'],
        'lead.priority' => ['low', 'normal', 'high'],
        'activity.type' => ['task', 'call', 'meeting', 'email', 'note'],
        'activity.priority' => ['low', 'normal', 'high'],
        'campaign.type' => ['email', 'event', 'webinar', 'phone', 'letter', 'social', 'ads', 'trade_fair', 'other'],
        'campaign.status' => ['planned', 'active', 'paused', 'completed', 'cancelled'],
        'campaign_member.status' => ['planned', 'sent', 'clicked', 'responded', 'waitlisted', 'registered', 'attended', 'converted', 'bounced', 'unsubscribed', 'excluded'],
        'case.status' => ['new', 'open', 'pending', 'resolved', 'closed'],
        'case.priority' => ['low', 'normal', 'high', 'urgent'],
        'case.channel' => ['email', 'phone', 'web', 'portal', 'chat', 'other'],
        'case_message.direction' => ['note', 'out'],
        'contract.status' => ['draft', 'active', 'notice_given', 'cancelled', 'expired'],
        'contract.billing_interval' => ['monthly', 'quarterly', 'yearly', 'one_time'],
        'contact.lifecycle_stage' => ['subscriber', 'lead', 'mql', 'sql', 'opportunity', 'customer', 'evangelist', 'churned'],
        'company.customer_status' => ['prospect', 'customer', 'former', 'partner'],
        'product.recurring' => ['none', 'monthly', 'yearly'],
        'kb.status' => ['draft', 'published', 'archived'],
    ];
}
