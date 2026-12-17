<?php

namespace App\Purchasing;

use App\Models\Supplier;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * What the company owes its suppliers (ADR-027), always computed from the documents, never stored:
 *
 *   owed = Σ goods received (goods_receipts.total) − Σ goods sent back (supplier_returns.total) − Σ payments
 *
 * Voided payments do not count (ADR-029). A payment may name one purchase order; the same formula then applies to that order alone. Money is
 * integer VND (ADR-013). Values can be negative when a supplier was paid in advance; the payment action
 * never allows that (it refuses to pay more than is owed).
 */
final class Payables
{
    /** @return array{received: int, returned: int, paid: int, balance: int} */
    public static function forSupplier(int $supplierId): array
    {
        $received = (int) DB::table('goods_receipts')
            ->join('purchase_orders', 'purchase_orders.id', '=', 'goods_receipts.purchase_order_id')
            ->where('purchase_orders.supplier_id', $supplierId)
            ->sum('goods_receipts.total');
        $returned = (int) DB::table('supplier_returns')->where('supplier_id', $supplierId)->sum('total');
        $paid = (int) DB::table('supplier_payments')->where('supplier_id', $supplierId)->whereNull('voided_at')->sum('amount');

        return self::result($received, $returned, $paid);
    }

    /** @return array{received: int, returned: int, paid: int, balance: int} */
    public static function forPurchaseOrder(int $purchaseOrderId): array
    {
        $received = (int) DB::table('goods_receipts')->where('purchase_order_id', $purchaseOrderId)->sum('total');
        $returned = (int) DB::table('supplier_returns')->where('purchase_order_id', $purchaseOrderId)->sum('total');
        $paid = (int) DB::table('supplier_payments')->where('purchase_order_id', $purchaseOrderId)->whereNull('voided_at')->sum('amount');

        return self::result($received, $returned, $paid);
    }

    /**
     * Every supplier of the company with their figures (suppliers without any movement are left out).
     *
     * @return list<array{supplier: array{id: int, code: string|null, name: string}, received: int, returned: int, paid: int, balance: int}>
     */
    public static function forCompany(int $companyId): array
    {
        $suppliers = Supplier::withTrashed()->where('company_id', $companyId)->orderBy('name')->get(['id', 'code', 'name']);
        $received = DB::table('goods_receipts')
            ->join('purchase_orders', 'purchase_orders.id', '=', 'goods_receipts.purchase_order_id')
            ->where('purchase_orders.company_id', $companyId)
            ->groupBy('purchase_orders.supplier_id')
            ->selectRaw('purchase_orders.supplier_id AS supplier_id, SUM(goods_receipts.total) AS amount')
            ->pluck('amount', 'supplier_id');
        $returned = DB::table('supplier_returns')->where('company_id', $companyId)->groupBy('supplier_id')
            ->selectRaw('supplier_id, SUM(total) AS amount')->pluck('amount', 'supplier_id');
        $paid = DB::table('supplier_payments')->where('company_id', $companyId)->whereNull('voided_at')->groupBy('supplier_id')
            ->selectRaw('supplier_id, SUM(amount) AS amount')->pluck('amount', 'supplier_id');

        $rows = [];
        foreach ($suppliers as $supplier) {
            $r = (int) ($received[$supplier->id] ?? 0);
            $x = (int) ($returned[$supplier->id] ?? 0);
            $p = (int) ($paid[$supplier->id] ?? 0);
            if ($r === 0 && $x === 0 && $p === 0) {
                continue;
            }
            $rows[] = ['supplier' => ['id' => $supplier->id, 'code' => $supplier->code, 'name' => $supplier->name]] + self::result($r, $x, $p);
        }

        return $rows;
    }

    /**
     * The supplier's account, newest first: deliveries (+), returns (−), payments (−).
     *
     * @return list<array<string, mixed>>
     */
    public static function ledger(int $supplierId, int $limit = 100): array
    {
        $po = fn (?int $id, ?string $code) => $id === null ? null : ['id' => $id, 'code' => $code];
        $entries = [];

        foreach (DB::table('goods_receipts')
            ->join('purchase_orders', 'purchase_orders.id', '=', 'goods_receipts.purchase_order_id')
            ->where('purchase_orders.supplier_id', $supplierId)
            ->orderByDesc('goods_receipts.id')->limit($limit)
            ->get(['goods_receipts.id', 'goods_receipts.code', 'goods_receipts.total', 'goods_receipts.note', 'goods_receipts.created_at', 'purchase_orders.id AS po_id', 'purchase_orders.code AS po_code']) as $r) {
            $entries[] = ['type' => 'goods_receipt', 'id' => (int) $r->id, 'code' => $r->code, 'date' => self::iso($r->created_at), 'amount' => (int) $r->total, 'purchase_order' => $po((int) $r->po_id, $r->po_code), 'note' => $r->note];
        }
        foreach (DB::table('supplier_returns')
            ->join('purchase_orders', 'purchase_orders.id', '=', 'supplier_returns.purchase_order_id')
            ->where('supplier_returns.supplier_id', $supplierId)
            ->orderByDesc('supplier_returns.id')->limit($limit)
            ->get(['supplier_returns.id', 'supplier_returns.code', 'supplier_returns.total', 'supplier_returns.reason', 'supplier_returns.created_at', 'purchase_orders.id AS po_id', 'purchase_orders.code AS po_code']) as $r) {
            $entries[] = ['type' => 'supplier_return', 'id' => (int) $r->id, 'code' => $r->code, 'date' => self::iso($r->created_at), 'amount' => -(int) $r->total, 'purchase_order' => $po((int) $r->po_id, $r->po_code), 'note' => $r->reason];
        }
        foreach (DB::table('supplier_payments')
            ->leftJoin('purchase_orders', 'purchase_orders.id', '=', 'supplier_payments.purchase_order_id')
            ->where('supplier_payments.supplier_id', $supplierId)
            ->orderByDesc('supplier_payments.id')->limit($limit)
            ->get(['supplier_payments.id', 'supplier_payments.code', 'supplier_payments.amount', 'supplier_payments.method', 'supplier_payments.reference', 'supplier_payments.paid_at', 'supplier_payments.voided_at', 'supplier_payments.void_reason', 'supplier_payments.note', 'supplier_payments.created_at', 'purchase_orders.id AS po_id', 'purchase_orders.code AS po_code']) as $r) {
            $entries[] = [
                'type' => 'supplier_payment', 'id' => (int) $r->id, 'code' => $r->code, 'date' => self::iso($r->created_at),
                'amount' => -(int) $r->amount, 'purchase_order' => $po($r->po_id === null ? null : (int) $r->po_id, $r->po_code), 'note' => $r->note,
                'method' => $r->method, 'reference' => $r->reference, 'paid_at' => (string) $r->paid_at,
                'voided' => $r->voided_at !== null, 'void_reason' => $r->void_reason,
            ];
        }

        usort($entries, fn (array $a, array $b) => [$b['date'], $b['id']] <=> [$a['date'], $a['id']]);

        return array_slice($entries, 0, $limit);
    }

    /** @return array{received: int, returned: int, paid: int, balance: int} */
    private static function result(int $received, int $returned, int $paid): array
    {
        return ['received' => $received, 'returned' => $returned, 'paid' => $paid, 'balance' => $received - $returned - $paid];
    }

    private static function iso(string $timestamp): string
    {
        return Carbon::parse($timestamp, 'UTC')->toIso8601String();
    }
}
