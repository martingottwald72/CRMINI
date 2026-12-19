<?php
declare(strict_types=1);

use App\Admin\MembersController;
use App\Api\ApiController;
use App\Auth\AuthController;
use App\Auth\InviteController;
use App\Core\App;
use App\Core\Response;
use App\Crm\ActivityController;
use App\Crm\CompanyController;
use App\Crm\ContactController;
use App\Crm\DashboardController;
use App\Crm\LeadController;
use App\Crm\OpportunityController;
use App\Crm\OrderController;
use App\Crm\ProjectController;
use App\Crm\QuoteController;
use App\Crm\SearchController;
use App\Platform\PlatformController;
use App\Web\CampaignController;
use App\Web\CaseController;
use App\Web\ContractController;
use App\Web\DeviceController;
use App\Web\ImportController;
use App\Web\KbController;
use App\Web\NotificationController;
use App\Web\ProductController;
use App\Web\PublicController;
use App\Web\ReportController;
use App\Web\SegmentController;
use App\Web\SettingsController;
use App\Web\TemplateController;
use App\Web\WebFormController;
use App\Web\WorkflowController;

return static function (App $app): void {
    $pub = ['auth' => false];
    // Anleitung (E-028): öffentlich lesbar, keine Mandantendaten
    $app->route('GET', '/anleitung', [\App\Web\HelpController::class, 'index'], $pub);
    $app->route('GET', '/anleitung/kontext', [\App\Web\HelpController::class, 'context'], $pub);
    $app->route('GET', '/anleitung/suche', [\App\Web\HelpController::class, 'searchJson'], $pub);
    $app->route('GET', '/anleitung/{id}', [\App\Web\HelpController::class, 'show'], $pub);
    $app->route('GET', '/_ops/tick', [\App\Web\OpsController::class, 'tick'], $pub);
    $app->route('GET', '/_ops/migrate', [\App\Web\OpsController::class, 'migrateForm'], $pub);
    $app->route('POST', '/_ops/migrate', [\App\Web\OpsController::class, 'migrate'], $pub);
    $app->route('GET', '/_ops/operator', [\App\Web\OpsController::class, 'operatorForm'], $pub);
    $app->route('POST', '/_ops/operator', [\App\Web\OpsController::class, 'operator'], $pub);
    $app->route('GET', '/logo/{key}', static fn($c) => \App\Support\Logo::send($c, (string)$c->params['key']), $pub);   // E-033
    $app->route('GET', '/health', static fn($c) => Response::json(['status' => 'ok', 'version' => $c->app->cfg['version']]), $pub);
    $app->route('GET', '/login', [AuthController::class, 'form'], $pub);
    $app->route('POST', '/login', [AuthController::class, 'login'], $pub);
    $app->route('POST', '/logout', [AuthController::class, 'logout']);
    $app->route('GET', '/', [AuthController::class, 'home']);
    $app->route('GET', '/tenants', [AuthController::class, 'tenants']);
    $app->route('GET', '/invite/{token}', [InviteController::class, 'show'], $pub);
    $app->route('POST', '/invite/{token}', [InviteController::class, 'accept'], $pub);

    // Plattformbetrieb – kein Zugriff auf CRM-Daten
    $op = ['operator' => true];
    $app->route('GET', '/platform', [PlatformController::class, 'index'], $op);
    $app->route('GET', '/platform/tenants/new', [PlatformController::class, 'create'], $op);
    $app->route('POST', '/platform/tenants', [PlatformController::class, 'store'], $op);
    $app->route('POST', '/platform/tenants/{id}/status', [PlatformController::class, 'status'], $op);
    $app->route('GET', '/platform/tenants/{id}/delete', [PlatformController::class, 'deleteForm'], $op);
    $app->route('POST', '/platform/tenants/{id}/delete', [PlatformController::class, 'destroy'], $op);
    $app->route('POST', '/platform/logo', [PlatformController::class, 'logo'], $op);

    // Mandantenbereich
    $t = '/t/{tenant}';
    $app->route('GET', $t, [DashboardController::class, 'index']);
    $app->route('GET', "$t/search", [SearchController::class, 'index']);

    foreach (['companies' => [CompanyController::class, 'company'], 'contacts' => [ContactController::class, 'contact'],
              'leads' => [LeadController::class, 'lead'], 'opportunities' => [OpportunityController::class, 'opportunity']] as $path => [$ctl, $res]) {
        $app->route('GET', "$t/$path", [$ctl, 'index'], ['perm' => "$res.read"]);
        $app->route('GET', "$t/$path/new", [$ctl, 'create'], ['perm' => "$res.create"]);
        $app->route('POST', "$t/$path", [$ctl, 'store'], ['perm' => "$res.create"]);
        $app->route('GET', "$t/$path/{id}", [$ctl, 'show'], ['perm' => "$res.read"]);
        $app->route('GET', "$t/$path/{id}/edit", [$ctl, 'edit'], ['perm' => "$res.update"]);
        $app->route('POST', "$t/$path/{id}", [$ctl, 'update'], ['perm' => "$res.update"]);
    }
    $app->route('GET', "$t/privacy/{kind}/{id}/export", [\App\Web\PrivacyController::class, 'export'], ['perm' => 'privacy.admin']);
    $app->route('POST', "$t/privacy/{kind}/{id}/anonymize", [\App\Web\PrivacyController::class, 'anonymize'], ['perm' => 'privacy.admin']);
    $app->route('POST', "$t/files", [\App\Web\AttachmentController::class, 'upload']);
    $app->route('GET', "$t/files/{id}", [\App\Web\AttachmentController::class, 'download']);
    $app->route('POST', "$t/files/{id}/delete", [\App\Web\AttachmentController::class, 'delete']);
    $app->route('GET', "$t/settings/pipelines", [\App\Web\PipelineController::class, 'index'], ['perm' => 'tenant.admin']);
    $app->route('POST', "$t/settings/pipelines", [\App\Web\PipelineController::class, 'save'], ['perm' => 'tenant.admin']);
    $app->route('GET', "$t/export/{list}", [\App\Web\ExportController::class, 'export']);
    $app->route('GET', "$t/admin/audit", [\App\Web\AuditController::class, 'index'], ['perm' => 'users.admin']);
    $app->route('GET', "$t/settings/fields", [\App\Web\CustomFieldController::class, 'index'], ['perm' => 'tenant.admin']);
    $app->route('POST', "$t/settings/fields", [\App\Web\CustomFieldController::class, 'save'], ['perm' => 'tenant.admin']);
    $app->route('POST', "$t/custom/{resource}/{id}", [\App\Web\CustomFieldController::class, 'values']);
    $app->route('GET', "$t/duplicates", [\App\Crm\DuplicateController::class, 'index']);
    $app->route('POST', "$t/duplicates/merge", [\App\Crm\DuplicateController::class, 'merge']);
    $app->route('POST', "$t/leads/{id}/status", [LeadController::class, 'status'], ['perm' => 'lead.update']);
    $app->route('POST', "$t/leads/{id}/convert", [LeadController::class, 'convert'], ['perm' => 'opportunity.create']);
    $app->route('GET', "$t/pipeline", [OpportunityController::class, 'board'], ['perm' => 'opportunity.read']);
    $app->route('POST', "$t/opportunities/{id}/stage", [OpportunityController::class, 'stage'], ['perm' => 'opportunity.update']);

    // Angebote, Aufträge, Beratungsprojekte, Kundenpflege
    $app->route('GET', "$t/quotes", [QuoteController::class, 'index'], ['perm' => 'quote.read']);
    $app->route('GET', "$t/quotes/new", [QuoteController::class, 'create'], ['perm' => 'quote.create']);
    $app->route('POST', "$t/quotes", [QuoteController::class, 'store'], ['perm' => 'quote.create']);
    $app->route('GET', "$t/quotes/{id}", [QuoteController::class, 'show'], ['perm' => 'quote.read']);
    $app->route('POST', "$t/quotes/{id}/versions", [QuoteController::class, 'addVersion'], ['perm' => 'quote.update']);
    $app->route('POST', "$t/quotes/{id}/status", [QuoteController::class, 'status'], ['perm' => 'quote.update']);
    $app->route('GET', "$t/quotes/{id}/document", [QuoteController::class, 'document'], ['perm' => 'quote.read']);
    $app->route('POST', "$t/quotes/{id}/send", [QuoteController::class, 'send'], ['perm' => 'quote.update']);
    $app->route('POST', "$t/quotes/{id}/template", [QuoteController::class, 'template'], ['perm' => 'quote.update']);
    $app->route('POST', "$t/opportunities/{id}/order", [OrderController::class, 'fromOpportunity'], ['perm' => 'order.create']);
    $app->route('GET', "$t/orders", [OrderController::class, 'index'], ['perm' => 'order.read']);
    $app->route('GET', "$t/orders/{id}", [OrderController::class, 'show'], ['perm' => 'order.read']);
    $app->route('POST', "$t/orders/{id}/status", [OrderController::class, 'status'], ['perm' => 'order.update']);
    // Rechnungen aus Aufträgen (E-039)
    $inv = \App\Billing\InvoiceController::class;
    $app->route('POST', "$t/orders/{id}/invoices", [$inv, 'fromOrder'], ['perm' => 'invoice.create']);
    $app->route('GET', "$t/invoices", [$inv, 'index'], ['perm' => 'invoice.read']);
    $app->route('GET', "$t/invoices/{id}", [$inv, 'show'], ['perm' => 'invoice.read']);
    $app->route('POST', "$t/invoices/{id}", [$inv, 'update'], ['perm' => 'invoice.update']);
    $app->route('POST', "$t/invoices/{id}/issue", [$inv, 'issue'], ['perm' => 'invoice.update']);
    $app->route('POST', "$t/invoices/{id}/discard", [$inv, 'discard'], ['perm' => 'invoice.update']);
    $app->route('POST', "$t/invoices/{id}/send", [$inv, 'send'], ['perm' => 'invoice.update']);
    $app->route('POST', "$t/invoices/{id}/paid", [$inv, 'paid'], ['perm' => 'invoice.update']);
    $app->route('POST', "$t/invoices/{id}/cancel", [$inv, 'cancel'], ['perm' => 'invoice.update']);
    $app->route('GET', "$t/invoices/{id}/pdf", [$inv, 'pdf'], ['perm' => 'invoice.read']);
    $app->route('GET', "$t/invoices/{id}/xml", [$inv, 'xml'], ['perm' => 'invoice.read']);
    $app->route('GET', "$t/settings/invoicing", [\App\Billing\BillingSettingsController::class, 'index'], ['perm' => 'tenant.admin']);
    $app->route('POST', "$t/settings/invoicing", [\App\Billing\BillingSettingsController::class, 'save'], ['perm' => 'tenant.admin']);
    $app->route('GET', "$t/projects", [ProjectController::class, 'index'], ['perm' => 'project.read']);
    $app->route('GET', "$t/projects/{id}", [ProjectController::class, 'show'], ['perm' => 'project.read']);
    $app->route('GET', "$t/projects/{id}/edit", [ProjectController::class, 'edit'], ['perm' => 'project.update']);
    $app->route('POST', "$t/projects/{id}", [ProjectController::class, 'update'], ['perm' => 'project.update']);
    $app->route('POST', "$t/projects/{id}/milestones", [ProjectController::class, 'addMilestone'], ['perm' => 'project.update']);
    $app->route('POST', "$t/projects/{id}/milestones/{mid}/done", [ProjectController::class, 'milestoneDone'], ['perm' => 'project.update']);
    $app->route('POST', "$t/projects/{id}/feedback", [ProjectController::class, 'feedback'], ['perm' => 'project.update']);
    $app->route('POST', "$t/projects/{id}/followup", [ProjectController::class, 'followUp'], ['perm' => 'opportunity.create']);

    $app->route('GET', "$t/tasks", [ActivityController::class, 'index'], ['perm' => 'activity.read']);
    $app->route('POST', "$t/activities", [ActivityController::class, 'store'], ['perm' => 'activity.create']);
    $app->route('POST', "$t/mail/{kind}/{id}", [ActivityController::class, 'mail'], ['perm' => 'activity.create']);
    $app->route('POST', "$t/activities/{id}/done", [ActivityController::class, 'done'], ['perm' => 'activity.update']);

    $adm = ['perm' => 'users.admin'];
    $app->route('GET', "$t/admin/members", [MembersController::class, 'index'], $adm);
    $app->route('POST', "$t/admin/invitations", [MembersController::class, 'invite'], $adm);
    $app->route('POST', "$t/admin/invitations/{id}/revoke", [MembersController::class, 'revoke'], $adm);
    $app->route('POST', "$t/admin/invitations/{id}/reissue", [MembersController::class, 'reissue'], $adm);
    $app->route('POST', "$t/admin/members/{id}", [MembersController::class, 'update'], $adm);
    $app->route('POST', "$t/admin/teams", [MembersController::class, 'createTeam'], $adm);

    // ---------- Vollausbau: Marketing, Vertrieb, Service, Automatisierung ----------
    foreach (['campaigns' => [CampaignController::class, 'campaign'], 'cases' => [CaseController::class, 'case'],
              'contracts' => [ContractController::class, 'contract'], 'kb' => [KbController::class, 'kb'], 'products' => [ProductController::class, 'product']] as $path => [$ctl, $res]) {
        $app->route('GET', "$t/$path", [$ctl, 'index'], ['perm' => "$res.read"]);
        $app->route('GET', "$t/$path/new", [$ctl, 'create'], ['perm' => "$res.create"]);
        $app->route('POST', "$t/$path", [$ctl, 'store'], ['perm' => "$res.create"]);
        if ($path !== 'products') {
            $app->route('GET', "$t/$path/{id}", [$ctl, 'show'], ['perm' => "$res.read"]);
        }
        if ($path !== 'cases') {
            $app->route('GET', "$t/$path/{id}/edit", [$ctl, 'edit'], ['perm' => "$res.update"]);
        }
        $app->route('POST', "$t/$path/{id}", [$ctl, 'update'], ['perm' => "$res.update"]);
    }
    $app->route('POST', "$t/campaigns/{id}/status", [CampaignController::class, 'status'], ['perm' => 'campaign.update']);
    $app->route('POST', "$t/campaigns/{id}/steps", [CampaignController::class, 'addStep'], ['perm' => 'campaign.update']);
    $app->route('POST', "$t/campaigns/{id}/steps/{sid}", [CampaignController::class, 'stepAction'], ['perm' => 'campaign.update']);
    $app->route('POST', "$t/campaigns/{id}/enroll", [CampaignController::class, 'enroll'], ['perm' => 'campaign.update']);
    $app->route('POST', "$t/campaigns/{id}/members/{mid}/status", [CampaignController::class, 'memberStatus'], ['perm' => 'campaign.update']);
    $app->route('POST', "$t/campaigns/{id}/members/{mid}/convert", [CampaignController::class, 'memberConvert'], ['perm' => 'opportunity.create']);
    $app->route('POST', "$t/cases/{id}/messages", [CaseController::class, 'message'], ['perm' => 'case.update']);
    $app->route('POST', "$t/cases/{id}/status", [CaseController::class, 'status'], ['perm' => 'case.update']);
    $app->route('POST', "$t/cases/{id}/merge", [\App\Web\CaseController::class, 'merge'], ['perm' => 'case.merge']);
    // Servicedesk (E-035): Postfächer, Kennzahlen, KI-Export
    $sa = ['perm' => 'service.admin'];
    $app->route('GET', "$t/service/mailboxes", [\App\Web\MailboxController::class, 'index'], $sa);
    $app->route('GET', "$t/service/mailboxes/new", [\App\Web\MailboxController::class, 'create'], $sa);
    $app->route('POST', "$t/service/mailboxes", [\App\Web\MailboxController::class, 'store'], $sa);
    $app->route('GET', "$t/service/mailboxes/{id}", [\App\Web\MailboxController::class, 'edit'], $sa);
    $app->route('POST', "$t/service/mailboxes/{id}", [\App\Web\MailboxController::class, 'update'], $sa);
    $app->route('POST', "$t/service/mailboxes/{id}/test", [\App\Web\MailboxController::class, 'test'], $sa);
    $app->route('POST', "$t/service/mailboxes/{id}/fetch", [\App\Web\MailboxController::class, 'fetch'], $sa);
    $app->route('POST', "$t/service/mailboxes/{id}/simulate", [\App\Web\MailboxController::class, 'simulate'], $sa);
    $app->route('GET', "$t/service/kennzahlen", [\App\Web\ServiceDeskController::class, 'metrics'], ['perm' => 'reports.read']);
    $app->route('GET', "$t/service/ki-export", [\App\Web\ServiceDeskController::class, 'exportForm'], ['perm' => 'case.export']);
    $app->route('GET', "$t/service/ki-export/download", [\App\Web\ServiceDeskController::class, 'export'], ['perm' => 'case.export']);
    $app->route('POST', "$t/contracts/{id}/cancel", [ContractController::class, 'cancel'], ['perm' => 'contract.update']);
    $app->route('POST', "$t/kb/{id}/vote", [KbController::class, 'vote'], ['perm' => 'kb.read']);

    $mk = ['perm' => 'marketing.admin'];
    foreach (['segments' => SegmentController::class, 'templates' => TemplateController::class, 'forms' => WebFormController::class] as $path => $ctl) {
        $app->route('GET', "$t/$path", [$ctl, 'index'], $mk);
        $app->route('GET', "$t/$path/new", [$ctl, 'create'], $mk);
        $app->route('POST', "$t/$path", [$ctl, 'store'], $mk);
        $app->route('GET', "$t/$path/{id}", [$ctl, 'edit'], $mk);
        $app->route('POST', "$t/$path/{id}", [$ctl, 'update'], $mk);
    }
    // Formulardesigner (E-042)
    $app->route('POST', "$t/forms/{id}/fields", [WebFormController::class, 'fields'], $mk);
    $app->route('POST', "$t/forms/{id}/copy", [WebFormController::class, 'copy'], $mk);
    $app->route('GET', "$t/forms/{id}/preview", [WebFormController::class, 'preview'], $mk);
    $app->route('GET', "$t/forms/{id}/results", [WebFormController::class, 'results'], $mk);
    $app->route('GET', "$t/forms/{id}/results.csv", [WebFormController::class, 'export'], $mk);
    $app->route('GET', "$t/newsletters/catchers", [WebFormController::class, 'catchers'], $mk);
    $app->route('GET', "$t/forms/{id}/embed", [WebFormController::class, 'embed'], $mk);
    $app->route('GET', "$t/forms/{id}/embed/preview", [WebFormController::class, 'embedPreview'], $mk);
    // Newsletter und Verteiler (E-037)
    $nl = \App\Web\NewsletterController::class;
    $ml = \App\Web\MailingListController::class;
    $send = ['perm' => 'marketing.send'];
    $app->route('GET', "$t/newsletters", [$nl, 'index'], $mk);
    $app->route('GET', "$t/newsletters/new", [$nl, 'create'], $mk);
    $app->route('POST', "$t/newsletters", [$nl, 'store'], $mk);
    $app->route('GET', "$t/newsletters/{id}", [$nl, 'show'], $mk);
    $app->route('POST', "$t/newsletters/{id}", [$nl, 'update'], $mk);
    $app->route('GET', "$t/newsletters/{id}/preview", [$nl, 'preview'], $mk);
    $app->route('POST', "$t/newsletters/{id}/copy", [$nl, 'copy'], $mk);
    $app->route('POST', "$t/newsletters/{id}/delete", [$nl, 'delete'], $mk);
    $app->route('POST', "$t/newsletters/{id}/files", [$nl, 'upload'], $mk);
    $app->route('GET', "$t/newsletters/{id}/files/{fid}", [$nl, 'download'], $mk);
    $app->route('POST', "$t/newsletters/{id}/files/{fid}/delete", [$nl, 'deleteFile'], $mk);
    $app->route('POST', "$t/newsletters/{id}/test", [$nl, 'test'], $send);
    $app->route('POST', "$t/newsletters/{id}/schedule", [$nl, 'schedule'], $send);
    $app->route('POST', "$t/newsletters/{id}/unschedule", [$nl, 'unschedule'], $send);
    $app->route('POST', "$t/newsletters/{id}/cancel", [$nl, 'cancel'], $send);
    $app->route('GET', "$t/lists", [$ml, 'index'], $mk);
    $app->route('GET', "$t/lists/new", [$ml, 'create'], $mk);
    $app->route('POST', "$t/lists", [$ml, 'store'], $mk);
    $app->route('GET', "$t/lists/{id}", [$ml, 'show'], $mk);
    $app->route('POST', "$t/lists/{id}", [$ml, 'update'], $mk);
    $app->route('POST', "$t/lists/{id}/members", [$ml, 'addMembers'], $mk);
    $app->route('POST', "$t/lists/{id}/members/remove", [$ml, 'removeMembers'], $mk);
    $app->route('POST', "$t/lists/{id}/delete", [$ml, 'delete'], $mk);
    $app->route('POST', "$t/segments/{id}/nps", [SegmentController::class, 'nps'], ['perm' => 'marketing.send']);
    $app->route('GET', "$t/import", [ImportController::class, 'form'], ['perm' => 'import.run']);
    $app->route('POST', "$t/import", [ImportController::class, 'run'], ['perm' => 'import.run']);

    // Zahlungsbedingungen (E-041)
    $app->route('GET', "$t/settings/payment-terms", [\App\Web\PaymentTermController::class, 'index'], ['perm' => 'tenant.admin']);
    $app->route('POST', "$t/settings/payment-terms", [\App\Web\PaymentTermController::class, 'store'], ['perm' => 'tenant.admin']);
    $app->route('POST', "$t/settings/payment-terms/{id}", [\App\Web\PaymentTermController::class, 'update'], ['perm' => 'tenant.admin']);
    $app->route('POST', "$t/settings/payment-terms/{id}/delete", [\App\Web\PaymentTermController::class, 'delete'], ['perm' => 'tenant.admin']);
    // Angebotsdokument nachträglich bearbeiten (E-041)
    $app->route('GET', "$t/quotes/{id}/document/edit", [QuoteController::class, 'documentEdit'], ['perm' => 'quote.update']);
    $app->route('POST', "$t/quotes/{id}/document/edit", [QuoteController::class, 'documentSave'], ['perm' => 'quote.update']);
    $app->route('POST', "$t/quotes/{id}/document/preview", [QuoteController::class, 'documentPreview'], ['perm' => 'quote.update']);
    $app->route('POST', "$t/quotes/{id}/document/reset", [QuoteController::class, 'documentReset'], ['perm' => 'quote.update']);

    // Vorlagen-Editor für Kundendokumente (E-040)
    $dt = ['perm' => 'tenant.admin'];
    $app->route('GET', "$t/document-templates", [\App\Web\DocTemplateController::class, 'index'], $dt);
    $app->route('GET', "$t/document-templates/new", [\App\Web\DocTemplateController::class, 'create'], $dt);
    $app->route('POST', "$t/document-templates", [\App\Web\DocTemplateController::class, 'store'], $dt);
    $app->route('POST', "$t/document-templates/preview", [\App\Web\DocTemplateController::class, 'previewDraft'], $dt);
    $app->route('GET', "$t/document-templates/{id}", [\App\Web\DocTemplateController::class, 'edit'], $dt);
    $app->route('POST', "$t/document-templates/{id}", [\App\Web\DocTemplateController::class, 'update'], $dt);
    $app->route('GET', "$t/document-templates/{id}/preview", [\App\Web\DocTemplateController::class, 'preview'], $dt);
    $app->route('POST', "$t/document-templates/{id}/default", [\App\Web\DocTemplateController::class, 'makeDefault'], $dt);
    $app->route('POST', "$t/document-templates/{id}/copy", [\App\Web\DocTemplateController::class, 'copy'], $dt);
    $app->route('POST', "$t/document-templates/{id}/delete", [\App\Web\DocTemplateController::class, 'delete'], $dt);

    $wf = ['perm' => 'workflow.admin'];
    $app->route('GET', "$t/workflows", [WorkflowController::class, 'index'], $wf);
    $app->route('GET', "$t/workflows/new", [WorkflowController::class, 'create'], $wf);
    $app->route('POST', "$t/workflows", [WorkflowController::class, 'store'], $wf);
    $app->route('GET', "$t/workflows/{id}", [WorkflowController::class, 'edit'], $wf);
    $app->route('POST', "$t/workflows/{id}", [WorkflowController::class, 'update'], $wf);
    $app->route('POST', "$t/workflows/{id}/preview", [WorkflowController::class, 'preview'], $wf);

    $app->route('GET', "$t/reports", [ReportController::class, 'index'], ['perm' => 'reports.read']);
    $app->route('GET', "$t/reports/export", [ReportController::class, 'export'], ['perm' => 'reports.read']);
    $app->route('GET', "$t/reports/builder", [ReportController::class, 'builder'], ['perm' => 'reports.read']);
    // Textbausteine (E-036): Recht je Einsatzbereich prüft der Controller (service.admin / marketing.admin / tenant.admin)
    $app->route('GET', "$t/snippets", [\App\Web\SnippetController::class, 'index']);
    $app->route('GET', "$t/snippets/new", [\App\Web\SnippetController::class, 'create']);
    $app->route('POST', "$t/snippets", [\App\Web\SnippetController::class, 'store']);
    $app->route('GET', "$t/snippets/{id}", [\App\Web\SnippetController::class, 'edit']);
    $app->route('POST', "$t/snippets/{id}", [\App\Web\SnippetController::class, 'update']);
    $app->route('POST', "$t/snippets/{id}/delete", [\App\Web\SnippetController::class, 'delete']);
    $app->route('GET', "$t/settings", [SettingsController::class, 'index']);
    $app->route('POST', "$t/settings", [SettingsController::class, 'save']);
    $app->route('GET', "$t/notifications", [NotificationController::class, 'index']);
    $app->route('POST', "$t/notifications/read", [NotificationController::class, 'read']);
    $app->route('GET', "$t/devices", [DeviceController::class, 'index']);
    $app->route('POST', "$t/devices/{id}/revoke", [DeviceController::class, 'revoke']);
    $app->route('POST', "$t/devices/agent-key", [DeviceController::class, 'agentKey']);
    $app->route('POST', "$t/contacts/{id}/consent", [ContactController::class, 'consent'], ['perm' => 'contact.update']);
    $app->route('POST', "$t/tags", [\App\Web\TagController::class, 'store']);

    // ---------- Öffentliche Seiten (tokenbasiert) ----------
    $app->route('GET', '/datenschutz', [PublicController::class, 'privacy'], $pub);
    $app->route('GET', '/q/{token}', [PublicController::class, 'quote'], $pub);
    $app->route('POST', '/q/{token}/accept', [PublicController::class, 'quoteAccept'], $pub);
    $app->route('GET', '/ticket/{token}', [PublicController::class, 'ticket'], $pub);
    $app->route('POST', '/ticket/{token}', [PublicController::class, 'ticketReply'], $pub);
    $app->route('GET', '/cal/{token}.ics', [PublicController::class, 'calendar'], $pub);
    $app->route('POST', "$t/devices/calendar", [DeviceController::class, 'calendar']);
    $app->route('GET', '/hilfe/{slug}', [PublicController::class, 'help'], $pub);
    $app->route('GET', '/hilfe/{slug}/{id}', [PublicController::class, 'help'], $pub);
    $app->route('GET', '/f/confirm/{token}', [PublicController::class, 'formConfirmShow'], $pub);
    $app->route('POST', '/f/confirm/{token}', [PublicController::class, 'formConfirm'], $pub);
    $app->route('GET', '/f/{token}', [PublicController::class, 'formShow'], $pub);
    // Ohne CSRF: das Formular wird auf fremden Websites eingebunden (reines HTML/iframe) und nutzt keine Anmeldung (E-032)
    $app->route('POST', '/f/{token}', [PublicController::class, 'formSubmit'], $pub + ['csrf' => false]);
    $app->route('GET', '/r/{token}/{n}', [PublicController::class, 'click'], $pub);
    $app->route('GET', '/o/{token}.gif', [PublicController::class, 'open'], $pub);
    $app->route('GET', '/u/{token}', [PublicController::class, 'unsubscribeShow'], $pub);
    $app->route('POST', '/u/{token}', [PublicController::class, 'unsubscribe'], $pub);
    // Ein-Klick-Abmeldung aus dem Postfach (RFC 8058): der Mailanbieter sendet POST ohne Sitzung – Token ist der Nachweis (E-037)
    $app->route('POST', '/u/{token}/1click', [PublicController::class, 'unsubscribeOneClick'], $pub + ['csrf' => false]);
    $app->route('GET', '/nl/bild/{key}', [PublicController::class, 'newsletterImage'], $pub);
    $app->route('GET', '/s/{token}', [PublicController::class, 'surveyShow'], $pub);
    $app->route('POST', '/s/{token}', [PublicController::class, 'surveyAnswer'], $pub);

    // ---------- JSON-API v1 (native App, Integrationen) ----------
    $api = ['api' => true];
    $agent = $api + ['agent' => true];   // auch für Agenten-Schlüssel (E-030); Ressourcen weiter eingeschränkt im Controller
    $app->route('POST', '/api/v1/auth/token', [ApiController::class, 'token'], $api + ['auth' => false]);
    $app->route('DELETE', '/api/v1/auth/token', [ApiController::class, 'revoke'], $agent);
    $app->route('GET', '/api/v1/openapi.json', [ApiController::class, 'openapi'], $api + ['auth' => false]);
    $app->route('GET', '/api/v1/me', [ApiController::class, 'me'], $agent);
    $app->route('GET', '/api/v1/meta', [ApiController::class, 'meta'], $agent);
    $app->route('GET', '/api/v1/sync', [ApiController::class, 'syncPull'], $api);
    $app->route('POST', '/api/v1/sync', [ApiController::class, 'syncPush'], $api);
    $app->route('GET', '/api/v1/reports/{name}', [ApiController::class, 'report'], $api);
    $app->route('POST', '/api/v1/cases/{uuid}/reply', [ApiController::class, 'caseReply'], $api);
    $app->route('POST', '/api/v1/campaigns/{uuid}/enroll', [ApiController::class, 'campaignEnroll'], $api);
    $app->route('POST', '/api/v1/campaigns/{uuid}/activate', [ApiController::class, 'campaignActivate'], $api);
    $app->route('GET', '/api/v1/campaigns/{uuid}/stats', [ApiController::class, 'campaignStats'], $api);
    $app->route('POST', '/api/v1/leads/{uuid}/convert', [ApiController::class, 'leadConvert'], $api);
    $app->route('GET', '/api/v1/records/{resource}/{uuid}/files', [ApiController::class, 'files'], $api);
    $app->route('GET', '/api/v1/files/{id}', [ApiController::class, 'fileDownload'], $api);   // vor der generischen Ressourcenroute
    $app->route('POST', '/api/v1/inbound/{tenant}/{secret}', [ApiController::class, 'inbound'], $api + ['auth' => false]);
    $app->route('POST', '/api/v1/tasks/{uuid}/complete', [ApiController::class, 'taskComplete'], $agent);
    $app->route('POST', '/api/v1/tasks/{uuid}/reopen', [ApiController::class, 'taskReopen'], $agent);
    $app->route('GET', '/api/v1/{parent}/{uuid}/{sub}', [ApiController::class, 'childList'], $agent);
    $app->route('POST', '/api/v1/{parent}/{uuid}/{sub}', [ApiController::class, 'childCreate'], $agent);
    $app->route('GET', '/api/v1/{resource}', [ApiController::class, 'list'], $agent);
    $app->route('POST', '/api/v1/{resource}', [ApiController::class, 'write'], $agent);
    $app->route('GET', '/api/v1/{resource}/{uuid}', [ApiController::class, 'get'], $agent);
    $app->route('PATCH', '/api/v1/{resource}/{uuid}', [ApiController::class, 'write'], $agent);
    $app->route('DELETE', '/api/v1/{resource}/{uuid}', [ApiController::class, 'write'], $agent);
};
