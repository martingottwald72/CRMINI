<?php
declare(strict_types=1);

use App\Admin\MembersController;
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

return static function (App $app): void {
    $pub = ['auth' => false];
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
    $app->route('POST', "$t/opportunities/{id}/order", [OrderController::class, 'fromOpportunity'], ['perm' => 'order.create']);
    $app->route('GET', "$t/orders", [OrderController::class, 'index'], ['perm' => 'order.read']);
    $app->route('GET', "$t/orders/{id}", [OrderController::class, 'show'], ['perm' => 'order.read']);
    $app->route('POST', "$t/orders/{id}/status", [OrderController::class, 'status'], ['perm' => 'order.update']);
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
    $app->route('POST', "$t/activities/{id}/done", [ActivityController::class, 'done'], ['perm' => 'activity.update']);

    $adm = ['perm' => 'users.admin'];
    $app->route('GET', "$t/admin/members", [MembersController::class, 'index'], $adm);
    $app->route('POST', "$t/admin/invitations", [MembersController::class, 'invite'], $adm);
    $app->route('POST', "$t/admin/invitations/{id}/revoke", [MembersController::class, 'revoke'], $adm);
    $app->route('POST', "$t/admin/invitations/{id}/reissue", [MembersController::class, 'reissue'], $adm);
    $app->route('POST', "$t/admin/members/{id}", [MembersController::class, 'update'], $adm);
    $app->route('POST', "$t/admin/teams", [MembersController::class, 'createTeam'], $adm);
};
