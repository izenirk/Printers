<?php

namespace App\Http\Controllers;

use App\Models\Cabinet;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** CRUD кабинетов; index редиректит в справочник — основной UI в HandbookController. */
class CabinetController extends Controller
{
    public function index()
    {
        return redirect()->route('handbooks.index', ['tab' => 'cabinets']);
    }

    public function create()
    {
        return redirect()->route('handbooks.index', ['tab' => 'cabinets']);
    }

    public function store(Request $request)
    {
        $request->merge([
            'name' => is_string($request->input('name')) ? trim((string) $request->input('name')) : $request->input('name'),
        ]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:20', 'unique:cabinets,name'],
        ], [
            'name.unique' => 'Кабинет с таким названием уже существует.',
        ]);
        $cabinet = Cabinet::create($data);
        activity()->causedBy(auth()->user())->performedOn($cabinet)->log('Кабинет добавлен');

        return redirect()->route('handbooks.index', ['tab' => 'cabinets'])->with('success', 'Кабинет добавлен.');
    }

    public function edit(Cabinet $cabinet)
    {
        return redirect()->route('handbooks.index', ['tab' => 'cabinets']);
    }

    public function update(Request $request, Cabinet $cabinet)
    {
        $request->merge([
            'name' => is_string($request->input('name')) ? trim((string) $request->input('name')) : $request->input('name'),
        ]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:20', Rule::unique('cabinets', 'name')->ignore($cabinet->id)],
        ], [
            'name.unique' => 'Кабинет с таким названием уже существует.',
        ]);
        $cabinet->update($data);
        activity()->causedBy(auth()->user())->performedOn($cabinet)->log('Кабинет изменён');

        return redirect()->route('handbooks.index', ['tab' => 'cabinets'])->with('success', 'Кабинет обновлён.');
    }

    public function destroy(Cabinet $cabinet)
    {
        if ($cabinet->devices()->exists()) {
            return redirect()->route('handbooks.index', ['tab' => 'cabinets'])->with('error', 'Нельзя удалить кабинет, к которому привязаны устройства. Сначала переназначьте устройства.');
        }
        activity()->causedBy(auth()->user())->performedOn($cabinet)->log('Кабинет удалён');
        $cabinet->delete();

        return redirect()->route('handbooks.index', ['tab' => 'cabinets'])->with('success', 'Кабинет удалён.');
    }
}
