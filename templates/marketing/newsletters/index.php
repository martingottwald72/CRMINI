<?php use App\Marketing\Newsletters; ?>
<?= $view->partial('partials/page-header', ['title' => 'Newsletter', 'sub' => 'Gestalten, an Verteiler senden, Versand planen. Es erhalten nur Kontakte mit Werbeeinwilligung eine Mail.',
    'actions' => '<a class="btn" href="' . e($c->t('/newsletters/catchers')) . '">Mail-Catcher</a><a class="btn" href="' . e($c->t('/lists')) . '">Verteiler</a><a class="btn btn-primary" href="' . e($c->t('/newsletters/new')) . '">Neuer Newsletter</a>']) ?>
<?php if (!$rows): ?><div class="card"><?= $view->partial('partials/empty', ['heading' => 'Noch keine Newsletter', 'text' => 'Legen Sie zuerst einen Verteiler (Newsletter-Kategorie) an und füllen Sie ihn – von Hand oder über einen Mail-Catcher auf Ihrer Website. Dann gestalten Sie den Newsletter und planen den Versand.', 'href' => $c->t('/newsletters/new'), 'label' => 'Newsletter anlegen']) ?></div>
<?php else: ?><div class="table-wrap"><table class="data"><thead><tr><th scope="col">Name</th><th scope="col">Status</th><th scope="col">Versand</th><th scope="col" class="num">Versendet</th><th scope="col" class="num">Öffnungen</th><th scope="col" class="num">Klicks</th><th scope="col" class="num">Abmeldungen</th></tr></thead><tbody>
<?php foreach ($rows as $r): $s = $r['stats']; $badge = ['draft' => '', 'scheduled' => ' badge-accent', 'sending' => ' badge-warning', 'sent' => ' badge-success', 'cancelled' => ' badge-danger'][$r['status']] ?? ''; ?>
<tr><td><a class="row-link" href="<?= e($c->t('/newsletters/' . $r['id'])) ?>"><?= e($r['name']) ?></a><div class="muted small"><?= e($r['subject']) ?></div></td>
<td><span class="badge<?= $badge ?>"><?= e(Newsletters::STATUS[$r['status']] ?? $r['status']) ?></span></td>
<td class="small"><?= $r['scheduled_at'] ? e(fmt_dt($r['scheduled_at'], $c->tz())) : '–' ?></td>
<td class="num"><?= $s ? (int)$s['sent'] : '–' ?></td><td class="num"><?= $s ? e(fmt_pct($s['open_rate'])) : '–' ?></td><td class="num"><?= $s ? (int)$s['clicked'] : '–' ?></td><td class="num"><?= $s ? (int)$s['unsubscribed'] : '–' ?></td></tr>
<?php endforeach ?>
</tbody></table></div><?php endif ?>
