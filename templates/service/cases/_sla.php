<?php
// SLA-Anzeige: $case
$open = in_array($case['status'], ['new', 'open', 'pending'], true);
$due = $case['resolution_due_at'];
if (!$open || !$due) { echo '<span class="muted small">–</span>'; return; }
$left = strtotime($due . ' UTC') - time();
$cls = $case['sla_breached'] || $left < 0 ? 'sla-breach' : ($left < 4 * 3600 ? 'sla-warn' : 'sla-ok');
$fmt = static function (int $sec): string {
    return $sec >= 86400 ? floor($sec / 86400) . ' T' : ($sec >= 3600 ? floor($sec / 3600) . ' Std ' . floor(($sec % 3600) / 60) . ' Min' : max(1, (int)floor($sec / 60)) . ' Min');
};
$txt = $left < 0 ? 'überfällig seit ' . $fmt(abs($left)) : 'noch ' . $fmt($left);
?><span class="small <?= $cls ?>"><?= e($txt) ?></span>
