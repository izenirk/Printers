<?php

/**
 * @var array<int, array<string, mixed>> $rows
 * @var array<string, mixed> $summary
 * @var array<string, string> $filters
 * @var string $generatedAt
 */
?>
<!doctype html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Аналитика — заявки по инициаторам</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #111; }
        h1 { margin: 0 0 8px; font-size: 16px; }
        .meta { margin: 0 0 10px; color: #444; font-size: 10px; }
        .filters { margin: 0 0 10px; font-size: 10px; }
        .filters span { display: inline-block; margin-right: 10px; margin-bottom: 3px; }
        .summary { margin: 0 0 10px; font-size: 10px; }
        .summary span { display: inline-block; margin-right: 12px; margin-bottom: 3px; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        th, td { border: 1px solid #bbb; padding: 3px 4px; vertical-align: top; word-wrap: break-word; }
        th { background: #f2f2f2; text-align: left; }
    </style>
</head>
<body>
<h1>Заявки по инициаторам</h1>
<p class="meta">Сформировано: <?= e($generatedAt) ?></p>
<div class="filters">
    <span><strong>Дата с:</strong> <?= e($filters['date_from']) ?></span>
    <span><strong>Дата по:</strong> <?= e($filters['date_to']) ?></span>
    <span><strong>Статус:</strong> <?= e($filters['status']) ?></span>
    <span><strong>Тип работ:</strong> <?= e($filters['work_type']) ?></span>
    <span><strong>Инициатор:</strong> <?= e($filters['initiator']) ?></span>
    <span><strong>Поиск:</strong> <?= e($filters['q']) ?></span>
</div>
<div class="summary">
    <span><strong>Всего заявок:</strong> <?= e((string) ($summary['total_applications'] ?? 0)) ?></span>
    <span><strong>Инициаторов:</strong> <?= e((string) ($summary['unique_initiators'] ?? 0)) ?></span>
    <span><strong>Среднее в день:</strong> <?= e((string) ($summary['avg_per_day'] ?? 0)) ?></span>
    <span><strong>Печать:</strong> <?= e((string) ($summary['print_count'] ?? 0)) ?></span>
    <span><strong>Обслуживание:</strong> <?= e((string) ($summary['service_count'] ?? 0)) ?></span>
    <span><strong>Прочее:</strong> <?= e((string) ($summary['other_count'] ?? 0)) ?></span>
</div>

<table>
    <thead>
    <tr>
        <th style="width:28%">Инициатор</th>
        <th style="width:10%">Всего</th>
        <th style="width:14%">Печать</th>
        <th style="width:14%">Обслуживание</th>
        <th style="width:8%">Прочее</th>
        <th style="width:10%">Заявок/нед</th>
        <th style="width:16%">Последняя заявка</th>
    </tr>
    </thead>
    <tbody>
    <?php if ($rows === []) { ?>
        <tr>
            <td colspan="7">Нет данных по заданным условиям.</td>
        </tr>
    <?php } else { ?>
        <?php foreach ($rows as $row) { ?>
        <tr>
            <td><?= e((string) ($row['initiator'] ?? '')) ?></td>
            <td><?= e((string) ($row['total_count'] ?? 0)) ?></td>
            <td><?= e((string) ($row['print_count'] ?? 0)) ?></td>
            <td><?= e((string) ($row['service_count'] ?? 0)) ?></td>
            <td><?= e((string) ($row['other_count'] ?? 0)) ?></td>
            <td><?= e((string) ($row['requests_per_week'] ?? 0)) ?></td>
            <td><?= e((string) ($row['last_date_label'] ?? '—')) ?></td>
        </tr>
        <?php } ?>
    <?php } ?>
    </tbody>
</table>
</body>
</html>
