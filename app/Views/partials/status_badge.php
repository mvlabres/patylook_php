<?php /** @var \Patylook\Models\OrderStatus|\Patylook\Models\InstallmentStatus $status */ ?>
<span class="badge badge-<?= e($status->value) ?>"><?= e($status->label()) ?></span>
