<?php

namespace App\Http\Controllers;

use App\Models\Type;
use Illuminate\Http\Request;

/** CRUD типов (категория устройство/расходник); основной просмотр — справочник. */
class TypeController extends Controller
{
    public function index()
    {
        return redirect()->route('handbooks.index', ['tab' => 'types']);
    }

    public function create()
    {
        return redirect()->route('handbooks.index', ['tab' => 'types']);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:50',
            'category' => 'required|in:device,supplies',
        ]);
        $type = Type::create($data);
        activity()->causedBy(auth()->user())->performedOn($type)->log('Тип добавлен');

        return redirect()->route('handbooks.index', ['tab' => 'types'])->with('success', 'Тип добавлен.');
    }

    public function edit(Type $type)
    {
        return redirect()->route('handbooks.index', ['tab' => 'types']);
    }

    public function update(Request $request, Type $type)
    {
        $data = $request->validate([
            'name' => 'required|string|max:50',
            'category' => 'required|in:device,supplies',
        ]);
        $type->update($data);
        activity()->causedBy(auth()->user())->performedOn($type)->log('Тип изменён');

        return redirect()->route('handbooks.index', ['tab' => 'types'])->with('success', 'Тип обновлён.');
    }

    public function destroy(Type $type)
    {
        if ($type->hardwareModels()->exists()) {
            return redirect()->route('handbooks.index', ['tab' => 'types'])->with('error', 'Нельзя удалить тип с моделями.');
        }
        activity()->causedBy(auth()->user())->performedOn($type)->log('Тип удалён');
        $type->delete();

        return redirect()->route('handbooks.index', ['tab' => 'types'])->with('success', 'Тип удалён.');
    }
}
