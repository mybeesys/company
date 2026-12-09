<?php

namespace Modules\Purchases\Http\Controllers;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Establishment\Models\Establishment;
use Modules\Franchise\Support\FranchiseDataAccess;
use Modules\General\Models\Transaction;
use Modules\General\Models\TransactionSellLine;
use Modules\General\Utils\TransactionUtils;
use Modules\Sales\Utils\SalesUtile;

class PurchasesReturnApiController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return view('purchases::index');
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return view('purchases::create');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        try {
            $purchases = Transaction::findOrFail($request->transaction_id);

            if (! $purchases) {
                return response()->json(['message' => 'something went wrong'], 500);
            }

            $ref_no = SalesUtile::generateReferenceNumber('purchases-return');
            $invoiced_discount_type = $request->invoice_discount ? $request->invoiced_discount_type : null;
            $transactionUtil = new TransactionUtils;
            DB::beginTransaction();
            $main_establishment = Establishment::notMain()->active()->first();
            $establishment_id = $request->establishment_id;
            if ($request->establishment_id == $main_establishment->id) {
                $establishment_id = $main_establishment->id;
            }
            FranchiseDataAccess::assertCanAccessEstablishment((int) $establishment_id);
            $transaction = Transaction::create([
                'type' => 'purchases-return',
                'invoice_type' => $request->payment_status,
                'due_date' => null,
                'transaction_date' => Carbon::createFromFormat('d/m/Y H:i', $request->date)->format('Y-m-d H:i:s'),
                'contact_id' => $request->customer_id,
                // 'cost_center' => $request->cost_center ?? null,
                'discount_amount' => $request->discount_amount,
                'discount_type' => $request->discount_type,
                'total_before_tax' => $request->total_without_tax,
                'total_after_discount' => $request->totalAfterDiscount,
                'tax_amount' => $request->totalVat,
                'final_total' => $request->total,
                'created_by' => $request->created_by,
                'description' => $request->note,
                'ref_no' => $ref_no,
                'status' => $request->status,
                'notice' => null,
                'invoice_no' => $request->invoice_no,
                'shift_number' => $request->shift_number,
                'establishment_id' => $establishment_id,

            ]);

            $payment_status = $transactionUtil->updatePaymentStatus($transaction->id, $transaction->final_total);
            $products = json_decode(json_encode($request->products));

            foreach ($products as $product) {
                $discount_type = null;
                TransactionSellLine::create([
                    'transaction_id' => $transaction->id,
                    'product_id' => $product->product_id,
                    'qyt' => $product->quantity,
                    'unit_id' => $product->unit ?? 0,
                    'unit_price_before_discount' => $product->unit_price_before_discount,
                    'unit_price' => $product->price_without_tax,
                    'discount_type' => $product->discount_type,
                    'discount_amount' => $product->discount_amount,
                    'unit_price_inc_tax' => $product->price,
                    'tax_id' => $product->tax_id,
                    'tax_value' => $product->vat_value,
                ]);
            }
            DB::commit();

            return response()->json(['message' => 'Added successfully'], 200);
        } catch (Exception $e) {
            DB::rollBack();

            return response()->json(['message' => 'something went wrong'], 500);
        }
    }

    /**
     * Show the specified resource.
     */
    public function show($id)
    {
        return view('purchases::show');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit($id)
    {
        return view('purchases::edit');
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
