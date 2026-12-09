<?php

namespace Modules\Product\Http\Controllers;

use App\Helpers\FranchiseProductCatalog;
use App\Helpers\TaxHelper;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\Establishment\Models\Establishment;
use Modules\General\Models\Tax;
use Modules\General\Models\Transaction;
use Modules\General\Models\TransactionePurchasesLine;
use Modules\General\Models\TransactionSellLine;
use Modules\Inventory\Models\Prep;
use Modules\Product\Models\EstablishmentProduct;
use Modules\Product\Models\PriceTier;
use Modules\Product\Models\Product;
use Modules\Product\Models\ProductCombo;
use Modules\Product\Models\ProductComboItem;
use Modules\Product\Models\ProductLinkedComboItem;
use Modules\Product\Models\ProductLinkedComboUpcharge;
use Modules\Product\Models\ProductModifier;
use Modules\Product\Models\ProductPriceTier;
use Modules\Product\Models\RecipeModifier;
use Modules\Product\Models\RecipeProduct;
use Modules\Product\Models\UnitTransfer;
use Modules\Product\Models\UnitTransferConvertor;
use Illuminate\Routing\Controllers\HasMiddleware;
use Modules\Franchise\Services\FranchiseProductApprovalNotifier;
use Modules\Product\Support\AuthorizesProductPages;
use Modules\Product\Support\ProductAccess;
use Modules\Product\Support\ProductPermissions;

class ProductController extends Controller implements HasMiddleware
{
    use AuthorizesProductPages;

    protected static function productAuthEntity(): string
    {
        return 'product';
    }
    protected $requetsValidator = [
        'name_ar' => 'required|string|max:255',
        'name_en' => 'required|string',
        'order' => 'nullable|numeric',
        'category_id' => 'required|numeric',
        'subcategory_id' => 'required|numeric',
        'tax_id' => 'nullable|numeric',
        'active' => 'nullable|boolean',
        'SKU' => 'nullable|string',
        'barcode' => 'nullable|string',
        'cost' => 'nullable|numeric',
        'price' => 'nullable|numeric',
        'price_with_tax' => 'nullable|numeric',
        'description_ar' => 'nullable|string',
        'description_en' => 'nullable|string',
        'class' => 'nullable|string',
        'id' => 'nullable|numeric',
        'method' => 'nullable|string',
        'sold_by_weight' => 'nullable|boolean',
        'track_serial_number' => 'nullable|boolean',
        'for_sell' => 'nullable|boolean',
        'image_file' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
        'image' => 'nullable|string',
        'color' => 'nullable|string',
        'commissions' => 'nullable|numeric',
        'recipe_yield' => 'nullable|numeric',
        'prep_recipe' => 'nullable|boolean',
        'group_combo' => 'nullable|boolean',
        'set_price' => 'nullable|boolean',
        'use_upcharge' => 'nullable|boolean',
        'linked_combo' => 'nullable|boolean',
        'promot_upsell' => 'nullable|numeric',
        'preparation_time' => 'nullable|numeric',
        'calories' => 'nullable|numeric',
        'show_in_menu' => 'nullable|boolean',
        'allergens' => 'nullable',
    ];

    public function all()
    {
        $products = Product::active()->restrictByFranchise()->get();

        return response()->json($products);
    }

    public function listRecipe($id, Request $request)
    {
        $key = $request->query('with_ingredient', '');
        $recipes = [];
        if (isset($key) && $key == 'Y') {
            $idd = explode('-', $id);
            if ($idd[1] == 'p') {
                $recipes = RecipeProduct::with('unitTransfer')->where([['product_id', '=', $idd[0]]])->get();
            } else {
                $recipes = RecipeModifier::with('unitTransfer')->where([['modifier_id', '=', $idd[0]]])->get();
            }
            $resRecipes = [];
            foreach ($recipes as $recipe) {
                $newItem = $recipe->toArray();
                if ($recipe->item_type == 'p') {
                    $newItem['product_id'] = $recipe->item_id.'-p';
                    $prod = $recipe->products->toArray();
                    $prod['id'] = $recipe->item_id.'-p';
                    if (isset($recipe->products)) {
                        $newItem['products'] = $prod;
                    }
                }
                if ($recipe->item_type == 'i') {
                    $newItem['product_id'] = $recipe->item_id.'-i';
                    $ingr = $recipe->ingredients->toArray();
                    $ingr['id'] = $recipe->item_id.'-i';
                    $newItem['products'] = $ingr;
                }
                $resRecipes[] = $newItem;
            }
        } else {
            $resRecipes = RecipeProduct::where([['product_id', '=', $id]])->get();
            foreach ($resRecipes as $rec) {
                $rec->newid = $rec->item_id.'-'.$rec->item_type;
            }
        }

        return response()->json($resRecipes);
    }

    public function listPrepRecipe(Request $request)
    {
        $resRecipes = [];
        $modRecipes = [];
        $prodRecipes = [];
        $prodIds = [];
        $modIds = [];

        $groupedData = collect($request['data'])
            ->groupBy('item_id')
            ->flatMap(function ($items) {
                $sumTimes = $items->sum('times');
                $first = $items->first();
                $first['times'] = $sumTimes;

                return [$first];
            });
        $timesMap = collect($groupedData)->pluck('times', 'item_id');
        foreach ($groupedData as $data) {
            $idd = explode('-', $data['item_id']);
            $data['type'] = $idd[1];
            if ($idd[1] == 'p') {
                $prodIds[] = $idd[0];
            } else {
                $modIds[] = $idd[0];
            }
        }
        $prodRecipes = RecipeProduct::with(['products', 'unitTransfer'])->whereIn('product_id', $prodIds)->get();
        $prodRecipes->each(function ($product) use ($timesMap) {
            $product->quantity = $product->quantity * ($timesMap[$product->product_id.'-p'] ?? 1);
        });
        $modRecipes = RecipeModifier::with(['products', 'unitTransfer'])->whereIn('modifier_id', $modIds)->get();
        $modRecipes->each(function ($modifier) use ($timesMap) {
            $modifier->quantity = $modifier->quantity * ($timesMap[$modifier->modifier_id.'-m'] ?? 1);
        });
        $result = array_merge($prodRecipes->toArray(), $modRecipes->toArray());
        $groupedResult = collect($result)
            ->groupBy('item_id')
            ->flatMap(function ($items) {
                $sumQuantity = $items->sum('quantity');
                $first = $items->first();
                $first['quantity'] = $sumQuantity;

                return [$first];
            });
        foreach ($groupedResult as $newItem) {
            $newItem['product_id'] = $newItem['item_id'].'-p';
            $prod = $newItem['products'];
            $prod['id'] = $newItem['item_id'].'-p';
            $newItem['products'] = $prod;
            $resRecipes[] = $newItem;
        }

        return response()->json($resRecipes);
    }

    public function index()
    {
        return view('product::product.index');
    }

    public function barcode()
    {
        return view('product::product.barcode');
    }

    public function create()
    {
        $product = new Product;
        $priceTier = PriceTier::get();
        $establishments = Establishment::where('is_main', 0)->get();
        $product->group_combo = 0;
        $product->linked_combo = 0;
        $product->set_price = 0;
        $product->use_upcharge = 0;
        $product->combos = [];
        $product->linkedCombos = [];
        $product->establishments = $establishments;
        $product->price_tiers = [];
        $product->recipe = [];
        $product->attributes = [];
        $product->active = 1;
        $product->for_sell = 1;
        $product->show_in_menu = 0;

        $product_permission = auth()->user()->franchise?->product_permission ?? 'absolute';

        return view('product::product.create', compact('product', 'product_permission'));
    }

