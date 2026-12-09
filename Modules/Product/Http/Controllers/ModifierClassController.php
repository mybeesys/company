<?php

namespace Modules\Product\Http\Controllers;

use App\Helpers\FranchiseProductCatalog;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Product\Models\ModifierClass;
use Modules\Product\Models\Product;
use Modules\Product\Models\TreeBuilder;
use Modules\Product\Models\TreeData;
use Modules\Product\Models\TreeObject;
use Illuminate\Routing\Controllers\HasMiddleware;
use Modules\Product\Support\AuthorizesProductPages;
use Modules\Product\Support\ProductAccess;

class ModifierClassController extends Controller implements HasMiddleware
{
    use AuthorizesProductPages;

    protected static function productAuthEntity(): string
    {
        return 'modifierClass';
    }
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return view('product::modifier.index');
    }

    public function getModifiers()
    {
        $TreeBuilder = new TreeBuilder;

        $modifiers = ModifierClass::query()
            ->restrictByFranchise()
            ->get();

        $modifiers->load('children');

        $tree = $TreeBuilder->buildTree($modifiers, null, 'modifierClass', null, null, null);

        return response()->json($tree);
    }

    public function getMiniModifierClasslist()
    {
        $result = ModifierClass::query()->restrictByFranchise()->get();

        return response()->json($result);
    }

    public function getModifierClasses()
    {
        $Tree = [];
        $modifierClasses = ModifierClass::query()->restrictByFranchise()->get();
        $treeId = '0';
        foreach ($modifierClasses as $item) {
            $treeObject = new TreeObject;
            $treeObject->key = $treeId;
            $treeObject->data = new TreeData;
            foreach ($item->getFillable() as $key) {
                $treeObject->data->$key = $item->$key;
            }
            $treeObject->data->id = $item->id;
            $treeObject->data->type = $item->type;
            $treeId = $treeId + 1;
            $Tree[] = $treeObject;
        }

        return response()->json($Tree);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        ProductAccess::authorizeMutation($request, 'modifierClass');
        $validated = $request->validate([
            'id' => 'nullable|numeric',
            'name_ar' => 'required|string|max:255',
            'name_en' => 'required|string',
            'order' => 'nullable|numeric',
            'active' => 'nullable|boolean',
            'method' => 'nullable|string',
        ]);

        if (isset($validated['method']) && $validated['method'] == 'delete') {
            $modifierClass = ModifierClass::query()->restrictByFranchise()->find($validated['id']);
            if (! $modifierClass) {
                return response()->json(['message' => 'ModifierClass not found.'], 404);
            }

            $user = auth()->user();
            if ($user && ! empty($user->franchise_id) && (int) ($modifierClass->franchise_id ?? 0) !== (int) $user->franchise_id) {
                return response()->json(['message' => 'FORBIDDEN'], 403);
            }

            $childExists = Product::where('type', 'modifier')->where('class_id', $validated['id'])->exists();
            if ($childExists) {
                return response()->json(['message' => 'CHILD_EXIST'], 400);
            }

            $modifierClass->delete();

            return response()->json(['message' => 'Deleted successfully.']);
        }

        if (! isset($validated['id'])) {
            FranchiseProductCatalog::assertCanCreateCatalogItems();
        }

        if (! isset($validated['order'])) {
            $maxOrderQuery = ModifierClass::where('active', true);
            FranchiseProductCatalog::constrainOwnedCatalogUniquenessQuery($maxOrderQuery);
            $maxOrder = $maxOrderQuery->max('order');
            $validated['order'] = $maxOrder !== null ? $maxOrder + 1 : 1;
        } else {
            $orderQuery = ModifierClass::where('order', $validated['order'])
                ->where('id', '!=', $validated['id'] ?? null);
            FranchiseProductCatalog::constrainOwnedCatalogUniquenessQuery($orderQuery);
            $existingModifierClass = $orderQuery->first();

            if ($existingModifierClass) {
                return response()->json(['message' => 'ORDER_EXIST'], 400);
            }
        }

        $nameQuery = ModifierClass::query()
            ->where(function ($q) use ($validated) {
                $q->where('name_ar', $validated['name_ar'])
                    ->orWhere('name_en', $validated['name_en']);
            })
            ->when(isset($validated['id']), function ($query) use ($validated) {
                return $query->where('id', '!=', $validated['id']);
            });
        FranchiseProductCatalog::constrainOwnedCatalogUniquenessQuery($nameQuery);
        $existingModifierClass = $nameQuery->first();

        if ($existingModifierClass) {
            if ($existingModifierClass->name_ar == $validated['name_ar']) {
                return response()->json(['message' => 'NAME_AR_EXIST'], 400);
            }
            if ($existingModifierClass->name_en == $validated['name_en']) {
                return response()->json(['message' => 'NAME_EN_EXIST'], 400);
            }
        }

        if (! isset($validated['id'])) {
            $user = auth()->user();
            if ($user && ! empty($user->franchise_id)) {
                $validated['franchise_id'] = (int) $user->franchise_id;
            }
            ModifierClass::create($validated);
        } else {
            $modifierClass = ModifierClass::query()->restrictByFranchise()->find($validated['id']);
            if (! $modifierClass) {
                return response()->json(['message' => 'ModifierClass not found.'], 404);
            }

            $user = auth()->user();
            if ($user && ! empty($user->franchise_id) && (int) ($modifierClass->franchise_id ?? 0) !== (int) $user->franchise_id) {
                return response()->json(['message' => 'FORBIDDEN'], 403);
            }

            $modifierClass->update($validated);
        }

        return response()->json(['message' => 'Done']);
    }

    /**
     * Show the specified resource.
     */
    public function show($id)
    {
        $item = ModifierClass::find($id);

        if ($item) {
            return response()->json($item);
        }

        return response()->json(['error' => 'Item not found'], 404);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit($id)
    {
        $product = ModifierClass::find($id);

        return view('product::product.edit', compact('product'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, $id)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy($id)
    {
        //
    }
}
