<?php
// SLA-Anzeige: $case
$open = in_array($case['status'], ['new', 'open', 'pending'], true);
$due = $case['resolution_due_at'];
if (!$open || !$due) { echo '<span class="muted small">–</span>'; return; }
$left = strtotime($due . ' UTC') - time();
$cls = $case['sla_breached'] || $left < 0 ? 'sla-breach' : ($left < 4 * 3600 ? 'sla-warn' : 'sla-ok');
$txt = $left < 0 ? 'überfällig seit ' . (abs($left) >= 86400 ? floor(abs($left) / 86400) . ' T' : floor(abs($left) / 3600) . ' Std') : 'noch ' . ($left >= 86400 ? floor($left / 86400) . ' T' : floor($left / 3600) . ' Std ' . floor(($left % 3600) / 60) . ' Min');
?><span class="small <?= $cls ?>"><?= e($txt) ?></span>
