<?php

namespace Modules\Product\Http\Controllers;

use App\Helpers\FranchiseProductCatalog;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Product\Models\Attribute;
use Modules\Product\Models\AttributeClass;
use Modules\Product\Models\TreeBuilder;
use Illuminate\Routing\Controllers\HasMiddleware;
use Modules\Product\Support\AuthorizesProductPages;
use Modules\Product\Support\ProductAccess;

class AttributesClassController extends Controller implements HasMiddleware
{
    use AuthorizesProductPages;

    protected static function productAuthEntity(): string
    {
        return 'attributeClass';
    }
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return view('product::attribute.index');
    }

    public function getAttributes()
    {
        $TreeBuilder = new TreeBuilder;

        $attributes = AttributeClass::query()
            ->restrictByFranchise()
            ->get();

        $tree = $TreeBuilder->buildTree($attributes, null, 'attributeClass', null, null, null);

        return response()->json($tree);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        ProductAccess::authorizeMutation($request, 'attributeClass');
        $validated = $request->validate([
            'id' => 'nullable|numeric',
            'name_ar' => 'required|string|max:255',
            'name_en' => 'required|string',
            'active' => 'nullable|boolean',
            'method' => 'nullable|string',
        ]);

        if (isset($validated['method']) && ($validated['method'] == 'delete')) {
            $attributeClass = AttributeClass::query()->restrictByFranchise()->find($validated['id']);
            if (! $attributeClass) {
                return response()->json(['message' => 'NOT_FOUND'], 404);
            }

            $user = auth()->user();
            if ($user && ! empty($user->franchise_id) && (int) ($attributeClass->franchise_id ?? 0) !== (int) $user->franchise_id) {
                return response()->json(['message' => 'FORBIDDEN'], 403);
            }

            $attr = Attribute::where([['parent_id', '=', $validated['id']]])->first();
            if ($attr != null) {
                return response()->json(['message' => 'CHILD_EXIST']);
            }

            $attributeClass->delete();
        } elseif (! isset($validated['id'])) {
            FranchiseProductCatalog::assertCanCreateCatalogItems();

            $orderBase = AttributeClass::whereNull('deleted_at');
            FranchiseProductCatalog::constrainOwnedCatalogUniquenessQuery($orderBase);
            $validated['order'] = ($orderBase->max('order') ?? 0) + 1;

            $orderQuery = AttributeClass::where('order', $validated['order']);
            FranchiseProductCatalog::constrainOwnedCatalogUniquenessQuery($orderQuery);
            if ($orderQuery->first()) {
                return response()->json(['message' => 'ORDER_EXIST']);
            }

            $nameArQuery = AttributeClass::where('name_ar', $validated['name_ar']);
            FranchiseProductCatalog::constrainOwnedCatalogUniquenessQuery($nameArQuery);
            if ($nameArQuery->first()) {
                return response()->json(['message' => 'NAME_AR_EXIST']);
            }

            $nameEnQuery = AttributeClass::where('name_en', $validated['name_en']);
            FranchiseProductCatalog::constrainOwnedCatalogUniquenessQuery($nameEnQuery);
            if ($nameEnQuery->first()) {
                return response()->json(['message' => 'NAME_EN_EXIST']);
            }

            $user = auth()->user();
            if ($user && ! empty($user->franchise_id)) {
                $validated['franchise_id'] = (int) $user->franchise_id;
            }

            AttributeClass::create($validated);
        } else {
            $attributeClass = AttributeClass::query()->restrictByFranchise()->find($validated['id']);
            if (! $attributeClass) {
                return response()->json(['message' => 'NOT_FOUND'], 404);
            }

            $user = auth()->user();
            if ($user && ! empty($user->franchise_id) && (int) ($attributeClass->franchise_id ?? 0) !== (int) $user->franchise_id) {
                return response()->json(['message' => 'FORBIDDEN'], 403);
            }

            $nameArQuery = AttributeClass::where('name_ar', $validated['name_ar'])->where('id', '!=', $validated['id']);
            FranchiseProductCatalog::constrainOwnedCatalogUniquenessQuery($nameArQuery);
            if ($nameArQuery->first()) {
                return response()->json(['message' => 'NAME_AR_EXIST']);
            }

            $nameEnQuery = AttributeClass::where('name_en', $validated['name_en'])->where('id', '!=', $validated['id']);
            FranchiseProductCatalog::constrainOwnedCatalogUniquenessQuery($nameEnQuery);
            if ($nameEnQuery->first()) {
                return response()->json(['message' => 'NAME_EN_EXIST']);
            }

            $attributeClass->name_ar = $validated['name_ar'];
            $attributeClass->name_en = $validated['name_en'];
            $attributeClass->active = $validated['active'];
            $attributeClass->save();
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
        $product = AttributeClass::find($id);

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
