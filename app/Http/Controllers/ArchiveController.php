<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\FilterProps;
use App\Support\PaginationPerPage;
use App\Support\SpaPage;
use Illuminate\Http\Request;
use Spatie\Activitylog\Models\Activity;

/** Журнал действий (activity log) для аудита: фильтры и просмотр в SPA. */
class ArchiveController extends Controller
{
    public function index(Request $request)
    {
        $query = Activity::query()->with(['causer', 'subject']);

        if ($request->filled('filter_action')) {
            $query->where('description', $request->string('filter_action')->toString());
        }

        if ($request->filled('filter_user_id')) {
            $query->where('causer_type', User::class)
                ->where('causer_id', (int) $request->input('filter_user_id'));
        }
        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->string('date_from')->toString());
        }
        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->string('date_to')->toString());
        }

        $sort = $request->string('sort')->toString() ?: 'created_at';
        $dir = strtolower($request->string('dir')->toString()) === 'asc' ? 'asc' : 'desc';
        $allowedSort = ['created_at', 'description', 'causer', 'subject'];
        if (! in_array($sort, $allowedSort, true)) {
            $sort = 'created_at';
        }

        if ($sort === 'causer') {
            $query->orderBy('causer_id', $dir)->orderBy('created_at', 'desc');
        } elseif ($sort === 'subject') {
            $query->orderBy('subject_type', $dir)->orderBy('subject_id', $dir);
        } else {
            $query->orderBy($sort, $dir);
        }

        $perPage = PaginationPerPage::resolve($request, 30);
        $activities = $query
            ->paginate($perPage)
            ->withQueryString()
            ->through(function (Activity $a) {
                $subjectLabel = null;
                if ($a->subject_type && $a->subject) {
                    $name = $a->subject->getAttribute('name') ?? $a->subject->getAttribute('inv');
                    $subjectLabel = class_basename((string) $a->subject_type).' #'.$a->subject_id.($name !== null ? ' — '.$name : '');
                } elseif ($a->subject_type) {
                    $subjectLabel = class_basename((string) $a->subject_type).' #'.$a->subject_id;
                }

                return [
                    'created_at' => $a->created_at?->format('d.m.Y H:i:s'),
                    'description' => $a->description,
                    'causer' => $a->causer?->full_name ?? $a->causer?->login,
                    'subject' => $subjectLabel ?? '—',
                    'properties_json' => $a->properties && $a->properties->isNotEmpty()
                        ? $a->properties->toJson(JSON_UNESCAPED_UNICODE)
                        : null,
                ];
            });

        $actionOptions = Activity::query()
            ->select('description')
            ->whereNotNull('description')
            ->distinct()
            ->orderBy('description')
            ->pluck('description')
            ->values();

        $userOptions = User::query()
            ->whereIn('id', function ($sub) {
                $sub->from('activity_log')
                    ->select('causer_id')
                    ->where('causer_type', User::class)
                    ->whereNotNull('causer_id')
                    ->distinct();
            })
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get(['id', 'first_name', 'last_name', 'login'])
            ->map(fn (User $u) => [
                'id' => $u->id,
                'label' => trim($u->full_name) !== '' ? "{$u->full_name} ({$u->login})" : $u->login,
            ])
            ->values();

        return SpaPage::render('Archive/Index', [
            'activities' => $activities,
            'actionOptions' => $actionOptions,
            'userOptions' => $userOptions,
            'filters' => FilterProps::strings($request, ['filter_action', 'filter_user_id', 'date_from', 'date_to', 'sort', 'dir'], [
                'sort' => 'created_at',
                'dir' => 'desc',
            ]),
        ]);
    }
}
