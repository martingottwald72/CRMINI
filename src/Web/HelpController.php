<?php
declare(strict_types=1);

namespace App\Web;

use App\Core\Auth;
use App\Core\Ctx;
use App\Core\HttpException;
use App\Core\Response;
use App\Help\Guide;

/**
 * Anleitung für Nutzer und Administration (E-028). Öffentlich lesbar (keine Mandantendaten),
 * damit sie auch auf der Anmeldeseite hilft; Suche ratenbegrenzt.
 */
final class HelpController
{
    private function guide(): Guide
    {
        return new Guide();
    }

    private function limit(Ctx $c): void
    {
        if (!(new Auth($c->db()))->hit('help:' . hash('sha256', $c->req->ip), 240, 600)) {
            throw new HttpException(429, 'Zu viele Anfragen. Bitte später erneut versuchen.');
        }
    }

    /** Inhaltsverzeichnis, Suche */
    public function index(Ctx $c): Response
    {
        $q = trim((string)($c->req->query['q'] ?? ''));
        $results = null;
        if ($q !== '') {
            $this->limit($c);
            $results = $this->guide()->search(mb_substr($q, 0, 100));
        }
        $groups = [];
        foreach ($this->guide()->all() as $a) {
            $groups[$a['gruppe']][] = $a;
        }
        return $c->render('help/index', ['title' => 'Anleitung', 'groups' => $groups, 'q' => $q, 'results' => $results]);
    }

    public function show(Ctx $c): Response
    {
        $a = $this->guide()->get((string)($c->params['id'] ?? ''));
        if (!$a) {
            throw new HttpException(404, 'Dieses Kapitel gibt es nicht.');
        }
        $all = array_values($this->guide()->all());
        $i = array_search($a['id'], array_column($all, 'id'), true);
        return $c->render('help/show', ['title' => $a['titel'] . ' · Anleitung', 'a' => $a,
            'prev' => $i > 0 ? $all[$i - 1] : null, 'next' => $all[$i + 1] ?? null]);
    }

    /** JSON für das Hilfefenster am aktiven Feld: ?vorlage=crm/leads/form&feld=title */
    public function context(Ctx $c): Response
    {
        $this->limit($c);
        $tpl = (string)($c->req->query['vorlage'] ?? '');
        $tpl = preg_match('#^[a-z0-9_/-]{1,80}$#', $tpl) ? $tpl : '';
        $field = (string)($c->req->query['feld'] ?? '');
        $g = $this->guide();
        $out = ['feld' => null, 'seite' => null];
        if ($field !== '' && ($f = $g->field($tpl, $field))) {
            $out['feld'] = ['html' => $f['html'], 'link' => '/anleitung/' . $f['artikel']['id'] . '#' . $f['anker'], 'kapitel' => $f['artikel']['titel']];
        }
        if ($a = $g->forTemplate($tpl)) {
            $out['seite'] = ['titel' => $a['titel'], 'html' => $a['kurz'], 'link' => '/anleitung/' . $a['id'], 'admin' => $a['admin']];
        }
        return self::json($out);
    }

    /** JSON-Suche für das Hilfefenster */
    public function searchJson(Ctx $c): Response
    {
        $this->limit($c);
        $q = mb_substr(trim((string)($c->req->query['q'] ?? '')), 0, 100);
        $hits = array_map(fn($r) => ['titel' => $r['titel'], 'gruppe' => $r['gruppe'], 'admin' => $r['admin'], 'snippet' => $r['snippet'], 'link' => '/anleitung/' . $r['id']],
            $this->guide()->search($q, 8));
        return self::json(['treffer' => $hits]);
    }

    private static function json(array $data): Response
    {
        return new Response((string)json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG), 200,
            ['Content-Type' => 'application/json; charset=utf-8', 'Cache-Control' => 'private, max-age=300']);
    }
}
