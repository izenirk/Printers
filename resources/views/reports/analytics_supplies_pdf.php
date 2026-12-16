<?php

use App\Support\TransferOperationAnalytics;

/**
 * @var \Illuminate\Support\Collection<int, \App\Models\TransferOperation> $operations
 * @var array<string, string> $labels
 * @var array<string, string> $filters
 * @var string $generatedAt
 */
?>
<!doctype html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Аналитика — операции по расходным материалам</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #111; }
        h1 { margin: 0 0 8px; font-size: 16px; }
        .meta { margin: 0 0 10px; color: #444; font-size: 10px; }
        .filters { margin: 0 0 10px; font-size: 10px; }
        .filters span { display: inline-block; margin-right: 10px; margin-bottom: 3px; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        th, td { border: 1px solid #bbb; padding: 3px 4px; vertical-align: top; word-wrap: break-word; }
        th { background: #f2f2f2; text-align: left; }
    </style>
</head>
<body>
<h1>Операции по расходным материалам</h1>
<p class="meta">Сформировано: <?= e($generatedAt) ?></p>
<div class="filters">
    <span><strong>Дата с:</strong> <?= e($filters['date_from']) ?></span>
    <span><strong>Дата по:</strong> <?= e($filters['date_to']) ?></span>
    <span><strong>Расходник:</strong> <?= e($filters['supply']) ?></span>
    <span><strong>Тип операции:</strong> <?= e($filters['operation']) ?></span>
</div>

<table>
    <thead>
    <tr>
        <th style="width:22%">Расходник</th>
        <th style="width:16%">Дата, проведённая операция</th>
        <th style="width:24%">Устройство</th>
        <th style="width:22%">Причина</th>
        <th style="width:8%">Количество</th>
    </tr>
    </thead>
    <tbody>
    <?php if ($operations->isEmpty()) { ?>
        <tr>
            <td colspan="5">Нет операций по заданным условиям.</td>
        </tr>
    <?php } else { ?>
        <?php foreach ($operations as $op) { ?>
        <tr>
            <td><?= e($op->supply?->hardwareModel?->name ?? ('#'.$op->id_supply)) ?> (#<?= e((string) $op->id_supply) ?>)</td>
            <td><?= e(TransferOperationAnalytics::dateAndOperationLine($op)) ?></td>
            <td><?= e(TransferOperationAnalytics::deviceLabelFromOperation($op)) ?></td>
            <td><?= e(TransferOperationAnalytics::reasonText($op)) ?></td>
            <td><?= e((string) ($op->quantity ?? '')) ?></td>
        </tr>
        <?php } ?>
    <?php } ?>
    </tbody>
</table>
</body>
</html>
