<?php

namespace App\Enums;

/**
 * Deliberate audit events (ADR-025). Changes to audited models add dynamic `{model}.{created|updated|deleted|restored}`
 * events on top of these.
 */
enum AuditEvent: string
{
    case AuthLogin = 'auth.login';
    case AuthLoginFailed = 'auth.login_failed';
    case AuthLogout = 'auth.logout';
    case DiscountOverride = 'discount.override';
    case DiscountApproved = 'discount.approved';
    case DiscountApprovalIssued = 'discount.approval_issued';
    case DiscountApprovalFailed = 'discount.approval_failed';
    case OrderCancelled = 'order.cancelled';
    case OrderReturned = 'order.returned';
    case StockAdjusted = 'stock_adjustment.created';
    case TransferSent = 'stock_transfer.sent';
    case TransferReceived = 'stock_transfer.received';
    case TransferCancelled = 'stock_transfer.cancelled';
    case PurchaseOrderPlaced = 'purchase_order.placed';
    case PurchaseOrderCancelled = 'purchase_order.cancelled';
    case PurchaseOrderClosed = 'purchase_order.closed';
    case GoodsReceived = 'purchase_order.received';
    case ExportRequested = 'export.requested';
    case ExportLinkIssued = 'export.link_issued';
    case SupplierReturned = 'supplier_return.created';
    case SupplierPaid = 'supplier_payment.recorded';
    case UserAccessChanged = 'user.access_changed';

    public function label(): string
    {
        return match ($this) {
            self::AuthLogin => 'Sign-in',
            self::AuthLoginFailed => 'Failed sign-in',
            self::AuthLogout => 'Sign-out',
            self::DiscountOverride => 'Discount above the limit (own permission)',
            self::DiscountApproved => 'Discount approved by a manager',
            self::DiscountApprovalIssued => 'Discount approval granted',
            self::DiscountApprovalFailed => 'Discount approval refused',
            self::OrderCancelled => 'Order cancelled',
            self::OrderReturned => 'Items returned by a customer',
            self::StockAdjusted => 'Stock adjusted',
            self::TransferSent => 'Stock transfer sent',
            self::TransferReceived => 'Stock transfer received',
            self::TransferCancelled => 'Stock transfer cancelled',
            self::PurchaseOrderPlaced => 'Purchase order placed',
            self::PurchaseOrderCancelled => 'Purchase order cancelled',
            self::PurchaseOrderClosed => 'Purchase order closed',
            self::GoodsReceived => 'Goods received',
            self::ExportRequested => 'Export requested',
            self::ExportLinkIssued => 'Export download link issued',
            self::SupplierReturned => 'Goods returned to a supplier',
            self::SupplierPaid => 'Supplier payment recorded',
            self::UserAccessChanged => 'User roles / stores changed',
        };
    }
}
