<?php
declare(strict_types=1);

namespace App\Authz;

/** Katalog der Einzelrechte und Standard-Rollenvorlagen (siehe docs/berechtigungsmatrix.md). */
final class Permissions
{
    public const RESOURCES = ['company', 'contact', 'lead', 'opportunity', 'activity', 'quote', 'order', 'project',
        'campaign', 'case', 'contract', 'product', 'kb', 'invoice'];
    public const ACTIONS = ['read', 'create', 'update', 'assign', 'merge', 'delete', 'export'];
    public const ADMIN = ['users.admin', 'tenant.admin', 'marketing.admin', 'marketing.send', 'import.run', 'service.admin', 'workflow.admin', 'reports.read', 'privacy.admin'];
    public const SCOPES = ['own' => 1, 'team' => 2, 'tenant' => 3];

    public const RESOURCE_LABELS = [
        'company' => 'Unternehmen', 'contact' => 'Kontakte', 'lead' => 'Leads',
        'opportunity' => 'Verkaufschancen', 'activity' => 'Aktivitäten',
        'quote' => 'Angebote', 'order' => 'Aufträge', 'project' => 'Beratungsprojekte',
        'campaign' => 'Kampagnen', 'case' => 'Tickets', 'contract' => 'Verträge', 'product' => 'Produkte', 'kb' => 'Wissensartikel',
        'invoice' => 'Rechnungen',
    ];

    public const ADMIN_LABELS = [
        'users.admin' => 'Nutzer, Einladungen, Rollen, Teams verwalten',
        'tenant.admin' => 'Mandanteneinstellungen, Pipelines, Bereiche verwalten',
        'marketing.admin' => 'Segmente, Vorlagen, Formulare, Lead-Scoring verwalten',
        'marketing.send' => 'Kampagnen starten und E-Mails versenden',
        'import.run' => 'Adressen importieren (CSV)',
        'service.admin' => 'SLA-Richtlinien und Service-Einstellungen verwalten',
        'workflow.admin' => 'Workflows (Automatisierung) verwalten',
        'reports.read' => 'Auswertungen ansehen (im eigenen Sichtbereich)',
        'privacy.admin' => 'Datenschutzanfragen bearbeiten (Auskunft, Anonymisierung)',
    ];

    /** @return array<string,string> alle gültigen Rechte => Bezeichnung */
    public static function all(): array
    {
        $out = [];
        foreach (self::RESOURCES as $r) {
            foreach (self::ACTIONS as $a) {
                $out["$r.$a"] = self::RESOURCE_LABELS[$r] . ': ' . $a;
            }
        }
        return $out + self::ADMIN_LABELS;
    }

    /** Standardrollen: role_key => [Name, [Recht => Scope]] */
    public static function defaultRoles(): array
    {
        $crm = static function (array $byAction): array {
            $out = [];
            foreach (self::RESOURCES as $r) {
                foreach ($byAction as $action => $scope) {
                    $out["$r.$action"] = $scope;
                }
            }
            return $out;
        };
        $only = static function (array $resources, array $byAction): array {
            $out = [];
            foreach ($resources as $r) {
                foreach ($byAction as $action => $scope) {
                    $out["$r.$action"] = $scope;
                }
            }
            return $out;
        };
        $all = array_fill_keys(self::ADMIN, 'tenant');
        // Rechnungen (E-039): Beratung/Vertrieb sieht Rechnungen im Team, erstellt und storniert sie aber nicht
        $consultant = $crm(['read' => 'team', 'create' => 'tenant', 'update' => 'own', 'assign' => 'own']);
        unset($consultant['invoice.create'], $consultant['invoice.update'], $consultant['invoice.assign']);
        return [
            'admin' => ['Mandantenadministration', $crm([
                'read' => 'tenant', 'create' => 'tenant', 'update' => 'tenant', 'assign' => 'tenant',
                'merge' => 'tenant', 'delete' => 'tenant', 'export' => 'tenant',
            ]) + $all],
            // Katalogdaten (Produkte, Wissensartikel) sind mandantenweit lesbar: die Angaben links haben Vorrang
            'teamlead' => ['Teamleitung', ['product.read' => 'tenant', 'kb.read' => 'tenant', 'reports.read' => 'tenant', 'marketing.send' => 'tenant'] + $crm([
                'read' => 'team', 'create' => 'tenant', 'update' => 'team', 'assign' => 'team',
                'merge' => 'team', 'delete' => 'own', 'export' => 'team',
            ])],
            'consultant' => ['Beratung/Vertrieb', ['product.read' => 'tenant', 'kb.read' => 'tenant', 'reports.read' => 'tenant'] + $consultant],
            'marketing' => ['Marketing', $only(['campaign', 'contact', 'lead', 'company'], [
                'read' => 'tenant', 'create' => 'tenant', 'update' => 'tenant', 'assign' => 'tenant', 'merge' => 'tenant', 'export' => 'tenant',
            ]) + $only(['opportunity', 'product', 'kb', 'activity'], ['read' => 'tenant']) + ['activity.create' => 'tenant', 'activity.update' => 'own',
                'marketing.admin' => 'tenant', 'marketing.send' => 'tenant', 'import.run' => 'tenant', 'reports.read' => 'tenant']],
            'service' => ['Kundenservice', $only(['case'], [
                'read' => 'tenant', 'create' => 'tenant', 'update' => 'tenant', 'assign' => 'tenant', 'merge' => 'tenant', 'export' => 'team',
            ]) + $only(['kb'], ['read' => 'tenant', 'create' => 'tenant', 'update' => 'tenant'])
              + $only(['contact', 'company'], ['read' => 'tenant', 'create' => 'tenant', 'update' => 'team'])
              + $only(['contract', 'product', 'project', 'order'], ['read' => 'tenant'])
              + ['activity.read' => 'team', 'activity.create' => 'tenant', 'activity.update' => 'own', 'reports.read' => 'tenant']],
            'reader' => ['Lesen', $crm(['read' => 'tenant'])],
        ];
    }
}
