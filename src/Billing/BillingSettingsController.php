<?php
declare(strict_types=1);

namespace App\Billing;

use App\Core\Ctx;
use App\Core\HttpException;
use App\Core\Response;
use App\Crm\Support;
use App\Support\Settings;

/** Einstellungen → Rechnungen: Angaben des Rechnungsstellers (E-039). Nur mit tenant.admin (Route). */
final class BillingSettingsController
{
    public const FIELDS = [
        'inv_name' => 190, 'inv_street' => 190, 'inv_postcode' => 20, 'inv_city' => 120, 'inv_country' => 2,
        'inv_vat_id' => 30, 'inv_tax_number' => 30, 'inv_contact' => 120, 'inv_phone' => 60, 'inv_email' => 190,
        'inv_iban' => 42, 'inv_bic' => 11, 'inv_bank' => 120, 'inv_due_days' => 3, 'inv_format' => 12,
        'inv_exempt_reason' => 300, 'inv_footer' => 500,
    ];

    public function index(Ctx $c, ?array $override = null, ?string $error = null): Response
    {
        $s = [];
        foreach (array_keys(self::FIELDS) as $k) {
            $s[$k] = $override[$k] ?? Settings::get($c->db(), $c->tenantId(), $k);
        }
        return $c->render('billing/settings', ['title' => 'Rechnungen einrichten', 's' => $s, 'error' => $error, 'tenantName' => (string)$c->tenant['name']], $error ? 422 : 200);
    }

    public function save(Ctx $c): Response
    {
        return Support::form($c, function () use ($c) {
            $v = [];
            foreach (self::FIELDS as $k => $max) {
                $v[$k] = mb_substr(trim((string)($c->req->post[$k] ?? '')), 0, $max);
            }
            $v['inv_country'] = strtoupper($v['inv_country'] ?: 'DE');
            if (!preg_match('/^[A-Z]{2}$/', $v['inv_country'])) {
                throw new HttpException(422, 'Land bitte als zweistelligen Code angeben, z. B. DE.');
            }
            $v['inv_iban'] = strtoupper(str_replace(' ', '', $v['inv_iban']));
            if ($v['inv_iban'] !== '' && !Invoices::validIban($v['inv_iban'])) {
                throw new HttpException(422, 'Die IBAN ist ungültig (Prüfziffer stimmt nicht).');
            }
            $v['inv_bic'] = strtoupper(str_replace(' ', '', $v['inv_bic']));
            if ($v['inv_bic'] !== '' && !preg_match('/^[A-Z0-9]{8}([A-Z0-9]{3})?$/', $v['inv_bic'])) {
                throw new HttpException(422, 'Die BIC ist ungültig (8 oder 11 Zeichen).');
            }
            $v['inv_vat_id'] = strtoupper(str_replace(' ', '', $v['inv_vat_id']));
            if ($v['inv_vat_id'] !== '' && !preg_match('/^[A-Z]{2}[A-Z0-9]{2,13}$/', $v['inv_vat_id'])) {
                throw new HttpException(422, 'Die USt-IdNr. ist ungültig, z. B. DE123456789.');
            }
            $v['inv_email'] = (string)Support::optionalEmail($v['inv_email']);
            $v['inv_due_days'] = (string)max(0, min(365, (int)$v['inv_due_days']));
            $v['inv_format'] = isset(Invoices::FORMATS[$v['inv_format']]) ? $v['inv_format'] : 'zugferd';
            foreach ($v as $k => $val) {
                Settings::set($c->db(), $c->tenantId(), $k, $val);
            }
            Support::audit($c, 'settings.invoicing', 'tenant', $c->tenantId());
            $c->flash('success', 'Rechnungsangaben gespeichert.');
            return $c->redirect($c->t('/settings/invoicing'));
        }, fn($err) => $this->index($c, $c->req->post, $err));
    }
}
