<?php
declare(strict_types=1);

namespace App\Crm;

use App\Core\Ctx;
use App\Core\Response;

final class ContactController
{
    /** Rolle im Kaufprozess (Buying Center). */
    public const ROLES = ['decider' => 'Entscheider', 'influencer' => 'Beeinflusser', 'user' => 'Anwender', 'buyer' => 'Einkauf', 'gatekeeper' => 'Assistenz/Gatekeeper', 'champion' => 'Fürsprecher'];

    public function index(Ctx $c): Response
    {
        [$w, $p] = $c->authz()->scopeSql('contact', 'read', 'x');
        $q = $c->req->q('q');
        if ($q !== '') {
            $w .= " AND (x.last_name LIKE ? ESCAPE '!' OR x.first_name LIKE ? ESCAPE '!' OR x.email LIKE ? ESCAPE '!')";
            array_push($p, Support::like($q), Support::like($q), Support::like($q));
        }
        $rows = $c->db()->all(
            "SELECT x.*, co.name AS company_name FROM contacts x
             LEFT JOIN companies co ON co.tenant_id = x.tenant_id AND co.id = x.company_id
             WHERE $w ORDER BY x.last_name, x.first_name LIMIT 500", $p
        );
        return $c->render('crm/contacts/index', ['title' => 'Kontakte', 'rows' => $rows, 'q' => $q]);
    }

    public function create(Ctx $c, array $row = [], ?string $error = null): Response
    {
        $row += ['company_id' => $c->req->q('company_id')];
        return $c->render('crm/contacts/form', $this->formVars($c, 'Kontakt anlegen', $row, $error, $c->authz()->scope('contact', 'assign') > 0), $error ? 422 : 200);
    }

    public function store(Ctx $c): Response
    {
        return Support::form($c, function () use ($c) {
            $data = $this->input($c) + Support::ownership($c, 'contact');
            if (($c->req->post['allow_duplicate'] ?? '') !== '1') {
                // Dublettenwarnung nur aus dem eigenen Sichtbereich (verrät keine fremden Datensätze)
                [$w, $p] = $c->authz()->scopeSql('contact', 'read', 'x');
                $dup = $data['email'] ? $c->db()->one("SELECT x.id, x.first_name, x.last_name FROM contacts x WHERE $w AND LOWER(x.email) = ? LIMIT 1", [...$p, mb_strtolower($data['email'])]) : null;
                if (!$dup && trim($data['first_name']) !== '') {
                    // gleicher Vor- und Nachname mit anderer Adresse: ebenfalls nachfragen
                    $dup = $c->db()->one("SELECT x.id, x.first_name, x.last_name FROM contacts x WHERE $w AND LOWER(x.first_name) = ? AND LOWER(x.last_name) = ? AND x.first_name <> '' LIMIT 1",
                        [...$p, mb_strtolower(trim($data['first_name'])), mb_strtolower(trim($data['last_name']))]);
                    if ($dup) {
                        throw new \App\Core\HttpException(422, 'Es gibt bereits einen Kontakt mit diesem Namen (mit anderer E-Mail-Adresse): ' . trim($dup['first_name'] . ' ' . $dup['last_name'])
                            . ' (Nr. ' . $dup['id'] . '). Ist es dieselbe Person? Dann bitte dort ergänzen – oder „Trotzdem neu anlegen“ ankreuzen.');
                    }
                }
                if ($dup) {
                    throw new \App\Core\HttpException(422, 'Mit dieser E-Mail-Adresse gibt es bereits einen Kontakt: ' . trim($dup['first_name'] . ' ' . $dup['last_name'])
                        . ' (Nr. ' . $dup['id'] . '). Bitte dort ergänzen – oder „Trotzdem neu anlegen“ ankreuzen.');
                }
            }
            $now = utc_now();
            $id = $c->db()->insert('contacts', $data + ['tenant_id' => $c->tenantId(), 'created_at' => $now, 'updated_at' => $now]);
            Support::audit($c, 'contact.created', 'contact', $id);
            \App\Workflow\Events::emit($c->db(), $c->tenantId(), $c->userId(), 'contact.created', 'contact', $id);
            $c->flash('success', 'Kontakt angelegt.');
            return $c->redirect($c->t("/contacts/$id"));
        }, fn($err) => $this->create($c, $c->req->post, $err));
    }

    public function show(Ctx $c): Response
    {
        $row = $c->authz()->find('contact', $c->id());
        $company = null;
        if ($row['company_id']) {
            [$w, $p] = $c->authz()->scopeSql('company', 'read', 'x');
            $company = $c->db()->one("SELECT x.id, x.name FROM companies x WHERE $w AND x.id = ?", [...$p, $row['company_id']]);
        }
        return $c->render('crm/contacts/show', [
            'title' => trim($row['first_name'] . ' ' . $row['last_name']), 'row' => $row, 'company' => $company,
            'timeline' => Support::timeline($c, 'contact_id', (int)$row['id']),
            'refs' => ['contact_id' => $row['id'], 'company_id' => $row['company_id']], 'members' => Support::members($c),
            'canEdit' => $c->authz()->can('contact', 'update', $row),
        ]);
    }

