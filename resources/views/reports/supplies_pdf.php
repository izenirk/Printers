<?php
/**
 * @var \Illuminate\Support\Collection<int, \App\Models\Supply> $supplies
 * @var array<string, string> $filters
 * @var string $generatedAt
 */
?>
<!doctype html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Отчёт по расходным материалам</title>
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
<h1>Отчёт по расходным материалам</h1>
<p class="meta">Сформирован: <?= e($generatedAt) ?></p>
<div class="filters">
    <span><strong>Тип:</strong> <?= e($filters['type']) ?></span>
    <span><strong>Производитель:</strong> <?= e($filters['maker']) ?></span>
    <span><strong>Модель:</strong> <?= e($filters['model']) ?></span>
    <span><strong>Статус учёта:</strong> <?= e($filters['status_transfer'] ?? 'Все') ?></span>
    <span><strong>Дата с:</strong> <?= e($filters['date_from']) ?></span>
    <span><strong>Дата по:</strong> <?= e($filters['date_to']) ?></span>
</div>

<table>
    <thead>
    <tr>
        <th>Тип</th>
        <th>Производитель</th>
        <th>Модель</th>
        <th>На складе</th>
        <th>В работе</th>
        <th>Списан</th>
        <th>Утилизирован</th>
    </tr>
    </thead>
    <tbody>
    <?php if ($supplies->isEmpty()) { ?>
        <tr>
            <td colspan="7">Нет данных по заданным критериям.</td>
        </tr>
    <?php } else { ?>
        <?php foreach ($supplies as $s) { ?>
        <tr>
            <td><?= e($s->hardwareModel?->type?->name ?? '') ?></td>
            <td><?= e($s->hardwareModel?->maker?->name ?? '') ?></td>
            <td><?= e($s->hardwareModel?->name ?? '') ?></td>
            <td><?= e((string) ($s->quanity ?? 0)) ?></td>
            <td><?= e((string) ($s->quanity_at_work ?? 0)) ?></td>
            <td><?= e((string) ($s->quanity_written_off ?? 0)) ?></td>
            <td><?= e((string) ($s->quanity_disposed_of ?? 0)) ?></td>
        </tr>
        <?php } ?>
    <?php } ?>
    </tbody>
</table>
</body>
</html>
