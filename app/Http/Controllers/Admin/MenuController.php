<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MenuMain;
use App\Models\MenuRolegroup;
use Illuminate\Http\Request;

class MenuController extends Controller
{
    public function index()
    {
        return view('admin.menus.index', [
            'rolegroups' => MenuRolegroup::query()->where('is_active', true)->get(),
        ]);
    }

    public function list()
    {
        return response()->json([
            'menuList' => MenuMain::query()->orderBy('menu_level')->orderBy('menu_position')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $parentId = (int) ($data['menu_mapped_under'] ?? 0);
        $data['menu_position'] = MenuMain::query()
            ->where('menu_mapped_under', $parentId)
            ->where('menu_level', $data['menu_level'])
            ->max('menu_position') + 1;

        if ($parentId > 0) {
            MenuMain::query()->where('id', $parentId)->update(['is_dropdown' => true]);
        }

        MenuMain::create($data);

        return response()->json(['success' => true, 'menuList' => MenuMain::orderBy('menu_level')->orderBy('menu_position')->get()]);
    }

    public function update(Request $request, MenuMain $menu)
    {
        $data = $this->validated($request);
        $newParent = (int) ($data['menu_mapped_under'] ?? 0);

        if ($newParent === $menu->id) {
            return response()->json(['success' => false, 'message' => 'Cannot nest under itself'], 422);
        }

        $hasChildren = MenuMain::query()->where('menu_mapped_under', $menu->id)->exists();
        if ($hasChildren && empty($data['is_dropdown'])) {
            return response()->json(['success' => false, 'message' => 'Keep dropdown while children exist'], 422);
        }

        $menu->update($data);
        if ($newParent > 0) {
            MenuMain::query()->where('id', $newParent)->update(['is_dropdown' => true]);
        }

        return response()->json(['success' => true, 'menuList' => MenuMain::orderBy('menu_level')->orderBy('menu_position')->get()]);
    }

    public function destroy(MenuMain $menu)
    {
        if (MenuMain::query()->where('menu_mapped_under', $menu->id)->exists()) {
            return response()->json(['success' => false, 'message' => 'Remove children first'], 422);
        }
        $menu->delete();

        return response()->json(['success' => true, 'menuList' => MenuMain::orderBy('menu_level')->orderBy('menu_position')->get()]);
    }

    public function syncRole(Request $request)
    {
        $data = $request->validate([
            'rolegroup_id' => 'required|exists:menu_rolegroups,id',
            'menu_ids' => 'array',
            'menu_ids.*' => 'integer|exists:menu_main,id',
        ]);

        $group = MenuRolegroup::findOrFail($data['rolegroup_id']);
        $group->menus()->sync($data['menu_ids'] ?? []);

        return response()->json(['success' => true]);
    }

    protected function validated(Request $request): array
    {
        return $request->validate([
            'menu_level' => 'required|integer|min:0|max:3',
            'is_dropdown' => 'nullable|boolean',
            'menu_name' => 'required|string|max:80',
            'menu_mapped_under' => 'nullable|integer',
            'menu_controller' => 'nullable|string|max:120',
            'menu_icon' => 'nullable|string|max:60',
            'is_active' => 'nullable|boolean',
            'menu_remark' => 'nullable|string|max:200',
            'menu_position' => 'nullable|integer',
        ]) + [
            'is_dropdown' => $request->boolean('is_dropdown'),
            'is_active' => $request->boolean('is_active', true),
            'menu_mapped_under' => (int) $request->input('menu_mapped_under', 0),
        ];
    }
}
