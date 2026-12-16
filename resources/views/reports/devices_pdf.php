<?php
/**
 * @var \Illuminate\Support\Collection<int, \App\Models\Device> $devices
 * @var array<string, string> $filters
 * @var string $generatedAt
 */
?>
<!doctype html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Отчёт по устройствам</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color: #111; }
        h1 { margin: 0 0 8px; font-size: 18px; }
        .meta { margin: 0 0 12px; color: #444; }
        .filters { margin: 0 0 12px; font-size: 11px; }
        .filters span { display: inline-block; margin-right: 12px; margin-bottom: 4px; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        th, td { border: 1px solid #bbb; padding: 4px 5px; vertical-align: top; word-wrap: break-word; }
        th { background: #f2f2f2; text-align: left; }
    </style>
</head>
<body>
<h1>Отчёт по устройствам</h1>
<p class="meta">Сформирован: <?= e($generatedAt) ?></p>
<div class="filters">
    <span><strong>Модель:</strong> <?= e($filters['model']) ?></span>
    <span><strong>Производитель:</strong> <?= e($filters['maker']) ?></span>
    <span><strong>Кабинет:</strong> <?= e($filters['cabinet']) ?></span>
    <span><strong>Статус перемещения:</strong> <?= e($filters['status_transfer']) ?></span>
    <span><strong>Статус работы:</strong> <?= e($filters['status_work']) ?></span>
    <span><strong>Тип:</strong> <?= e($filters['type']) ?></span>
    <span><strong>Дата с:</strong> <?= e($filters['date_from']) ?></span>
    <span><strong>Дата по:</strong> <?= e($filters['date_to']) ?></span>
</div>

<table>
    <thead>
    <tr>
        <th>Инв. №</th>
        <th>Серийный</th>
        <th>IP</th>
        <th>Модель</th>
        <th>Производитель</th>
        <th>Тип</th>
        <th>Кабинет</th>
        <th>Статус перемещения</th>
        <th>Статус работы</th>
        <th>Расходные материалы (остаток)</th>
    </tr>
    </thead>
    <tbody>
    <?php if ($devices->isEmpty()) { ?>
        <tr>
            <td colspan="10">Нет данных по заданным критериям.</td>
        </tr>
    <?php } else { ?>
        <?php foreach ($devices as $d) { ?>
        <tr>
            <td><?= e($d->inv) ?></td>
            <td><?= e($d->serial_number) ?></td>
            <td><?= e($d->ip ?? '') ?></td>
            <td><?= e($d->hardwareModel?->name ?? '') ?></td>
            <td><?= e($d->hardwareModel?->maker?->name ?? '') ?></td>
            <td><?= e($d->hardwareModel?->type?->name ?? '') ?></td>
            <td><?= e($d->cabinet?->name ?? '') ?></td>
            <td><?= e($d->statusTransferLabel()) ?></td>
            <td><?= e($d->statusWorkLabel()) ?></td>
            <td><?= e($d->suppliesReportSummary()) ?></td>
        </tr>
        <?php } ?>
    <?php } ?>
    </tbody>
</table>
</body>
</html>