    private function validateInUse($product_id)
    {
        $product = TransactionSellLine::where([['product_id', '=', $product_id]])->first();
        if ($product != null) {
            return response()->json(['message' => 'PRODUCT_USED_INVENTORY']);
        }
        $product = TransactionePurchasesLine::where([['product_id', '=', $product_id]])->first();
        if ($product != null) {
            return response()->json(['message' => 'PRODUCT_USED_INVENTORY']);
        }
        $product = ProductComboItem::where([['item_id', '=', $product_id]])->first();
        if ($product != null) {
            return response()->json(['message' => 'PRODUCT_USED_COMBO']);
        }
        $product = RecipeProduct::where([
            ['item_id', '=', $product_id],
            ['item_type', '=', 'p'],
        ])->first();
        if ($product != null) {
            return response()->json(['message' => 'PRODUCT_USED_RECIPE']);
        }
        $product = Prep::where([['product_id', '=', $product_id]])->first();
        if ($product != null) {
            return response()->json(['message' => 'PRODUCT_USED_PREP']);
        }

        return null;
    }

    public function validateProduct($id, $product)
    {
        $checkResult = [];
        $uniqueFields = ['name_ar', 'name_en'];
        if (isset($product['SKU'])) {
            $uniqueFields[] = 'SKU';
        }
        if ($id != null) {
            $query = Product::where('id', '!=', $id);
        } else {
            $query = Product::whereRaw('1 = 1');
        }

        // HQ: whole-table uniqueness unchanged. Franchisee: own + available catalog only.
        $type = isset($product['type']) ? (string) $product['type'] : 'product';
        FranchiseProductCatalog::constrainProductUniquenessQuery($query, auth()->user(), $type);

        $query = $query->where(function ($subQuery) use ($uniqueFields, $product) {
            for ($i = 0; $i < count($uniqueFields); $i++) {
                $subQuery = $subQuery->orWhere($uniqueFields[$i], '=', $product[$uniqueFields[$i]]);
            }
        });
        $products = $query->get();
        for ($i = 0; $i < count($uniqueFields); $i++) {
            $res = array_filter($products->toArray(), function ($prod) use ($product, $uniqueFields, $i) {
                return $prod[$uniqueFields[$i]] == $product[$uniqueFields[$i]];
            });
            if (count($res) > 0) {
                $checkResult[] = $uniqueFields[$i];
            }
        }
        if (count($checkResult) > 0) {
            return [
                'message' => 'UNIQUE',
                'data' => $checkResult,
            ];
        }

        return $checkResult;
    }

    public function store(Request $request)
    {
        ProductAccess::authorizeMutation($request, 'product');
        $this->normalizeProductRequest($request);
        error_log(json_encode($request->all()));

        $validated = $request->validate($this->requetsValidator);
        if (isset($validated['method']) && ($validated['method'] == 'delete')) {
            $validateUsing = $this->validateInUse($validated['id']);
            if ($validateUsing != null) {
                return $validateUsing;
            }
            $product = Product::find($validated['id']);
            if ($product->type == 'variable') {
                $products = Product::where('parent_id', $product->id)->get();
                foreach ($products as $childProduct) {
                    $childProduct->delete();
                }
            }
            $product->delete();

            return response()->json(['message' => 'Done']);
        } elseif (isset($validated['id'])) {
            $res = $this->validateProduct($validated['id'], $validated);
            if (count($res) > 0) {
                return $res;
            }
            $this->saveProduct($validated, $request);
        } else {
            FranchiseProductCatalog::assertCanCreateCatalogItems();
            $res = $this->validateProduct(null, $validated);
            if (count($res) > 0) {
                return $res;
            }
            $this->createProduct($validated, $request);
        }

        return response()->json(['message' => 'Done']);
    }

    /**
     * Axios multipart turns null into "" (then Laravel null) and booleans into
     * "true"/"false". Those values fail numeric/boolean rules with HTTP 422.
     */
    protected function normalizeProductRequest(Request $request): void
    {
        $merge = [];

        foreach (['cost', 'price', 'price_with_tax'] as $field) {
            $value = $request->input($field);
            if ($value === null || $value === '') {
                $merge[$field] = 0;
            }
        }

        foreach ([
            'order',
            'commissions',
            'recipe_yield',
            'promot_upsell',
            'preparation_time',
            'calories',
            'tax_id',
        ] as $field) {
            if (! $request->exists($field)) {
                continue;
            }
            $value = $request->input($field);
            if ($value === null || $value === '') {
                $merge[$field] = null;
            }
        }

        foreach ([
            'active',
            'sold_by_weight',
            'track_serial_number',
            'show_in_menu',
            'prep_recipe',
            'group_combo',
            'set_price',
            'use_upcharge',
            'linked_combo',
            'for_sell',
        ] as $field) {
            if (! $request->exists($field)) {
                continue;
            }
            $merge[$field] = $this->normalizeBooleanFlag($request->input($field));
        }

        if (! $request->exists('show_in_menu')) {
            $merge['show_in_menu'] = 0;
        }

        if ($request->exists('allergens')) {
            $allergens = $request->input('allergens');
            if (is_string($allergens)) {
                $decoded = json_decode($allergens, true);
                $allergens = is_array($decoded) ? $decoded : [];
            }
            if (is_array($allergens)) {
                $merge['allergens'] = array_values(array_filter(array_map(static function ($item) {
                    if (is_array($item)) {
                        $value = $item['value'] ?? null;

                        return is_string($value) && $value !== '' ? $value : null;
                    }

                    return is_string($item) && $item !== '' ? $item : null;
                }, $allergens)));
            } else {
                $merge['allergens'] = [];
            }
        }

        if ($request->has('image_file') && ! $request->hasFile('image_file')) {
            $request->request->remove('image_file');
            $request->files->remove('image_file');
        }

        if ($merge !== []) {
            $request->merge($merge);
        }
    }

    protected function normalizeBooleanFlag(mixed $value): int
    {
        if (is_bool($value)) {
            return $value ? 1 : 0;
        }

        if (is_numeric($value)) {
            return ((int) $value) === 1 ? 1 : 0;
        }

        if (is_string($value)) {
            $normalized = strtolower(trim($value));
            if (in_array($normalized, ['1', 'true', 'on', 'yes'], true)) {
                return 1;
            }
        }

        return 0;
    }

