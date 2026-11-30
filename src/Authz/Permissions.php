<?php
declare(strict_types=1);

namespace App\Authz;

/** Katalog der Einzelrechte und Standard-Rollenvorlagen (siehe docs/berechtigungsmatrix.md). */
final class Permissions
{
    public const RESOURCES = ['company', 'contact', 'lead', 'opportunity', 'activity', 'quote', 'order', 'project'];
    public const ACTIONS = ['read', 'create', 'update', 'assign', 'merge', 'delete', 'export'];
    public const ADMIN = ['users.admin', 'tenant.admin'];
    public const SCOPES = ['own' => 1, 'team' => 2, 'tenant' => 3];

    public const RESOURCE_LABELS = [
        'company' => 'Unternehmen', 'contact' => 'Kontakte', 'lead' => 'Leads',
        'opportunity' => 'Verkaufschancen', 'activity' => 'Aktivitäten',
        'quote' => 'Angebote', 'order' => 'Aufträge', 'project' => 'Beratungsprojekte',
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
        $out['users.admin'] = 'Nutzer, Einladungen, Rollen, Teams verwalten';
        $out['tenant.admin'] = 'Mandanteneinstellungen, Pipelines verwalten';
        return $out;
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
        return [
            'admin' => ['Mandantenadministration', $crm([
                'read' => 'tenant', 'create' => 'tenant', 'update' => 'tenant', 'assign' => 'tenant',
                'merge' => 'tenant', 'delete' => 'tenant', 'export' => 'tenant',
            ]) + ['users.admin' => 'tenant', 'tenant.admin' => 'tenant']],
            'teamlead' => ['Teamleitung', $crm([
                'read' => 'team', 'create' => 'tenant', 'update' => 'team', 'assign' => 'team',
                'merge' => 'team', 'delete' => 'own', 'export' => 'team',
            ])],
            'consultant' => ['Beratung/Vertrieb', $crm([
                'read' => 'team', 'create' => 'tenant', 'update' => 'own', 'assign' => 'own',
            ])],
            'reader' => ['Lesen', $crm(['read' => 'tenant'])],
        ];
    }
}
