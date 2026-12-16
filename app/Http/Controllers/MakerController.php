<?php

namespace App\Http\Controllers;

use App\Models\Maker;
use Illuminate\Http\Request;

/** CRUD производителей; список в интерфейсе — вкладка справочника. */
class MakerController extends Controller
{
    public function index()
    {
        return redirect()->route('handbooks.index', ['tab' => 'makers']);
    }

    public function create()
    {
        return redirect()->route('handbooks.index', ['tab' => 'makers']);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['name' => 'required|string|max:20']);
        $maker = Maker::create($data);
        activity()->causedBy(auth()->user())->performedOn($maker)->log('Производитель добавлен');

        return redirect()->route('handbooks.index', ['tab' => 'makers'])->with('success', 'Производитель добавлен.');
    }

    public function edit(Maker $maker)
    {
        return redirect()->route('handbooks.index', ['tab' => 'makers']);
    }

    public function update(Request $request, Maker $maker)
    {
        $data = $request->validate(['name' => 'required|string|max:20']);
        $maker->update($data);
        activity()->causedBy(auth()->user())->performedOn($maker)->log('Производитель изменён');

        return redirect()->route('handbooks.index', ['tab' => 'makers'])->with('success', 'Производитель обновлён.');
    }

    public function destroy(Maker $maker)
    {
        if ($maker->hardwareModels()->exists()) {
            return redirect()->route('handbooks.index', ['tab' => 'makers'])->with('error', 'Нельзя удалить производителя с моделями. Сначала перенесите модели.');
        }
        activity()->causedBy(auth()->user())->performedOn($maker)->log('Производитель удалён');
        $maker->delete();

        return redirect()->route('handbooks.index', ['tab' => 'makers'])->with('success', 'Производитель удалён.');
    }
}