    public function edit(Ctx $c, ?array $override = null, ?string $error = null): Response
    {
        $row = $c->authz()->find('contact', $c->id(), 'update');
        return $c->render('crm/contacts/form', $this->formVars($c, 'Kontakt bearbeiten', ($override ?? []) + $row, $error, $c->authz()->can('contact', 'assign', $row)), $error ? 422 : 200);
    }

    public function update(Ctx $c): Response
    {
        $row = $c->authz()->find('contact', $c->id(), 'update');
        return Support::form($c, function () use ($c, $row) {
            $data = $this->input($c) + Support::ownership($c, 'contact', $row);
            if (!Support::updateVersioned($c, 'contacts', $row, $data)) {
                return $this->edit($c, null, 'Der Datensatz wurde zwischenzeitlich geändert. Bitte prüfen und erneut speichern.');
            }
            Support::audit($c, 'contact.updated', 'contact', (int)$row['id']);
            if (($data['lifecycle_stage'] ?? $row['lifecycle_stage']) !== $row['lifecycle_stage']) {   // auch von Hand gesetzt → Workflows
                \App\Workflow\Events::emit($c->db(), $c->tenantId(), $c->userId(), 'contact.lifecycle_changed', 'contact', (int)$row['id'],
                    ['field' => 'lifecycle_stage', 'from' => (string)$row['lifecycle_stage'], 'to' => (string)$data['lifecycle_stage']]);
            }
            \App\Marketing\Scoring::recomputeContact($c->db(), $c->tenantId(), (int)$row['id']);   // Punkte und MQL-Stufe aktuell halten
            $c->flash('success', 'Änderungen gespeichert.');
            return $c->redirect($c->t('/contacts/' . $row['id']));
        }, fn($err) => $this->edit($c, $c->req->post, $err));
    }

    private function formVars(Ctx $c, string $title, array $row, ?string $error, bool $canAssign): array
    {
        [$w, $p] = $c->authz()->scopeSql('company', 'read', 'x');
        return ['title' => $title, 'row' => $row, 'error' => $error, 'canAssign' => $canAssign,
            'members' => Support::members($c), 'teams' => Support::teams($c),
            'companies' => $c->db()->all("SELECT x.id, x.name FROM companies x WHERE $w ORDER BY x.name LIMIT 1000", $p)];
    }

    private function input(Ctx $c): array
    {
        $last = $c->req->input('last_name');
        Support::required($last, 'Nachname');
        return [
            'first_name' => mb_substr($c->req->input('first_name'), 0, 120), 'last_name' => mb_substr($last, 0, 120),
            'email' => Support::optionalEmail($c->req->input('email')), 'phone' => Support::str($c, 'phone', 60),
            'position' => Support::str($c, 'position', 120),
            'contact_role' => in_array($c->req->input('contact_role'), array_keys(self::ROLES), true) ? $c->req->input('contact_role') : null,
            'company_id' => Support::ref($c, 'company', $c->req->input('company_id')),
            'city' => Support::str($c, 'city', 120), 'source' => Support::str($c, 'source', 80),
            'lifecycle_stage' => in_array($c->req->input('lifecycle_stage'), \App\Sync\Registry::ENUMS['contact.lifecycle_stage'], true) ? $c->req->input('lifecycle_stage') : 'lead',
            'do_not_contact' => (int)!empty($c->req->post['do_not_contact']),
        ];
    }

    /** Werbeeinwilligung erfassen/widerrufen – immer mit Herkunft (Nachweispflicht). */
    public function consent(Ctx $c): Response
    {
        $row = $c->authz()->find('contact', $c->id(), 'update');
        $status = $c->req->input('status');
        $source = $c->req->input('source');
        if (!in_array($status, ['granted', 'revoked'], true) || ($status === 'granted' && $source === '')) {
            $c->flash('error', 'Bitte Status und – bei Erteilung – die Herkunft der Einwilligung angeben.');
            return $c->redirect($c->t('/contacts/' . $row['id']));
        }
        if ($status === 'granted' && !$row['email']) {
            $c->flash('error', 'Ohne E-Mail-Adresse kann keine Werbeeinwilligung erfasst werden.');
            return $c->redirect($c->t('/contacts/' . $row['id']));
        }
        $ok = \App\Marketing\Consent::set($c->db(), $c->tenantId(), (int)$row['id'], null, $status, $source ?: 'manuell widerrufen', $c->userId());
        Support::audit($c, 'contact.consent', 'contact', (int)$row['id'], ['status' => $status, 'applied' => $ok]);
        if (!$ok) {
            $c->flash('error', 'Die Adresse hat sich von Werbung abgemeldet. Eine neue Einwilligung gilt erst, wenn die Person sie selbst per Double-Opt-In bestätigt.');
            return $c->redirect($c->t('/contacts/' . $row['id']));
        }
        $c->flash('success', $status === 'granted' ? 'Einwilligung erfasst.' : 'Einwilligung widerrufen.');
        return $c->redirect($c->t('/contacts/' . $row['id']));
    }
}