    protected function saveProduct($validated, $request)
    {
        $image = null;
        $user = auth()->user();
        $permissionType = $user->franchise?->product_permission ?? 'absolute';
        $product = Product::find($validated['id']);
        $product->fill($validated);
        $product->color = $validated['color'] ?? '#37D67A';
        $tax = Tax::where('default', 1)->first();
        $taxRate = $tax ? $tax->amount : 0;
        if ($permissionType === 'request') {
            $product->active = 0;
        }
        if (isset($validated['price_with_tax'])) {
            $product->price_with_tax = $validated['price_with_tax'];
        } else {
            $product->price_with_tax = $validated['price'];
            $product->price = TaxHelper::getAmountBeforeTax($validated['price'], $taxRate);
        }

        if (isset($request['image_deleted'])) {
            $filePath = public_path($product->image);
            if (File::exists($product->image)) {
                File::delete($product->image);
            }
            $tenant = tenancy()->tenant;
            $tenantId = $tenant->id;
            $filePath = '/product/images';
            $sourcePath = public_path('images.png');
            $defaultFileName = $product->id.'.png';
            $destinationPath = $filePath.'/'.$defaultFileName;
            Storage::disk('public')->put($destinationPath, file_get_contents($sourcePath));
            $product->image = 'storage/tenant'.$tenantId.$filePath.'/'.$defaultFileName;
            $product->save();
        }
        if ($request->hasFile('image_file')) {
            $filePath = public_path($product->image);
            if (File::exists($product->image)) {
                File::delete($product->image);
            }
            $tenant = tenancy()->tenant;
            $tenantId = $tenant->id;
            $file = $request->file('image_file');
            $filePath = '/product/images';
            $fileExtension = $file->getClientOriginalExtension();
            $file->storeAs($filePath, $product->id.'.'.$fileExtension, 'public');
            $product->image = 'storage/'.'tenant'.$tenantId.$filePath.'/'.$product->id.'.'.$fileExtension;
            $image = $product->image;
        }
        DB::transaction(function () use ($product, $request) {
            $product->save();
            if (isset($request['modifiers'])) {
                $this->saveModifiers($request['modifiers'], $product->id);
            }
            $oldRecipe = RecipeProduct::where('product_id', $product->id)->get();
            foreach ($oldRecipe as $recipe) {
                $recipe->delete();
            }
            if (isset($request['recipe'])) {
                $order = 0;
                foreach ($request['recipe'] as $recipe) {
                    $rec = [];
                    $rec['product_id'] = $product->id;
                    $rec['quantity'] = $recipe['quantity'];
                    $newid = $recipe['newid'];
                    if (! str_contains($newid, '-')) {
                        $newid = preg_replace('/(\d+)([a-zA-Z]+)/', '$1-$2', $newid);
                    }
                    $recipeIngredient = explode('-', $newid);
                    $rec['item_id'] = $recipeIngredient[0];
                    $rec['item_type'] = $recipeIngredient[1];
                    $rec['unit_transfer_id'] = $recipe['unit_transfer']['id'];
                    $rec['order'] = $order++;
                    RecipeProduct::create($rec);
                }
            }
            $oldUnites = UnitTransfer::where('product_id', $product->id)->get();

            if (isset($request['transfer'])) {
                $ids = [];
                $insertedIds = [];
                $updatedTransfers = [];
                $requestIds = array_map(function ($item) {
                    return $item['id'];
                }, $request['transfer']);
                UnitTransfer::where('product_id', '=', $product->id)->whereNotIn('id', $requestIds)->delete();
                foreach ($oldUnites as $old) {
                    $newid = [];
                    $newid['oldId'] = $old['id'];
                    $newid['newId'] = $old['id'];
                    $ids[] = $newid;
                }
                foreach ($request['transfer'] as $transfer) {
                    if ($transfer['id'] <= 0) {
                        $newid = [];
                        $inserted = [];
                        $tran = [];
                        $newid['oldId'] = $transfer['id'];
                        $tran['product_id'] = $product->id;
                        $tran['transfer'] = isset($transfer['transfer']) && $transfer['transfer'] != -100 && (float) $transfer['transfer'] != 0
                            ? $transfer['transfer']
                            : null;
                        $tran['primary'] = isset($transfer['primary']) && $transfer['primary'] == true ? 1 : 0;
                        $tran['unit1'] = $transfer['unit1'];
                        $tran['unit2'] = null;
                        $id = UnitTransfer::create($tran)->id;
                        $inserted['id'] = $id;
                        $inserted['unit2'] = $transfer['unit2'] ?? null;
                        $newid['newId'] = $id;
                        $ids[] = $newid;
                        $insertedIds[] = $inserted;
                    } elseif (! isset($transfer['unit2'])) {
                        $updatedTransfer = UnitTransfer::find($transfer['id']);
                        $updatedTransfer['unit1'] = $transfer['unit1'];
                        $updatedTransfer->save();
                    } else {
                        $updatedTransfer = UnitTransfer::find($transfer['id']);
                        $updatedTransfer['unit1'] = $transfer['unit1'];
                        $updatedTransfer['unit2'] = $transfer['unit2'];
                        $updatedTransfer['primary'] = $transfer['primary'];
                        $updatedTransfer['transfer'] = isset($transfer['transfer']) && $transfer['transfer'] != -100 && (float) $transfer['transfer'] != 0
                            ? $transfer['transfer']
                            : null;
                        $updatedTransfer->save();
                    }
                }
                foreach ($insertedIds as $transfer) {
                    foreach ($ids as $updateId) {
                        if (($transfer['unit2'] ?? null) == $updateId['oldId']) {
                            $updateObject = UnitTransfer::find($transfer['id']);
                            $updateObject->unit2 = $updateId['newId'];
                            $updateObject->save();
                        }
                    }
                }
            }
            $user = auth()->user();
            if ($user && $user->franchise_id && FranchiseProductCatalog::restrictsToGrantedProductsOnly($user)) {
                DB::table('franchise_product_permissions')->insert([
                    'franchise_id' => $user->franchise_id,
                    'permitted_id' => $product->id,
                    'permitted_type' => 'product',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $product->franchise_id = $user->franchise_id;
                $product->status = 'pending';
                $product->active = 0;
            } elseif ($user && $user->franchise_id) {
                $product->franchise_id = $user->franchise_id;
                $product->status = 'approved';
            } else {
                $product->status = 'approved';
            }

            $oldAttributes = Product::where('parent_id', $product->id)->get();
            foreach ($oldAttributes as $oldAttribute) {
                $oldAttribute->delete();
            }
            if (isset($request['attributes'])) {
                $product->type = 'variable';
                $product->for_sell = 0;
                $product->parent_id = null;
                $product->save();
                $tax = Tax::where('default', 1)->first();
                $taxRate = $tax ? $tax->amount : 0;
                foreach ($request['attributes'] as $attribute) {
                    $att = [];
                    $att['attribute_id1'] = $attribute['attribute1']['id'];
                    $att['attribute_id2'] = isset($attribute['attribute2']) ? $attribute['attribute2']['id'] : null;
                    $att['name_ar'] = $attribute['name_ar'];
                    $att['name_en'] = $attribute['name_en'];
                    $att['barcode'] = isset($attribute['barcode']) ? $attribute['barcode'] : null;
                    $att['SKU'] = isset($attribute['SKU']) ? $attribute['SKU'] : null;
                    if ($attribute['price'] > 0) {
                        $att['price_with_tax'] = $attribute['price'];
                        $att['price'] = TaxHelper::getAmountBeforeTax($attribute['price'], $taxRate);
                    } else {
                        $att['price_with_tax'] = $product->price_with_tax;
                        $att['price'] = $product->price;
                    }
                    $att['cost'] = $product->cost;
                    $att['active'] = 1;
                    $att['starting'] = isset($attribute['starting']) ? $attribute['starting'] : null;
                    $att['type'] = 'product';
                    $att['parent_id'] = $product->id;
                    $att['description_en'] = $product->description_en;
                    $att['description_ar'] = $product->description_ar;
                    $att['calories'] = $product->calories;
                    $att['preparation_time'] = $product->preparation_time;
                    $att['order'] = $product->order;
                    $att['tax_id'] = $product->tax_id;
                    $att['image'] = $product->image;
                    $att['color'] = $product->color;
                    $att['category_id'] = $product->category_id;
                    $att['subcategory_id'] = $product->subcategory_id;
                    $att['show_in_menu'] = $product->show_in_menu;
                    $newProduct = Product::create($att);

                    $unit = UnitTransfer::where('product_id', $product->id)
                        ->whereNull('unit2')
                        ->first();

                    if ($unit) {
                        UnitTransfer::create([
                            'primary' => 1,
                            'product_id' => $newProduct->id,
                            'unit1' => $unit->unit1,
                            'unit2' => $unit->unit2,
                            'transfer' => $unit->transfer,
                        ]);
                    }
                }
                $product->cost = 0;
                $product->price = 0;
                $product->price_with_tax = 0;
                $product->save();
            }
            ProductCombo::where('product_id', '=', $product->id)->delete();
            if (isset($request['combos'])) {
                foreach ($request['combos'] as $combo) {
                    $productCombo = new ProductCombo;
                    $productCombo->product_id = $product->id;
                    $productCombo->name_ar = $combo['name_ar'];
                    $productCombo->name_en = $combo['name_en'];
                    $productCombo->combo_saving = $combo['combo_saving'];
                    $productCombo->quantity = $combo['quantity'];
                    $productCombo->price = isset($combo['price']) ? $combo['price'] : null;
                    $productCombo->save();

                    if (isset($combo['products'])) {
                        ProductComboItem::where('combo_id', '=', $productCombo->id)->delete();

                        foreach ($combo['products'] as $productId) {
                            $comboItem = new ProductComboItem;
                            $comboItem->item_id = $productId;
                            $comboItem->combo_id = $productCombo->id;
                            if (isset($combo['upchargePrices'])) {
                                $index = array_search($productId, array_column($combo['upchargePrices'], 'product_id'));
                                if ($index !== false) {
                                    $comboItem->price = $combo['upchargePrices'][$index]['price'] ?? null;
                                }
                            }
                            $comboItem->save();
                        }
                    }
                }
            }

            if (isset($request['linkedCombos'])) {
                ProductLinkedComboItem::where('product_id', '=', $product->id)->delete();
                foreach ($request['linkedCombos'] as $linkedCombo) {
                    $productLinkedComboItem = new ProductLinkedComboItem;
                    $productLinkedComboItem->product_id = $product->id;
                    $productLinkedComboItem->linked_combo_id = $linkedCombo['linked_combo_id'];
                    $productLinkedComboItem->save();
                    if (isset($linkedCombo['upchargePrices'])) {
                        foreach ($linkedCombo['upchargePrices'] as $upchargePrice) {
                            $upcharge = new ProductLinkedComboUpcharge;
                            $upcharge->product_id = $upchargePrice['product_id'];
                            $upcharge->combo_id = $upchargePrice['combo_id'];
                            $upcharge->price = $upchargePrice['price'];
                            $upcharge->product_combo_id = $productLinkedComboItem->id;
                            $upcharge->save();
                        }
                    }
                }
            }
            EstablishmentProduct::where('product_id', '=', $product->id)->delete();
            if (isset($request['establishments'])) {
                foreach ($request['establishments'] as $newEstablishment) {
                    $establishment = new EstablishmentProduct;
                    $establishment->product_id = $product->id;
                    $establishment->establishment_id = $newEstablishment['id'];
                    $establishment->save();
                }
            }
            ProductPriceTier::where('product_id', '=', $product->id)->delete();
            if (isset($request['price_tiers'])) {
                foreach ($request['price_tiers'] as $newPriceTier) {
                    $PriceTier = new ProductPriceTier;
                    $pt = $newPriceTier['price_tier'];
                    $PriceTier->product_id = $product->id;
                    $PriceTier->price_tier_id = $pt['id'];
                    $PriceTier->price = $newPriceTier['price'];
                    $PriceTier->save();
                }
            }
        });
    }

    protected function createProduct($validated, $request)
    {
        $pendingProductId = null;

        DB::transaction(function () use ($validated, $request, &$pendingProductId) {
            $user = auth()->user();
            $permissionType = $user->franchise?->product_permission ?? 'absolute';
            $product = Product::create($validated);

            if ($permissionType === 'request') {
                $product->active = 0;
            }
            if ($user && $user->franchise_id && FranchiseProductCatalog::restrictsToGrantedProductsOnly($user)) {
                DB::table('franchise_product_permissions')->insert([
                    'franchise_id' => $user->franchise_id,
                    'permitted_id' => $product->id,
                    'permitted_type' => 'product',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $product->franchise_id = $user->franchise_id;
                $product->status = 'pending';
                $product->active = 0;
                $pendingProductId = (int) $product->id;
            } elseif ($user && $user->franchise_id) {
                $product->franchise_id = $user->franchise_id;
                $product->status = 'approved';
            } else {
                $product->status = 'approved';
            }

            $tax = Tax::where('default', 1)->first();
            $taxRate = $tax ? $tax->amount : 0;
            if (isset($validated['price_with_tax'])) {
                $product->price_with_tax = $validated['price_with_tax'];
            } else {
                $product->price_with_tax = $validated['price'];
                $product->price = TaxHelper::getAmountBeforeTax($validated['price'], $taxRate);
            }
            $product->color = $validated['color'] ?? '#37D67A';
            $product->parent_id = $request->parent_id ?? null;
            $product->description_ar = $request->description_ar ?? null;
            $product->description_en = $request->description_en ?? null;
            $product->calories = $request->calories ?? null;
            $product->preparation_time = $request->preparation_time ?? null;
            $product->allergens = $validated['allergens'] ?? [];
            $unit = UnitTransfer::where('product_id', $request->parent_id)
                ->whereNull('unit2')
                ->first();
            if ($unit && $product->type == 'product' && $product->parent_id) {
                UnitTransfer::create([
                    'primary' => 1,
                    'product_id' => $product->id,
                    'unit1' => $unit->unit1,
                    'unit2' => $unit->unit2,
                    'transfer' => $unit->transfer,
                ]);
            }

            if ($request->product_type && $request->product_type == 'fastProduct') {
                $defaultUnit = UnitTransfer::where('default', 1)->first();
                UnitTransfer::create([
                    'primary' => 1,
                    'product_id' => $product->id,
                    'unit1' => $defaultUnit->unit1,
                    'unit2' => null,
                    'transfer' => -100,
                ]);
            }
            if ($request->hasFile('image_file')) {
                $this->handleImageUpload($request->file('image_file'), $product);
            } else {
                $tenant = tenancy()->tenant;
                $tenantId = $tenant->id;
                $filePath = '/product/images';
                $sourcePath = public_path('images.png');
                $defaultFileName = $product->id.'.png';
                $destinationPath = $filePath.'/'.$defaultFileName;
                Storage::disk('public')->put($destinationPath, file_get_contents($sourcePath));
                $product->image = 'storage/tenant'.$tenantId.$filePath.'/'.$defaultFileName;
                $product->save();
            }
            if ($product->parent_id) {
                $proImage = Product::find($product->parent_id);
                if ($proImage) {
                    $product->image = $proImage->image;
                    $product->color = $proImage->color;
                    $product->save();
                }
            }
            if (isset($request['modifiers'])) {
                $this->saveModifiers($request['modifiers'], $product->id);
            }
            if (isset($request['transfer'])) {
                $this->saveTransferDetails($request['transfer'], $product->id);
            }
            if (isset($request['attributes'])) {
                $product->type = 'variable';
                $product->parent_id = null;
                $product->for_sell = 0;
                $product->save();
                $this->saveAttributes($request['attributes'], $product->id, $product);
            }
            if (isset($request['recipe'])) {
                $this->saveRecipe($request['recipe'], $product->id);
            }
            if (isset($request['combos'])) {
                $this->saveCombos($request['combos'], $product->id);
            }
            if (isset($request['linkedCombos'])) {
                $this->saveLinkedCombos($request['linkedCombos'], $product->id);
            }
            if (isset($request['establishments'])) {
                $this->saveEstablishments($request['establishments'], $product->id);
            }
            if (isset($request['price_tiers'])) {
                $this->savePriceTiers($request['price_tiers'], $product->id);
            }

            // Persist franchise pending flags before commit (may still be dirty).
            if ($pendingProductId) {
                $product->save();
            }
        });

        if ($pendingProductId) {
            $pending = Product::query()->find($pendingProductId);
            if ($pending) {
                FranchiseProductApprovalNotifier::notifyPendingProduct($pending);
            }
        }
    }

    private function saveModifiers($modifiers, $productId)
    {
        ProductModifier::where('product_id', $productId)->delete();
        foreach ($modifiers as $modifierGroup) {
            if (isset($modifierGroup['class'])) {
                $classData = $modifierGroup['class'];
                ProductModifier::create([
                    'product_id' => $productId,
                    'modifier_class_id' => $classData['modifier_class_id'],
                    'modifier_id' => null,
                    'min_modifiers' => $classData['min_modifiers'] ?? 0,
                    'max_modifiers' => $classData['max_modifiers'] ?? 0,
                    'free_quantity' => $classData['free_quantity'] ?? 0,
                    'free_type' => $classData['free_type'] ?? 0,
                    'active' => 1,
                    'default' => 0,
                    'required' => $classData['min_modifiers'] > 0 ? 1 : 0,
                    'display_order' => 0,
                    'button_display' => 0,
                    'modifier_display' => 0,
                ]);
            }
            if (isset($modifierGroup['modifiers']) && is_array($modifierGroup['modifiers'])) {
                $existingModifierIds = collect($modifierGroup['modifiers'])->pluck('modifier_id')->toArray();
                $newModifiers = Product::where('class_id', $modifierGroup['class']['modifier_class_id'])
                    ->whereNotIn('id', $existingModifierIds)
                    ->get();
                foreach ($newModifiers as $modifier) {
                    ProductModifier::create([
                        'product_id' => $productId,
                        'modifier_class_id' => $modifier->class_id ?? null,
                        'modifier_id' => $modifier->id ?? null,
                        'active' => 0,
                        'default' => 0,
                        'required' => 0,
                        'display_order' => 0,
                        'button_display' => 0,
                        'modifier_display' => 0,
                        'free_quantity' => 0,
                        'free_type' => 0,
                        'min_modifiers' => 0,
                        'max_modifiers' => 0,
                    ]);
                }
                foreach ($modifierGroup['modifiers'] as $modifier) {
                    ProductModifier::create([
                        'product_id' => $productId,
                        'modifier_class_id' => $modifier['modifier_class_id'] ?? null,
                        'modifier_id' => $modifier['modifier_id'] ?? null,
                        'active' => 1,
                        'default' => $modifier['default'] ?? 0,
                        'required' => $modifier['required'] ?? 0,
                        'display_order' => $modifier['display_order'] ?? 0,
                        'button_display' => $modifier['button_display'] ?? 0,
                        'modifier_display' => $modifier['modifier_display'] ?? 0,
                        'free_quantity' => $modifier['free_quantity'] ?? 0,
                        'free_type' => $modifier['free_type'] ?? 0,
                        'min_modifiers' => 0,
                        'max_modifiers' => 0,
                    ]);
                }
            }
        }
    }

    private function saveAttributes($attributes, $productId, $product)
    {
        $tax = Tax::where('default', 1)->first();
        $taxRate = $tax ? $tax->amount : 0;
        foreach ($attributes as $attribute) {
            $att = [];
            $att['attribute_id1'] = $attribute['attribute1']['id'];
            $att['attribute_id2'] = isset($attribute['attribute2']) ? $attribute['attribute2']['id'] : null;
            $att['name_ar'] = $attribute['name_ar'];
            $att['name_en'] = $attribute['name_en'];
            $att['barcode'] = isset($attribute['barcode']) ? $attribute['barcode'] : null;
            $att['SKU'] = isset($attribute['SKU']) ? $attribute['SKU'] : null;
            if ($attribute['price'] > 0) {
                $att['price_with_tax'] = $attribute['price'];
                $att['price'] = TaxHelper::getAmountBeforeTax($attribute['price'], $taxRate);
            } else {
                $att['price_with_tax'] = $product->price_with_tax;
                $att['price'] = $product->price;
            }
            $att['active'] = 1;
            $att['cost'] = $product->cost;
            $att['starting'] = isset($attribute['starting']) ? $attribute['starting'] : null;
            $att['type'] = 'product';
            $att['tax_id'] = $product->tax_id;
            $att['parent_id'] = $productId;
            $att['image'] = $product->image;
            $att['color'] = $product->color;
            $att['description_en'] = $product->description_en;
            $att['description_ar'] = $product->description_ar;
            $att['calories'] = $product->calories;
            $att['preparation_time'] = $product->preparation_time;
            $att['order'] = $product->order;
            $att['category_id'] = $product->category_id;
            $att['subcategory_id'] = $product->subcategory_id;
            $att['show_in_menu'] = $product->show_in_menu;
            $newProduct = Product::create($att);

            $user = auth()->user();
            if ($user && $user->franchise_id && FranchiseProductCatalog::restrictsToGrantedProductsOnly($user)) {
                DB::table('franchise_product_permissions')->insert([
                    'franchise_id' => $user->franchise_id,
                    'permitted_id' => $newProduct->id,
                    'permitted_type' => 'product',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $unit = UnitTransfer::where('product_id', $product->id)
                ->whereNull('unit2')
                ->first();

            if ($unit) {
                UnitTransfer::create([
                    'primary' => 1,
                    'product_id' => $newProduct->id,
                    'unit1' => $unit->unit1,
                    'unit2' => $unit->unit2,
                    'transfer' => $unit->transfer,
                ]);
            }
        }
        $product->cost = 0;
        $product->price = 0;
        $product->price_with_tax = 0;
        $product->save();
    }

    private function saveTransferDetails($transfers, $productId)
    {
        $ids = [];
        $insertedIds = [];
        foreach ($transfers as $transfer) {
            $transferFactor = $transfer['transfer'] ?? null;
            if ($transferFactor === -100 || $transferFactor === 0 || $transferFactor === '0') {
                $transferFactor = null;
            }
            $tran = [
                'product_id' => $productId,
                'transfer' => $transferFactor,
                'primary' => $transfer['primary'] ?? 0,
                'unit1' => $transfer['unit1'],
                'unit2' => null,
            ];
            $newId = UnitTransfer::create($tran)->id;
            $insertedIds[] = ['id' => $newId, 'unit2' => $transfer['unit2'] ?? null];
            $ids[] = ['oldId' => $transfer['id'], 'newId' => $newId];
        }
        foreach ($insertedIds as $transfer) {
            foreach ($ids as $updateId) {
                if (($transfer['unit2'] ?? null) == $updateId['oldId']) {
                    $updateObject = UnitTransfer::find($transfer['id']);
                    $updateObject->unit2 = $updateId['newId'];
                    $updateObject->save();
                }
            }
        }
    }

    private function handleImageUpload($file, $product)
    {
        $tenant = tenancy()->tenant;
        $tenantId = $tenant->id;
        $filePath = '/product/images';
        $fileExtension = $file->getClientOriginalExtension();
        $file->storeAs($filePath, $product->id.'.'.$fileExtension, 'public');
        $product->image = 'storage/tenant'.$tenantId.$filePath.'/'.$product->id.'.'.$fileExtension;
        $product->save();
    }

    private function saveRecipe($recipes, $productId)
    {
        $order = 0;
        foreach ($recipes as $recipe) {
            $newid = $recipe['newid'];
            if (! str_contains($newid, '-')) {
                $newid = preg_replace('/(\d+)([a-zA-Z]+)/', '$1-$2', $newid);
            }
            $recipeIngredient = explode('-', $newid);
            RecipeProduct::create([
                'product_id' => $productId,
                'quantity' => $recipe['quantity'],
                'item_id' => $recipeIngredient[0],
                'item_type' => $recipeIngredient[1],
                'unit_transfer_id' => $recipe['unit_transfer']['id'],
                'order' => $order++,
            ]);
        }
    }

    private function saveCombos($combos, $productId)
    {
        ProductCombo::where('product_id', '=', $productId)->delete();
        foreach ($combos as $combo) {
            $productCombo = ProductCombo::create([
                'product_id' => $productId,
                'name_ar' => $combo['name_ar'] ?? '',
                'name_en' => $combo['name_en'] ?? '',
                'combo_saving' => $combo['combo_saving'] ?? 0,
                'quantity' => $combo['quantity'] ?? 1,
                'price' => $combo['price'] ?? null,
            ]);
            if (isset($combo['products'])) {
                ProductComboItem::where('combo_id', '=', $productCombo->id)->delete();
                foreach ($combo['products'] as $comboProductId) {
                    $comboItem = new ProductComboItem;
                    $comboItem->item_id = $comboProductId;
                    $comboItem->combo_id = $productCombo->id;
                    if (isset($combo['upchargePrices'])) {
                        foreach ($combo['upchargePrices'] as $upcharge) {
                            if ($upcharge['product_id'] == $comboProductId) {
                                $comboItem->price = $upcharge['price'];
                                break;
                            }
                        }
                    }
                    $comboItem->save();
                }
            }
        }
    }

    private function saveLinkedCombos($linkedCombos, $productId)
    {
        ProductLinkedComboItem::where('product_id', '=', $productId)->delete();
        foreach ($linkedCombos as $linkedCombo) {
            $productLinkedComboItem = ProductLinkedComboItem::create([
                'product_id' => $productId,
                'linked_combo_id' => $linkedCombo['linked_combo_id'],
            ]);
            if (isset($linkedCombo['upchargePrices'])) {
                ProductLinkedComboUpcharge::where('product_combo_id', '=', $productLinkedComboItem->linked_combo_id)->delete();
                foreach ($linkedCombo['upchargePrices'] as $upchargePrice) {
                    ProductLinkedComboUpcharge::create([
                        'product_id' => $upchargePrice['product_id'],
                        'combo_id' => $productLinkedComboItem->linked_combo_id,
                    ]);
                }
            }
        }
    }

    private function saveEstablishments($establishments, $productId)
    {
        foreach ($establishments as $newEstablishment) {
            EstablishmentProduct::create([
                'product_id' => $productId,
                'establishment_id' => $newEstablishment['id'],
            ]);
        }
    }

    private function savePriceTiers($priceTiers, $productId)
    {
        foreach ($priceTiers as $newPriceTier) {
            ProductPriceTier::create([
                'product_id' => $productId,
                'price_tier_id' => $newPriceTier['price_tier']['id'],
                'price' => $newPriceTier['price'],
            ]);
        }
    }

    public function show($id)
    {
        $item = Product::find($id);
        if ($item) {
            return response()->json($item);
        }

        return response()->json(['error' => 'Item not found'], 404);
    }

    public function edit($id)
    {
        $product = Product::with([
            'tax',
            'unitTransfers',
            'establishments.establishment',
            'priceTiers.priceTier',
            'recipe.unitTransfer',
            'recipe.products',
            'recipe.ingredients',
            'attributes.attribute1',
            'attributes.attribute2',
            'modifiers.modifierClass',
            'modifiers.modifierItem',
            'combos.items',
            'linkedCombos.upcharges',
        ])->findOrFail($id);
        $product->allEstablishments = Establishment::where('is_main', 0)->get();
        foreach ($product->priceTiers as $rec) {
            $rec->price_with_tax = $rec->price + ($product->tax ? TaxHelper::getTax($rec->price, $product->tax->amount) : 0);
        }
        foreach ($product->recipe as $rec) {
            $rec->newid = $rec->item_id.'-'.$rec->item_type;
            $itemCost = match ($rec->item_type) {
                'p' => (float) ($rec->products?->cost ?? 0),
                'i' => (float) ($rec->ingredients?->cost ?? 0),
                default => (float) ($rec->detail?->cost ?? 0),
            };
            $rec->cost = UnitTransferConvertor::recipeLineCost(
                (float) ($rec->quantity ?? 0),
                $itemCost,
                $rec->unit_transfer_id,
                $rec->item_type ?? 'i',
                (int) $rec->item_id
            );
        }
        foreach ($product->attributes as $attr) {
            if ($attr->attribute1) {
                $attr->attribute1Name_en = $attr->attribute1->name_en;
                $attr->attribute1Name_ar = $attr->attribute1->name_ar;
            } else {
                $attr->attribute1Name_en = null;
                $attr->attribute1Name_ar = null;
            }
            if ($attr->attribute2) {
                $attr->attribute2Name_en = $attr->attribute2->name_en;
                $attr->attribute2Name_ar = $attr->attribute2->name_ar;
            } else {
                $attr->attribute2Name_en = null;
                $attr->attribute2Name_ar = null;
            }
        }
        $product->combos = $product->combos;
        foreach ($product->combos as $d) {
            $d->products = array_map(function ($item) {
                return $item['item_id'];
            }, $d->items->toArray());
            $d->upchargePrices = array_map(function ($item) {
                $upchargePrice = [];
                $upchargePrice['product_id'] = $item['item_id'];
                $upchargePrice['price'] = $item['price'];

                return $upchargePrice;
            }, $d->items->toArray());
        }
        $product->linkedCombos = $product->linkedCombos;
        foreach ($product->linkedCombos as $d1) {
            $d1->upchargePrices = array_map(function ($item) use ($d1) {
                $upchargePrice = [];
                $upchargePrice['product_id'] = $item['product_id'];
                $upchargePrice['combo_id'] = $item['combo_id'];
                $upchargePrice['product_combo_id'] = $d1['linked_combo_id'];
                $upchargePrice['price'] = $item['price'];

                return $upchargePrice;
            }, $d1->upcharges->toArray());
        }
        $modifierGroups = $product->modifiers->groupBy('modifier_class_id')->map(function ($modifiers, $classId) use ($product) {
            $firstModifier = $modifiers->first();
            $class = optional($firstModifier)->modifierClass;

            return [
                'class' => [
                    'modifier_class_id' => $classId,
                    'product_id' => $product->id,
                    'active' => 1,
                    'name_ar' => $class->name_ar ?? '',
                    'name_en' => $class->name_en ?? '',
                    'min_modifiers' => $firstModifier->min_modifiers ?? 0,
                    'max_modifiers' => $firstModifier->max_modifiers ?? 0,
                    'free_quantity' => $firstModifier->free_quantity ?? 0,
                    'free_type' => $firstModifier->free_type ?? 0,
                ],
                'modifiers' => $modifiers->map(function ($mod) {
                    if ($mod->modifier_id) {
                        return [
                            'id' => $mod->id,
                            'modifier_id' => $mod->modifier_id,
                            'name' => app()->getLocale() == 'ar' ? optional($mod->modifierItem)->name_ar : optional($mod->modifierItem)->name_en,
                            'active' => $mod->active,
                            'default' => $mod->default,
                            'display_order' => $mod->display_order,
                        ];
                    }
                })->toArray(),
            ];
        })->values()->toArray();

        $product_permission = auth()->user()->franchise?->product_permission ?? 'absolute';

        // return view('product::category.index', compact(''));
        return view('product::product.edit', [
            'product' => $product,
            'modifierGroups' => $modifierGroups,
            'product_permission' => $product_permission,
        ]);
    }

    public function searchProducts(Request $request)
    {
        $key = $request->query('key', '');
        $products = Product::where('name_ar', 'like', '%'.$key.'%')
            ->orWhere('name_en', 'like', '%'.$key.'%')
            ->take(10)
            ->get();
        $productCount = count($products);
        $modifiers = Product::where('type', 'modifier')->where('name_ar', 'like', '%'.$key.'%')
            ->orWhere('name_en', 'like', '%'.$key.'%')
            ->take($productCount > 10 ? 0 : 10 - $productCount)
            ->get();
        $productCount = count($products) + count($modifiers);
        $ingredients = Product::where('type', 'ingredint')->where('name_ar', 'like', '%'.$key.'%')
            ->orWhere('name_en', 'like', '%'.$key.'%')
            ->take($productCount > 10 ? 0 : 10 - $productCount)
            ->get();
        $products = $products->map(function ($product) {
            $newProduct = $product->toArray();
            $newProduct['id'] = $product['id'].'-p';

            return $newProduct;
        });
        $modifiers = $modifiers->map(function ($modifier) {
            $newModifier = $modifier->toArray();
            $newModifier['id'] = $modifier['id'].'-m';

            return $newModifier;
        });
        $ingredients = $ingredients->map(function ($ingredient) {
            $newIngredient = $ingredient->toArray();
            $newIngredient['id'] = $ingredient['id'].'-i';

            return $newIngredient;
        });
        $result = array_merge($products->toArray(), $modifiers->toArray(), $ingredients->toArray());

        return response()->json($result);
    }

    public function searchProduct(Request $request)
    {
        $key = $request->query('key', '');
        $products = Product::where('type', 'product')
            ->where(function ($query) use ($key) {
                $query->where('name_ar', 'like', '%'.$key.'%')
                    ->orWhere('name_en', 'like', '%'.$key.'%');
            })
            ->take(10)
            ->get();
        $products = $products->map(function ($product) {
            $newProduct = $product->toArray();
            $newProduct['id'] = $product['id'].'-p';
            $newProduct['name_ar'] = $product['name_ar'];
            $newProduct['name_en'] = $product['name_en'];

            return $newProduct;
        });
        $result = array_merge($products->toArray());

        return response()->json($result);
    }

    public function getProductsByEstablishment($establishmentId)
    {
        $establishmentIds = $this->establishmentIdsWithChildren((int) $establishmentId);
        $productIds = collect();

        if (Schema::hasTable('product_inventories')) {
            $productIds = $productIds->merge(
                DB::table('product_inventories')
                    ->whereIn('establishment_id', $establishmentIds)
                    ->pluck('product_id')
            );
        }

        if (Schema::hasTable('product_establishment_products')) {
            $assigned = DB::table('product_establishment_products')
                ->whereIn('establishment_id', $establishmentIds);
            if (Schema::hasColumn('product_establishment_products', 'deleted_at')) {
                $assigned->whereNull('deleted_at');
            }
            $productIds = $productIds->merge($assigned->pluck('product_id'));
        }

        if (Schema::hasTable('modifier_inventories')) {
            $productIds = $productIds->merge(
                DB::table('modifier_inventories')
                    ->whereIn('establishment_id', $establishmentIds)
                    ->pluck('modifier_id')
            );
        }

        if (Schema::hasTable('ingredient_inventories')) {
            $productIds = $productIds->merge(
                DB::table('ingredient_inventories')
                    ->whereIn('establishment_id', $establishmentIds)
                    ->pluck('ingredient_id')
            );
        }

        $productIds = $productIds
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values();

        $query = Product::query()
            ->whereIn('type', ['product', 'ingredint', 'modifier'])
            ->where(function ($inner) {
                $inner->whereNull('active')->orWhere('active', 1);
            });

        if ($productIds->isNotEmpty()) {
            $query->where(function ($inner) use ($productIds) {
                $inner->whereIn('id', $productIds)
                    ->orWhereIn('type', ['modifier', 'ingredint'])
                    ->orWhere(function ($variant) use ($productIds) {
                        $variant->where('type', 'product')
                            ->whereNotNull('parent_id')
                            ->whereIn('parent_id', $productIds);
                    });
            });
        }

        $products = $query
            ->orderByRaw("CASE type WHEN 'product' THEN 0 WHEN 'ingredint' THEN 1 WHEN 'modifier' THEN 2 ELSE 3 END")
            ->orderBy('parent_id')
            ->orderBy('name_ar')
            ->get(['id', 'name_ar', 'name_en', 'SKU', 'type', 'barcode', 'parent_id', 'cost']);

        $parentIds = $products->pluck('parent_id')->filter()->unique()->values();
        $parents = $parentIds->isEmpty()
            ? collect()
            : Product::query()
                ->whereIn('id', $parentIds)
                ->get(['id', 'name_ar', 'name_en'])
                ->keyBy('id');

        $payload = $products->map(function ($product) use ($parents) {
            $parent = $product->parent_id ? $parents->get($product->parent_id) : null;

            return [
                'id' => $product->id,
                'name_ar' => $product->name_ar,
                'name_en' => $product->name_en,
                'SKU' => $product->SKU,
                'type' => $product->type,
                'barcode' => $product->barcode,
                'parent_id' => $product->parent_id,
                'cost' => $product->cost,
                'parent_name_ar' => $parent?->name_ar,
                'parent_name_en' => $parent?->name_en,
            ];
        })->values();

        return response()->json($payload);
    }

    /**
     * @return list<int>
     */
    private function establishmentIdsWithChildren(int $establishmentId): array
    {
        $ids = [$establishmentId];
        if ($establishmentId <= 0) {
            return $ids;
        }

        try {
            $establishment = Establishment::query()->find($establishmentId);
            if ($establishment) {
                $ids = array_merge(
                    $ids,
                    $establishment->getAllDescendants()->pluck('id')->map(fn ($id) => (int) $id)->all()
                );
            }
        } catch (\Throwable) {
        }

        return array_values(array_unique($ids));
    }

    public function getProductsByEstablishments(Request $request)
    {
        $establishmentId = $request->input('establishmentId');
        $key = $request->query('key', '');
        $products = DB::table('product_inventories')
            ->join('product_products', 'product_inventories.product_id', '=', 'product_products.id')
            ->where('product_inventories.establishment_id', $establishmentId)
            ->where(function ($query) use ($key) {
                $query->where('product_products.name_ar', 'like', '%'.$key.'%')
                    ->orWhere('product_products.name_en', 'like', '%'.$key.'%');
            })
            ->select('product_products.*', 'product_inventories.*')
            ->get();
        $products = $products->map(function ($product) {
            $newProduct = $product->toArray();
            $newProduct['id'] = $product['id'].'-p';

            return $newProduct;
        });
        $result = array_merge($products->toArray());

        return response()->json($result);
    }

    public function searchPrepProducts(Request $request)
    {
        $key = $request->query('key', '');
        $products = Product::where(function ($query) use ($key) {
            $query->where('name_ar', 'like', '%'.$key.'%')
                ->orWhere('name_en', 'like', '%'.$key.'%');
        })
            ->whereIn('id', function ($query) {
                $query->select('product_id')
                    ->from('product_recipe_products');
            })
            ->take(10)
            ->get();
        $productCount = count($products);
        $modifiers = Product::where('type', 'modifier')->where(function ($query) use ($key) {
            $query->where('name_ar', 'like', '%'.$key.'%')
                ->orWhere('name_en', 'like', '%'.$key.'%');
        })
            ->whereIn('id', function ($query) {
                $query->select('modifier_id')
                    ->from('product_recipe_modifiers');
            })
            ->take($productCount > 10 ? 0 : 10 - $productCount)
            ->get();
        $products = $products->map(function ($product) {
            $newProduct = $product->toArray();
            $newProduct['id'] = $product['id'].'-p';

            return $newProduct;
        });
        $modifiers = $modifiers->map(function ($modifier) {
            $newModifier = $modifier->toArray();
            $newModifier['id'] = $modifier['id'].'-m';

            return $newModifier;
        });
        $result = array_merge($products->toArray(), $modifiers->toArray());

        return response()->json($result);
    }

    public function getProductsDetails()
    {
        $products = Product::with(['unitTransfers' => function ($query) {
            $query->select('id', 'product_id', 'unit1', 'transfer');
        }])
            ->select('id', 'name_ar', 'name_en', 'sku', 'price', 'cost')
            ->get();
        $products->each(function ($product) {
            $product->unitTransfers->makeHidden(['name_ar', 'name_en']);
        });

        return response()->json($products);
    }

    public function productFastSave(Request $request)
    {
        ProductAccess::authorize(ProductPermissions::PRODUCT_CREATE);
        $validated = $request->validate([
            'name_ar' => 'required|string|max:255',
            'name_en' => 'required|string|max:255',
            'category_id' => 'nullable|numeric',
            'subcategory_id' => 'nullable|numeric',
            'price' => 'nullable|numeric|min:0',
            'cost' => 'nullable|numeric|min:0',
            'order' => 'nullable|numeric',
            'unit1' => 'nullable|string|max:255',
            'primary' => 'nullable|boolean',
        ]);
        try {
            return DB::transaction(function () use ($validated) {
                $lastOrder = Product::max('order') ?? 0;
                $productData = $validated;
                $productData['order'] = $lastOrder + 1;
                $productData['price'] = $productData['price'] ?? 0;
                $productData['cost'] = $productData['cost'] ?? 0;
                $productData['active'] = 1;
                $product = Product::create($productData);
                if (isset($validated['unit1'])) {
                    UnitTransfer::create([
                        'unit1' => $validated['unit1'],
                        'product_id' => $product->id,
                        'primary' => 1,
                    ]);
                }

                return response()->json([
                    'message' => 'Product saved successfully',
                    'product' => $product,
                ], 201);
            });
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to save product',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function productsForQuotation(Request $request)
    {
        $search = $request->input('search');
        $includeExtrasFlags = \Modules\Sales\Services\WebSellModifiersCombosService::isEnabled();
        $products = Product::where([['active', '=', 1], ['for_sell', '=', 1]])
            ->whereIn('type', ['product', 'variable', 'ingredint'])
            ->restrictByFranchise(['product', 'variable', 'ingredint'])
            ->when($search, function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('name_ar', 'like', "%$search%")
                        ->orWhere('name_en', 'like', "%$search%")
                        ->orWhere('SKU', 'like', "%$search%");
                });
            })
            ->with(['unitTransfers' => function ($query) {}])
            ->when($includeExtrasFlags, function ($query) {
                $query->withCount(['modifiers', 'combos']);
            })
            ->get();

        if ($includeExtrasFlags) {
            $products->transform(function ($product) {
                $product->has_modifiers = ((int) ($product->modifiers_count ?? 0)) > 0;
                $product->has_combos = ((int) ($product->combos_count ?? 0)) > 0;

                return $product;
            });
        }

        return response()->json([
            'success' => true,
            'data' => $products,
        ]);
    }

    public function productsForSale(Request $request)
    {
        $search = $request->input('search');
        $includeExtrasFlags = \Modules\Sales\Services\WebSellModifiersCombosService::isEnabled();
        $products = Product::where('active', 1)
            ->where('for_sell', 1)
            ->whereIn('type', ['product', 'variable', 'ingredint'])
            ->restrictByFranchise(['product', 'variable', 'ingredint'])
            ->when($search, function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('name_ar', 'like', "%{$search}%")
                        ->orWhere('name_en', 'like', "%{$search}%")
                        ->orWhere('SKU', 'like', "%{$search}%");
                });
            })
            ->with(['unitTransfers'])
            ->with(['priceTiers' => function ($query) {
                $query->select('id', 'product_id', 'price_tier_id', 'price');
            }])
            ->when($includeExtrasFlags, function ($query) {
                $query->withCount(['modifiers', 'combos']);
            })
            ->get();

        $inventoryMap = $this->productInventoryQtyMap();

        $establishmentId = (int) $request->input('establishment_id');
        $inventoryCosts = [];
        if ($establishmentId > 0 && $products->isNotEmpty()) {
            try {
                $preview = app(\Modules\Inventory\Services\InventoryCostingService::class)
                    ->previewOutboundCosts($establishmentId, $products->map(fn ($product) => [
                        'product_id' => (int) $product->id,
                        'qty' => 1,
                        'unit_id' => null,
                    ])->all());
                foreach ($preview as $row) {
                    $inventoryCosts[(int) $row['product_id']] = (float) $row['unit_cost'];
                }
            } catch (\Throwable $e) {
                Log::warning('productsForSale inventory cost preview skipped: '.$e->getMessage());
            }
        }

        $products->transform(function ($product) use ($inventoryMap, $includeExtrasFlags, $inventoryCosts) {
            $product->inventory_qty = (float) ($inventoryMap[$product->id] ?? 0);
            $product->cost = round((float) ($product->cost ?? 0), 4);
            $product->inventory_cost = round(
                (float) ($inventoryCosts[$product->id] ?? $product->cost ?? 0),
                4
            );
            if ($includeExtrasFlags) {
                $product->has_modifiers = ((int) ($product->modifiers_count ?? 0)) > 0;
                $product->has_combos = ((int) ($product->combos_count ?? 0)) > 0;
            }

            $product->price_tiers = collect($product->priceTiers ?? [])->map(fn ($tier) => [
                'price_tier_id' => (int) $tier->price_tier_id,
                'price' => round((float) ($tier->price ?? 0), 2),
            ])->values()->all();
            unset($product->priceTiers);

            return $product;
        });

        return response()->json(['success' => true, 'data' => $products]);
    }

    public function productsForClient(Request $request)
    {
        $contactId = $request->contact_id;
        $search = $request->input('search');
        $transactionIds = Transaction::where('type', 'sell')->where('contact_id', $contactId)->pluck('id');
        if ($transactionIds->isEmpty()) {
            return response()->json(['success' => true, 'data' => []]);
        }
        $productLines = TransactionSellLine::whereIn('transaction_id', $transactionIds)
            ->where('line_status', '<>', 'completed')
            ->get()->groupBy('product_id');
        $productIds = $productLines->keys();
        $products = Product::whereIn('id', $productIds)
            ->where([['active', 1], ['for_sell', 1]])
            ->whereIn('type', ['product', 'variable', 'ingredint'])
            ->restrictByFranchise(['product', 'ingredint'])
            ->when($search, function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('name_ar', 'like', "%$search%")
                        ->orWhere('name_en', 'like', "%$search%")
                        ->orWhere('SKU', 'like', "%$search%");
                });
            })
            ->with(['unitTransfers'])
            ->get()
            ->map(function ($product) use ($productLines) {
                $lines = $productLines[$product->id] ?? collect();
                $soldQty = $lines->sum('qyt');
                $returnedQty = TransactionePurchasesLine::whereIn('transaction_id', $lines->pluck('transaction_id'))
                    ->where('product_id', $product->id)
                    ->sum('qyt');
                $product->remaining_qty = max(0, $soldQty - $returnedQty);

                return $product;
            });

        return response()->json(['success' => true, 'data' => $products]);
    }

    /**
     * Qty map for sell pickers. Never fail the product list if the inventory view errors
     * (MySQL 1615 on views, division-by-zero inside the view, etc.).
     *
     * @return \Illuminate\Support\Collection<int|string, mixed>
     */
    private function productInventoryQtyMap()
    {
        $load = static function () {
            return DB::table('product_inventories')
                ->select('product_id', DB::raw('COALESCE(SUM(qty),0) as qty_sum'))
                ->groupBy('product_id')
                ->pluck('qty_sum', 'product_id');
        };

        try {
            return $load();
        } catch (\Illuminate\Database\QueryException $e) {
            $message = $e->getMessage();
            $retryable = str_contains($message, '1615')
                || str_contains($message, 're-prepared')
                || str_contains($message, 'Division by zero');
            if ($retryable) {
                try {
                    return $load();
                } catch (\Throwable $retry) {
                    Log::warning('productsForSale inventory qty skipped: '.$retry->getMessage());

                    return collect();
                }
            }

            Log::warning('productsForSale inventory qty skipped: '.$message);

            return collect();
        }
    }
}
